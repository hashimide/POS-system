<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Tenancy\UpdateShopSettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateShopSettingsRequest;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ShopSettingsController extends Controller
{
    public function edit(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('tenant');

        $tenant = $user->tenant;
        abort_if($tenant === null, 403);

        Gate::forUser($user)->authorize('update', $tenant);

        return Inertia::render('admin/shop-settings', [
            'shop' => [
                'name' => $tenant->name,
                'status' => $tenant->status->value,
                'cashier_max_discount_bps' => $tenant->cashier_max_discount_bps,
                'cashier_max_discount_percent' => Money::formatBpsAsPercent($tenant->cashier_max_discount_bps),
            ],
        ]);
    }

    public function update(UpdateShopSettingsRequest $request, UpdateShopSettings $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('tenant');

        $tenant = $user->tenant;
        abort_if($tenant === null, 403);

        $action->execute($user, $tenant, [
            'name' => $request->validated('name'),
            'cashier_max_discount_bps' => $request->discountBps(),
        ]);

        return to_route('admin.shop-settings.edit')
            ->with('success', __('messages.shop_settings_updated'));
    }
}
