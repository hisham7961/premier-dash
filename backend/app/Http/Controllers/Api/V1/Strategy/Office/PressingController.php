<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Office;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Office\OfficePages;
use App\Domain\Strategy\Office\Tower;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/**
 * What presses in the control towers, in a few lines for a dashboard that is about something else.
 *
 * A dashboard names businesses by their books. A company is told here only where the center is on for it and
 * all of it is open to the reader, and each is asked as if it were alone. Nothing is added up over companies.
 */
final class PressingController extends Controller
{
    private const COMPANIES = 4;

    private const CARDS = 3;

    public function __invoke(Request $request, StrategySwitch $switch, LegalEntityContext $entities, CompanyKnowledge $knowledge, Tower $tower): JsonResponse
    {
        /** @var User $reader */
        $reader = $request->user();
        $books = $request->validate(['companies' => ['sometimes', 'array', 'max:200'], 'companies.*' => ['integer', 'min:1']])['companies'] ?? null;

        $meant = array_values(array_filter(
            $switch->among($reader->isFromOutside() ? [] : LegalEntityContext::grantedTo($reader)),
            static fn (int $one): bool => $books === null || array_intersect(array_map(intval(...), $books), CompanyAuthority::companiesBehind($one)) !== [],
        ));
        sort($meant);
        $open = array_values(array_filter($meant, static fn (int $one): bool => CompaniesInReach::whyNot($reader, $one) === null));

        return response()->json(['data' => [
            'companies' => array_map(static fn (int $one): array => $entities->runOverThese($reader, [$one], static fn (): array => self::told($one, $reader, $knowledge, $tower)), array_slice($open, 0, self::COMPANIES)),
            'more' => max(0, count($open) - self::COMPANIES),
            'left_out' => count($meant) - count($open),
        ]]);
    }

    /** @return array<string, mixed> */
    private static function told(int $id, User $reader, CompanyKnowledge $knowledge, Tower $tower): array
    {
        $company = LegalEntity::query()->findOrFail($id);
        $its = ['company' => ['id' => $id, 'name' => $company->displayName('en'), 'name_ar' => $company->displayName('ar')], 'link' => OfficePages::of(OfficePages::TOWER, $id)];

        try {
            $answer = $tower->of($knowledge->of($company)->without($reader), $reader);
        } catch (Throwable $e) {
            report($e);

            return [...$its, 'state' => 'failed', 'cards' => [], 'count' => null, 'not_known' => null, 'made_at' => null];
        }

        $pressing = array_values(array_filter($answer['cards'], static fn (array $card): bool => in_array($card['state'], [TowerCard::ACT, TowerCard::WATCH], true)));

        return [
            ...$its, 'state' => 'told', 'cards' => array_slice($pressing, 0, self::CARDS), 'count' => count($pressing),
            // What a part could not be asked is as little known as what it says it does not know.
            'not_known' => $answer['failed'] + count(array_filter($answer['cards'], static fn (array $card): bool => $card['state'] === TowerCard::UNKNOWN)),
            'made_at' => $answer['made_at'],
        ];
    }
}
