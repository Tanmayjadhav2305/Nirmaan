<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** Shared helpers so every list endpoint pages, searches and reports totals the same way. */
class Listing
{
    public static function perPage(Request $request, int $default = 25, int $max = 100): int
    {
        return min(max((int) $request->integer('per_page', $default), 1), $max);
    }

    /**
     * Case-insensitive "contains" search across columns. A column written as
     * "relation.column" searches a related model.
     *
     * @param  list<string>  $columns
     */
    public static function search(Builder $query, ?string $term, array $columns): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        return $query->where(function (Builder $q) use ($columns, $like) {
            foreach ($columns as $column) {
                if (str_contains($column, '.')) {
                    [$relation, $field] = explode('.', $column, 2);
                    $q->orWhereHas($relation, fn (Builder $r) => $r->whereLike($field, $like));
                } else {
                    $q->orWhereLike($column, $like);
                }
            }
        });
    }

    /** @return array{current_page: int, last_page: int, per_page: int, total: int} */
    public static function meta(LengthAwarePaginator $page): array
    {
        return [
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ];
    }
}
