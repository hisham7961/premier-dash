<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Academy;

use App\Http\Support\Refusal;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

/** How every address of the academy answers: a page of rows, one row, or why not. */
trait Told
{
    public const WORDS = 'workforce_academy';

    /** @param list<string> $problems */
    private static function refused(array $problems): JsonResponse
    {
        return Refusal::because($problems, self::WORDS, match (true) {
            in_array('not_permitted', $problems, true) => 403,
            in_array('changed_meanwhile', $problems, true) => 409,
            default => 422,
        });
    }

    /**
     * @param  list<string>  $problems
     * @param  Closure(): array<string, mixed>  $row
     */
    private static function told(array $problems, Closure $row, int $status = 200): JsonResponse
    {
        return $problems === [] ? response()->json(['data' => $row()], $status) : self::refused($problems);
    }

    /**
     * @template T
     *
     * @param  LengthAwarePaginator<int, T>  $page
     * @param  Closure(T): array<string, mixed>  $row
     * @param  array<string, mixed>  $meta
     */
    private static function page(LengthAwarePaginator $page, Closure $row, array $meta): JsonResponse
    {
        return response()->json(['data' => array_map($row, $page->items()), 'meta' => $meta + ['total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage()]]);
    }
}
