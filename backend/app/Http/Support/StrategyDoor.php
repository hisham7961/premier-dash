<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/** What stands in front of the addresses of the strategic center, for one company and for several. */
final readonly class StrategyDoor
{
    public function __construct(private CompanyContext $companies, private LegalEntityContext $entities) {}

    /**
     * From here on a request is about these companies and no other, whatever is chosen at the top of the
     * page. The number of somebody else's record is then no record at all.
     *
     * @param  non-empty-list<int>  $entityIds
     */
    public function narrowTo(User $reader, array $entityIds): void
    {
        $books = array_values(array_unique(array_merge(...array_map(CompanyAuthority::companiesBehind(...), $entityIds))));

        $this->companies->resolve($reader, $books === [] ? [-1] : $books);
        $this->entities->resolve($reader, $entityIds);
    }

    /** @param  string  $why  its sentence is in `strategy_core.closed` */
    public static function closed(string $why, int $status = 403): JsonResponse
    {
        return response()->json([
            'error' => $why,
            'message' => (string) __('strategy_core.closed.'.$why, [], 'en'),
            'message_ar' => (string) __('strategy_core.closed.'.$why, [], 'ar'),
        ], $status);
    }
}
