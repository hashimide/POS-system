<?php

use App\Actions\Catalog\SeedDefaultUnits;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\VariantPack;
use App\Models\Vendor;
use App\Support\TenantContext;

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

it('AC8: idempotently seeds the 5 standard base units for any tenant without overwriting existing custom units', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $seeder = app(SeedDefaultUnits::class);

    $firstRun = $seeder->execute($tenantA);
    expect($firstRun)->toHaveCount(5);

    $byCode = $firstRun->keyBy('code');

    expect($byCode->keys()->sort()->values()->all())->toBe(['dozen', 'g', 'kg', 'l', 'pcs'])
        ->and($byCode->get('pcs')->allows_decimal)->toBeFalse()
        ->and($byCode->get('dozen')->allows_decimal)->toBeFalse()
        ->and($byCode->get('kg')->allows_decimal)->toBeTrue()
        ->and($byCode->get('g')->allows_decimal)->toBeTrue()
        ->and($byCode->get('l')->allows_decimal)->toBeTrue();

    // Customize an existing unit's display name; re-seeding must preserve it without duplicating
    $pcs = $byCode->get('pcs');
    $pcs->name = 'Custom Pieces Label';
    $pcs->save();

    $secondRun = $seeder->execute($tenantA);

    expect($secondRun)->toHaveCount(5)
        ->and(Unit::withoutTenantScope()->where('tenant_id', $tenantA->getKey())->count())->toBe(5)
        ->and($secondRun->keyBy('code')->get('pcs')->getKey())->toBe($pcs->getKey())
        ->and($secondRun->keyBy('code')->get('pcs')->name)->toBe('Custom Pieces Label');

    // Seeding Tenant B creates 5 independent units for Tenant B
    $tenantBUnits = $seeder->execute($tenantB);
    expect($tenantBUnits)->toHaveCount(5)
        ->and(Unit::withoutTenantScope()->where('tenant_id', $tenantB->getKey())->count())->toBe(5);
});

