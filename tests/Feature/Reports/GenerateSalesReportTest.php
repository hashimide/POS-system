<?php

use App\Actions\Purchasing\CreateDraftGoodsReceipt;
use App\Actions\Purchasing\PostGoodsReceipt;
use App\Actions\Reports\GenerateSalesReport;
use App\Actions\Sales\CompleteSale;
use App\Actions\Shifts\CloseShift;
use App\Actions\Shifts\OpenShift;
use App\Data\Reports\SalesReport;
use App\Enums\SalesReportPeriod;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Shift;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\VariantPack;
use App\Models\Vendor;
use App\Support\Cost;
use App\Support\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

afterEach(function (): void {
    Carbon::setTestNow();
    app(TenantContext::class)->clear();
});

/**
 * Helper to create a multi-branch tenant fixture with stock received via real GRN,
 * a decimal-unit product, and a non-stock-tracked service product.
 *
 * @return array<string, mixed>
 */
function seedReportingShop(): array
{
    $tenant = Tenant::factory()->active()->create([
        'name' => 'Report Mart',
        'cashier_max_discount_bps' => 1000,
    ]);

    $karachiBranch = Branch::factory()->forTenant($tenant)->create([
        'name' => 'Karachi Main',
        'timezone' => 'Asia/Karachi',
    ]);
    $dubaiBranch = Branch::factory()->forTenant($tenant)->create([
        'name' => 'Dubai Outlet',
        'timezone' => 'Asia/Dubai',
    ]);
    $inactiveBranch = Branch::factory()->forTenant($tenant)->create([
        'name' => 'Archived Annex',
        'timezone' => 'Asia/Karachi',
        'is_active' => true,
    ]);

    $owner = User::factory()->forTenant($tenant)->owner()->create(['name' => 'Amina Owner']);
    $managerKarachi = User::factory()->manager($karachiBranch)->create(['name' => 'Bilal Manager']);
    $cashierKarachi1 = User::factory()->cashier($karachiBranch)->create(['name' => 'Danish Cashier']);
    $cashierKarachi2 = User::factory()->cashier($karachiBranch)->create(['name' => 'Eman Cashier']);
    $cashierDubai = User::factory()->cashier($dubaiBranch)->create(['name' => 'Farah Cashier']);
    $formerCashier = User::factory()->cashier($inactiveBranch)->create(['name' => 'Gohar Former']);

    $category = Category::factory()->forTenant($tenant)->create(['name' => 'Groceries']);
    $pcsUnit = Unit::factory()->forTenant($tenant)->create(['code' => 'pcs', 'name' => 'Pieces', 'allows_decimal' => false]);
    $kgUnit = Unit::factory()->forTenant($tenant)->decimal()->create(['code' => 'kg', 'name' => 'Kilogram']);
    $vendor = Vendor::factory()->forTenant($tenant)->create();

    // Product 1: Pencil with Piece (base=1, Rs 15.00) and Box (base=12, Rs 170.00)
    $pencil = Product::factory()->forCategory($category)->create(['name' => 'Pencil', 'track_stock' => true]);
    $pencilVariant = ProductVariant::factory()->forProduct($pencil)->forUnit($pcsUnit)->create(['name' => 'HB']);
    $pencilPiece = VariantPack::factory()->forVariant($pencilVariant)->create([
        'name' => 'Single',
        'base_quantity' => '1.000',
        'price_paisa' => 1500,
    ]);
    $pencilBox = VariantPack::factory()->forVariant($pencilVariant)->create([
        'name' => 'Box 12',
        'base_quantity' => '12.000',
        'price_paisa' => 17000,
    ]);

    // Product 2: Loose Rice (decimal kg, Rs 350.00/kg, awkward 4-decimal unit cost via GRN)
    $rice = Product::factory()->forCategory($category)->create(['name' => 'Basmati Rice', 'track_stock' => true]);
    $riceVariant = ProductVariant::factory()->forProduct($rice)->forUnit($kgUnit)->create(['name' => 'Super']);
    $riceKg = VariantPack::factory()->forVariant($riceVariant)->create([
        'name' => 'Per Kg',
        'base_quantity' => '1.000',
        'price_paisa' => 35000,
    ]);

    // Product 3: Non-stock-tracked Gift Wrap (Rs 50.00, unit_cost = 0.0000)
    $service = Product::factory()->forCategory($category)->create(['name' => 'Gift Wrap', 'track_stock' => false]);
    $serviceVariant = ProductVariant::factory()->forProduct($service)->forUnit($pcsUnit)->create(['name' => 'Default']);
    $servicePack = VariantPack::factory()->forVariant($serviceVariant)->create([
        'name' => 'Each',
        'base_quantity' => '1.000',
        'price_paisa' => 5000,
    ]);

    $createGrn = app(CreateDraftGoodsReceipt::class);
    $postGrn = app(PostGoodsReceipt::class);

    foreach ([$karachiBranch, $dubaiBranch, $inactiveBranch] as $branch) {
        $grn = $createGrn->execute($owner, [
            'branch_id' => $branch->id,
            'vendor_id' => $vendor->id,
            'vendor_invoice_no' => "INV-{$branch->id}",
            'received_on' => '2026-11-25',
            'items' => [
                [
                    'variant_id' => $pencilVariant->id,
                    'variant_pack_id' => $pencilPiece->id,
                    'quantity' => '200.000',
                    'unit_cost' => '10.6486', // 4-decimal cost per piece
                ],
                [
                    'variant_id' => $riceVariant->id,
                    'variant_pack_id' => $riceKg->id,
                    'quantity' => '50.000',
                    'unit_cost' => '213.3335', // creates half-up rounding test on fractional kg
                ],
            ],
        ]);
        $postGrn->execute($owner, $grn);
    }

    return compact(
        'tenant',
        'karachiBranch',
        'dubaiBranch',
        'inactiveBranch',
        'owner',
        'managerKarachi',
        'cashierKarachi1',
        'cashierKarachi2',
        'cashierDubai',
        'formerCashier',
        'pencilPiece',
        'pencilBox',
        'riceKg',
        'servicePack',
    );
}

