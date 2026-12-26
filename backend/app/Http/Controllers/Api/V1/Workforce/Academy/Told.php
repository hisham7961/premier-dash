<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Academy;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Http\Support\Refusal;
use App\Models\WorkforceOffice;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
     * Reading hands in nothing that somebody could have changed since: it has no refusal of this kind to give.
     *
     * @param  array<string, mixed>  $row
     */
    private static function one(array $row): JsonResponse
    {
        return response()->json(['data' => $row]);
    }

    /**
     * @param  list<string>  $problems
     * @param  Closure(): array<string, mixed>  $row
     */
    private static function told(array $problems, Closure $row, int $status = 200): JsonResponse
    {
        return $problems === [] ? response()->json(['data' => $row()], $status) : self::refused($problems);
    }

    /** @return array{teach: bool} whether to offer writing something new, beside what each row says of itself */
    private static function mayTeach(Request $request, WorkforceOffice $office): array
    {
        return ['teach' => OfficesInReach::holdsFor($request->user(), Permissions::WORKFORCE_TRAIN, $office)];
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
