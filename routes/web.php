<?php

use App\Http\Controllers\Admin\BranchController;
use App\Http\Controllers\Admin\ShopSettingsController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Catalog\CategoryController;
use App\Http\Controllers\Catalog\ProductController;
use App\Http\Controllers\Catalog\ProductVariantController;
use App\Http\Controllers\Catalog\UnitController;
use App\Http\Controllers\Catalog\VariantPackController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Pos\CheckoutController;
use App\Http\Controllers\Pos\SaleController;
use App\Http\Controllers\Pos\ShiftController;
use App\Http\Controllers\Stock\AdjustmentController;
use App\Http\Controllers\Stock\BranchStockController;
use App\Http\Controllers\Stock\GoodsReceiptController;
use App\Http\Controllers\Stock\MovementController;
use App\Http\Controllers\Vendors\VendorController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::prefix('pos')->name('pos.')->group(function () {
        Route::get('shifts', [ShiftController::class, 'index'])->name('shifts.index');
        Route::post('shifts', [ShiftController::class, 'store'])->name('shifts.store');
        Route::get('shifts/{shift}', [ShiftController::class, 'show'])->name('shifts.show');
        Route::post('shifts/{shift}/cash-movements', [ShiftController::class, 'storeCashMovement'])->name('shifts.cash-movements.store');
        Route::post('shifts/{shift}/close', [ShiftController::class, 'close'])->name('shifts.close');

        Route::get('checkout', [CheckoutController::class, 'index'])->name('checkout.index');
        Route::get('checkout/barcode', [CheckoutController::class, 'lookupBarcode'])->name('checkout.barcode');
        Route::get('checkout/search', [CheckoutController::class, 'search'])->name('checkout.search');
        Route::post('checkout', [CheckoutController::class, 'store'])->name('checkout.store');

        Route::get('sales', [SaleController::class, 'index'])->name('sales.index');
        Route::get('sales/{sale}', [SaleController::class, 'show'])->name('sales.show');
    });

    Route::prefix('catalog')->name('catalog.')->group(function () {
        Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::patch('categories/{category}', [CategoryController::class, 'update'])->name('categories.update');

        Route::get('units', [UnitController::class, 'index'])->name('units.index');
        Route::post('units', [UnitController::class, 'store'])->name('units.store');
        Route::patch('units/{unit}', [UnitController::class, 'update'])->name('units.update');

        Route::get('products', [ProductController::class, 'index'])->name('products.index');
        Route::post('products', [ProductController::class, 'store'])->name('products.store');
        Route::get('products/{product}', [ProductController::class, 'show'])->name('products.show');
        Route::patch('products/{product}', [ProductController::class, 'update'])->name('products.update');

        Route::scopeBindings()->group(function () {
            Route::post('products/{product}/variants', [ProductVariantController::class, 'store'])->name('products.variants.store');
            Route::patch('products/{product}/variants/{variant}', [ProductVariantController::class, 'update'])->name('products.variants.update');

            Route::post('products/{product}/variants/{variant}/packs', [VariantPackController::class, 'store'])->name('products.variants.packs.store');
            Route::patch('products/{product}/variants/{variant}/packs/{pack}', [VariantPackController::class, 'update'])->name('products.variants.packs.update');
        });
    });

    Route::get('vendors', [VendorController::class, 'index'])->name('vendors.index');
    Route::post('vendors', [VendorController::class, 'store'])->name('vendors.store');
    Route::patch('vendors/{vendor}', [VendorController::class, 'update'])->name('vendors.update');

    Route::prefix('stock')->name('stock.')->group(function () {
        Route::get('branch-stock', [BranchStockController::class, 'index'])->name('branch-stock.index');
        Route::post('adjustments', [AdjustmentController::class, 'store'])->name('adjustments.store');
        Route::get('movements', [MovementController::class, 'index'])->name('movements.index');
        Route::get('goods-receipts', [GoodsReceiptController::class, 'index'])->name('goods-receipts.index');
        Route::get('goods-receipts/create', [GoodsReceiptController::class, 'create'])->name('goods-receipts.create');
        Route::post('goods-receipts', [GoodsReceiptController::class, 'store'])->name('goods-receipts.store');
        Route::get('goods-receipts/{goodsReceipt}', [GoodsReceiptController::class, 'show'])->name('goods-receipts.show');
        Route::get('goods-receipts/{goodsReceipt}/edit', [GoodsReceiptController::class, 'edit'])->name('goods-receipts.edit');
        Route::put('goods-receipts/{goodsReceipt}', [GoodsReceiptController::class, 'update'])->name('goods-receipts.update');
        Route::delete('goods-receipts/{goodsReceipt}', [GoodsReceiptController::class, 'destroy'])->name('goods-receipts.destroy');
        Route::post('goods-receipts/{goodsReceipt}/post', [GoodsReceiptController::class, 'post'])->name('goods-receipts.post');
    });

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('shop-settings', [ShopSettingsController::class, 'edit'])->name('shop-settings.edit');
        Route::patch('shop-settings', [ShopSettingsController::class, 'update'])->name('shop-settings.update');

        Route::get('branches', [BranchController::class, 'index'])->name('branches.index');
        Route::post('branches', [BranchController::class, 'store'])->name('branches.store');
        Route::patch('branches/{branch}', [BranchController::class, 'update'])->name('branches.update');

        Route::get('staff', [StaffController::class, 'index'])->name('staff.index');
        Route::post('staff', [StaffController::class, 'store'])->name('staff.store');
        Route::patch('staff/{staff}', [StaffController::class, 'update'])->name('staff.update');
        Route::post('staff/{staff}/deactivate', [StaffController::class, 'deactivate'])->name('staff.deactivate');
        Route::post('staff/{staff}/activate', [StaffController::class, 'activate'])->name('staff.activate');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