/**
 * Assert exact reconciliation across summary, periods, branches, and cashiers.
 */
function assertReportReconciles(SalesReport $report): void
{
    $sumField = static function (array $rows, string $property): int {
        $total = 0;

        foreach ($rows as $row) {
            $total += $row->totals->{$property};
        }

        return $total;
    };

    foreach (['saleCount', 'grossSalesPaisa', 'discountPaisa', 'taxPaisa', 'roundingPaisa', 'netSalesPaisa'] as $prop) {
        expect($sumField($report->periods, $prop))->toBe($report->summary->{$prop})
            ->and($sumField($report->branches, $prop))->toBe($report->summary->{$prop})
            ->and($sumField($report->cashiers, $prop))->toBe($report->summary->{$prop});
    }

    if ($report->includesProfit) {
        foreach (['cogsPaisa', 'grossProfitPaisa'] as $prop) {
            expect($sumField($report->periods, $prop))->toBe($report->summary->{$prop})
                ->and($sumField($report->branches, $prop))->toBe($report->summary->{$prop})
                ->and($sumField($report->cashiers, $prop))->toBe($report->summary->{$prop});
        }
    }
}

it('AC1 & AC2 & AC3: computes exact multi-day daily, weekly (Monday start), and monthly reports with branch timezones, half-up COGS, negative profit, and inactive entities', function () {
    $shop = seedReportingShop();
    $openShift = app(OpenShift::class);
    $completeSale = app(CompleteSale::class);
    $generateReport = app(GenerateSalesReport::class);

    // Open shifts across branches
    Carbon::setTestNow(Carbon::parse('2026-11-30 09:00:00', 'Asia/Karachi'));
    $shiftK1 = $openShift->execute($shop['cashierKarachi1'], [
        'branch_id' => $shop['karachiBranch']->id,
        'opening_cash_paisa' => 10000,
    ]);
    $shiftK2 = $openShift->execute($shop['cashierKarachi2'], [
        'branch_id' => $shop['karachiBranch']->id,
        'opening_cash_paisa' => 10000,
    ]);
    $shiftDubai = $openShift->execute($shop['cashierDubai'], [
        'branch_id' => $shop['dubaiBranch']->id,
        'opening_cash_paisa' => 10000,
    ]);
    $shiftArchived = $openShift->execute($shop['formerCashier'], [
        'branch_id' => $shop['inactiveBranch']->id,
        'opening_cash_paisa' => 10000,
    ]);
    $shiftManager = $openShift->execute($shop['managerKarachi'], [
        'branch_id' => $shop['karachiBranch']->id,
        'opening_cash_paisa' => 10000,
    ]);

    // Sale 1 (Nov 30 23:30 Karachi = Mon Nov 30 in Karachi): Multi-item (Box + Piece + 0.375 kg Rice + Gift Wrap)
    // Line 1: 1 Box (12 pcs) @ 17000, disc 500 -> net 16500; COGS = round_half_up(12 * 10.6486 * 100) = round(12778.32) = 12778
    // Line 2: 3 Pieces (3 pcs) @ 1500 = 4500, disc 0 -> net 4500; COGS = round_half_up(3 * 10.6486 * 100) = round(3194.58) = 3195
    // Line 3: 0.375 kg Rice @ 35000 = 13125, disc 0 -> net 13125; COGS = round_half_up(0.375 * 213.3335 * 100) = round(8000.00625) = 8000
    // Line 4: 2 Gift Wraps @ 5000 = 10000, disc 0 -> net 10000; COGS = 0 (track_stock = false)
    // Sale 1 totals: gross=44625, disc=500, net=44125, cogs=23973, profit=20152
    Carbon::setTestNow(Carbon::parse('2026-11-30 23:30:00', 'Asia/Karachi'));
    $completeSale->execute($shop['cashierKarachi1'], [
        'shift_id' => $shiftK1->id,
        'idempotency_key' => 'rep-sale-1',
        'items' => [
            ['variant_pack_id' => $shop['pencilBox']->id, 'quantity' => '1', 'discount_paisa' => 500],
            ['variant_pack_id' => $shop['pencilPiece']->id, 'quantity' => '3', 'discount_paisa' => 0],
            ['variant_pack_id' => $shop['riceKg']->id, 'quantity' => '0.375', 'discount_paisa' => 0],
            ['variant_pack_id' => $shop['servicePack']->id, 'quantity' => '2', 'discount_paisa' => 0],
        ],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 45000],
    ]);

    // Verify per-line COGS helper parity with Cost::lineTotalPaisa
    $expectedSale1Cogs = Cost::lineTotalPaisa('12.000', '10.6486')
        + Cost::lineTotalPaisa('3.000', '10.6486')
        + Cost::lineTotalPaisa('0.375', '213.3335');
    expect($expectedSale1Cogs)->toBe(23973);

    // Sale 2 (Dec 01 00:30 Karachi = Nov 30 23:30 in Dubai UTC+4!):
    // Tests cross-timezone month boundary: in Karachi this is Dec 01, in Dubai this is Nov 30!
    // 2 Pieces @ 1500 = 3000, disc 0 -> net 3000; COGS = round_half_up(2 * 10.6486 * 100) = round(2129.72) = 2130; profit = 870
    Carbon::setTestNow(Carbon::parse('2026-12-01 00:30:00', 'Asia/Karachi'));
    $completeSale->execute($shop['cashierDubai'], [
        'shift_id' => $shiftDubai->id,
        'idempotency_key' => 'rep-sale-2',
        'items' => [
            ['variant_pack_id' => $shop['pencilPiece']->id, 'quantity' => '2', 'discount_paisa' => 0],
        ],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 3000],
    ]);

    // Sale 3 (Dec 06 23:55 Karachi = Sunday Dec 06, end of ISO week 2026-11-30..2026-12-06):
    // 100% discounted manager sale -> negative gross profit!
    // 1 Piece @ 1500, disc 1500 -> net 0; COGS = round_half_up(10.6486 * 100) = 1065; profit = -1065
    Carbon::setTestNow(Carbon::parse('2026-12-06 23:55:00', 'Asia/Karachi'));
    $completeSale->execute($shop['managerKarachi'], [
        'shift_id' => $shiftManager->id,
        'idempotency_key' => 'rep-sale-3',
        'items' => [
            ['variant_pack_id' => $shop['pencilPiece']->id, 'quantity' => '1', 'discount_paisa' => 1500],
        ],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 0],
    ]);

    // Sale 4 (Dec 07 00:05 Karachi = Monday Dec 07, start of NEXT ISO week 2026-12-07..2026-12-13):
    // Made by formerCashier on inactiveBranch (which we deactivate right after).
    // 5 Pieces @ 1500 = 7500, disc 0 -> net 7500; COGS = round_half_up(5 * 10.6486 * 100) = round(5324.30) = 5324; profit = 2176
    Carbon::setTestNow(Carbon::parse('2026-12-07 00:05:00', 'Asia/Karachi'));
    $completeSale->execute($shop['formerCashier'], [
        'shift_id' => $shiftArchived->id,
        'idempotency_key' => 'rep-sale-4',
        'items' => [
            ['variant_pack_id' => $shop['pencilPiece']->id, 'quantity' => '5', 'discount_paisa' => 0],
        ],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 7500],
    ]);

    // Sale 5 (Dec 07 15:00 Karachi) by cashierKarachi2 on Karachi Main:
    // Exact half-up boundary test: 0.500 kg Rice * 213.3335 * 100 = 10666.675 -> 10667
    // Price: round_half_up(0.500 * 35000) = 17500, disc 0 -> net 17500; COGS = 10667; profit = 6833
    Carbon::setTestNow(Carbon::parse('2026-12-07 15:00:00', 'Asia/Karachi'));
    $completeSale->execute($shop['cashierKarachi2'], [
        'shift_id' => $shiftK2->id,
        'idempotency_key' => 'rep-sale-5',
        'items' => [
            ['variant_pack_id' => $shop['riceKg']->id, 'quantity' => '0.500', 'discount_paisa' => 0],
        ],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 18000],
    ]);

    // Deactivate branch and cashier AFTER sales to prove historical retention
    $shop['inactiveBranch']->forceFill(['is_active' => false])->save();
    $shop['formerCashier']->forceFill(['is_active' => false])->save();

    // 1. Daily report (2026-11-30 .. 2026-12-07 = 8 dense days, including zero-filled Dec 01..Dec 05!)
    $daily = $generateReport->execute($shop['owner'], [
        'period' => 'daily',
        'from_date' => '2026-11-30',
        'to_date' => '2026-12-07',
    ]);

    expect($daily->period)->toBe(SalesReportPeriod::Daily)
        ->and($daily->timezone)->toBeNull() // Mixed Asia/Karachi & Asia/Dubai
        ->and($daily->includesProfit)->toBeTrue()
        ->and($daily->summary->saleCount)->toBe(5)
        ->and($daily->summary->grossSalesPaisa)->toBe(44625 + 3000 + 1500 + 7500 + 17500)
        ->and($daily->summary->discountPaisa)->toBe(500 + 1500)
        ->and($daily->summary->netSalesPaisa)->toBe(44125 + 3000 + 0 + 7500 + 17500)
        ->and($daily->summary->cogsPaisa)->toBe(23973 + 2130 + 1065 + 5324 + 10667)
        ->and($daily->summary->grossProfitPaisa)->toBe(20152 + 870 - 1065 + 2176 + 6833)
        ->and($daily->periods)->toHaveCount(8);

    // Nov 30 bucket includes BOTH Sale 1 (Karachi Nov 30) AND Sale 2 (Dubai Nov 30 23:30)!
    expect($daily->periods[0]->periodStart)->toBe('2026-11-30')
        ->and($daily->periods[0]->totals->saleCount)->toBe(2)
        ->and($daily->periods[0]->totals->netSalesPaisa)->toBe(44125 + 3000)
        ->and($daily->periods[0]->totals->cogsPaisa)->toBe(23973 + 2130);

    // Dec 01..Dec 05 are zero-filled (Sale 2 belonged to Dubai's Nov 30, NOT Dec 01!)
    for ($i = 1; $i <= 5; $i++) {
        expect($daily->periods[$i]->totals->saleCount)->toBe(0)
            ->and($daily->periods[$i]->totals->netSalesPaisa)->toBe(0)
            ->and($daily->periods[$i]->totals->cogsPaisa)->toBe(0)
            ->and($daily->periods[$i]->totals->grossProfitPaisa)->toBe(0);
    }

    // Dec 06 has the 100%-discounted negative-profit sale
    expect($daily->periods[6]->periodStart)->toBe('2026-12-06')
        ->and($daily->periods[6]->totals->saleCount)->toBe(1)
        ->and($daily->periods[6]->totals->netSalesPaisa)->toBe(0)
        ->and($daily->periods[6]->totals->cogsPaisa)->toBe(1065)
        ->and($daily->periods[6]->totals->grossProfitPaisa)->toBe(-1065);

    // Dec 07 has Sale 4 (archived branch + former cashier) + Sale 5
    expect($daily->periods[7]->periodStart)->toBe('2026-12-07')
        ->and($daily->periods[7]->totals->saleCount)->toBe(2)
        ->and($daily->periods[7]->totals->netSalesPaisa)->toBe(7500 + 17500);

    // Branches ordered alphabetically by name (Archived Annex, Dubai Outlet, Karachi Main)
    expect(array_map(fn ($b) => $b->branchName, $daily->branches))
        ->toBe(['Archived Annex', 'Dubai Outlet', 'Karachi Main']);

    // Cashiers ordered alphabetically by name (Bilal, Danish, Eman, Farah, Gohar)
    expect(array_map(fn ($c) => $c->userName, $daily->cashiers))
        ->toBe(['Bilal Manager', 'Danish Cashier', 'Eman Cashier', 'Farah Cashier', 'Gohar Former']);

    assertReportReconciles($daily);

    // 2. Weekly report (Monday start): 2026-11-30..2026-12-06 (Sales 1, 2, 3) and 2026-12-07..2026-12-13 (Sales 4, 5)
    $weekly = $generateReport->execute($shop['owner'], [
        'period' => SalesReportPeriod::Weekly,
        'from_date' => '2026-11-30',
        'to_date' => '2026-12-07',
    ]);

    expect($weekly->periods)->toHaveCount(2)
        ->and($weekly->periods[0]->periodStart)->toBe('2026-11-30')
        ->and($weekly->periods[0]->periodEnd)->toBe('2026-12-06')
        ->and($weekly->periods[0]->totals->saleCount)->toBe(3)
        ->and($weekly->periods[1]->periodStart)->toBe('2026-12-07')
        ->and($weekly->periods[1]->periodEnd)->toBe('2026-12-13')
        ->and($weekly->periods[1]->totals->saleCount)->toBe(2);
    assertReportReconciles($weekly);

    // 3. Monthly report: Nov 2026 (Sales 1 & 2) and Dec 2026 (Sales 3, 4, 5)
    $monthly = $generateReport->execute($shop['owner'], [
        'period' => 'monthly',
        'from_date' => '2026-11-30',
        'to_date' => '2026-12-07',
    ]);

    expect($monthly->periods)->toHaveCount(2)
        ->and($monthly->periods[0]->periodStart)->toBe('2026-11-01')
        ->and($monthly->periods[0]->periodEnd)->toBe('2026-11-30')
        ->and($monthly->periods[0]->totals->saleCount)->toBe(2)
        ->and($monthly->periods[1]->periodStart)->toBe('2026-12-01')
        ->and($monthly->periods[1]->periodEnd)->toBe('2026-12-31')
        ->and($monthly->periods[1]->totals->saleCount)->toBe(3);
    assertReportReconciles($monthly);

    // 4. Single-branch Dubai report reconciles with Dubai row in consolidated owner report
    $dubaiOnly = $generateReport->execute($shop['owner'], [
        'period' => 'daily',
        'from_date' => '2026-11-30',
        'to_date' => '2026-11-30',
        'branch_id' => $shop['dubaiBranch']->id,
    ]);

    expect($dubaiOnly->timezone)->toBe('Asia/Dubai')
        ->and($dubaiOnly->summary->saleCount)->toBe(1)
        ->and($dubaiOnly->summary->netSalesPaisa)->toBe(3000)
        ->and($dubaiOnly->summary->cogsPaisa)->toBe(2130);

    // 5. Proof of immunity to PostgreSQL session TimeZone drift (UTC vs America/Los_Angeles)
    $sessionShifted = DB::transaction(function () use ($generateReport, $shop): SalesReport {
        DB::statement("SET LOCAL TIME ZONE 'America/Los_Angeles'");

        return $generateReport->execute($shop['owner'], [
            'period' => 'daily',
            'from_date' => '2026-11-30',
            'to_date' => '2026-12-07',
        ]);
    });

    expect($sessionShifted->toArray())->toBe($daily->toArray());
});

