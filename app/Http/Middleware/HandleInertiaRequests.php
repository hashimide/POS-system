<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\Money;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();

        if ($user instanceof User) {
            $user->loadMissing(['tenant', 'branch']);
        }

        $tenant = $user instanceof User ? $user->tenant : null;
        $branch = $user instanceof User && $user->branch !== null && $user->belongsToTenant($user->branch->tenant_id)
            ? $user->branch
            : null;

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user instanceof User ? [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'email_verified_at' => $user->email_verified_at?->toISOString(),
                    'role' => $user->role->value,
                    'branch_id' => $user->branch_id,
                    'is_active' => $user->isActive(),
                ] : null,
            ],
            'tenant' => $tenant !== null ? [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'status' => $tenant->status->value,
                'cashier_max_discount_bps' => $tenant->cashier_max_discount_bps,
                'cashier_max_discount_percent' => Money::formatBpsAsPercent($tenant->cashier_max_discount_bps),
            ] : null,
            'activeBranch' => $branch !== null ? [
                'id' => $branch->id,
                'name' => $branch->name,
                'timezone' => $branch->timezone,
                'is_active' => (bool) $branch->is_active,
            ] : null,
            'capabilities' => $user instanceof User ? [
                'canManageShopSettings' => $user->canManageShopSettings(),
                'canManageBranches' => $user->canManageBranches(),
                'canManageStaff' => $user->canManageStaff(),
                'canManageCatalog' => $user->canManageCatalog(),
                'canManageVendors' => $user->canManageVendors(),
                'canManageStock' => $user->canManageStock(),
                'canViewCostsAndProfit' => $user->canViewCostsAndProfit(),
                'canOverrideCashierDiscount' => $user->canOverrideCashierDiscount(),
                'canViewBranchReports' => $user->canViewBranchReports(),
                'canViewAllBranchReports' => $user->canViewAllBranchReports(),
                'canSell' => $user->canSell(),
                'canManageOwnShift' => $user->canManageOwnShift(),
            ] : null,
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'locale' => app()->getLocale(),
            'translations' => $this->loadTranslations(),
        ];
    }

    /**
     * Load flat string translation messages for the active locale.
     *
     * @return array<string, string>
     */
    private function loadTranslations(): array
    {
        $messages = trans('messages');

        if (! is_array($messages)) {
            return [];
        }

        return array_filter(
            $messages,
            static fn (mixed $value, mixed $key): bool => is_string($key) && is_string($value),
            ARRAY_FILTER_USE_BOTH,
        );
    }
}