it('AC8: runs db:seed twice idempotently and populates Demo General Store with units, categories, pencil packs, decimal product, and vendors', function () {
    $this->artisan('db:seed')->assertSuccessful();
    $this->artisan('db:seed')->assertSuccessful();

    $tenant = Tenant::query()->where('name', 'Demo General Store')->firstOrFail();

    app(TenantContext::class)->runFor($tenant, function (): void {
        // 5 standard units with exact allows_decimal flags
        $units = Unit::query()->get()->keyBy('code');

        expect($units)->toHaveCount(5)
            ->and($units->keys()->sort()->values()->all())->toBe(['dozen', 'g', 'kg', 'l', 'pcs'])
            ->and($units->get('pcs')->allows_decimal)->toBeFalse()
            ->and($units->get('dozen')->allows_decimal)->toBeFalse()
            ->and($units->get('kg')->allows_decimal)->toBeTrue()
            ->and($units->get('g')->allows_decimal)->toBeTrue()
            ->and($units->get('l')->allows_decimal)->toBeTrue();

        // Fictional categories including nested sub-category, no duplicates
        $categories = Category::query()->get()->keyBy('name');

        expect($categories)->toHaveCount(3)
            ->and($categories->has('Stationery'))->toBeTrue()
            ->and($categories->has('Writing Instruments'))->toBeTrue()
            ->and($categories->has('Groceries'))->toBeTrue()
            ->and($categories->get('Writing Instruments')->parent_id)->toBe($categories->get('Stationery')->getKey());

        // Products: Pencil (whole unit, 3 pack sizes) and Basmati Rice (decimal unit, fractional pack)
        $products = Product::query()->with(['variants.unit', 'variants.packs'])->get()->keyBy('code');

        expect($products)->toHaveCount(2);

        $pencil = $products->get('PRD-0001');
        expect($pencil)->not->toBeNull()
            ->and($pencil->name)->toBe('Pencil')
            ->and($pencil->name_ur)->toBe('پنسل')
            ->and($pencil->is_active)->toBeTrue()
            ->and($pencil->variants)->toHaveCount(1);

        $pencilVariant = $pencil->variants->first();
        expect($pencilVariant->name)->toBe('Default')
            ->and($pencilVariant->unit->code)->toBe('pcs')
            ->and($pencilVariant->reorder_level)->toBe('24.000')
            ->and($pencilVariant->packs)->toHaveCount(3);

        $pencilPacks = $pencilVariant->packs->keyBy('name');
        expect($pencilPacks->get('Piece')->base_quantity)->toBe('1.000')
            ->and($pencilPacks->get('Piece')->price_paisa)->toBe(1500)
            ->and($pencilPacks->get('Piece')->barcode)->toBe('8961000000011')
            ->and($pencilPacks->get('Half Pack')->base_quantity)->toBe('12.000')
            ->and($pencilPacks->get('Half Pack')->price_paisa)->toBe(17000)
            ->and($pencilPacks->get('Half Pack')->barcode)->toBe('8961000000012')
            ->and($pencilPacks->get('Box')->base_quantity)->toBe('24.000')
            ->and($pencilPacks->get('Box')->price_paisa)->toBe(32000)
            ->and($pencilPacks->get('Box')->barcode)->toBe('8961000000013');

        $rice = $products->get('PRD-0002');
        expect($rice)->not->toBeNull()
            ->and($rice->name)->toBe('Basmati Rice')
            ->and($rice->variants)->toHaveCount(1);

        $riceVariant = $rice->variants->first();
        expect($riceVariant->unit->code)->toBe('kg')
            ->and($riceVariant->unit->allows_decimal)->toBeTrue()
            ->and($riceVariant->packs->pluck('base_quantity')->sort()->values()->all())->toBe(['0.250', '1.000']);

        // Fictional vendors, no duplicates
        $vendors = Vendor::query()->get()->keyBy('code');

        expect($vendors)->toHaveCount(2)
            ->and($vendors->has('VND-0001'))->toBeTrue()
            ->and($vendors->has('VND-0002'))->toBeTrue()
            ->and($vendors->every(fn (Vendor $vendor): bool => $vendor->is_active))->toBeTrue();

        // Confirm zero duplicate variants or packs overall
        expect(ProductVariant::query()->count())->toBe(2)
            ->and(VariantPack::query()->count())->toBe(5);
    });
});

it('AC8: resolves all Phase 2 catalog and vendor translation keys identically across en, ur-Latn, and ur locales', function (string $locale) {
    $phase2Keys = [
        'invalid_category_for_tenant',
        'invalid_parent_category_for_tenant',
        'category_parent_cycle',
        'duplicate_category_name',
        'invalid_unit_for_tenant',
        'duplicate_unit_code',
        'unit_has_fractional_quantities',
        'invalid_product_for_tenant',
        'duplicate_product_code',
        'duplicate_variant_name',
        'invalid_variant_for_tenant',
        'duplicate_pack_name',
        'duplicate_barcode',
        'quantity_must_be_whole',
        'quantity_invalid_format',
        'quantity_must_be_positive',
        'price_paisa_invalid',
        'duplicate_vendor_code',
    ];

    foreach ($phase2Keys as $key) {
        $translationKey = "messages.{$key}";
        $translated = __($translationKey, [], $locale);

        expect($translated)
            ->toBeString()
            ->not->toBeEmpty()
            ->not->toBe($translationKey);
    }

    $englishKeys = array_keys(require base_path('lang/en/messages.php'));
    $romanUrduKeys = array_keys(require base_path('lang/ur-Latn/messages.php'));
    $urduKeys = array_keys(require base_path('lang/ur/messages.php'));

    expect($romanUrduKeys)->toEqual($englishKeys)
        ->and($urduKeys)->toEqual($englishKeys);
})->with(['en', 'ur-Latn', 'ur']);
