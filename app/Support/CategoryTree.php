<?php

namespace App\Support;

use App\Models\Category;
use Illuminate\Support\Collection;

final class CategoryTree
{
    /**
     * Build a topologically ordered flat hierarchy of categories with depth and full path labels.
     *
     * @param  Collection<int, Category>  $categories
     * @return list<array{
     *     id: int,
     *     name: string,
     *     parent_id: int|null,
     *     parent_name: string|null,
     *     depth: int,
     *     path_label: string,
     *     children_count: int,
     *     products_count: int
     * }>
     */
    public static function build(Collection $categories): array
    {
        $byId = $categories->keyBy('id');

        /** @var array<int|string, list<Category>> $byParent */
        $byParent = [];

        foreach ($categories as $category) {
            $parentKey = ($category->parent_id !== null && $byId->has($category->parent_id))
                ? $category->parent_id
                : 'root';
            $byParent[$parentKey][] = $category;
        }

        foreach ($byParent as &$siblings) {
            usort($siblings, static function (Category $left, Category $right): int {
                $cmp = strcasecmp($left->name, $right->name);

                return $cmp !== 0 ? $cmp : ($left->id <=> $right->id);
            });
        }
        unset($siblings);

        $ordered = [];
        $visited = [];

        $walk = static function (int|string $parentKey, int $depth, string $prefix) use (&$walk, &$ordered, &$visited, $byParent, $byId): void {
            foreach ($byParent[$parentKey] ?? [] as $category) {
                if (isset($visited[$category->id])) {
                    continue;
                }

                $visited[$category->id] = true;
                $pathLabel = $prefix === '' ? $category->name : $prefix.' / '.$category->name;
                $parent = $category->parent_id !== null ? $byId->get($category->parent_id) : null;

                $ordered[] = [
                    'id' => $category->id,
                    'name' => $category->name,
                    'parent_id' => $category->parent_id,
                    'parent_name' => $parent?->name,
                    'depth' => $depth,
                    'path_label' => $pathLabel,
                    'children_count' => (int) ($category->children_count ?? 0),
                    'products_count' => (int) ($category->products_count ?? 0),
                ];

                $walk($category->id, $depth + 1, $pathLabel);
            }
        };

        $walk('root', 0, '');

        return $ordered;
    }

    /**
     * Escape a raw user search term for safe PostgreSQL ILIKE ? ESCAPE '\' queries.
     */
    public static function escapeIlike(string $term): string
    {
        return '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';
    }
}
