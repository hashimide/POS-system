<?php

use App\Enums\DocumentCounterType;
use App\Enums\GoodsReceiptStatus;
use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\DocumentCounter;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Support\Facades\DB;

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

it('AC8: seeds Demo General Store opening GRN, branch_stock, and stock_movements idempotently when db:seed runs twice', function () {
    $this->artisan('db:seed')->assertSuccessful();
    $this->artisan('db:seed')->assertSuccessful();

    $tenant = Tenant::query()->where('name', 'Demo General Store')->firstOrFail();

    app(TenantContext::class)->set($tenant);

    $branch = Branch::query()->where('name', 'Main Branch')->firstOrFail();
    $owner = User::query()->where('email', 'owner@demo.pos.test')->firstOrFail();

    $receipts = GoodsReceipt::query()->where('branch_id', $branch->getKey())->get();
    expect($receipts)->toHaveCount(1);

    $openingGrn = $receipts->first();
    expect($openingGrn->grn_no)->toBe('GRN-000001')
        ->and($openingGrn->vendor_invoice_no)->toBe('DEMO-OPEN-0001')
        ->and($openingGrn->status)->toBe(GoodsReceiptStatus::Posted)
        ->and($openingGrn->posted_by)->toBe($owner->getKey())
        ->and($openingGrn->posted_at)->not->toBeNull();

    expect(GoodsReceiptItem::query()->where('goods_receipt_id', $openingGrn->getKey())->count())->toBe(2);

    $counter = DocumentCounter::query()
        ->where('branch_id', $branch->getKey())
        ->where('type', DocumentCounterType::Grn->value)
        ->firstOrFail();
    expect($counter->last_number)->toBe(1);

    $pencilVariant = Product::query()->where('code', 'PRD-0001')->firstOrFail()->variants()->firstOrFail();
    $riceVariant = Product::query()->where('code', 'PRD-0002')->firstOrFail()->variants()->firstOrFail();

    $pencilStock = BranchStock::query()
        ->where('branch_id', $branch->getKey())
        ->where('variant_id', $pencilVariant->getKey())
        ->firstOrFail();

    $riceStock = BranchStock::query()
        ->where('branch_id', $branch->getKey())
        ->where('variant_id', $riceVariant->getKey())
        ->firstOrFail();

    expect((string) $pencilStock->quantity)->toBe('120.000')
        ->and((string) $pencilStock->average_cost)->toBe('10.0000')
        ->and((string) $riceStock->quantity)->toBe('50.000')
        ->and((string) $riceStock->average_cost)->toBe('300.0000')
        ->and(BranchStock::query()->where('branch_id', $branch->getKey())->count())->toBe(2);

    $movements = StockMovement::query()->where('branch_id', $branch->getKey())->get();
    expect($movements)->toHaveCount(2);

    foreach ($movements as $movement) {
        expect($movement->type)->toBe(StockMovementType::Grn)
            ->and($movement->reference_type)->toBe('goods_receipt')
            ->and($movement->reference_id)->toBe($openingGrn->getKey())
            ->and($movement->user_id)->toBe($owner->getKey());
    }

    $pencilLedgerSum = DB::table('stock_movements')
        ->where('tenant_id', $tenant->getKey())
        ->where('branch_id', $branch->getKey())
        ->where('variant_id', $pencilVariant->getKey())
        ->sum('quantity');

    $riceLedgerSum = DB::table('stock_movements')
        ->where('tenant_id', $tenant->getKey())
        ->where('branch_id', $branch->getKey())
        ->where('variant_id', $riceVariant->getKey())
        ->sum('quantity');

    expect((string) $pencilLedgerSum)->toBe((string) $pencilStock->quantity)
        ->and((string) $riceLedgerSum)->toBe((string) $riceStock->quantity);
});

it('AC8: resolves all 19 Phase 3 translation keys non-empty and identically across en, ur-Latn, and ur', function () {
    $phase3Keys = [
        'branch_inactive',
        'invalid_vendor_for_tenant',
        'vendor_inactive',
        'invalid_pack_for_variant',
        'product_not_stock_tracked',
        'product_inactive',
        'variant_inactive',
        'pack_inactive',
        'unit_cost_invalid',
        'base_quantity_precision_exceeded',
        'line_total_overflow',
        'goods_receipt_items_required',
        'goods_receipt_not_draft',
        'quantity_must_be_nonzero',
        'quantity_signed_invalid_format',
        'adjustment_note_required',
        'insufficient_stock',
        'stock_quantity_overflow',
        'average_cost_overflow',
    ];

    expect($phase3Keys)->toHaveCount(19);

    $en = require base_path('lang/en/messages.php');
    $urLatn = require base_path('lang/ur-Latn/messages.php');
    $ur = require base_path('lang/ur/messages.php');

    expect(array_keys($urLatn))->toEqual(array_keys($en))
        ->and(array_keys($ur))->toEqual(array_keys($en));

    foreach (['en', 'ur-Latn', 'ur'] as $locale) {
        foreach ($phase3Keys as $key) {
            $translationKey = "messages.{$key}";
            $translated = __($translationKey, [], $locale);

            expect($translated)
                ->toBeString()
                ->not->toBeEmpty()
                ->not->toBe($translationKey);
        }
    }
});
