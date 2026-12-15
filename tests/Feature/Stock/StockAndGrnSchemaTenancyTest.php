<?php

use App\Enums\DocumentCounterType;
use App\Enums\GoodsReceiptStatus;
use App\Enums\StockMovementType;
use App\Models\Branch;
use App\Models\BranchStock;
use App\Models\Category;
use App\Models\DocumentCounter;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\VariantPack;
use App\Models\Vendor;
use App\Support\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

afterEach(function (): void {
    app(TenantContext::class)->clear();
});

it('AC1: creates all five Phase 3 stock, GRN, and document counter tables with required columns in PostgreSQL', function () {
    expect(Schema::hasTable('document_counters'))->toBeTrue()
        ->and(Schema::hasColumns('document_counters', ['id', 'tenant_id', 'branch_id', 'type', 'last_number', 'created_at', 'updated_at']))->toBeTrue()
        ->and(Schema::hasTable('goods_receipts'))->toBeTrue()
        ->and(Schema::hasColumns('goods_receipts', ['id', 'tenant_id', 'branch_id', 'vendor_id', 'grn_no', 'vendor_invoice_no', 'received_on', 'status', 'posted_by', 'posted_at', 'created_at', 'updated_at']))->toBeTrue()
        ->and(Schema::hasTable('goods_receipt_items'))->toBeTrue()
        ->and(Schema::hasColumns('goods_receipt_items', ['id', 'tenant_id', 'goods_receipt_id', 'variant_id', 'variant_pack_id', 'quantity', 'base_quantity_per_pack', 'unit_cost', 'line_total_paisa', 'created_at', 'updated_at']))->toBeTrue()
        ->and(Schema::hasTable('branch_stock'))->toBeTrue()
        ->and(Schema::hasColumns('branch_stock', ['id', 'tenant_id', 'branch_id', 'variant_id', 'quantity', 'average_cost', 'created_at', 'updated_at']))->toBeTrue()
        ->and(Schema::hasTable('stock_movements'))->toBeTrue()
        ->and(Schema::hasColumns('stock_movements', ['id', 'tenant_id', 'branch_id', 'variant_id', 'type', 'quantity', 'reference_type', 'reference_id', 'user_id', 'note', 'created_at', 'updated_at']))->toBeTrue();
});

