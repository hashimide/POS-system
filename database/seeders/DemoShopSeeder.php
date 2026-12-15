<?php

namespace Database\Seeders;

use App\Actions\Catalog\SeedDefaultUnits;
use App\Actions\Purchasing\CreateDraftGoodsReceipt;
use App\Actions\Purchasing\PostGoodsReceipt;
use App\Enums\GoodsReceiptStatus;
use App\Enums\TenantStatus;
use App\Enums\UserRole;
use App\Models\Branch;
use App\Models\Category;
use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\VariantPack;
use App\Models\Vendor;
use App\Support\TenantContext;
use Illuminate\Database\Seeder;

class DemoShopSeeder extends Seeder
{
    /**
     * Seed a fictional demo shop, branch, staff accounts, catalog, and vendors idempotently.
     */
    public function run(): void
    {
        $tenant = Tenant::query()
            ->where('name', 'Demo General Store')
            ->first();

        if ($tenant === null) {
            $tenant = new Tenant;
            $tenant->name = 'Demo General Store';
            $tenant->status = TenantStatus::Active;
            $tenant->save();
        }

        $branch = Branch::withoutTenantScope()
            ->where('tenant_id', $tenant->getKey())
            ->where('name', 'Main Branch')
            ->first();

        if ($branch === null) {
            $branch = new Branch;
            $branch->tenant_id = $tenant->getKey();
            $branch->name = 'Main Branch';
            $branch->address = 'Plot 12, Sample Market Road, Demo City';
            $branch->timezone = 'Asia/Karachi';
            $branch->receipt_header = 'Demo General Store — Main Branch';
            $branch->receipt_footer = 'Thank you for shopping with us!';
            $branch->is_active = true;
            $branch->save();
        }

        $staffAccounts = [
            [
                'email' => 'owner@demo.pos.test',
                'name' => 'Demo Owner',
                'role' => UserRole::ShopOwner,
                'branch_id' => null,
            ],
            [
                'email' => 'manager@demo.pos.test',
                'name' => 'Demo Manager',
                'role' => UserRole::Manager,
                'branch_id' => $branch->getKey(),
            ],
            [
                'email' => 'cashier@demo.pos.test',
                'name' => 'Demo Cashier',
                'role' => UserRole::Cashier,
                'branch_id' => $branch->getKey(),
            ],
        ];

        foreach ($staffAccounts as $account) {
            $existing = User::withoutTenantScope()
                ->where('email', $account['email'])
                ->first();

            if ($existing !== null) {
                continue;
            }

            $user = new User;
            $user->tenant_id = $tenant->getKey();
            $user->branch_id = $account['branch_id'];
            $user->name = $account['name'];
            $user->email = $account['email'];
            $user->email_verified_at = now();
            $user->password = 'password';
            $user->role = $account['role'];
            $user->is_active = true;
            $user->save();
        }

        $owner = User::withoutTenantScope()
            ->where('tenant_id', $tenant->getKey())
            ->where('email', 'owner@demo.pos.test')
            ->firstOrFail();

        app(TenantContext::class)->runFor($tenant, function () use ($tenant, $branch, $owner): void {
            $this->seedCatalogVendorsAndOpeningStock($tenant, $branch, $owner);
        });
    }

    private function seedCatalogVendorsAndOpeningStock(Tenant $tenant, Branch $branch, User $owner): void
    {
        $units = app(SeedDefaultUnits::class)->execute($tenant)->keyBy('code');

        /** @var Unit $pcsUnit */
        $pcsUnit = $units->get('pcs');
        /** @var Unit $kgUnit */
        $kgUnit = $units->get('kg');

        $stationery = $this->findOrCreateCategory($tenant, 'Stationery');
        $writingInstruments = $this->findOrCreateCategory($tenant, 'Writing Instruments', $stationery);
        $groceries = $this->findOrCreateCategory($tenant, 'Groceries');

        $pencil = $this->findOrCreateProduct($tenant, [
            'code' => 'PRD-0001',
            'category_id' => $writingInstruments->getKey(),
            'name' => 'Pencil',
            'name_ur' => 'پنسل',
            'track_stock' => true,
        ]);

        $pencilVariant = $this->findOrCreateVariant($tenant, $pencil, $pcsUnit, 'Default', '24.000');

        $this->findOrCreatePack($tenant, $pencilVariant, 'Piece', '1.000', 1500, '8961000000011');
        $this->findOrCreatePack($tenant, $pencilVariant, 'Half Pack', '12.000', 17000, '8961000000012');
        $pencilBoxPack = $this->findOrCreatePack($tenant, $pencilVariant, 'Box', '24.000', 32000, '8961000000013');

        $rice = $this->findOrCreateProduct($tenant, [
            'code' => 'PRD-0002',
            'category_id' => $groceries->getKey(),
            'name' => 'Basmati Rice',
            'name_ur' => 'باسمتی چاول',
            'track_stock' => true,
        ]);

        $riceVariant = $this->findOrCreateVariant($tenant, $rice, $kgUnit, 'Loose', '10.000');

        $this->findOrCreatePack($tenant, $riceVariant, '250 g', '0.250', 9500, '8961000000021');
        $riceKgPack = $this->findOrCreatePack($tenant, $riceVariant, '1 kg', '1.000', 36000, '8961000000022');

        $stationeryVendor = $this->findOrCreateVendor($tenant, [
            'code' => 'VND-0001',
            'name' => 'Demo Stationery Distributors',
            'phone' => '0300-0000101',
            'address' => 'Plot 4, Sample Wholesale Market, Demo City',
        ]);

        $this->findOrCreateVendor($tenant, [
            'code' => 'VND-0002',
            'name' => 'Sample Grain Traders',
            'phone' => '0300-0000102',
            'address' => 'Shop 9, Demo Grain Mandi, Demo City',
        ]);

        $this->seedOpeningStock(
            $tenant,
            $branch,
            $owner,
            $stationeryVendor,
            $pencilVariant,
            $pencilBoxPack,
            $riceVariant,
            $riceKgPack
        );
    }

