<?php

declare(strict_types=1);

namespace App\Domain\Legal\Industries;

use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Rules\RuleReach;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalObligationContribution;
use App\Models\LegalObligationException;
use App\Models\LegalRule;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What each activity of a business brings with it, and which rule says so.
 *
 * Read from the obligations the engine recorded and the rules behind each one, never worked out
 * again here. An obligation belongs to every activity of the entity's that one of its rules names,
 * so a return two activities both call for is one row under both of them.
 */
final class ActivityRequirements
{
    /** The rule asks nothing about activity: owed whatever the business does. */
    public const REGARDLESS = 'regardless';

    /** A rule names an activity this entity is confirmed to have. */
    public const BROUGHT = 'brought_by_activity';

    /** Every rule names activities this entity is not confirmed to have. */
    public const ELSEWHERE = 'asks_about_another_activity';

    /**
     * @param  list<string>  $held  the activities a rule may be answered from, `BusinessScope::readByRules`
     * @param  array<int, list<string>>  $markets  the jurisdictions reached only by dealing there
     * @return list<array<string, mixed>>
     */
    public static function of(LegalEntity $entity, CarbonImmutable $asOf, array $held, array $markets): array
    {
        $on = $asOf->toDateString();

        // This period's row of each, and the ones that are owed once and carry no period.
        $rows = LegalObligation::query()
            ->where('legal_entity_id', $entity->id)
            ->where(static fn ($q) => $q->whereNull('period_start')->orWhereDate('period_start', '<=', $on))
            ->where(static fn ($q) => $q->whereNull('period_end')->orWhereDate('period_end', '>=', $on))
            ->with([
                'jurisdiction:id,code,level,name,name_ar',
                'rule:id,key,kind,title,title_ar,obligation_identity',
                'contributions.rule:id,key,kind,title,title_ar,obligation_identity',
                'contributions.ruleVersion',
                'exceptions.rule:id,key,kind,title,title_ar',
                'exceptions.ruleVersion:id,legal_rule_id,version_label',
            ])
            ->orderBy('jurisdiction_id')
            ->orderBy('topic')
            ->orderBy('id')
            ->get();

        $inForce = self::inForceOn($rows->pluck('jurisdiction_id')->unique()->all(), $on);

        return $rows
            ->reject(self::wasMergedAway(...))
            ->map(static fn (LegalObligation $row): array => self::present($row, $held, $markets, $inForce))
            ->values()
            ->all();
    }

    /**
     * How a list of requirements answers, each answer counted under its own name.
     *
     * @param  list<array<string, mixed>>  $requirements
     * @return array{yes: int, unknown: int, exempt: int, no: int}
     */
    public static function counts(array $requirements): array
    {
        $counts = ['yes' => 0, 'unknown' => 0, 'exempt' => 0, 'no' => 0];

        foreach ($requirements as $row) {
            $counts[$row['applicability']]++;
        }

        return $counts;
    }

    /**
     * The versions that speak for these jurisdictions on a date, by id.
     *
     * @param  array<int, int>  $jurisdictionIds
     * @return array<int, true>
     */
    private static function inForceOn(array $jurisdictionIds, string $on): array
    {
        $ids = [];

        foreach ($jurisdictionIds as $jurisdictionId) {
            foreach ((new RulesInForce)->governingOn((int) $jurisdictionId, $on, ObligationEngine::OBLIGATION_KINDS)['governing'] as [, $version]) {
                $ids[(int) $version->id] = true;
            }
        }

        return $ids;
    }

    /**
     * Whether a merge replaced this row's key. Its duty is on the merged row, and here it would be
     * counted twice.
     */
    private static function wasMergedAway(LegalObligation $row): bool
    {
        $keys = $row->contributions->pluck('rule')->push($row->rule)->filter()
            ->map(static fn (LegalRule $rule): string => $row->topic.':'.(trim((string) $rule->obligation_identity) ?: $rule->key));

        return $row->lifecycle_state === LegalObligation::CLOSED
            && $keys->isNotEmpty()
            && ! $keys->contains($row->obligation_key);
    }