it('AC1: enforces fail-closed tenant scoping on all five Phase 3 models and blocks tenant_id mutation', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $branchA = Branch::factory()->forTenant($tenantA)->create();
    $branchB = Branch::factory()->forTenant($tenantB)->create();

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();
    $ownerB = User::factory()->forTenant($tenantB)->owner()->create();

    $vendorA = Vendor::factory()->forTenant($tenantA)->create();
    $vendorB = Vendor::factory()->forTenant($tenantB)->create();

    $categoryA = Category::factory()->forTenant($tenantA)->create();
    $categoryB = Category::factory()->forTenant($tenantB)->create();
    $unitA = Unit::factory()->forTenant($tenantA)->create();
    $unitB = Unit::factory()->forTenant($tenantB)->create();
    $productA = Product::factory()->forCategory($categoryA)->create();
    $productB = Product::factory()->forCategory($categoryB)->create();
    $variantA = ProductVariant::factory()->forProduct($productA)->forUnit($unitA)->create();
    $variantB = ProductVariant::factory()->forProduct($productB)->forUnit($unitB)->create();
    $packA = VariantPack::factory()->forVariant($variantA)->create();
    $packB = VariantPack::factory()->forVariant($variantB)->create();

    $counterA = DocumentCounter::factory()->forBranch($branchA)->forType(DocumentCounterType::Grn)->create(['last_number' => 1]);
    $counterB = DocumentCounter::factory()->forBranch($branchB)->forType(DocumentCounterType::Grn)->create(['last_number' => 1]);

    $receiptA = GoodsReceipt::factory()->forBranch($branchA)->forVendor($vendorA)->create();
    $receiptB = GoodsReceipt::factory()->forBranch($branchB)->forVendor($vendorB)->create();

    $itemA = GoodsReceiptItem::factory()->forGoodsReceipt($receiptA)->forPack($packA)->create();
    $itemB = GoodsReceiptItem::factory()->forGoodsReceipt($receiptB)->forPack($packB)->create();

    $stockA = BranchStock::factory()->forBranch($branchA)->forVariant($variantA)->create(['quantity' => '10.000', 'average_cost' => '12.0000']);
    $stockB = BranchStock::factory()->forBranch($branchB)->forVariant($variantB)->create(['quantity' => '20.000', 'average_cost' => '15.0000']);

    $movementA = StockMovement::factory()->forBranch($branchA)->forVariant($variantA)->forUser($ownerA)->adjustment('10.000', 'Seed A')->create();
    $movementB = StockMovement::factory()->forBranch($branchB)->forVariant($variantB)->forUser($ownerB)->adjustment('20.000', 'Seed B')->create();

    $context = app(TenantContext::class);
    $context->set($tenantA);

    expect(DocumentCounter::all()->pluck('id')->all())->toBe([$counterA->getKey()])
        ->and(DocumentCounter::find($counterB->getKey()))->toBeNull()
        ->and(GoodsReceipt::all()->pluck('id')->all())->toBe([$receiptA->getKey()])
        ->and(GoodsReceipt::find($receiptB->getKey()))->toBeNull()
        ->and(GoodsReceiptItem::all()->pluck('id')->all())->toBe([$itemA->getKey()])
        ->and(GoodsReceiptItem::find($itemB->getKey()))->toBeNull()
        ->and(BranchStock::all()->pluck('id')->all())->toBe([$stockA->getKey()])
        ->and(BranchStock::find($stockB->getKey()))->toBeNull()
        ->and(StockMovement::all()->pluck('id')->all())->toBe([$movementA->getKey()])
        ->and(StockMovement::find($movementB->getKey()))->toBeNull();

    $context->clear();

    expect(DocumentCounter::query()->get())->toBeEmpty()
        ->and(DocumentCounter::find($counterA->getKey()))->toBeNull()
        ->and(GoodsReceipt::query()->get())->toBeEmpty()
        ->and(GoodsReceipt::find($receiptA->getKey()))->toBeNull()
        ->and(GoodsReceiptItem::query()->get())->toBeEmpty()
        ->and(GoodsReceiptItem::find($itemA->getKey()))->toBeNull()
        ->and(BranchStock::query()->get())->toBeEmpty()
        ->and(BranchStock::find($stockA->getKey()))->toBeNull()
        ->and(StockMovement::query()->get())->toBeEmpty()
        ->and(StockMovement::find($movementA->getKey()))->toBeNull();

    expect(DocumentCounter::withoutTenantScope()->count())->toBe(2)
        ->and(GoodsReceipt::withoutTenantScope()->count())->toBe(2)
        ->and(GoodsReceiptItem::withoutTenantScope()->count())->toBe(2)
        ->and(BranchStock::withoutTenantScope()->count())->toBe(2)
        ->and(StockMovement::withoutTenantScope()->count())->toBe(2);

    $context->set($tenantA);

    expect(function () use ($stockA, $tenantB): void {
        $stockA->tenant_id = $tenantB->getKey();
        $stockA->save();
    })->toThrow(LogicException::class);
});