    private function seedOpeningStock(
        Tenant $tenant,
        Branch $branch,
        User $owner,
        Vendor $vendor,
        ProductVariant $pencilVariant,
        VariantPack $pencilBoxPack,
        ProductVariant $riceVariant,
        VariantPack $riceKgPack,
    ): void {
        $alreadySeeded = GoodsReceipt::withoutTenantScope()
            ->where('tenant_id', $tenant->getKey())
            ->where('branch_id', $branch->getKey())
            ->where('vendor_invoice_no', 'DEMO-OPEN-0001')
            ->where('status', GoodsReceiptStatus::Posted->value)
            ->exists();

        if ($alreadySeeded) {
            return;
        }

        $draft = app(CreateDraftGoodsReceipt::class)->execute($owner, [
            'branch_id' => $branch->getKey(),
            'vendor_id' => $vendor->getKey(),
            'vendor_invoice_no' => 'DEMO-OPEN-0001',
            'received_on' => now()->toDateString(),
            'items' => [
                [
                    'variant_id' => $pencilVariant->getKey(),
                    'variant_pack_id' => $pencilBoxPack->getKey(),
                    'quantity' => '5',
                    'unit_cost' => '240.0000',
                ],
                [
                    'variant_id' => $riceVariant->getKey(),
                    'variant_pack_id' => $riceKgPack->getKey(),
                    'quantity' => '50.000',
                    'unit_cost' => '300.0000',
                ],
            ],
        ]);

        app(PostGoodsReceipt::class)->execute($owner, $draft);
    }

    private function findOrCreateCategory(Tenant $tenant, string $name, ?Category $parent = null): Category
    {
        $existing = Category::withoutTenantScope()
            ->where('tenant_id', $tenant->getKey())
            ->when(
                $parent === null,
                fn ($query) => $query->whereNull('parent_id'),
                fn ($query) => $query->where('parent_id', $parent->getKey()),
            )
            ->whereRaw('lower(name) = lower(?)', [$name])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $category = new Category;
        $category->tenant_id = $tenant->getKey();
        $category->parent_id = $parent?->getKey();
        $category->name = $name;
        $category->save();

        return $category;
    }

    /**
     * @param  array{code: string, category_id: int, name: string, name_ur: ?string, track_stock: bool}  $attributes
     */
    private function findOrCreateProduct(Tenant $tenant, array $attributes): Product
    {
        $existing = Product::withoutTenantScope()
            ->where('tenant_id', $tenant->getKey())
            ->where('code', $attributes['code'])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $product = new Product;
        $product->tenant_id = $tenant->getKey();
        $product->category_id = $attributes['category_id'];
        $product->code = $attributes['code'];
        $product->name = $attributes['name'];
        $product->name_ur = $attributes['name_ur'];
        $product->track_stock = $attributes['track_stock'];
        $product->is_active = true;
        $product->save();

        return $product;
    }

    private function findOrCreateVariant(
        Tenant $tenant,
        Product $product,
        Unit $unit,
        string $name,
        string $reorderLevel,
    ): ProductVariant {
        $existing = ProductVariant::withoutTenantScope()
            ->where('tenant_id', $tenant->getKey())
            ->where('product_id', $product->getKey())
            ->whereRaw('lower(name) = lower(?)', [$name])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $variant = new ProductVariant;
        $variant->tenant_id = $tenant->getKey();
        $variant->product_id = $product->getKey();
        $variant->unit_id = $unit->getKey();
        $variant->name = $name;
        $variant->reorder_level = $reorderLevel;
        $variant->is_active = true;
        $variant->save();

        return $variant;
    }

    private function findOrCreatePack(
        Tenant $tenant,
        ProductVariant $variant,
        string $name,
        string $baseQuantity,
        int $pricePaisa,
        ?string $barcode,
    ): VariantPack {
        $existing = VariantPack::withoutTenantScope()
            ->where('tenant_id', $tenant->getKey())
            ->where('variant_id', $variant->getKey())
            ->whereRaw('lower(name) = lower(?)', [$name])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $pack = new VariantPack;
        $pack->tenant_id = $tenant->getKey();
        $pack->variant_id = $variant->getKey();
        $pack->name = $name;
        $pack->base_quantity = $baseQuantity;
        $pack->price_paisa = $pricePaisa;
        $pack->barcode = $barcode;
        $pack->is_active = true;
        $pack->save();

        return $pack;
    }

    /**
     * @param  array{code: string, name: string, phone: ?string, address: ?string}  $attributes
     */
    private function findOrCreateVendor(Tenant $tenant, array $attributes): Vendor
    {
        $existing = Vendor::withoutTenantScope()
            ->where('tenant_id', $tenant->getKey())
            ->where('code', $attributes['code'])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $vendor = new Vendor;
        $vendor->tenant_id = $tenant->getKey();
        $vendor->code = $attributes['code'];
        $vendor->name = $attributes['name'];
        $vendor->phone = $attributes['phone'];
        $vendor->address = $attributes['address'];
        $vendor->is_active = true;
        $vendor->save();

        return $vendor;
    }
}
