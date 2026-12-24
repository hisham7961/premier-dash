<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Office;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Center\GroupInView;
use App\Domain\Strategy\Office\Tower;
use App\Domain\Strategy\Office\WhereItBelongs;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Office\LookAtTheTowerRequest;
use App\Models\LegalEntity;
use Illuminate\Http\JsonResponse;
use Throwable;

/** The towers of several companies beside each other. Every card says whose it is, and nothing is added up. */
final class GroupTowerController extends Controller
{
    private const PER_PAGE = 8;

    public function __invoke(LookAtTheTowerRequest $request, GroupInView $group, LegalEntityContext $entities, CompanyKnowledge $knowledge, Tower $tower): JsonResponse
    {
        [$reader, $days, $page] = [$request->user(), (int) $request->validated('days', 30), (int) $request->validated('page', 1)];
        $companies = $group->companies->sortBy([['country_code', 'asc'], ['id', 'asc']])->values();

        $rows = $companies->forPage($page, self::PER_PAGE)->map(static function (LegalEntity $company) use ($reader, $days, $entities, $knowledge, $tower): array {
            $its = ['company' => self::told($company)];

            try {
                // Each company is asked as if it were alone in view, so that nothing of one stands on another.
                return [...$its, ...$entities->runOverThese($reader, [(int) $company->id], static fn (): array => $tower->of($knowledge->of($company)->without($reader), $reader, $days)), 'state' => 'told'];
            } catch (Throwable $e) {
                report($e);

                return [...$its, 'state' => 'failed', 'cards' => []];
            }
        })->values()->all();

        return response()->json([
            'data' => [
                'questions' => array_map(static fn (string $one): array => ['key' => $one, 'name' => Said::of('strategy_office.tower.'.$one)], WhereItBelongs::QUESTIONS),
                'companies' => $rows, 'left_out' => array_map(static fn (array $one): array => ['company' => self::told($one['company']), 'why' => $one['why']], $group->leftOut),
            ],
            'meta' => ['total' => $companies->count(), 'current_page' => $page, 'per_page' => self::PER_PAGE, 'last_page' => max(1, (int) ceil($companies->count() / self::PER_PAGE))],
        ]);
    }

    /** @return array<string, mixed> */
    private static function told(LegalEntity $company): array
    {
        return ['id' => (int) $company->id, 'name' => $company->displayName('en'), 'name_ar' => $company->displayName('ar'), 'country' => $company->country_code];
    }
}
