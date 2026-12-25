<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Legal\RecordPage;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Domain\Strategy\Planning\PlanPages;
use App\Domain\Strategy\Watching\LookInTheCenter;
use App\Models\LegalSourceSearch;
use App\Models\StrategyDecision;
use App\Models\StrategyOpportunity;
use App\Models\StrategyPlan;
use App\Models\StrategyResearchRun;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * What an employee opened in one of the older centers: a decision on the board, a draft of a plan, an opportunity, a
 * study, a search for the law. The record lives there and is judged there. Here it has its name and the way to it, for
 * whoever may open its page; for anybody else it is only said that there is one.
 */
final class MadeRecords
{
    /** @var array<string, class-string<Model>> by the name a skill keeps it under */
    public const KINDS = [
        'strategy_decision' => StrategyDecision::class, 'strategy_plan' => StrategyPlan::class, 'strategy_opportunity' => StrategyOpportunity::class,
        'strategy_research_run' => StrategyResearchRun::class, 'legal_source_search' => LegalSourceSearch::class,
    ];

    /**
     * @param  list<array{kind?: string, id?: int}>  $made  as a result keeps it
     * @return list<array{kind: string, title: string|null, title_ar: string|null, to: string|null}> without a way where it is not open to this reader
     */
    public static function of(array $made, User $reader): array
    {
        $told = [];

        foreach ($made as $one) {
            $class = self::KINDS[$one['kind'] ?? ''] ?? null;

            if ($class === null || isset($told[$one['kind'].$one['id']])) {
                continue;
            }

            $record = $class::query()->withoutGlobalScopes()->find((int) $one['id']);
            $opens = self::opens($record, $reader);
            $named = $opens ? self::nameOf($record) : [null, null];
            $told[$one['kind'].$one['id']] = ['kind' => $one['kind'], 'title' => $named[0], 'title_ar' => $named[1], 'to' => $opens ? self::pageOf($record) : null];
        }

        return array_values($told);
    }

    /** Whether they could open its page: its company whole, the center it stands in, and what it names itself. */
    public static function opens(?Model $record, User $reader): bool
    {
        return match (true) {
            $record === null => false,
            $record instanceof LegalSourceSearch => $reader->hasPermission(Permissions::LEGAL_VIEW),
            default => CompaniesInReach::whyNot($reader, (int) $record->getAttribute('legal_entity_id')) === null
                && CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_VIEW, (int) $record->getAttribute('legal_entity_id'))
                && array_all((array) $record->getAttribute('needs'), static fn (string $needed): bool => CompanyAuthority::holdsForEntity($reader, $needed, (int) $record->getAttribute('legal_entity_id'))),
        };
    }

    /** @return array{0: string|null, 1: string|null} */
    private static function nameOf(Model $record): array
    {
        return match (true) {
            $record instanceof StrategyOpportunity => [(string) $record->titled['en'], (string) ($record->titled['ar'] ?? $record->titled['en'])],
            $record instanceof StrategyPlan => [(string) $record->name, (string) $record->name],
            $record instanceof StrategyDecision => [(string) $record->question, (string) $record->question],
            $record instanceof LegalSourceSearch => [(string) $record->jurisdiction?->name_en, (string) $record->jurisdiction?->name_ar],
            // A study has no name of its own; what kind of record it is says enough.
            default => [null, null],
        };
    }

    private static function pageOf(Model $record): ?string
    {
        return match (true) {
            $record instanceof StrategyPlan => PlanPages::plan((int) $record->id),
            $record instanceof StrategyResearchRun => LookInTheCenter::RESEARCH.'/runs/'.$record->id,
            default => RecordPage::about($record),
        };
    }
}
