<?php

use App\Http\Controllers\Admin\BranchController;
use App\Http\Controllers\Admin\ShopSettingsController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::middleware(['auth'])->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('shop-settings', [ShopSettingsController::class, 'edit'])->name('shop-settings.edit');
        Route::patch('shop-settings', [ShopSettingsController::class, 'update'])->name('shop-settings.update');

        Route::get('branches', [BranchController::class, 'index'])->name('branches.index');
        Route::post('branches', [BranchController::class, 'store'])->name('branches.store');
        Route::patch('branches/{branch}', [BranchController::class, 'update'])->name('branches.update');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