it('AC1: rejects cross-tenant and pack-variant-mismatch foreign keys at the PostgreSQL database level', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $branchA = Branch::factory()->forTenant($tenantA)->create();
    $branchB = Branch::factory()->forTenant($tenantB)->create();

    $ownerA = User::factory()->forTenant($tenantA)->owner()->create();
    $ownerB = User::factory()->forTenant($tenantB)->owner()->create();

    $vendorA = Vendor::factory()->forTenant($tenantA)->create();
    $vendorB = Vendor::factory()->forTenant($tenantB)->create();

    $categoryA = Category::factory()->forTenant($tenantA)->create();
    $categoryB = Category::factory()->forTenant($tenantB)->create();
    $unitA = Unit::factory()->forTenant($tenantA)->create();
    $unitB = Unit::factory()->forTenant($tenantB)->create();
    $productA = Product::factory()->forCategory($categoryA)->create();
    $productB = Product::factory()->forCategory($categoryB)->create();

    $variantA1 = ProductVariant::factory()->forProduct($productA)->forUnit($unitA)->create(['name' => 'Variant 1']);
    $variantA2 = ProductVariant::factory()->forProduct($productA)->forUnit($unitA)->create(['name' => 'Variant 2']);
    $variantB = ProductVariant::factory()->forProduct($productB)->forUnit($unitB)->create();

    $packA1 = VariantPack::factory()->forVariant($variantA1)->create(['name' => 'Pack A1']);
    $packA2 = VariantPack::factory()->forVariant($variantA2)->create(['name' => 'Pack A2']);
    $packB = VariantPack::factory()->forVariant($variantB)->create(['name' => 'Pack B']);

    $receiptA = GoodsReceipt::factory()->forBranch($branchA)->forVendor($vendorA)->create();
    $receiptB = GoodsReceipt::factory()->forBranch($branchB)->forVendor($vendorB)->create();

    // document_counters: cross-tenant branch_id
    expect(function () use ($tenantA, $branchB): void {
        DB::transaction(function () use ($tenantA, $branchB): void {
            DB::table('document_counters')->insert([
                'tenant_id' => $tenantA->getKey(),
                'branch_id' => $branchB->getKey(),
                'type' => DocumentCounterType::Grn->value,
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // goods_receipts: cross-tenant branch_id
    expect(function () use ($tenantA, $branchB, $vendorA): void {
        DB::transaction(function () use ($tenantA, $branchB, $vendorA): void {
            DB::table('goods_receipts')->insert([
                'tenant_id' => $tenantA->getKey(),
                'branch_id' => $branchB->getKey(),
                'vendor_id' => $vendorA->getKey(),
                'received_on' => now()->toDateString(),
                'status' => GoodsReceiptStatus::Draft->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // goods_receipts: cross-tenant vendor_id
    expect(function () use ($tenantA, $branchA, $vendorB): void {
        DB::transaction(function () use ($tenantA, $branchA, $vendorB): void {
            DB::table('goods_receipts')->insert([
                'tenant_id' => $tenantA->getKey(),
                'branch_id' => $branchA->getKey(),
                'vendor_id' => $vendorB->getKey(),
                'received_on' => now()->toDateString(),
                'status' => GoodsReceiptStatus::Draft->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // goods_receipts: cross-tenant posted_by
    expect(function () use ($tenantA, $branchA, $vendorA, $ownerB): void {
        DB::transaction(function () use ($tenantA, $branchA, $vendorA, $ownerB): void {
            DB::table('goods_receipts')->insert([
                'tenant_id' => $tenantA->getKey(),
                'branch_id' => $branchA->getKey(),
                'vendor_id' => $vendorA->getKey(),
                'grn_no' => 'GRN-000099',
                'received_on' => now()->toDateString(),
                'status' => GoodsReceiptStatus::Posted->value,
                'posted_by' => $ownerB->getKey(),
                'posted_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // goods_receipt_items: cross-tenant goods_receipt_id
    expect(function () use ($tenantA, $receiptB, $variantA1, $packA1): void {
        DB::transaction(function () use ($tenantA, $receiptB, $variantA1, $packA1): void {
            DB::table('goods_receipt_items')->insert([
                'tenant_id' => $tenantA->getKey(),
                'goods_receipt_id' => $receiptB->getKey(),
                'variant_id' => $variantA1->getKey(),
                'variant_pack_id' => $packA1->getKey(),
                'quantity' => '1.000',
                'base_quantity_per_pack' => '1.000',
                'unit_cost' => '10.0000',
                'line_total_paisa' => 1000,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // goods_receipt_items: cross-tenant variant_id / variant_pack_id
    expect(function () use ($tenantA, $receiptA, $variantB, $packB): void {
        DB::transaction(function () use ($tenantA, $receiptA, $variantB, $packB): void {
            DB::table('goods_receipt_items')->insert([
                'tenant_id' => $tenantA->getKey(),
                'goods_receipt_id' => $receiptA->getKey(),
                'variant_id' => $variantB->getKey(),
                'variant_pack_id' => $packB->getKey(),
                'quantity' => '1.000',
                'base_quantity_per_pack' => '1.000',
                'unit_cost' => '10.0000',
                'line_total_paisa' => 1000,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // goods_receipt_items: same-tenant pack belonging to a DIFFERENT variant (3-column composite FK)
    expect(function () use ($tenantA, $receiptA, $variantA1, $packA2): void {
        DB::transaction(function () use ($tenantA, $receiptA, $variantA1, $packA2): void {
            DB::table('goods_receipt_items')->insert([
                'tenant_id' => $tenantA->getKey(),
                'goods_receipt_id' => $receiptA->getKey(),
                'variant_id' => $variantA1->getKey(),
                'variant_pack_id' => $packA2->getKey(),
                'quantity' => '1.000',
                'base_quantity_per_pack' => '1.000',
                'unit_cost' => '10.0000',
                'line_total_paisa' => 1000,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // branch_stock: cross-tenant branch_id and cross-tenant variant_id
    expect(function () use ($tenantA, $branchB, $variantA1): void {
        DB::transaction(function () use ($tenantA, $branchB, $variantA1): void {
            DB::table('branch_stock')->insert([
                'tenant_id' => $tenantA->getKey(),
                'branch_id' => $branchB->getKey(),
                'variant_id' => $variantA1->getKey(),
                'quantity' => '5.000',
                'average_cost' => '10.0000',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    expect(function () use ($tenantA, $branchA, $variantB): void {
        DB::transaction(function () use ($tenantA, $branchA, $variantB): void {
            DB::table('branch_stock')->insert([
                'tenant_id' => $tenantA->getKey(),
                'branch_id' => $branchA->getKey(),
                'variant_id' => $variantB->getKey(),
                'quantity' => '5.000',
                'average_cost' => '10.0000',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // stock_movements: cross-tenant branch_id, variant_id, and user_id
    expect(function () use ($tenantA, $branchB, $variantA1, $ownerA): void {
        DB::transaction(function () use ($tenantA, $branchB, $variantA1, $ownerA): void {
            DB::table('stock_movements')->insert([
                'tenant_id' => $tenantA->getKey(),
                'branch_id' => $branchB->getKey(),
                'variant_id' => $variantA1->getKey(),
                'type' => StockMovementType::Adjustment->value,
                'quantity' => '1.000',
                'user_id' => $ownerA->getKey(),
                'note' => 'Cross-tenant branch',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    expect(function () use ($tenantA, $branchA, $variantB, $ownerA): void {
        DB::transaction(function () use ($tenantA, $branchA, $variantB, $ownerA): void {
            DB::table('stock_movements')->insert([
                'tenant_id' => $tenantA->getKey(),
                'branch_id' => $branchA->getKey(),
                'variant_id' => $variantB->getKey(),
                'type' => StockMovementType::Adjustment->value,
                'quantity' => '1.000',
                'user_id' => $ownerA->getKey(),
                'note' => 'Cross-tenant variant',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    expect(function () use ($tenantA, $branchA, $variantA1, $ownerB): void {
        DB::transaction(function () use ($tenantA, $branchA, $variantA1, $ownerB): void {
            DB::table('stock_movements')->insert([
                'tenant_id' => $tenantA->getKey(),
                'branch_id' => $branchA->getKey(),
                'variant_id' => $variantA1->getKey(),
                'type' => StockMovementType::Adjustment->value,
                'quantity' => '1.000',
                'user_id' => $ownerB->getKey(),
                'note' => 'Cross-tenant user',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);
});

it('AC1: enforces PostgreSQL CHECK constraints and partial unique indexes across all Phase 3 tables', function () {
    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $branch2 = Branch::factory()->forTenant($tenant)->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $vendor = Vendor::factory()->forTenant($tenant)->create();
    $category = Category::factory()->forTenant($tenant)->create();
    $unit = Unit::factory()->forTenant($tenant)->create();
    $product = Product::factory()->forCategory($category)->create();
    $variant = ProductVariant::factory()->forProduct($product)->forUnit($unit)->create();
    $pack = VariantPack::factory()->forVariant($variant)->create();
    $draftReceipt = GoodsReceipt::factory()->forBranch($branch)->forVendor($vendor)->create();

    // Multiple drafts with NULL grn_no in the same branch are allowed
    $draftReceipt2 = GoodsReceipt::factory()->forBranch($branch)->forVendor($vendor)->create();
    expect($draftReceipt2->grn_no)->toBeNull();

    // goods_receipts: draft with non-null grn_no rejected
    expect(function () use ($tenant, $branch, $vendor): void {
        DB::transaction(function () use ($tenant, $branch, $vendor): void {
            DB::table('goods_receipts')->insert([
                'tenant_id' => $tenant->getKey(),
                'branch_id' => $branch->getKey(),
                'vendor_id' => $vendor->getKey(),
                'grn_no' => 'GRN-000001',
                'received_on' => now()->toDateString(),
                'status' => GoodsReceiptStatus::Draft->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // goods_receipts: posted with missing posted_by / grn_no rejected
    expect(function () use ($tenant, $branch, $vendor): void {
        DB::transaction(function () use ($tenant, $branch, $vendor): void {
            DB::table('goods_receipts')->insert([
                'tenant_id' => $tenant->getKey(),
                'branch_id' => $branch->getKey(),
                'vendor_id' => $vendor->getKey(),
                'grn_no' => 'GRN-000001',
                'received_on' => now()->toDateString(),
                'status' => GoodsReceiptStatus::Posted->value,
                'posted_by' => null,
                'posted_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // goods_receipts: blank vendor_invoice_no rejected
    expect(function () use ($tenant, $branch, $vendor): void {
        DB::transaction(function () use ($tenant, $branch, $vendor): void {
            DB::table('goods_receipts')->insert([
                'tenant_id' => $tenant->getKey(),
                'branch_id' => $branch->getKey(),
                'vendor_id' => $vendor->getKey(),
                'vendor_invoice_no' => '   ',
                'received_on' => now()->toDateString(),
                'status' => GoodsReceiptStatus::Draft->value,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // goods_receipts: duplicate grn_no in same branch rejected, allowed in Branch 2
    GoodsReceipt::factory()->forBranch($branch)->forVendor($vendor)->posted($owner, 'GRN-000001')->create();
    $branch2Posted = GoodsReceipt::factory()->forBranch($branch2)->forVendor($vendor)->posted($owner, 'GRN-000001')->create();
    expect($branch2Posted->grn_no)->toBe('GRN-000001');

    expect(function () use ($tenant, $branch, $vendor, $owner): void {
        DB::transaction(function () use ($tenant, $branch, $vendor, $owner): void {
            DB::table('goods_receipts')->insert([
                'tenant_id' => $tenant->getKey(),
                'branch_id' => $branch->getKey(),
                'vendor_id' => $vendor->getKey(),
                'grn_no' => 'GRN-000001',
                'received_on' => now()->toDateString(),
                'status' => GoodsReceiptStatus::Posted->value,
                'posted_by' => $owner->getKey(),
                'posted_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // goods_receipt_items: quantity <= 0 and unit_cost < 0 rejected
    expect(function () use ($tenant, $draftReceipt, $variant, $pack): void {
        DB::transaction(function () use ($tenant, $draftReceipt, $variant, $pack): void {
            DB::table('goods_receipt_items')->insert([
                'tenant_id' => $tenant->getKey(),
                'goods_receipt_id' => $draftReceipt->getKey(),
                'variant_id' => $variant->getKey(),
                'variant_pack_id' => $pack->getKey(),
                'quantity' => '0.000',
                'base_quantity_per_pack' => '1.000',
                'unit_cost' => '10.0000',
                'line_total_paisa' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    expect(function () use ($tenant, $draftReceipt, $variant, $pack): void {
        DB::transaction(function () use ($tenant, $draftReceipt, $variant, $pack): void {
            DB::table('goods_receipt_items')->insert([
                'tenant_id' => $tenant->getKey(),
                'goods_receipt_id' => $draftReceipt->getKey(),
                'variant_id' => $variant->getKey(),
                'variant_pack_id' => $pack->getKey(),
                'quantity' => '1.000',
                'base_quantity_per_pack' => '1.000',
                'unit_cost' => '-0.0001',
                'line_total_paisa' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // branch_stock: negative quantity and negative average_cost rejected
    expect(function () use ($tenant, $branch, $variant): void {
        DB::transaction(function () use ($tenant, $branch, $variant): void {
            DB::table('branch_stock')->insert([
                'tenant_id' => $tenant->getKey(),
                'branch_id' => $branch->getKey(),
                'variant_id' => $variant->getKey(),
                'quantity' => '-0.001',
                'average_cost' => '0.0000',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    expect(function () use ($tenant, $branch, $variant): void {
        DB::transaction(function () use ($tenant, $branch, $variant): void {
            DB::table('branch_stock')->insert([
                'tenant_id' => $tenant->getKey(),
                'branch_id' => $branch->getKey(),
                'variant_id' => $variant->getKey(),
                'quantity' => '0.000',
                'average_cost' => '-0.0001',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // stock_movements: quantity = 0, adjustment without note, grn negative, grn missing reference
    expect(function () use ($tenant, $branch, $variant, $owner): void {
        DB::transaction(function () use ($tenant, $branch, $variant, $owner): void {
            DB::table('stock_movements')->insert([
                'tenant_id' => $tenant->getKey(),
                'branch_id' => $branch->getKey(),
                'variant_id' => $variant->getKey(),
                'type' => StockMovementType::Adjustment->value,
                'quantity' => '0.000',
                'user_id' => $owner->getKey(),
                'note' => 'Zero qty',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    expect(function () use ($tenant, $branch, $variant, $owner): void {
        DB::transaction(function () use ($tenant, $branch, $variant, $owner): void {
            DB::table('stock_movements')->insert([
                'tenant_id' => $tenant->getKey(),
                'branch_id' => $branch->getKey(),
                'variant_id' => $variant->getKey(),
                'type' => StockMovementType::Adjustment->value,
                'quantity' => '1.000',
                'user_id' => $owner->getKey(),
                'note' => '   ',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    expect(function () use ($tenant, $branch, $variant, $owner, $branch2Posted): void {
        DB::transaction(function () use ($tenant, $branch, $variant, $owner, $branch2Posted): void {
            DB::table('stock_movements')->insert([
                'tenant_id' => $tenant->getKey(),
                'branch_id' => $branch->getKey(),
                'variant_id' => $variant->getKey(),
                'type' => StockMovementType::Grn->value,
                'quantity' => '-1.000',
                'reference_type' => 'goods_receipt',
                'reference_id' => $branch2Posted->getKey(),
                'user_id' => $owner->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    expect(function () use ($tenant, $branch, $variant, $owner): void {
        DB::transaction(function () use ($tenant, $branch, $variant, $owner): void {
            DB::table('stock_movements')->insert([
                'tenant_id' => $tenant->getKey(),
                'branch_id' => $branch->getKey(),
                'variant_id' => $variant->getKey(),
                'type' => StockMovementType::Grn->value,
                'quantity' => '5.000',
                'reference_type' => null,
                'reference_id' => null,
                'user_id' => $owner->getKey(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    // document_counters: negative last_number and invalid type rejected
    expect(function () use ($tenant, $branch): void {
        DB::transaction(function () use ($tenant, $branch): void {
            DB::table('document_counters')->insert([
                'tenant_id' => $tenant->getKey(),
                'branch_id' => $branch->getKey(),
                'type' => DocumentCounterType::Grn->value,
                'last_number' => -1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    expect(function () use ($tenant, $branch): void {
        DB::transaction(function () use ($tenant, $branch): void {
            DB::table('document_counters')->insert([
                'tenant_id' => $tenant->getKey(),
                'branch_id' => $branch->getKey(),
                'type' => 'invoice',
                'last_number' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);
});

it('AC6: enforces immutability on posted GRNs, posted GRN items, and stock movements at both Eloquent and PostgreSQL layers', function () {
    $tenant = Tenant::factory()->create();
    $branch = Branch::factory()->forTenant($tenant)->create();
    $owner = User::factory()->forTenant($tenant)->owner()->create();
    $vendor = Vendor::factory()->forTenant($tenant)->create();
    $category = Category::factory()->forTenant($tenant)->create();
    $unit = Unit::factory()->forTenant($tenant)->create();
    $product = Product::factory()->forCategory($category)->create();
    $variant = ProductVariant::factory()->forProduct($product)->forUnit($unit)->create();
    $pack = VariantPack::factory()->forVariant($variant)->create();

    // Create a draft GRN with an item, then mark posted
    $postedReceipt = GoodsReceipt::factory()->forBranch($branch)->forVendor($vendor)->create();
    $postedItem = GoodsReceiptItem::factory()->forGoodsReceipt($postedReceipt)->forPack($pack)->create();
    $postedReceipt->status = GoodsReceiptStatus::Posted;
    $postedReceipt->grn_no = 'GRN-000001';
    $postedReceipt->posted_by = $owner->getKey();
    $postedReceipt->posted_at = now();
    $postedReceipt->save();
    $postedReceipt->refresh();

    // Separate unposted draft GRN with an item
    $draftReceipt = GoodsReceipt::factory()->forBranch($branch)->forVendor($vendor)->create();
    $draftItem = GoodsReceiptItem::factory()->forGoodsReceipt($draftReceipt)->forPack($pack)->create();

    // Stock movement row
    $movement = StockMovement::factory()
        ->forBranch($branch)
        ->forVariant($variant)
        ->forUser($owner)
        ->grn($postedReceipt)
        ->create(['quantity' => '1.000']);

    app(TenantContext::class)->set($tenant);

    // 1. Eloquent immutability on posted GoodsReceipt
    expect(function () use ($postedReceipt): void {
        $postedReceipt->vendor_invoice_no = 'TAMPERED';
        $postedReceipt->save();
    })->toThrow(LogicException::class);

    expect(fn () => $postedReceipt->delete())->toThrow(LogicException::class);

    // 2. PostgreSQL trigger immutability on posted GoodsReceipt
    expect(function () use ($postedReceipt): void {
        DB::transaction(function () use ($postedReceipt): void {
            DB::table('goods_receipts')
                ->where('id', $postedReceipt->getKey())
                ->update(['vendor_invoice_no' => 'SQL-TAMPER']);
        });
    })->toThrow(QueryException::class);

    expect(function () use ($postedReceipt): void {
        DB::transaction(function () use ($postedReceipt): void {
            DB::table('goods_receipts')
                ->where('id', $postedReceipt->getKey())
                ->delete();
        });
    })->toThrow(QueryException::class);

    // 3. Eloquent immutability on posted GoodsReceiptItem (create, update, delete, move draft item into posted receipt)
    expect(function () use ($postedReceipt, $pack): void {
        GoodsReceiptItem::create([
            'goods_receipt_id' => $postedReceipt->getKey(),
            'variant_id' => $pack->variant_id,
            'variant_pack_id' => $pack->getKey(),
            'quantity' => '2.000',
            'base_quantity_per_pack' => '1.000',
            'unit_cost' => '10.0000',
            'line_total_paisa' => 2000,
        ]);
    })->toThrow(LogicException::class);

    expect(function () use ($postedItem): void {
        $postedItem->quantity = '99.000';
        $postedItem->save();
    })->toThrow(LogicException::class);

    expect(fn () => $postedItem->delete())->toThrow(LogicException::class);

    expect(function () use ($draftItem, $postedReceipt): void {
        $draftItem->goods_receipt_id = $postedReceipt->getKey();
        $draftItem->save();
    })->toThrow(LogicException::class);

    // 4. PostgreSQL trigger immutability on posted GoodsReceiptItem (insert, update, delete, move draft item into posted receipt)
    expect(function () use ($tenant, $postedReceipt, $variant, $pack): void {
        DB::transaction(function () use ($tenant, $postedReceipt, $variant, $pack): void {
            DB::table('goods_receipt_items')->insert([
                'tenant_id' => $tenant->getKey(),
                'goods_receipt_id' => $postedReceipt->getKey(),
                'variant_id' => $variant->getKey(),
                'variant_pack_id' => $pack->getKey(),
                'quantity' => '2.000',
                'base_quantity_per_pack' => '1.000',
                'unit_cost' => '10.0000',
                'line_total_paisa' => 2000,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });
    })->toThrow(QueryException::class);

    expect(function () use ($postedItem): void {
        DB::transaction(function () use ($postedItem): void {
            DB::table('goods_receipt_items')
                ->where('id', $postedItem->getKey())
                ->update(['quantity' => '99.000']);
        });
    })->toThrow(QueryException::class);

    expect(function () use ($postedItem): void {
        DB::transaction(function () use ($postedItem): void {
            DB::table('goods_receipt_items')
                ->where('id', $postedItem->getKey())
                ->delete();
        });
    })->toThrow(QueryException::class);

    expect(function () use ($draftItem, $postedReceipt): void {
        DB::transaction(function () use ($draftItem, $postedReceipt): void {
            DB::table('goods_receipt_items')
                ->where('id', $draftItem->getKey())
                ->update(['goods_receipt_id' => $postedReceipt->getKey()]);
        });
    })->toThrow(QueryException::class);

    // 5. Eloquent & PostgreSQL trigger immutability on StockMovement
    expect(function () use ($movement): void {
        $movement->quantity = '50.000';
        $movement->save();
    })->toThrow(LogicException::class);

    expect(fn () => $movement->delete())->toThrow(LogicException::class);

    expect(function () use ($movement): void {
        DB::transaction(function () use ($movement): void {
            DB::table('stock_movements')
                ->where('id', $movement->getKey())
                ->update(['quantity' => '50.000']);
        });
    })->toThrow(QueryException::class);

    expect(function () use ($movement): void {
        DB::transaction(function () use ($movement): void {
            DB::table('stock_movements')
                ->where('id', $movement->getKey())
                ->delete();
        });
    })->toThrow(QueryException::class);

    // 6. Deleting an unposted draft GRN cleanly cascades its draft items
    $draftId = $draftReceipt->getKey();
    $draftItemId = $draftItem->getKey();

    $draftReceipt->delete();

    expect(GoodsReceipt::withoutTenantScope()->find($draftId))->toBeNull()
        ->and(GoodsReceiptItem::withoutTenantScope()->find($draftItemId))->toBeNull()
        ->and(GoodsReceipt::withoutTenantScope()->find($postedReceipt->getKey()))->not->toBeNull();
});