    /**
     * @param  list<string>  $held
     * @param  array<int, list<string>>  $markets
     * @param  array<int, true>  $inForce
     * @return array<string, mixed>
     */
    private static function present(LegalObligation $row, array $held, array $markets, array $inForce): array
    {
        $rules = $row->contributions->sortBy('id')->values()
            ->map(static fn (LegalObligationContribution $line): array => self::line($line, $held, $inForce));

        $brought = $rules->pluck('activities')->flatten()->unique()->sort()->values()->all();

        // A rule recorded by hand has no line here, and nothing says it depends on an activity.
        $regardless = $rules->isEmpty() || $rules->contains('asks_for', []);

        return [
            'obligation_id' => (int) $row->id,
            'jurisdiction_id' => (int) $row->jurisdiction_id,
            'jurisdiction' => [
                'code' => $row->jurisdiction?->code,
                'name' => $row->jurisdiction?->name,
                'name_ar' => $row->jurisdiction?->name_ar,
            ],
            'reached_through' => $markets[(int) $row->jurisdiction_id] ?? [],
            'topic' => $row->topic,
            ...self::title($row->rule ?? $row->contributions->first()?->rule),
            'group' => match (true) {
                $brought !== [] => self::BROUGHT,
                $regardless => self::REGARDLESS,
                default => self::ELSEWHERE,
            },
            'activities' => $brought,
            'applicability' => $row->applicability,
            'compliance_status' => $row->compliance_status,
            'lifecycle_state' => $row->lifecycle_state,
            'period_start' => $row->period_start?->toDateString(),
            'period_end' => $row->period_end?->toDateString(),
            'due_on' => $row->due_on?->toDateString(),
            'rules' => $rules->all(),
            'exemptions' => self::exemptions($row->exceptions),
        ];
    }

    /**
     * @param  list<string>  $held
     * @param  array<int, true>  $inForce
     * @return array<string, mixed>
     */
    private static function line(LegalObligationContribution $line, array $held, array $inForce): array
    {
        $version = $line->ruleVersion;
        $asksFor = $version === null ? [] : RuleReach::activities($version);

        return [
            'rule_id' => (int) $line->legal_rule_id,
            'rule_version_id' => (int) $line->legal_rule_version_id,
            'version_label' => $version?->version_label,
            'effective_from' => $version?->effective_from?->toDateString(),
            'effective_to' => $version?->effective_to?->toDateString(),
            ...self::title($line->rule),
            // What this rule answered on its own. The requirement's own answer is the combination.
            'applicability' => $line->applicability,
            'asks_for' => $asksFor,
            'leaves_out' => $version === null ? [] : RuleReach::activitiesLeftOut($version),
            'activities' => array_values(array_intersect($held, $asksFor)),
            // Worked out under a version that no longer speaks. The next scan asks its successor,
            // and where there is none the answer is only as good as the day it was given.
            'in_force' => isset($inForce[(int) $line->legal_rule_version_id]),
        ];
    }

    /**
     * @param  Collection<int, LegalObligationException>  $exceptions
     * @return list<array<string, mixed>>
     */
    private static function exemptions(Collection $exceptions): array
    {
        return $exceptions->sortBy('id')->values()->map(static fn (LegalObligationException $row): array => [
            ...self::title($row->rule),
            'rule_version_id' => (int) $row->legal_rule_version_id,
            'version_label' => $row->ruleVersion?->version_label,
            'scope' => $row->scope,
            'is_full' => $row->is_full,
            'activity' => $row->activity_code === LegalObligationException::NO_ACTIVITY ? null : $row->activity_code,
            'effective_from' => $row->effective_from?->toDateString(),
            'effective_to' => $row->effective_to?->toDateString(),
            'ended_on' => $row->ended_on?->toDateString(),
            'ended_because' => $row->ended_because,
        ])->all();
    }

    /** @return array{title: string|null, title_ar: string|null, kind: string|null} */
    private static function title(?LegalRule $rule): array
    {
        return ['title' => $rule?->title, 'title_ar' => $rule?->title_ar, 'kind' => $rule?->kind];
    }
}
