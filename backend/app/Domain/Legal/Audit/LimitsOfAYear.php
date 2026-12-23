<?php

declare(strict_types=1);

namespace App\Domain\Legal\Audit;

use App\Domain\Legal\Derived\DerivedFigures;
use App\Domain\Legal\Derived\LimitPassage;
use App\Domain\Legal\Derived\LimitPassages;
use App\Domain\Legal\Derived\LimitPlaces;
use App\Domain\Legal\Obligations\Deadline;
use App\Domain\Legal\Obligations\DeadlineResolver;
use App\Domain\Legal\Obligations\DutiesOfThen;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Obligations\FilingCycles;
use App\Domain\Legal\Obligations\Happening;
use App\Domain\Legal\Obligations\NotWorkedOut;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Rules\RuleVerdict;
use App\Domain\Legal\Status\MissingFacts;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * The registration limits of a year: which were passed in it, on which day, by when to register, and
 * whether a registration is on record.
 *
 * Read out of the documents by the law of each day, as the page about limits reads them for today
 * ({@see LimitPassages}). A limit passed in an earlier year is said in that year and not again. What is
 * passed twice in a year asked for a registration the first time.
 */
final readonly class LimitsOfAYear
{
    private DerivedFigures $figures;

    private LimitPassages $passages;

    public function __construct(private RulesInForce $rules, private DeadlineResolver $deadlines)
    {
        $this->figures = DerivedFigures::forARule();
        $this->passages = new LimitPassages($this->figures, $rules);
    }

    /**
     * @param  bool  $isTheFirst  whether nothing before this year is looked at, so that a limit passed earlier is said here
     * @return array{lines: list<array<string, mixed>>, versions: list<int>, gaps: list<array{why: string, rule_id: int|null}>, spoke: int}
     */
    public function of(LegalEntity $entity, AuditPeriod $year, bool $isTheFirst, DutiesOnRecord $record): array
    {
        $found = ['lines' => [], 'versions' => [], 'gaps' => [], 'spoke' => 0];
        $places = LimitPlaces::of($entity, $year->end, [RuleOutcome::REGISTRATION_THRESHOLD], $this->figures, true);
        $cycles = new FilingCycles($entity);

        foreach (Jurisdiction::query()->findMany(array_keys($places->because)) as $place) {
            foreach ($this->inForce((int) $place->id, $year, $found['gaps']) as [$rule, $version]) {
                if ($places->whyNot($version) !== null) {
                    continue;
                }

                $found['spoke']++;
                [$line, $versions] = $this->line($entity, $place, $rule, $version, $year, $isTheFirst, $cycles, $record);
                $found['lines'] = [...$found['lines'], ...($line === null ? [] : [$line])];
                $found['versions'] = [...$found['versions'], ...$versions];
            }
        }

        if ($places->mayMiss !== null) {
            $found['gaps'][] = ['why' => NotWorkedOut::WHERE_IT_SELLS, 'rule_id' => null];
        }

        return $found;
    }

    /**
     * The limits one place had at any time of the year, each once, as it last stood in it.
     *
     * @param  list<array{why: string, rule_id: int|null}>  $gaps
     * @return array<int, array{0: LegalRule, 1: LegalRuleVersion}>
     */
    private function inForce(int $place, AuditPeriod $year, array &$gaps): array
    {
        $limits = [];

        foreach ($this->rules->stretchesOf($place, $year->start->toDateString(), $year->end->toDateString(), [RuleOutcome::REGISTRATION_THRESHOLD]) as $stretch) {
            foreach ($stretch['ambiguous'] as $clash) {
                $gaps[] = ['why' => DutiesOfThen::CONTESTED, 'rule_id' => (int) $clash['rule_id']];
            }

            foreach ($stretch['governing'] as [$rule, $version]) {
                $limits[(int) $rule->id] = [$rule->setRelation('pack', $version->packVersion?->pack), $version];
            }
        }

        return $limits;
    }

    /** @return array{0: array<string, mixed>|null, 1: list<int>} null where the limit asked nothing of this company in the year, or asked for it earlier */
    private function line(LegalEntity $entity, Jurisdiction $place, LegalRule $rule, LegalRuleVersion $version, AuditPeriod $year, bool $isTheFirst, FilingCycles $cycles, DutiesOnRecord $record): array
    {
        $line = [
            'kind' => (string) $rule->kind, 'rule_id' => (int) $rule->id, 'rule_version_id' => (int) $version->id,
            'jurisdiction_id' => (int) $place->id, 'key' => ObligationEngine::keyFor($rule->pack, $rule),
            'from' => null, 'to' => null, 'happened_on' => null, 'event' => null, 'due_on' => null, 'no_date' => null,
            'stands' => ComparedLine::NOT_REACHED, 'shown_on' => null, 'shown_by' => null, 'duty_id' => null, 'reason' => null, 'missing' => [],
        ];
        // The day before the year is looked at as well, so that the first of January is known to be the day or not.
        $within = $this->passages->of($entity, $rule, $year->end, false, $year->start->subDay());
        [$on, $isExact, $passage] = $this->firstOf($entity, $rule, $within, $year, $isTheFirst);

        if ($on === null) {
            $isOver = $within->on !== null || $within->earlier !== [];

            return match (true) {
                $isOver => [null, []],
                $within->open !== null => [[...$line, 'stands' => ComparedLine::NOT_SETTLED, 'reason' => $within->open], [(int) $version->id]],
                default => [$line, [(int) $version->id]],
            };
        }

        $day = $on->toDateString();
        $law = $passage->law ?? $this->rules->ofRule($rule, $day)['governing'][0][1] ?? $version;
        $says = (array) $law->outcome;
        [$verdict, $gaps] = $this->answer($entity, $law, $on, $place);

        if ($verdict->isNo()) {
            return [null, []];
        }

        $line = [
            ...$line, 'rule_version_id' => (int) $law->id, 'happened_on' => $day,
            'event' => ['code' => $isExact ? Happening::LIMIT_PASSED : Happening::LIMIT_PASSED_BY, 'on' => $day],
        ];
        $tax = TaxType::of($says, (string) $rule->key);
        $held = $tax === TaxType::UNKNOWN ? collect() : $cycles->registeredFor($tax, (int) $place->id)->where('status', '!=', 'pending');
        $registered = static fn (LegalEntityRegistration $row): ?string => ($row->registered_on ?? $row->effective_from)?->toDateString();
        $had = $held->first(static fn (LegalEntityRegistration $row): bool => $row->coveredOn($day));

        if ($had instanceof LegalEntityRegistration) {
            return [[...$line, 'no_date' => MissingFacts::REGISTERED, 'stands' => ComparedLine::ON_RECORD, 'shown_on' => $registered($had), 'shown_by' => DutiesOnRecord::WHAT_FOLLOWED], [(int) $law->id]];
        }

        $deadline = $isExact
            ? $this->deadlines->ofPassedLimit($entity, $place, $rule, $says, $on)
            : Deadline::none($passage->isExact() ? 'the_books_do_not_show_the_limit_as_passed' : $passage->whyNoDay());
        $line = [...$line, 'due_on' => $deadline->on?->toDateString(), 'no_date' => $deadline->absent];
        $later = $held->filter(static fn (LegalEntityRegistration $row): bool => $registered($row) !== null && $registered($row) >= $day)->sortBy($registered)->first();

        return [match (true) {
            $later instanceof LegalEntityRegistration => [...$line, 'stands' => ComparedLine::ON_RECORD, 'shown_on' => $registered($later), 'shown_by' => DutiesOnRecord::WHAT_FOLLOWED],
            $verdict->isUnknown() => [...$line, 'stands' => ComparedLine::NOT_SETTLED, 'reason' => DutiesOfAYear::NOT_ALL_KNOWN, 'missing' => $gaps],
            default => [...$line, ...$record->aboutALimit((int) $place->id, $line['key'], $day)],
        }, [(int) $law->id]];
    }

    /**
     * The first day in the year on which the limit was passed, or null where it was in none.
     *
     * @return array{0: CarbonImmutable|null, 1: bool, 2: LimitPassage} with whether it is the day itself
     */
    private function firstOf(LegalEntity $entity, LegalRule $rule, LimitPassage $within, AuditPeriod $year, bool $isTheFirst): array
    {
        $opens = $year->start->toDateString();
        $runs = [
            ...array_reverse($within->earlier),
            ...($within->on === null ? [] : [['from' => $within->on->toDateString(), 'from_is_exact' => $within->isExact()]]),
        ];

        if ($isTheFirst && $runs !== [] && $runs[0]['from'] < $opens) {
            // It was over the limit already when the look begins, so the day lies further back.
            $before = $this->passages->of($entity, $rule, $year->start->subDay());

            return [$before->on, $before->isExact(), $before];
        }

        foreach ($runs as $run) {
            if ($run['from'] >= $opens) {
                $isTheLast = $within->on?->toDateString() === $run['from'];

                return [CarbonImmutable::parse($run['from']), $run['from_is_exact'], $isTheLast ? $within : $this->passages->of($entity, $rule, CarbonImmutable::parse($run['from']), false, $year->start->subDay())];
            }
        }

        return [null, false, $within];
    }

    /**
     * Whether the limit was about this company on the day, by what was on record of it then.
     *
     * @return array{0: RuleVerdict, 1: array<string, string>}
     */
    private function answer(LegalEntity $entity, LegalRuleVersion $law, CarbonImmutable $on, Jurisdiction $place): array
    {
        [$evidence, $gaps] = FactEvidence::gather($entity, (array) $law->inputs, $on, derived: $this->figures, place: $place);

        try {
            $verdict = $law->evaluate($evidence);
        } catch (Throwable) {
            // Changed outside the registry. The look of every night says that of the rule, and names it.
            $verdict = RuleVerdict::couldNotBeEvaluated();
        }

        return [$verdict, FactEvidence::outstanding($verdict, $gaps, $evidence)];
    }
}
