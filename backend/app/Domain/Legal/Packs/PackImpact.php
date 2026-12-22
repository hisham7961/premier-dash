<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs;

use App\Domain\Legal\EntityClock;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\Monitoring\ImpactFigure;
use App\Domain\Legal\Obligations\DeadlineResolver;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Obligations\ObligationPeriod;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RuleVerdict;
use App\Domain\Legal\Rules\RuleWords;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Models\CountryPackVersion;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Throwable;

/**
 * What a pack version would change for the companies that are where it applies.
 *
 * Worked out as the reader asks and kept nowhere. A dry run is about the law and is read by
 * everybody who may read the law; which company owes what is not, so it is answered for the
 * companies this reader already sees and for no others, and it says how many it looked at.
 *
 * Every company is taken as it stands today. A version that starts next year is put to today's
 * facts, because next year's are not known, and the answer says the day it was worked out on.
 */
final readonly class PackImpact
{
    public const BEGINS = 'begins';

    public const ENDS = 'ends';

    /** It applied, or did not, and under the new wording nobody can say. */
    public const BECOMES_UNKNOWN = 'becomes_unknown';

    public const DATE_MOVES = 'date_moves';

    public const ON_OTHER_TERMS = 'on_other_terms';

    public function __construct(
        private ImpactFigure $figure,
        private DeadlineResolver $deadlines,
        private EntityClock $clock,
    ) {}

    /**
     * @param  iterable<LegalEntity>  $entities  the ones the reader may open
     * @return array{looked_at: int, moved: list<array<string, mixed>>}
     */
    public function of(CountryPackVersion $version, iterable $entities, TaxDisclosure $may): array
    {
        $place = (int) $version->pack?->jurisdiction_id;
        $now = PackComparison::rulesOf($version);
        $live = PackDryRuns::inForceBeside($version);
        $was = $live === null
            ? new Collection
            : PackComparison::rulesOf($live)->filter(static fn (LegalRuleVersion $row): bool => $row->isReadable());
        $rates = self::ratesThatMove($was, $now);
        $lookedAt = 0;
        $moved = [];

        foreach ($entities as $entity) {
            $today = $this->clock->today($entity);

            if (! in_array($place, EntityJurisdictions::idsOn($entity, $today->toDateString()), true)) {
                continue;
            }

            $lookedAt++;
            $duties = $this->dutiesThatMove($entity, $version, $was, $now, $today);
            $figure = $rates === [] ? null : $this->figure->ofRates(
                $rates,
                $entity,
                $today->startOfMonth()->subMonths(12)->toDateString(),
                $today->startOfMonth()->subDay()->toDateString(),
                $may,
                ['No rate changes.', 'لا تتغير أي نسبة.'],
            );

            if ($duties !== [] || $figure !== null) {
                $moved[] = [
                    'entity' => $entity->only(['id', 'name', 'name_ar']),
                    'as_of' => $today->toDateString(),
                    'duties' => $duties,
                    'figure' => $figure,
                ];
            }
        }

        return ['looked_at' => $lookedAt, 'moved' => $moved];
    }

    /**
     * @param  Collection<int, LegalRuleVersion>  $was
     * @param  Collection<int, LegalRuleVersion>  $now
     * @return list<array<string, mixed>>
     */
    private function dutiesThatMove(
        LegalEntity $entity,
        CountryPackVersion $version,
        Collection $was,
        Collection $now,
        CarbonImmutable $today,
    ): array {
        $moved = [];

        foreach ($was->keys()->merge($now->keys())->unique() as $rule) {
            $before = $was->get($rule);
            $after = $now->get($rule);
            $kind = ($after ?? $before)?->rule?->kind;

            if (! in_array($kind, ObligationEngine::OBLIGATION_KINDS, true)) {
                continue;
            }

            $old = $before === null ? null : self::answer($before, $entity, $today);
            $new = $after === null ? null : self::answer($after, $entity, $today);
            [$dueWas, $dueNow] = $new?->isYes() === true && $old?->isYes() === true
                ? [$this->due($before, $was, $entity, $version, $today), $this->due($after, $now, $entity, $version, $today)]
                : [null, null];
            $move = self::move($old, $new, $before, $after, $dueWas !== $dueNow);

            if ($move === null) {
                continue;
            }

            $said = $after ?? $before;
            $moved[] = [
                'rule' => $said->rule?->only(['id', 'key', 'title', 'title_ar']),
                'version_id' => $after === null ? null : (int) $after->id,
                'move' => ['code' => $move, ...RuleWords::say('move.'.$move)],
                'due_was' => $dueWas,
                'due_now' => $dueNow,
                // What nobody has recorded about the company, by the words the rule asks for it in.
                'missing' => $new === null ? [] : array_map(
                    static fn (string $input): array => RuleWords::input($input, (array) ($after->inputs[$input] ?? [])),
                    $new->missing,
                ),
            ];
        }

        return $moved;
    }

    private static function answer(LegalRuleVersion $version, LegalEntity $entity, CarbonImmutable $today): RuleVerdict
    {
        try {
            [$evidence] = FactEvidence::gather($entity, is_array($version->inputs) ? $version->inputs : [], $today);

            return $version->evaluate($evidence);
        } catch (Throwable) {
            // A stored rule that no longer reads is one nobody can answer, for this company or any.
            return RuleVerdict::couldNotBeEvaluated();
        }
    }

    private static function move(?RuleVerdict $old, ?RuleVerdict $new, ?LegalRuleVersion $before, ?LegalRuleVersion $after, bool $dateMoves): ?string
    {
        $was = $old?->answer ?? RuleEvaluator::NO;
        $is = $new?->answer ?? RuleEvaluator::NO;

        return match (true) {
            $was !== $is => match ($is) {
                RuleEvaluator::YES => self::BEGINS,
                RuleEvaluator::NO => self::ENDS,
                default => self::BECOMES_UNKNOWN,
            },
            $is === RuleEvaluator::NO => null,
            $dateMoves => self::DATE_MOVES,
            $is === RuleEvaluator::YES && $before !== null && $after !== null && $before->outcome != $after->outcome => self::ON_OTHER_TERMS,
            default => null,
        };
    }

    /**
     * The last day of the return for the period today falls in, by the dating rule beside it.
     *
     * @param  Collection<int, LegalRuleVersion>  $among
     */
    private function due(LegalRuleVersion $filing, Collection $among, LegalEntity $entity, CountryPackVersion $version, CarbonImmutable $today): ?string
    {
        $outcome = is_array($filing->outcome) ? $filing->outcome : [];
        $key = $outcome['dated_by'] ?? null;
        $dating = is_string($key)
            ? $among->first(static fn (LegalRuleVersion $row): bool => $row->rule?->key === $key && $row->rule->kind === RuleOutcome::DUE_DATE)
            : null;
        $period = $filing->rule?->kind === RuleOutcome::FILING_REQUIREMENT && is_string($outcome['frequency'] ?? null)
            ? ObligationPeriod::containing($outcome['frequency'], $today, $entity)
            : null;
        $place = $version->pack?->jurisdiction;

        if ($dating === null || $period === null || $place === null) {
            return null;
        }

        return $this->deadlines->under($dating, (string) $key, $entity, $place, $period, $today)->on?->toDateString();
    }

    /**
     * The percentages that are not what they were, each beside the version it would replace.
     *
     * @param  Collection<int, LegalRuleVersion>  $was
     * @param  Collection<int, LegalRuleVersion>  $now
     * @return list<array{0: LegalRuleVersion, 1: string, 2: array{proposed_version_id: int}}>
     */
    private static function ratesThatMove(Collection $was, Collection $now): array
    {
        $rates = [];

        foreach ($now as $rule => $version) {
            $before = $was->get($rule);
            $new = $version->outcome['rate'] ?? null;
            $old = $before?->outcome['rate'] ?? null;

            if ($version->rule?->kind === RuleOutcome::RATE && $old !== null && is_numeric($new) && $new !== $old
                && ($version->outcome['unit'] ?? null) === 'percent' && ($before->outcome['unit'] ?? null) === 'percent') {
                $rates[] = [$before, (string) $new, ['proposed_version_id' => (int) $version->id]];
            }
        }

        return $rates;
    }
}
