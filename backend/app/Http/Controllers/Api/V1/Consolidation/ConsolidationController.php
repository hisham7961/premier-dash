<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Consolidation;

use App\Http\Controllers\Controller;
use App\Http\Support\Consolidation\DecisionWords;
use App\Http\Support\Refusal;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What every page of a group's consolidation answers alike. */
abstract class ConsolidationController extends Controller
{
    protected const WORDS = 'consolidation';

    protected const DAY = ['date_format:Y-m-d'];

    /** A company, an Odoo account or a group the reader does not hold is answered like one that is not there. */
    private const NOT_THERE = ['unknown:company', 'unknown:connection', 'unknown:consolidation_group', 'unknown:approval', 'unknown:paper', 'unknown:contact'];

    /** @param  list<string>  $problems */
    protected static function refused(array $problems): JsonResponse
    {
        return match (true) {
            array_intersect($problems, self::NOT_THERE) !== [] => Refusal::notFound(self::WORDS),
            default => response()->json(
                ['details' => DecisionWords::of($problems)] + (array) Refusal::because($problems, self::WORDS)->getData(true),
                in_array('not_permitted', $problems, true) ? 403 : 422,
            ),
        };
    }

    /** @return array{total: int, per_page: int, current_page: int, last_page: int} */
    protected static function pages(LengthAwarePaginator $page): array
    {
        return ['total' => $page->total(), 'per_page' => $page->perPage(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage()];
    }

    protected static function reader(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
