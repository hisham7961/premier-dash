<?php

declare(strict_types=1);

namespace App\Http\Support;

use Illuminate\Contracts\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Pagination, sorting and the shape every list endpoint returns.
 *
 * Sort columns come from an allowlist the controller declares, never from the request. A sort
 * parameter interpolated into SQL is the oldest injection there is, and "the column must exist"
 * is not the same check as "the caller may order by it".
 *
 * Every list is ordered by a unique tiebreaker as well as the requested column. Without one,
 * two rows with equal values can swap places between page one and page two, so an item is
 * served twice and another never appears — a paginated list that silently loses rows.
 */
final class ListQuery
{
    public const MAX_PER_PAGE = 200;

    public const DEFAULT_PER_PAGE = 25;

    /**
     * @param  array<string, string>  $sortable  public name => qualified column
     */
    public static function apply(
        Builder $query,
        Request $request,
        array $sortable,
        string $defaultSort,
        string $defaultDirection = 'desc',
        string $tiebreaker = 'id',
        ?int $total = null,
    ): LengthAwarePaginator {
        return self::ordered($query, $request, $sortable, $defaultSort, $defaultDirection, $tiebreaker)
            ->paginate(perPage: self::perPage($request), total: $total)
            ->withQueryString();
    }

    /**
     * The query in the order the request asks for.
     *
     * @param  array<string, string>  $sortable
     */
    public static function ordered(
        Builder $query,
        Request $request,
        array $sortable,
        string $defaultSort,
        string $defaultDirection = 'desc',
        string $tiebreaker = 'id',
    ): Builder {
        $requested = (string) $request->string('sort', $defaultSort);
        $column = $sortable[$requested] ?? $sortable[$defaultSort];

        $direction = mb_strtolower((string) $request->string('direction', $defaultDirection)) === 'asc'
            ? 'asc'
            : 'desc';

        return $query->orderBy($column, $direction)->orderBy($tiebreaker, 'desc');
    }

    /** How many rows there are from the first of the list to the last of the page asked for. */
    public static function reach(Request $request): int
    {
        return max($request->integer('page', 1), 1) * self::perPage($request);
    }

    private static function perPage(Request $request): int
    {
        return min(
            max($request->integer('per_page', self::DEFAULT_PER_PAGE), 1),
            self::MAX_PER_PAGE,
        );
    }

    /**
     * @param  array<string, string>  $sortable
     * @return array<string, mixed>
     */
    public static function meta(
        LengthAwarePaginator $page,
        Request $request,
        array $sortable,
        string $defaultSort,
        string $defaultDirection = 'desc',
    ): array {
        $requested = (string) $request->string('sort', $defaultSort);

        return [
            'total' => $page->total(),
            'per_page' => $page->perPage(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
            'sort' => array_key_exists($requested, $sortable) ? $requested : $defaultSort,
            // Must mirror apply()'s default exactly. Reporting a direction the rows are not
            // actually in is worse than reporting none: a client sorts its own view by it.
            'direction' => mb_strtolower((string) $request->string('direction', $defaultDirection)) === 'asc' ? 'asc' : 'desc',
            'sortable' => array_keys($sortable),
            // Says so plainly when a caller asked to sort by something that is not offered,
            // rather than quietly returning a different order than they asked for.
            'sort_fallback' => array_key_exists($requested, $sortable)
                ? null
                : "'{$requested}' is not a sortable field; ordered by '{$defaultSort}' instead.",
        ];
    }

    /**
     * Validation rules shared by every list endpoint.
     *
     * @param  array<string, string>  $sortable
     * @return array<string, mixed>
     */
    public static function rules(array $sortable): array
    {
        return [
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
            'page' => ['sometimes', 'integer', 'min:1'],
            'sort' => ['sometimes', 'string', 'in:'.implode(',', array_keys($sortable))],
            'direction' => ['sometimes', 'string', 'in:asc,desc'],
        ];
    }
}
