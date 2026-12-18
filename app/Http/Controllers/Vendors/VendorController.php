<?php

namespace App\Http\Controllers\Vendors;

use App\Actions\Vendors\CreateVendor;
use App\Actions\Vendors\UpdateVendor;
use App\Http\Controllers\Controller;
use App\Http\Requests\Vendors\StoreVendorRequest;
use App\Http\Requests\Vendors\UpdateVendorRequest;
use App\Models\User;
use App\Models\Vendor;
use App\Support\CategoryTree;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class VendorController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        Gate::forUser($actor)->authorize('viewAny', Vendor::class);

        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $status = in_array($request->query('status'), ['active', 'inactive'], true)
            ? (string) $request->query('status')
            : 'all';

        $query = Vendor::query()
            ->orderBy('name')
            ->orderBy('id');

        if ($search !== '') {
            $pattern = CategoryTree::escapeIlike($search);
            $query->where(function (Builder $builder) use ($pattern): void {
                $builder->whereRaw("code ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("name ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("phone ILIKE ? ESCAPE '\\'", [$pattern]);
            });
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $paginator = $query->paginate(25)->withQueryString();

        return Inertia::render('vendors/index', [
            'vendors' => [
                'data' => collect($paginator->items())->map(static fn (Vendor $vendor): array => [
                    'id' => $vendor->id,
                    'code' => $vendor->code,
                    'name' => $vendor->name,
                    'phone' => $vendor->phone,
                    'address' => $vendor->address,
                    'is_active' => (bool) $vendor->is_active,
                ])->values()->all(),
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'prev_page_url' => $paginator->previousPageUrl(),
                'next_page_url' => $paginator->nextPageUrl(),
            ],
            'filters' => [
                'search' => $search,
                'status' => $status,
            ],
            'canManage' => $actor->canManageVendors(),
        ]);
    }

    public function store(StoreVendorRequest $request, CreateVendor $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->execute($actor, $request->validated());
        } catch (UniqueConstraintViolationException $exception) {
            $this->rethrowDuplicateVendorCode($exception);
        }

        return to_route('vendors.index')
            ->with('success', __('messages.vendor_created'));
    }

    public function update(UpdateVendorRequest $request, Vendor $vendor, UpdateVendor $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->execute($actor, $vendor, $request->validated());
        } catch (UniqueConstraintViolationException $exception) {
            $this->rethrowDuplicateVendorCode($exception);
        }

        return to_route('vendors.index')
            ->with('success', __('messages.vendor_updated'));
    }

    private function rethrowDuplicateVendorCode(UniqueConstraintViolationException $exception): never
    {
        if (str_contains($exception->getMessage(), 'vendors_tenant_id_code_unique')) {
            throw ValidationException::withMessages([
                'code' => __('messages.duplicate_vendor_code'),
            ]);
        }

        throw $exception;
    }
}
