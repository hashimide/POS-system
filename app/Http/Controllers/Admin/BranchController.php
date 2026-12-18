<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Branches\CreateBranch;
use App\Actions\Branches\UpdateBranch;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreBranchRequest;
use App\Http\Requests\Admin\UpdateBranchRequest;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class BranchController extends Controller
{
    /**
     * @var list<string>
     */
    private const array DEFAULT_TIMEZONES = [
        'Asia/Karachi',
        'Asia/Dubai',
        'Asia/Riyadh',
        'Asia/Kolkata',
        'Asia/Dhaka',
        'Asia/Singapore',
        'Europe/London',
        'UTC',
        'America/New_York',
    ];

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();

        Gate::forUser($user)->authorize('viewAny', Branch::class);

        $query = Branch::query()
            ->withCount('users')
            ->orderBy('name')
            ->orderBy('id');

        if (! $user->isOwner()) {
            $query->whereKey($user->branch_id);
        }

        $branches = $query->get();

        $timezones = collect(self::DEFAULT_TIMEZONES)
            ->merge($branches->pluck('timezone'))
            ->filter(static fn (mixed $tz): bool => is_string($tz) && $tz !== '')
            ->unique()
            ->values()
            ->all();

        $canManage = $user->canManageBranches();

        return Inertia::render('admin/branches/index', [
            'branches' => $branches->map(static fn (Branch $branch): array => [
                'id' => $branch->id,
                'name' => $branch->name,
                'address' => $branch->address,
                'timezone' => $branch->timezone,
                'receipt_header' => $branch->receipt_header,
                'receipt_footer' => $branch->receipt_footer,
                'is_active' => (bool) $branch->is_active,
                'users_count' => (int) ($branch->users_count ?? 0),
            ])->values()->all(),
            'timezones' => $timezones,
            'canCreate' => $canManage,
            'canEdit' => $canManage,
        ]);
    }

    public function store(StoreBranchRequest $request, CreateBranch $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $action->execute($user, $request->validated());
        } catch (UniqueConstraintViolationException $exception) {
            $this->rethrowDuplicateBranchName($exception);
        }

        return to_route('admin.branches.index')
            ->with('success', __('messages.branch_created'));
    }

    public function update(UpdateBranchRequest $request, Branch $branch, UpdateBranch $action): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $action->execute($user, $branch, $request->validated());
        } catch (UniqueConstraintViolationException $exception) {
            $this->rethrowDuplicateBranchName($exception);
        }

        return to_route('admin.branches.index')
            ->with('success', __('messages.branch_updated'));
    }

    private function rethrowDuplicateBranchName(UniqueConstraintViolationException $exception): never
    {
        if (str_contains($exception->getMessage(), 'branches_tenant_id_name_unique')) {
            throw ValidationException::withMessages([
                'name' => __('validation.unique', ['attribute' => 'name']),
            ]);
        }

        throw $exception;
    }
}
