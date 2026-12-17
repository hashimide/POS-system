<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Staff\ActivateStaffUser;
use App\Actions\Staff\CreateStaffUser;
use App\Actions\Staff\DeactivateStaffUser;
use App\Actions\Staff\UpdateStaffUser;
use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreStaffRequest;
use App\Http\Requests\Admin\UpdateStaffRequest;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class StaffController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        Gate::forUser($actor)->authorize('viewAny', User::class);

        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $role = is_string($request->query('role')) && UserRole::tryFrom($request->query('role')) !== null
            ? $request->query('role')
            : '';
        $branchIdParam = $request->query('branch_id');
        $branchId = is_string($branchIdParam) && ctype_digit($branchIdParam) && (int) $branchIdParam > 0
            ? (int) $branchIdParam
            : null;
        $status = in_array($request->query('status'), ['active', 'inactive'], true)
            ? (string) $request->query('status')
            : 'all';

        $activeOwnerCount = User::query()
            ->where('tenant_id', $actor->tenant_id)
            ->where('role', UserRole::ShopOwner->value)
            ->where('is_active', true)
            ->count();

        $query = User::query()
            ->where('tenant_id', $actor->tenant_id)
            ->with('branch:id,name')
            ->orderBy('name')
            ->orderBy('id');

        if ($search !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search);
            $pattern = '%'.$escaped.'%';

            $query->where(function (Builder $builder) use ($pattern): void {
                $builder->whereRaw("name ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("email ILIKE ? ESCAPE '\\'", [$pattern]);
            });
        }

        if ($role !== '') {
            $query->where('role', $role);
        }

        if ($branchId !== null) {
            $query->where('branch_id', $branchId);
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $staff = $query->get();

        $branches = Branch::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'is_active']);

        return Inertia::render('admin/staff/index', [
            'staff' => $staff->map(static function (User $member) use ($actor, $activeOwnerCount): array {
                $isSelf = $member->id === $actor->id;
                $isSoleActiveOwner = $member->role === UserRole::ShopOwner
                    && $member->isActive()
                    && $activeOwnerCount < 2;

                return [
                    'id' => $member->id,
                    'name' => $member->name,
                    'email' => $member->email,
                    'role' => $member->role->value,
                    'branch_id' => $member->branch_id,
                    'branch_name' => $member->branch?->name,
                    'is_active' => $member->isActive(),
                    'is_self' => $isSelf,
                    'is_sole_active_owner' => $isSoleActiveOwner,
                    'can_deactivate' => $member->isActive() && ! $isSelf && ! $isSoleActiveOwner,
                    'can_activate' => ! $member->isActive(),
                ];
            })->values()->all(),
            'branches' => $branches->map(static fn (Branch $branch): array => [
                'id' => $branch->id,
                'name' => $branch->name,
                'is_active' => (bool) $branch->is_active,
            ])->values()->all(),
            'filters' => [
                'search' => $search,
                'role' => $role,
                'branch_id' => $branchId !== null ? (string) $branchId : '',
                'status' => $status,
            ],
            'activeOwnerCount' => $activeOwnerCount,
        ]);
    }

    public function store(StoreStaffRequest $request, CreateStaffUser $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->execute($actor, $request->validated());
        } catch (UniqueConstraintViolationException $exception) {
            $this->rethrowDuplicateStaffEmail($exception);
        }

        return to_route('admin.staff.index')
            ->with('success', __('messages.staff_created'));
    }

    public function update(UpdateStaffRequest $request, User $staff, UpdateStaffUser $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->execute($actor, $staff, $request->validated());
        } catch (UniqueConstraintViolationException $exception) {
            $this->rethrowDuplicateStaffEmail($exception);
        }

        return to_route('admin.staff.index')
            ->with('success', __('messages.staff_updated'));
    }

    private function rethrowDuplicateStaffEmail(UniqueConstraintViolationException $exception): never
    {
        if (str_contains($exception->getMessage(), 'users_email_unique')) {
            throw ValidationException::withMessages([
                'email' => __('validation.unique', ['attribute' => 'email']),
            ]);
        }

        throw $exception;
    }

    public function deactivate(Request $request, User $staff, DeactivateStaffUser $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $action->execute($actor, $staff);

        return to_route('admin.staff.index')
            ->with('success', __('messages.staff_deactivated'));
    }

    public function activate(Request $request, User $staff, ActivateStaffUser $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $action->execute($actor, $staff);

        return to_route('admin.staff.index')
            ->with('success', __('messages.staff_activated'));
    }
}
