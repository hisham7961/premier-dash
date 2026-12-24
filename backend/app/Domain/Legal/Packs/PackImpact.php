<?php

declare(strict_types=1);

namespace App\Domain\Legal\Packs;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\Monitoring\ImpactFigure;
use App\Domain\Legal\Obligations\DeadlineResolver;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Obligations\FilingCycles;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Rules\FirstPeriod;
use App\Domain\Legal\Rules\RuleChange;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RuleVerdict;
use App\Domain\Legal\Rules\RuleWords;
use App\Models\CountryPackVersion;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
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
 *
 * What is in force is answered from the whole record, as the duties are. What the draft says of it is
 * answered as far as the reader may read what it asks: see {@see DraftEvidence}.
 */
final readonly class PackImpact
{
    public const BEGINS = 'begins';

    public const ENDS = 'ends';

    /** It applied, or did not, and under the new wording nobody can say. */
    public const BECOMES_UNKNOWN = 'becomes_unknown';

    public const DATE_MOVES = 'date_moves';

    public const ON_OTHER_TERMS = 'on_other_terms';

    /** The new wording turns on something this reader may not see. */
    public const WITHHELD = 'withheld';

    /** The kinds of rule that say what is paid, or what has to be paid once something else has happened. */
    private const BEARS_ON_MONEY = [
        RuleOutcome::RATE, RuleOutcome::EXEMPTION, RuleOutcome::REGISTRATION_THRESHOLD, RuleOutcome::PENALTY,
        RuleOutcome::DEDUCTIBLE_COST, RuleOutcome::LOSS_RELIEF, RuleOutcome::PROFIT_DIVISION, RuleOutcome::DOUBLE_TAX_RELIEF,
    ];

    public function __construct(
        private ImpactFigure $figure,
        private DeadlineResolver $deadlines,
        private EntityClock $clock,
    ) {}

    /**
     * @param  iterable<LegalEntity>  $entities  the ones the reader may open
     * @return array{looked_at: int, moved: list<array<string, mixed>>}
     */
    public function of(CountryPackVersion $version, iterable $entities, User $reader): array
    {
        $draft = new DraftEvidence($reader);
        $place = (int) $version->pack?->jurisdiction_id;
        $now = PackComparison::rulesOf($version);
        $live = PackDryRuns::inForceBeside($version);
        $was = $live === null
            ? new Collection
            : PackComparison::rulesOf($live)->filter(static fn (LegalRuleVersion $row): bool => $row->isReadable());
        $costs = self::whatMoves(self::under($live, $was), self::under($version, $now));
        $lookedAt = 0;
        $moved = [];

        foreach ($entities as $entity) {
            $today = $this->clock->today($entity);

            if (! in_array($place, EntityJurisdictions::idsOn($entity, $today->toDateString()), true)) {
                continue;
            }

            $lookedAt++;
            $duties = $this->dutiesThatMove($entity, $version, $was, $now, $today, $draft);
            $figure = $costs === [] ? null : $this->figure->ofChanges(
                $costs,
                $entity,
                null,
                null,
                $reader,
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
        DraftEvidence $draft,
    ): array {
        $cycles = new FilingCycles($entity);
        $moved = [];

        foreach ($was->keys()->merge($now->keys())->unique() as $rule) {
            $before = $was->get($rule);
            $after = $now->get($rule);
            $kind = ($after ?? $before)?->rule?->kind;

            if (! in_array($kind, ObligationEngine::OBLIGATION_KINDS, true)) {
                continue;
            }

            $old = $before === null ? null : self::begun(self::answer($before, self::record($entity, $today, $before)), $before, $entity, $version, $cycles, $today)[0];
            [$new, $kept] = $after === null ? [null, []] : self::underTheDraft($after, $before, $entity, $today, $draft);
            // Which registration a return follows was chosen by the writer of the draft, unless the rule in force follows the same.
            [$new, $keptToo] = $new === null ? [null, []] : self::begun($new, $after, $entity, $version, $cycles, $today, self::follows($after) === self::follows($before) ? null : $draft);
            $kept = [...$kept, ...$keptToo];
            [$dueWas, $dueNow] = [null, null];

            if ($new?->isYes() === true && $old?->isYes() === true) {
                [$datedWas, $datedNow] = [self::datedBy($before, $was), self::datedBy($after, $now)];
                $kept = $datedNow === null ? [] : self::underTheDraft($datedNow, $datedWas, $entity, $today, $draft)[1];
                $dueWas = $this->due($before, $datedWas, $entity, $version, $cycles, $today);
                $dueNow = $kept === [] ? $this->due($after, $datedNow, $entity, $version, $cycles, $today) : null;
            }

            $move = $kept === [] ? self::move($old, $new, $before, $after, $dueWas !== $dueNow) : self::WITHHELD;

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
                'missing' => $new === null || $kept !== [] ? [] : self::named($new->missing, $after),
                'withheld' => $kept,
            ];
        }

        return $moved;
    }

    /**
     * What a draft says of a company, as far as its reader may have it, and what of it is kept from them.
     *
     * One that asks exactly what the rule in force asks is answered as that one is: the duties say so
     * already, and nobody chose the question.
     *
     * @return array{0: RuleVerdict, 1: list<array{en: string, ar: string}>}
     */
    private static function underTheDraft(LegalRuleVersion $version, ?LegalRuleVersion $inForce, LegalEntity $entity, CarbonImmutable $today, DraftEvidence $draft): array
    {
        if ($inForce?->asking() === $version->asking()) {
            return [self::answer($version, self::record($entity, $today, $version)), []];
        }

        $kept = [];
        $verdict = self::answer($version, static function (array $declared) use ($draft, $entity, $today, $version, &$kept): array {
            [$told, $kept] = $draft->for($entity, $declared, $today, $version);

            return $told;
        });

        return [$verdict, $verdict->isUnknown() ? self::named(array_values(array_intersect($verdict->missing, $kept)), $version) : []];
    }

    /**
     * The same answer with what a return that begins with a registration asks beside its conditions,
     * of the period today falls in.
     *
     * @param  DraftEvidence|null  $told  given where what is asked is the reader's to be told or not
     * @return array{0: RuleVerdict, 1: list<array{en: string, ar: string}>} and what of it is kept from the reader
     */
    private static function begun(RuleVerdict $verdict, LegalRuleVersion $filing, LegalEntity $entity, CountryPackVersion $version, FilingCycles $cycles, CarbonImmutable $today, ?DraftEvidence $told = null): array
    {
        $place = $version->pack?->jurisdiction;
        $begins = $place === null || $filing->rule === null || $verdict->isNo() ? null : FirstPeriod::of($filing->rule, $filing);

        if ($begins === null) {
            return [$verdict, []];
        }

        foreach ($told === null ? [] : $begins->asks() as $name => $asked) {
            if (! $told->mayRead($asked, $entity)) {
                return [$verdict->leftOpenBecause(self::WITHHELD), [RuleWords::input($name, $asked)]];
            }
        }

        return [$begins->besideOn($verdict, $entity, $place, $today, $cycles)['verdict'], []];
    }

    /** @return array<string, array<string, mixed>> what a return asks beside its conditions, where it asks anything */
    private static function follows(?LegalRuleVersion $filing): array
    {
        return $filing?->rule === null ? [] : FirstPeriod::of($filing->rule, $filing)?->asks() ?? [];
    }

    /** @return Closure(array<string, mixed>): array<string, mixed> everything on record that a rule asks */
    private static function record(LegalEntity $entity, CarbonImmutable $today, LegalRuleVersion $asking): Closure
    {
        return static fn (array $declared): array => FactEvidence::gather($entity, $declared, $today, place: $asking)[0];
    }

    /** @param  Closure(array<string, mixed>): array<string, mixed>  $told  what it is told of what it asks */
    private static function answer(LegalRuleVersion $version, Closure $told): RuleVerdict
    {
        try {
            return $version->evaluate($told(is_array($version->inputs) ? $version->inputs : []));
        } catch (Throwable) {
            // A stored rule that no longer reads is one nobody can answer, for this company or any.
            return RuleVerdict::couldNotBeEvaluated();
        }
    }

    /**
     * @param  list<string>  $inputs
     * @return list<array{en: string, ar: string}>
     */
    private static function named(array $inputs, LegalRuleVersion $version): array
    {
        return array_map(static fn (string $input): array => RuleWords::input($input, (array) ($version->inputs[$input] ?? [])), $inputs);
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
     * The rule that says when a return is due, among those beside it.
     *
     * @param  Collection<int, LegalRuleVersion>  $among
     */
    private static function datedBy(LegalRuleVersion $filing, Collection $among): ?LegalRuleVersion
    {
        $key = $filing->outcome['dated_by'] ?? null;

        return is_string($key)
            ? $among->first(static fn (LegalRuleVersion $row): bool => $row->rule?->key === $key && $row->rule->kind === RuleOutcome::DUE_DATE)
            : null;
    }

    /** The last day of the return for the period today falls in. */
    private function due(
        LegalRuleVersion $filing,
        ?LegalRuleVersion $dating,
        LegalEntity $entity,
        CountryPackVersion $version,
        FilingCycles $cycles,
        CarbonImmutable $today,
    ): ?string {
        $place = $version->pack?->jurisdiction;
        $period = $place !== null && $filing->rule?->kind === RuleOutcome::FILING_REQUIREMENT
            ? $cycles->periodOf($filing->rule, (array) $filing->outcome, (int) $place->id, $today)[0]
            : null;

        if ($dating === null || $period === null || $place === null) {
            return null;
        }

        return $this->deadlines->under($dating, (string) $dating->rule?->key, $entity, $place, $period, $today)->on?->toDateString();
    }

    /**
     * The same rules with the version of the pack they stand in and the pack itself beside each.
     *
     * @param  Collection<int, LegalRuleVersion>  $rules
     * @return Collection<int, LegalRuleVersion>
     */
    private static function under(?CountryPackVersion $version, Collection $rules): Collection
    {
        return $rules->each(static function (LegalRuleVersion $row) use ($version): void {
            $row->setRelation('packVersion', $version);
            $row->rule?->setRelation('pack', $version?->pack);
        });
    }

    /**
     * The rules that bear on what is paid and are not worded as they were, among them those that are new
     * and those the version no longer carries. A change of what has to be filed or kept is among the duties.
     *
     * @param  Collection<int, LegalRuleVersion>  $was
     * @param  Collection<int, LegalRuleVersion>  $now
     * @return list<RuleChange>
     */
    private static function whatMoves(Collection $was, Collection $now): array
    {
        $changes = [];

        foreach ($was->keys()->merge($now->keys())->unique() as $id) {
            [$before, $after] = [$was->get($id), $now->get($id)];
            $rule = ($after ?? $before)?->rule;

            if ($rule === null || ! in_array($rule->kind, self::BEARS_ON_MONEY, true) || ($before !== null && $after !== null && $before->saysTheSameAs($after))) {
                continue;
            }

            $change = new RuleChange($rule, $before, $after, $after === null ? [] : ['proposed_version_id' => (int) $after->id], ends: $after === null);

            // A relief from a duty moves the duty, which is told above.
            if ($change->whyNoAmount() !== 'relief_from_a_duty') {
                $changes[] = $change;
            }
        }

        return $changes;
    }
}
