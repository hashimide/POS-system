<?php

namespace App\Http\Controllers\Catalog;

use App\Actions\Catalog\CreateUnit;
use App\Actions\Catalog\UpdateUnit;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalog\StoreUnitRequest;
use App\Http\Requests\Catalog\UpdateUnitRequest;
use App\Models\Unit;
use App\Models\User;
use App\Support\CategoryTree;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UnitController extends Controller
{
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        Gate::forUser($actor)->authorize('viewAny', Unit::class);

        $search = is_string($request->query('search')) ? trim($request->query('search')) : '';
        $mode = in_array($request->query('mode'), ['decimal', 'whole'], true)
            ? (string) $request->query('mode')
            : 'all';

        $query = Unit::query()
            ->withCount('variants')
            ->orderBy('code')
            ->orderBy('id');

        if ($search !== '') {
            $pattern = CategoryTree::escapeIlike($search);
            $query->where(function (Builder $builder) use ($pattern): void {
                $builder->whereRaw("code ILIKE ? ESCAPE '\\'", [$pattern])
                    ->orWhereRaw("name ILIKE ? ESCAPE '\\'", [$pattern]);
            });
        }

        if ($mode === 'decimal') {
            $query->where('allows_decimal', true);
        } elseif ($mode === 'whole') {
            $query->where('allows_decimal', false);
        }

        $units = $query->get();

        return Inertia::render('catalog/units/index', [
            'units' => $units->map(static fn (Unit $unit): array => [
                'id' => $unit->id,
                'code' => $unit->code,
                'name' => $unit->name,
                'allows_decimal' => (bool) $unit->allows_decimal,
                'variants_count' => (int) ($unit->variants_count ?? 0),
            ])->values()->all(),
            'filters' => [
                'search' => $search,
                'mode' => $mode,
            ],
            'canManage' => $actor->canManageCatalog(),
        ]);
    }

    public function store(StoreUnitRequest $request, CreateUnit $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->execute($actor, $request->validated());
        } catch (UniqueConstraintViolationException $exception) {
            $this->rethrowDuplicateUnitCode($exception);
        }

        return to_route('catalog.units.index')
            ->with('success', __('messages.unit_created'));
    }

    public function update(UpdateUnitRequest $request, Unit $unit, UpdateUnit $action): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $action->execute($actor, $unit, $request->validated());
        } catch (UniqueConstraintViolationException $exception) {
            $this->rethrowDuplicateUnitCode($exception);
        }

        return to_route('catalog.units.index')
            ->with('success', __('messages.unit_updated'));
    }

    private function rethrowDuplicateUnitCode(UniqueConstraintViolationException $exception): never
    {
        if (str_contains($exception->getMessage(), 'units_tenant_id_code_unique')) {
            throw ValidationException::withMessages([
                'code' => __('messages.duplicate_unit_code'),
            ]);
        }

        throw $exception;
    }
}