it('AC4: enforces role, branch, shift, tenant isolation, and hides COGS/profit from cashiers completely', function () {
    $shop = seedReportingShop();
    $tenantB = Tenant::factory()->active()->create();
    $branchB = Branch::factory()->forTenant($tenantB)->create();
    $ownerB = User::factory()->forTenant($tenantB)->owner()->create();
    $shiftB = Shift::factory()->forBranch($branchB)->forUser($ownerB)->create();

    $openShift = app(OpenShift::class);
    $closeShift = app(CloseShift::class);
    $completeSale = app(CompleteSale::class);
    $generateReport = app(GenerateSalesReport::class);

    Carbon::setTestNow(Carbon::parse('2026-12-15 11:00:00', 'Asia/Karachi'));

    $shiftK1 = $openShift->execute($shop['cashierKarachi1'], [
        'branch_id' => $shop['karachiBranch']->id,
        'opening_cash_paisa' => 5000,
    ]);
    $shiftK2 = $openShift->execute($shop['cashierKarachi2'], [
        'branch_id' => $shop['karachiBranch']->id,
        'opening_cash_paisa' => 5000,
    ]);
    $shiftDubai = $openShift->execute($shop['cashierDubai'], [
        'branch_id' => $shop['dubaiBranch']->id,
        'opening_cash_paisa' => 5000,
    ]);
    $shiftOwnerInKarachi = $openShift->execute($shop['owner'], [
        'branch_id' => $shop['karachiBranch']->id,
        'opening_cash_paisa' => 5000,
    ]);

    // Cashier K1 sale: 2 pieces = 3000 paisa
    $completeSale->execute($shop['cashierKarachi1'], [
        'shift_id' => $shiftK1->id,
        'idempotency_key' => 'rbac-sale-k1',
        'items' => [['variant_pack_id' => $shop['pencilPiece']->id, 'quantity' => '2']],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 3000],
    ]);

    // Cashier K2 sale: 4 pieces = 6000 paisa
    $completeSale->execute($shop['cashierKarachi2'], [
        'shift_id' => $shiftK2->id,
        'idempotency_key' => 'rbac-sale-k2',
        'items' => [['variant_pack_id' => $shop['pencilPiece']->id, 'quantity' => '4']],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 6000],
    ]);

    // Owner sale in Karachi branch: 1 piece = 1500 paisa, then close and sell in Dubai branch too (8 pieces = 12000 paisa)
    $completeSale->execute($shop['owner'], [
        'shift_id' => $shiftOwnerInKarachi->id,
        'idempotency_key' => 'rbac-sale-owner',
        'items' => [['variant_pack_id' => $shop['pencilPiece']->id, 'quantity' => '1']],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 1500],
    ]);
    $closeShift->execute($shop['owner'], $shiftOwnerInKarachi, ['counted_cash_paisa' => 6500]);

    $shiftOwnerInDubai = $openShift->execute($shop['owner'], [
        'branch_id' => $shop['dubaiBranch']->id,
        'opening_cash_paisa' => 5000,
    ]);
    $completeSale->execute($shop['owner'], [
        'shift_id' => $shiftOwnerInDubai->id,
        'idempotency_key' => 'rbac-sale-owner-dubai',
        'items' => [['variant_pack_id' => $shop['pencilPiece']->id, 'quantity' => '8']],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 12000],
    ]);

    // Dubai branch sale: 10 pieces = 15000 paisa
    $completeSale->execute($shop['cashierDubai'], [
        'shift_id' => $shiftDubai->id,
        'idempotency_key' => 'rbac-sale-dubai',
        'items' => [['variant_pack_id' => $shop['pencilPiece']->id, 'quantity' => '10']],
        'payment' => ['method' => 'cash', 'tendered_paisa' => 15000],
    ]);

    // Tenant B sale (must never leak into Tenant A reports)
    Sale::factory()->forShift($shiftB)->create([
        'subtotal_paisa' => 99999,
        'discount_paisa' => 0,
        'total_paisa' => 99999,
    ]);

    // Manager defaults strictly to Karachi branch (sees K1 + K2 + Owner = 10500, NOT Dubai, NOT Tenant B) and sees COGS/profit
    $managerReport = $generateReport->execute($shop['managerKarachi'], [
        'period' => 'daily',
        'from_date' => '2026-12-15',
        'to_date' => '2026-12-15',
    ]);

    expect($managerReport->branchId)->toBe($shop['karachiBranch']->id)
        ->and($managerReport->includesProfit)->toBeTrue()
        ->and($managerReport->summary->saleCount)->toBe(3)
        ->and($managerReport->summary->netSalesPaisa)->toBe(10500)
        ->and($managerReport->summary->cogsPaisa)->toBeGreaterThan(0)
        ->and($managerReport->branches)->toHaveCount(1);

    // Manager can filter by owner (who sold in both Karachi and Dubai) and sees ONLY Karachi sale (no cross-branch leak)
    $managerOwnerFilter = $generateReport->execute($shop['managerKarachi'], [
        'period' => 'daily',
        'from_date' => '2026-12-15',
        'to_date' => '2026-12-15',
        'cashier_id' => $shop['owner']->id,
    ]);
    expect($managerOwnerFilter->summary->saleCount)->toBe(1)
        ->and($managerOwnerFilter->summary->netSalesPaisa)->toBe(1500);

    // Manager denied probing Dubai branch, Dubai shift (with or without own branch_id -> 403 anti-oracle), or Dubai cashier (403)
    expect(fn () => $generateReport->execute($shop['managerKarachi'], [
        'period' => 'daily',
        'from_date' => '2026-12-15',
        'to_date' => '2026-12-15',
        'branch_id' => $shop['dubaiBranch']->id,
    ]))->toThrow(AuthorizationException::class);

    expect(fn () => $generateReport->execute($shop['managerKarachi'], [
        'period' => 'daily',
        'from_date' => '2026-12-15',
        'to_date' => '2026-12-15',
        'shift_id' => $shiftDubai->id,
    ]))->toThrow(AuthorizationException::class);

    expect(fn () => $generateReport->execute($shop['managerKarachi'], [
        'period' => 'daily',
        'from_date' => '2026-12-15',
        'to_date' => '2026-12-15',
        'branch_id' => $shop['karachiBranch']->id,
        'shift_id' => $shiftDubai->id,
    ]))->toThrow(AuthorizationException::class);

    expect(fn () => $generateReport->execute($shop['managerKarachi'], [
        'period' => 'daily',
        'from_date' => '2026-12-15',
        'to_date' => '2026-12-15',
        'cashier_id' => $shop['cashierDubai']->id,
    ]))->toThrow(AuthorizationException::class);

    // Cashier: allowed ONLY for own shift; COGS and gross profit omitted completely (and SQL skips sale_items)
    DB::enableQueryLog();
    DB::flushQueryLog();

    $cashierReport = $generateReport->execute($shop['cashierKarachi1'], [
        'period' => 'daily',
        'from_date' => '2026-12-15',
        'to_date' => '2026-12-15',
        'shift_id' => $shiftK1->id,
    ]);

    $executedSql = implode("\n", array_column(DB::getQueryLog(), 'query'));
    DB::disableQueryLog();

    $cashierPayload = $cashierReport->toArray();

    expect($executedSql)->not->toContain('sale_items')
        ->and($cashierReport->includesProfit)->toBeFalse()
        ->and($cashierReport->summary->saleCount)->toBe(1)
        ->and($cashierReport->summary->netSalesPaisa)->toBe(3000)
        ->and($cashierReport->summary->cogsPaisa)->toBeNull()
        ->and($cashierReport->summary->grossProfitPaisa)->toBeNull()
        ->and($cashierPayload['summary'])->not->toHaveKeys(['cogs_paisa', 'gross_profit_paisa'])
        ->and($cashierPayload['periods'][0])->not->toHaveKeys(['cogs_paisa', 'gross_profit_paisa'])
        ->and($cashierPayload['branches'][0])->not->toHaveKeys(['cogs_paisa', 'gross_profit_paisa'])
        ->and($cashierPayload['cashiers'][0])->not->toHaveKeys(['cogs_paisa', 'gross_profit_paisa']);

    // Cashier can still report on their own closed shift after CloseShift (still without profit keys)
    $closeShift->execute($shop['cashierKarachi1'], $shiftK1, ['counted_cash_paisa' => 8000]);
    $closedShiftReport = $generateReport->execute($shop['cashierKarachi1'], [
        'period' => 'daily',
        'from_date' => '2026-12-15',
        'to_date' => '2026-12-15',
        'shift_id' => $shiftK1->id,
    ]);
    expect($closedShiftReport->includesProfit)->toBeFalse()
        ->and($closedShiftReport->summary->saleCount)->toBe(1)
        ->and($closedShiftReport->summary->netSalesPaisa)->toBe(3000)
        ->and($closedShiftReport->toArray()['summary'])->not->toHaveKeys(['cogs_paisa', 'gross_profit_paisa']);

    // Cashier denied omitting shift_id, probing other cashier's shift, or filtering by other cashier (403)
    expect(fn () => $generateReport->execute($shop['cashierKarachi1'], [
        'period' => 'daily',
        'from_date' => '2026-12-15',
        'to_date' => '2026-12-15',
    ]))->toThrow(AuthorizationException::class);

    expect(fn () => $generateReport->execute($shop['cashierKarachi1'], [
        'period' => 'daily',
        'from_date' => '2026-12-15',
        'to_date' => '2026-12-15',
        'shift_id' => $shiftK2->id,
    ]))->toThrow(AuthorizationException::class);

    expect(fn () => $generateReport->execute($shop['cashierKarachi1'], [
        'period' => 'daily',
        'from_date' => '2026-12-15',
        'to_date' => '2026-12-15',
        'shift_id' => $shiftK1->id,
        'cashier_id' => $shop['cashierKarachi2']->id,
    ]))->toThrow(AuthorizationException::class);

    // Cross-tenant IDs return 422 (never leak data or existence)
    foreach ([
        ['branch_id' => $branchB->id],
        ['shift_id' => $shiftB->id],
        ['cashier_id' => $ownerB->id],
    ] as $crossTenantFilter) {
        expect(fn () => $generateReport->execute($shop['owner'], [
            'period' => 'daily',
            'from_date' => '2026-12-15',
            'to_date' => '2026-12-15',
            ...$crossTenantFilter,
        ]))->toThrow(ValidationException::class);
    }

    // Mismatched branch_id + shift_id for authorized owner returns 422
    expect(fn () => $generateReport->execute($shop['owner'], [
        'period' => 'daily',
        'from_date' => '2026-12-15',
        'to_date' => '2026-12-15',
        'branch_id' => $shop['karachiBranch']->id,
        'shift_id' => $shiftDubai->id,
    ]))->toThrow(ValidationException::class);

    // Stale-actor DB-only deactivation (in-memory model still active) and suspended tenant return 403
    $staleOwner = $shop['owner']->fresh();
    User::withoutTenantScope()->whereKey($staleOwner->id)->update(['is_active' => false]);
    expect($staleOwner->is_active)->toBeTrue()
        ->and(fn () => $generateReport->execute($staleOwner, [
            'period' => 'daily',
            'from_date' => '2026-12-15',
            'to_date' => '2026-12-15',
        ]))->toThrow(AuthorizationException::class);

    User::withoutTenantScope()->whereKey($staleOwner->id)->update(['is_active' => true]);
    Tenant::query()->whereKey($shop['tenant']->id)->update(['status' => 'suspended']);
    expect(fn () => $generateReport->execute($staleOwner, [
        'period' => 'daily',
        'from_date' => '2026-12-15',
        'to_date' => '2026-12-15',
    ]))->toThrow(AuthorizationException::class);
});

