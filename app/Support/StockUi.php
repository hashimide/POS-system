<?php

namespace App\Support;

use App\Models\Branch;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class StockUi
{
    /** @return list<array{id: int, name: string, is_active: bool}> */
    public static function branches(User $actor, bool $activeOnly = false): array
    {
        $query = Branch::query()->orderBy('name')->orderBy('id');

        if (! $actor->isOwner()) {
            $query->whereKey($actor->branch_id);
        }

        if ($activeOnly) {
            $query->where('is_active', true);
        }

        return $query->get()->map(static fn (Branch $branch): array => [
            'id' => $branch->id,
            'name' => $branch->name,
            'is_active' => (bool) $branch->is_active,
        ])->all();
    }

    public static function branchFilter(User $actor, mixed $value): ?int
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        abort_unless(ctype_digit($value) && (int) $value > 0 && $actor->canAccessBranch((int) $value), 404);

        return (int) $value;
    }

    /** @template T @param LengthAwarePaginator<T> $paginator @param callable(T): array<string, mixed> $project */
    public static function page(LengthAwarePaginator $paginator, callable $project): array
    {
        return [
            'data' => collect($paginator->items())->map($project)->values()->all(),
            'current_page' => $paginator->currentPage(),
            'last_page' => $paginator->lastPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'prev_page_url' => $paginator->previousPageUrl(),
            'next_page_url' => $paginator->nextPageUrl(),
        ];
    }
}
