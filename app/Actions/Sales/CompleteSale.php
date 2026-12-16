<?php

namespace App\Actions\Sales;

use App\Actions\DocumentCounters\NextDocumentNumber;
use App\Enums\DocumentCounterType;
use App\Enums\PaymentMethod;
use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Scopes\TenantScope;
use App\Models\Shift;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\VariantPack;
use App\Support\Money;
use App\Support\Quantity;
use App\Support\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CompleteSale
{
    public function __construct(
        private readonly NextDocumentNumber $nextDocumentNumber = new NextDocumentNumber,
    ) {}

    /**
     * Atomically complete a cash sale: validate server-side totals and cashier discount caps,
     * enforce idempotency with canonical payload fingerprint, lock branch_stock deterministically
     * (variant_id ASC), aggregate multi-pack base quantities, block zero/insufficient stock,
     * deduct stock preserving average_cost, write immutable sale/items/payment/stock_movements,
     * and allocate a gap-free per-branch receipt_no.
     *
     * @param  array<string, mixed>  $input
     */
    public function execute(User $actor, array $input): Sale
    {
        Gate::forUser($actor)->authorize('create', Sale::class);

        $shiftId = $this->parseStrictPositiveInt($input['shift_id'] ?? null, 'shift_id');
        $idempotencyKey = $this->parseIdempotencyKey($input['idempotency_key'] ?? null);
        $parsedItems = $this->parseItems($input['items'] ?? null);
        [$paymentMethod, $tenderedPaisa] = $this->parsePayment($input['payment'] ?? null);

        $requestFingerprint = $this->computeFingerprint(
            $shiftId,
            (int) $actor->getKey(),
            $parsedItems,
            $paymentMethod,
            $tenderedPaisa,
        );

        return app(TenantContext::class)->runFor($actor->tenant_id, function () use (
            $actor,
            $shiftId,
            $idempotencyKey,
            $parsedItems,
            $paymentMethod,
            $tenderedPaisa,
            $requestFingerprint,
        ): Sale {
            try {
                return DB::transaction(function () use (
                    $actor,
                    $shiftId,
                    $idempotencyKey,
                    $parsedItems,
                    $paymentMethod,
                    $tenderedPaisa,
                    $requestFingerprint,
                ): Sale {
                    $freshActor = User::withoutTenantScope()
                        ->with('tenant')
                        ->where('tenant_id', $actor->tenant_id)
                        ->whereKey($actor->getKey())
                        ->firstOrFail();

                    Gate::forUser($freshActor)->authorize('create', Sale::class);

                    // Lock shift FOR UPDATE (hierarchy level 3) so same-shift retries and CloseShift serialize cleanly.
                    $lockedShift = Shift::withoutTenantScope()
                        ->where('tenant_id', $freshActor->tenant_id)
                        ->whereKey($shiftId)
                        ->lockForUpdate()
                        ->first();

                    if ($lockedShift === null) {
                        throw ValidationException::withMessages([
                            'shift_id' => __('messages.invalid_shift_for_tenant'),
                        ]);
                    }

                    if (! $freshActor->canAccessBranch((int) $lockedShift->branch_id)
                        || (int) $lockedShift->user_id !== (int) $freshActor->getKey()) {
                        throw new AuthorizationException;
                    }

                    // Check idempotent replay before closed-shift / branch / stock checks so exact retries succeed.
                    $existingSale = Sale::withoutTenantScope()
                        ->where('tenant_id', $freshActor->tenant_id)
                        ->where('idempotency_key', $idempotencyKey)
                        ->first();

                    if ($existingSale !== null) {
                        return $this->resolveIdempotentReplay($freshActor, $existingSale, $requestFingerprint);
                    }

                    if ($lockedShift->isClosed()) {
                        throw ValidationException::withMessages([
                            'shift_id' => __('messages.shift_already_closed'),
                        ]);
                    }

                    Gate::forUser($freshActor)->authorize('create', [Sale::class, $lockedShift]);

                    $branch = Branch::withoutTenantScope()
                        ->where('tenant_id', $freshActor->tenant_id)
                        ->whereKey($lockedShift->branch_id)
                        ->firstOrFail();

                    if (! $branch->is_active) {
                        throw ValidationException::withMessages([
                            'branch_id' => __('messages.branch_inactive'),
                        ]);
                    }

                    $packIds = array_values(array_unique(array_column($parsedItems, 'variant_pack_id')));
                    $packs = VariantPack::withoutTenantScope()
                        ->with([
                            'variant' => fn ($query) => $query->withoutGlobalScope(TenantScope::class)->with([
                                'product' => fn ($productQuery) => $productQuery->withoutGlobalScope(TenantScope::class),
                                'unit' => fn ($unitQuery) => $unitQuery->withoutGlobalScope(TenantScope::class),
                            ]),
                        ])
                        ->where('tenant_id', $freshActor->tenant_id)
                        ->whereIn('id', $packIds)
                        ->get()
                        ->keyBy('id');

                    $canOverrideDiscount = $freshActor->canOverrideCashierDiscount();
                    $cashierMaxDiscountBps = (int) $freshActor->tenant->cashier_max_discount_bps;

                    $subtotalExact = '0';
                    $totalDiscountExact = '0';

                    /** @var list<array{variant_id: int, variant_pack_id: int, product_name: string, variant_name: string, pack_name: string, base_quantity_per_pack: string, quantity: string, unit_price_paisa: int, discount_paisa: int, line_total_paisa: int, track_stock: bool}> $preparedLines */
                    $preparedLines = [];

                    /** @var array<int, string> $trackedVariantBaseQty */
                    $trackedVariantBaseQty = [];

                    foreach ($parsedItems as $index => $parsedItem) {
                        /** @var VariantPack|null $pack */
                        $pack = $packs->get($parsedItem['variant_pack_id']);

                        if ($pack === null) {
                            throw ValidationException::withMessages([
                                "items.{$index}.variant_pack_id" => __('messages.invalid_pack_for_tenant'),
                            ]);
                        }

                        $variant = $pack->variant;
                        $product = $variant->product;
                        $unit = $variant->unit;

                        if (! $product->is_active) {
                            throw ValidationException::withMessages([
                                "items.{$index}.variant_pack_id" => __('messages.product_inactive'),
                            ]);
                        }

                        if (! $variant->is_active) {
                            throw ValidationException::withMessages([
                                "items.{$index}.variant_pack_id" => __('messages.variant_inactive'),
                            ]);
                        }

                        if (! $pack->is_active) {
                            throw ValidationException::withMessages([
                                "items.{$index}.variant_pack_id" => __('messages.pack_inactive'),
                            ]);
                        }

                        $lineQuantity = $parsedItem['quantity'];

                        if (! $unit->allows_decimal && Quantity::hasFraction($lineQuantity)) {
                            throw ValidationException::withMessages([
                                "items.{$index}.quantity" => __('messages.quantity_must_be_whole'),
                            ]);
                        }

                        $baseQuantityPerPack = Quantity::normalize((string) $pack->base_quantity, allowsDecimal: true, allowZero: false);

                        try {
                            $lineBaseQuantity = Quantity::multiplyExact($lineQuantity, $baseQuantityPerPack);
                        } catch (InvalidArgumentException) {
                            throw ValidationException::withMessages([
                                "items.{$index}.quantity" => __('messages.base_quantity_precision_exceeded'),
                            ]);
                        }

                        if (! $unit->allows_decimal && Quantity::hasFraction($lineBaseQuantity)) {
                            throw ValidationException::withMessages([
                                "items.{$index}.quantity" => __('messages.quantity_must_be_whole'),
                            ]);
                        }

                        $unitPricePaisa = (int) $pack->price_paisa;

                        try {
                            $lineGrossPaisa = Money::multiplyQuantityByPaisa($lineQuantity, $unitPricePaisa);
                        } catch (InvalidArgumentException) {
                            throw ValidationException::withMessages([
                                "items.{$index}.quantity" => __('messages.line_total_overflow'),
                            ]);
                        }

                        $lineDiscountPaisa = $parsedItem['discount_paisa'];

                        if ($lineDiscountPaisa > $lineGrossPaisa) {
                            throw ValidationException::withMessages([
                                "items.{$index}.discount_paisa" => __('messages.discount_exceeds_line_total'),
                            ]);
                        }

                        if (! $canOverrideDiscount && Money::exceedsDiscountBps($lineDiscountPaisa, $lineGrossPaisa, $cashierMaxDiscountBps)) {
                            throw ValidationException::withMessages([
                                "items.{$index}.discount_paisa" => __('messages.discount_exceeds_cashier_limit'),
                            ]);
                        }

                        $lineTotalPaisa = Money::subtractPaisa($lineGrossPaisa, $lineDiscountPaisa);
                        $subtotalExact = Money::addExact($subtotalExact, $lineGrossPaisa);
                        $totalDiscountExact = Money::addExact($totalDiscountExact, $lineDiscountPaisa);

                        $trackStock = (bool) $product->track_stock;
                        $variantId = (int) $variant->getKey();

                        if ($trackStock) {
                            if (! isset($trackedVariantBaseQty[$variantId])) {
                                $trackedVariantBaseQty[$variantId] = $lineBaseQuantity;
                            } else {
                                try {
                                    $trackedVariantBaseQty[$variantId] = Quantity::add($trackedVariantBaseQty[$variantId], $lineBaseQuantity);
                                } catch (InvalidArgumentException) {
                                    throw ValidationException::withMessages([
                                        "items.{$index}.quantity" => __('messages.stock_quantity_overflow'),
                                    ]);
                                }
                            }
                        }

                        $preparedLines[] = [
                            'variant_id' => $variantId,
                            'variant_pack_id' => (int) $pack->getKey(),
                            'product_name' => (string) $product->name,
                            'variant_name' => (string) $variant->name,
                            'pack_name' => (string) $pack->name,
                            'base_quantity_per_pack' => $baseQuantityPerPack,
                            'quantity' => $lineQuantity,
                            'unit_price_paisa' => $unitPricePaisa,
                            'discount_paisa' => $lineDiscountPaisa,
                            'line_total_paisa' => $lineTotalPaisa,
                            'track_stock' => $trackStock,
                        ];
                    }

                    try {
                        $subtotalPaisa = Money::parseWholePaisa($subtotalExact, allowZero: true, allowNegative: false);
                        $discountPaisa = Money::parseWholePaisa($totalDiscountExact, allowZero: true, allowNegative: false);
                        $totalPaisa = Money::subtractPaisa($subtotalPaisa, $discountPaisa);
                    } catch (InvalidArgumentException) {
                        throw ValidationException::withMessages([
                            'items' => __('messages.sale_total_overflow'),
                        ]);
                    }

                    if ($tenderedPaisa < $totalPaisa) {
                        throw ValidationException::withMessages([
                            'payment.tendered_paisa' => __('messages.tendered_insufficient'),
                        ]);
                    }

                    $changePaisa = Money::subtractPaisa($tenderedPaisa, $totalPaisa);

                    // Deterministic lock order: branch_stock variant_id ASC (hierarchy level 5).
                    $lockedStocks = collect();

                    if ($trackedVariantBaseQty !== []) {
                        ksort($trackedVariantBaseQty, SORT_NUMERIC);
                        $variantIds = array_keys($trackedVariantBaseQty);

                        $lockedStocks = BranchStock::withoutTenantScope()
                            ->where('tenant_id', $freshActor->tenant_id)
                            ->where('branch_id', $lockedShift->branch_id)
                            ->whereIn('variant_id', $variantIds)
                            ->orderBy('variant_id')
                            ->lockForUpdate()
                            ->get()
                            ->keyBy('variant_id');

                        foreach ($trackedVariantBaseQty as $variantId => $requiredBaseQty) {
                            /** @var BranchStock|null $stock */
                            $stock = $lockedStocks->get($variantId);

                            if ($stock === null || Quantity::compare((string) $stock->quantity, $requiredBaseQty) < 0) {
                                throw ValidationException::withMessages([
                                    'items' => __('messages.insufficient_stock'),
                                ]);
                            }
                        }

                        foreach ($trackedVariantBaseQty as $variantId => $requiredBaseQty) {
                            /** @var BranchStock $stock */
                            $stock = $lockedStocks->get($variantId);
                            $stock->quantity = Quantity::add((string) $stock->quantity, '-'.$requiredBaseQty, allowNegative: false);
                            $stock->save();
                        }
                    }

                    // Allocate gap-free receipt number LAST (hierarchy level 6) after all checks succeed.
                    $receiptNo = $this->nextDocumentNumber->execute(
                        $freshActor->tenant_id,
                        (int) $lockedShift->branch_id,
                        DocumentCounterType::Receipt,
                    );

                    $sale = new Sale;
                    $sale->tenant_id = $freshActor->tenant_id;
                    $sale->branch_id = $lockedShift->branch_id;
                    $sale->shift_id = $lockedShift->getKey();
                    $sale->user_id = $freshActor->getKey();
                    $sale->receipt_no = $receiptNo;
                    $sale->subtotal_paisa = $subtotalPaisa;
                    $sale->discount_paisa = $discountPaisa;
                    $sale->tax_paisa = 0;
                    $sale->rounding_paisa = 0;
                    $sale->total_paisa = $totalPaisa;
                    $sale->idempotency_key = $idempotencyKey;
                    $sale->request_fingerprint = $requestFingerprint;
                    $sale->save();

                    foreach ($preparedLines as $line) {
                        $unitCost = '0.0000';

                        if ($line['track_stock']) {
                            /** @var BranchStock $stock */
                            $stock = $lockedStocks->get($line['variant_id']);
                            $unitCost = (string) $stock->average_cost;
                        }

                        $saleItem = new SaleItem;
                        $saleItem->tenant_id = $freshActor->tenant_id;
                        $saleItem->sale_id = $sale->getKey();
                        $saleItem->variant_id = $line['variant_id'];
                        $saleItem->variant_pack_id = $line['variant_pack_id'];
                        $saleItem->product_name = $line['product_name'];
                        $saleItem->variant_name = $line['variant_name'];
                        $saleItem->pack_name = $line['pack_name'];
                        $saleItem->base_quantity_per_pack = $line['base_quantity_per_pack'];
                        $saleItem->quantity = $line['quantity'];
                        $saleItem->unit_price_paisa = $line['unit_price_paisa'];
                        $saleItem->unit_cost = $unitCost;
                        $saleItem->discount_paisa = $line['discount_paisa'];
                        $saleItem->tax_paisa = 0;
                        $saleItem->line_total_paisa = $line['line_total_paisa'];
                        $saleItem->save();
                    }

                    $payment = new Payment;
                    $payment->tenant_id = $freshActor->tenant_id;
                    $payment->sale_id = $sale->getKey();
                    $payment->method = $paymentMethod;
                    $payment->amount_paisa = $totalPaisa;
                    $payment->tendered_paisa = $tenderedPaisa;
                    $payment->change_paisa = $changePaisa;
                    $payment->save();

                    foreach ($trackedVariantBaseQty as $variantId => $requiredBaseQty) {
                        $movement = new StockMovement;
                        $movement->tenant_id = $freshActor->tenant_id;
                        $movement->branch_id = $lockedShift->branch_id;
                        $movement->variant_id = $variantId;
                        $movement->type = StockMovementType::Sale;
                        $movement->quantity = '-'.$requiredBaseQty;
                        $movement->reference_type = 'sale';
                        $movement->reference_id = $sale->getKey();
                        $movement->user_id = $freshActor->getKey();
                        $movement->note = null;
                        $movement->save();
                    }

                    return $sale->refresh()->load(['items', 'payments']);
                });
            } catch (QueryException $exception) {
                if (! $this->isIdempotencyConstraintViolation($exception)) {
                    throw $exception;
                }

                $freshActor = User::withoutTenantScope()
                    ->with('tenant')
                    ->where('tenant_id', $actor->tenant_id)
                    ->whereKey($actor->getKey())
                    ->firstOrFail();

                $existingSale = Sale::withoutTenantScope()
                    ->where('tenant_id', $freshActor->tenant_id)
                    ->where('idempotency_key', $idempotencyKey)
                    ->first();

                if ($existingSale === null) {
                    throw $exception;
                }

                return $this->resolveIdempotentReplay($freshActor, $existingSale, $requestFingerprint);
            }
        });
    }

    private function resolveIdempotentReplay(User $freshActor, Sale $existingSale, string $requestFingerprint): Sale
    {
        Gate::forUser($freshActor)->authorize('view', $existingSale);

        if ((int) $existingSale->user_id !== (int) $freshActor->getKey()
            || ! hash_equals((string) $existingSale->request_fingerprint, $requestFingerprint)) {
            throw ValidationException::withMessages([
                'idempotency_key' => __('messages.idempotency_key_conflict'),
            ]);
        }

        return $existingSale->load(['items', 'payments']);
    }

    private function parseStrictPositiveInt(mixed $value, string $field): int
    {
        try {
            return Money::parseWholePaisa($value, allowZero: false, allowNegative: false);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                $field => __('validation.integer', ['attribute' => $field]),
            ]);
        }
    }

    private function parseIdempotencyKey(mixed $value): string
    {
        if (! is_string($value)) {
            throw ValidationException::withMessages([
                'idempotency_key' => __('messages.idempotency_key_required'),
            ]);
        }

        $trimmed = trim($value);

        if ($trimmed === '') {
            throw ValidationException::withMessages([
                'idempotency_key' => __('messages.idempotency_key_required'),
            ]);
        }

        if (mb_strlen($trimmed, 'UTF-8') > 128) {
            throw ValidationException::withMessages([
                'idempotency_key' => __('validation.max.string', ['attribute' => 'idempotency_key', 'max' => 128]),
            ]);
        }

        return $trimmed;
    }

    /**
     * @return list<array{variant_pack_id: int, quantity: string, discount_paisa: int}>
     */
    private function parseItems(mixed $rawItems): array
    {
        if (! is_array($rawItems) || ! array_is_list($rawItems) || $rawItems === []) {
            throw ValidationException::withMessages([
                'items' => __('messages.sale_items_required'),
            ]);
        }

        $parsed = [];

        foreach ($rawItems as $index => $rawItem) {
            if (! is_array($rawItem)) {
                throw ValidationException::withMessages([
                    "items.{$index}" => __('validation.array', ['attribute' => "items.{$index}"]),
                ]);
            }

            $variantPackId = $this->parseStrictPositiveInt($rawItem['variant_pack_id'] ?? null, "items.{$index}.variant_pack_id");

            try {
                $quantity = Quantity::normalize($rawItem['quantity'] ?? null, allowsDecimal: true, allowZero: true);
            } catch (InvalidArgumentException) {
                throw ValidationException::withMessages([
                    "items.{$index}.quantity" => __('messages.quantity_invalid_format'),
                ]);
            }

            if ($quantity === '0.000') {
                throw ValidationException::withMessages([
                    "items.{$index}.quantity" => __('messages.quantity_must_be_positive'),
                ]);
            }

            $discountPaisa = 0;

            if (array_key_exists('discount_paisa', $rawItem) && $rawItem['discount_paisa'] !== null) {
                try {
                    $discountPaisa = Money::parseWholePaisa($rawItem['discount_paisa'], allowZero: true, allowNegative: false);
                } catch (InvalidArgumentException) {
                    throw ValidationException::withMessages([
                        "items.{$index}.discount_paisa" => __('messages.discount_paisa_invalid'),
                    ]);
                }
            }

            $parsed[] = [
                'variant_pack_id' => $variantPackId,
                'quantity' => $quantity,
                'discount_paisa' => $discountPaisa,
            ];
        }

        return $parsed;
    }

    /**
     * @return array{0: PaymentMethod, 1: int}
     */
    private function parsePayment(mixed $rawPayment): array
    {
        if (! is_array($rawPayment)) {
            throw ValidationException::withMessages([
                'payment' => __('validation.array', ['attribute' => 'payment']),
            ]);
        }

        $rawMethod = $rawPayment['method'] ?? null;

        if ($rawMethod instanceof PaymentMethod) {
            $method = $rawMethod;
        } elseif (is_string($rawMethod)) {
            $method = PaymentMethod::tryFrom($rawMethod);
        } else {
            $method = null;
        }

        if ($method !== PaymentMethod::Cash) {
            throw ValidationException::withMessages([
                'payment.method' => __('messages.payment_method_invalid'),
            ]);
        }

        try {
            $tenderedPaisa = Money::parseWholePaisa($rawPayment['tendered_paisa'] ?? null, allowZero: true, allowNegative: false);
        } catch (InvalidArgumentException) {
            throw ValidationException::withMessages([
                'payment.tendered_paisa' => __('messages.tendered_paisa_invalid'),
            ]);
        }

        return [$method, $tenderedPaisa];
    }

    /**
     * @param  list<array{variant_pack_id: int, quantity: string, discount_paisa: int}>  $parsedItems
     */
    private function computeFingerprint(
        int $shiftId,
        int $userId,
        array $parsedItems,
        PaymentMethod $paymentMethod,
        int $tenderedPaisa,
    ): string {
        return hash('sha256', json_encode([
            'shift_id' => $shiftId,
            'user_id' => $userId,
            'items' => $parsedItems,
            'payment' => [
                'method' => $paymentMethod->value,
                'tendered_paisa' => $tenderedPaisa,
            ],
        ], JSON_THROW_ON_ERROR));
    }

    private function isIdempotencyConstraintViolation(QueryException $exception): bool
    {
        return (string) $exception->getCode() === '23505'
            && str_contains($exception->getMessage(), 'sales_tenant_idempotency_key_unique');
    }
}