it('AC1 & AC3: validates period, dates, ranges, spans, non-int IDs, empty results, and 64-bit overflow', function () {
    $tenant = Tenant::factory()->active()->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $generateReport = app(GenerateSalesReport::class);

    // Empty tenant (no branches yet) returns zeroed summary and dense empty periods cleanly
    $emptyReport = $generateReport->execute($owner, [
        'period' => 'daily',
        'from_date' => '2026-12-14',
        'to_date' => '2026-12-16',
    ]);

    expect($emptyReport->summary->saleCount)->toBe(0)
        ->and($emptyReport->summary->cogsPaisa)->toBe(0)
        ->and($emptyReport->periods)->toHaveCount(3)
        ->and($emptyReport->branches)->toBe([])
        ->and($emptyReport->cashiers)->toBe([]);

    // Invalid inputs -> 422 (including extreme year bounds 0001 and 9999)
    $invalidCases = [
        ['period' => 'yearly', 'from_date' => '2026-12-01', 'to_date' => '2026-12-01'],
        ['period' => 'daily', 'from_date' => '2026-02-30', 'to_date' => '2026-03-01'],
        ['period' => 'daily', 'from_date' => '0001-01-01', 'to_date' => '0001-01-01'],
        ['period' => 'daily', 'from_date' => '9999-12-31', 'to_date' => '9999-12-31'],
        ['period' => 'daily', 'from_date' => '2026-12-15', 'to_date' => '2026-12-14'],
        ['period' => 'daily', 'from_date' => '2026-01-01', 'to_date' => '2027-01-02'], // 367 days > 366
        ['period' => 'weekly', 'from_date' => '2021-01-01', 'to_date' => '2026-01-02'], // 1828 days > 1827
        ['period' => 'daily', 'from_date' => '2026-12-01', 'to_date' => '2026-12-01', 'branch_id' => true],
        ['period' => 'daily', 'from_date' => '2026-12-01', 'to_date' => '2026-12-01', 'shift_id' => 1.5],
        ['period' => 'daily', 'from_date' => '2026-12-01', 'to_date' => '2026-12-01', 'cashier_id' => 0],
    ];

    foreach ($invalidCases as $payload) {
        expect(fn () => $generateReport->execute($owner, $payload))
            ->toThrow(ValidationException::class);
    }

    // Non-empty branch fixture for empty SQL path, exact .5 half-up tie, cross-year weekly offset, and overflow
    $branch = Branch::factory()->forTenant($tenant)->create(['timezone' => 'Asia/Karachi']);
    $cashier = User::factory()->cashier($branch)->create();
    $shift = Shift::factory()->forBranch($branch)->forUser($owner)->create();
    $emptyCashierShift = Shift::factory()->forBranch($branch)->forUser($cashier)->create();
    $category = Category::factory()->forTenant($tenant)->create();
    $unit = Unit::factory()->forTenant($tenant)->decimal()->create(['code' => 'kg', 'name' => 'Kilogram']);
    $product = Product::factory()->forCategory($category)->create();
    $variant = ProductVariant::factory()->forProduct($product)->forUnit($unit)->create();
    $pack = VariantPack::factory()->forVariant($variant)->create(['base_quantity' => '1.000']);

    // Empty-result SQL GROUPING SETS path (branches exist, 0 matching sales) for both owner and cashier
    $quietOwnerReport = $generateReport->execute($owner, [
        'period' => 'daily',
        'from_date' => '2026-10-01',
        'to_date' => '2026-10-03',
    ]);
    expect($quietOwnerReport->summary->saleCount)->toBe(0)
        ->and($quietOwnerReport->summary->cogsPaisa)->toBe(0)
        ->and($quietOwnerReport->summary->grossProfitPaisa)->toBe(0)
        ->and($quietOwnerReport->periods)->toHaveCount(3)
        ->and($quietOwnerReport->branches)->toBe([])
        ->and($quietOwnerReport->cashiers)->toBe([]);

    $quietCashierReport = $generateReport->execute($cashier, [
        'period' => 'daily',
        'from_date' => '2026-10-01',
        'to_date' => '2026-10-03',
        'shift_id' => $emptyCashierShift->id,
    ]);
    expect($quietCashierReport->includesProfit)->toBeFalse()
        ->and($quietCashierReport->summary->saleCount)->toBe(0)
        ->and($quietCashierReport->summary->cogsPaisa)->toBeNull()
        ->and($quietCashierReport->periods)->toHaveCount(3)
        ->and($quietCashierReport->toArray()['summary'])->not->toHaveKeys(['cogs_paisa', 'gross_profit_paisa']);

    // Exact even-.5 paisa half-up tie (0.500 * 200.0500 * 100 = 10002.5 -> 10003, not banker's 10002)
    // plus mid-week cross-year ISO weekly start (2026-01-01 Thu -> 2025-12-29 Mon) with empty gap week
    Carbon::setTestNow(Carbon::parse('2026-01-01 10:00:00', 'Asia/Karachi'));
    $tieSale = Sale::factory()->forShift($shift)->create([
        'subtotal_paisa' => 15000,
        'discount_paisa' => 0,
        'total_paisa' => 15000,
    ]);
    SaleItem::factory()->forSale($tieSale)->forPack($pack)->create([
        'base_quantity_per_pack' => '1.000',
        'quantity' => '0.500',
        'unit_price_paisa' => 30000,
        'unit_cost' => '200.0500',
        'line_total_paisa' => 15000,
    ]);

    Carbon::setTestNow(Carbon::parse('2026-01-15 10:00:00', 'Asia/Karachi'));
    $jan15Sale = Sale::factory()->forShift($shift)->create([
        'subtotal_paisa' => 10000,
        'discount_paisa' => 0,
        'total_paisa' => 10000,
    ]);
    SaleItem::factory()->forSale($jan15Sale)->forPack($pack)->create([
        'base_quantity_per_pack' => '1.000',
        'quantity' => '1.000',
        'unit_price_paisa' => 10000,
        'unit_cost' => '0.0250', // 2.5 paisa -> 3 half-up (not banker's 2)
        'line_total_paisa' => 10000,
    ]);

    $crossYearWeekly = $generateReport->execute($owner, [
        'period' => 'weekly',
        'from_date' => '2026-01-01', // Thursday (isoDayOffset = 3 -> Monday 2025-12-29)
        'to_date' => '2026-01-15',   // Thursday
    ]);

    expect(Cost::lineTotalPaisa('0.500', '200.0500'))->toBe(10003)
        ->and(Cost::lineTotalPaisa('1.000', '0.0250'))->toBe(3)
        ->and($crossYearWeekly->periods)->toHaveCount(3)
        ->and($crossYearWeekly->periods[0]->periodStart)->toBe('2025-12-29')
        ->and($crossYearWeekly->periods[0]->periodEnd)->toBe('2026-01-04')
        ->and($crossYearWeekly->periods[0]->totals->saleCount)->toBe(1)
        ->and($crossYearWeekly->periods[0]->totals->cogsPaisa)->toBe(10003)
        ->and($crossYearWeekly->periods[0]->totals->grossProfitPaisa)->toBe(4997)
        ->and($crossYearWeekly->periods[1]->periodStart)->toBe('2026-01-05')
        ->and($crossYearWeekly->periods[1]->periodEnd)->toBe('2026-01-11')
        ->and($crossYearWeekly->periods[1]->totals->saleCount)->toBe(0)
        ->and($crossYearWeekly->periods[1]->totals->cogsPaisa)->toBe(0)
        ->and($crossYearWeekly->periods[2]->periodStart)->toBe('2026-01-12')
        ->and($crossYearWeekly->periods[2]->periodEnd)->toBe('2026-01-18')
        ->and($crossYearWeekly->periods[2]->totals->saleCount)->toBe(1)
        ->and($crossYearWeekly->periods[2]->totals->cogsPaisa)->toBe(3)
        ->and($crossYearWeekly->periods[2]->totals->grossProfitPaisa)->toBe(9997);
    assertReportReconciles($crossYearWeekly);

    // 64-bit integer overflow across two huge sales surfaces clean 422 ValidationException
    Carbon::setTestNow(Carbon::parse('2026-12-15 12:00:00', 'Asia/Karachi'));

    for ($i = 1; $i <= 2; $i++) {
        $sale = Sale::factory()->forShift($shift)->create([
            'subtotal_paisa' => 6_000_000_000_000_000_000,
            'discount_paisa' => 0,
            'total_paisa' => 6_000_000_000_000_000_000,
        ]);
        SaleItem::factory()->forSale($sale)->forPack($pack)->create([
            'unit_cost' => '1.0000',
            'line_total_paisa' => 6_000_000_000_000_000_000,
        ]);
    }

    expect(fn () => $generateReport->execute($owner, [
        'period' => 'daily',
        'from_date' => '2026-12-15',
        'to_date' => '2026-12-15',
    ]))->toThrow(ValidationException::class);
});
