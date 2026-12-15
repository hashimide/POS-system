<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenantContext
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * Bind the authenticated user's tenant context for the request lifecycle.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        $tenant = $user->tenant;

        if (! $user->isActive() || $tenant === null || ! $tenant->isActive()) {
            $errorMessage = ! $user->isActive()
                ? __('messages.account_inactive')
                : __('messages.tenant_suspended');

            Auth::guard('web')->logout();

            if ($request->hasSession()) {
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            $this->tenantContext->clear();

            return redirect()->route('login')->withErrors([
                'email' => $errorMessage,
            ]);
        }

        $this->tenantContext->set($user->tenant_id);

        try {
            return $next($request);
        } finally {
            $this->tenantContext->clear();
        }
    }
}
