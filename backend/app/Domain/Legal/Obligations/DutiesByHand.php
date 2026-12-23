<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Legal\EntityClock;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\Profile\Statement;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Status\MissingFacts;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * A duty that somebody adds, beside the ones the rules find.
 *
 * It is one of two things. Either an approved rule describes it, and then it goes by that rule's
 * name and period, which is what makes it and the one the rule finds a single record. Or no rule
 * does, and then it goes by the name it is given.
 *
 * Neither is a second way for the platform to find what is owed. It applies because a person says
 * so, with their reason beside it, and it says so wherever it is read.
 */
final readonly class DutiesByHand
{
    public const LONGEST_TITLE = 200;

    public const LONGEST_BASIS = 2000;

    /** How far back a period is offered, and how many that have not begun. An older one can still be named. */
    private const MONTHS_BACK = 12;

    private const AHEAD = 2;

    private const MOST_PERIODS = 16;

    public function __construct(
        private ObligationRegistry $registry,
        private DeadlineResolver $deadlines,
        private RulesInForce $rules,
        private EntityClock $clock,
    ) {}

    /**
     * What the rules of the places a company is in describe, for whoever adds a duty to choose from.
     *
     * A duty that begins with an event is left out and counted: it follows from the record of that
     * event, and one typed beside it would be a second. A place that is switched off offers nothing of
     * its rules and is named with that. A duty can still be written down there by its own name.
     *
     * @return list<array{place: Jurisdiction, is_switched_off: bool, duties: list<array{rule: LegalRule, topic: string, periods: list<array{key: string, from: ?string, to: ?string, on_record: ?int}>}>, from_events: int, unsettled: list<array{rule_id: int, title: string, title_ar: string}>}>
     */
    public function offered(LegalEntity $entity, CarbonImmutable $today): array
    {
        $here = LegalObligation::query()
            ->where('legal_entity_id', $entity->id)->where('trigger_key', '')
            ->get(['id', 'jurisdiction_id', 'obligation_key', 'period_key'])
            ->keyBy(static fn (LegalObligation $row): string => self::placed((int) $row->jurisdiction_id, (string) $row->obligation_key, (string) $row->period_key));
        $cycles = new FilingCycles($entity, $this->rules);
        $offered = [];
        $switchedOff = array_fill_keys(Jurisdiction::idsSwitchedOff(), true);

        foreach (EntityJurisdictions::on($entity, $today->toDateString()) as $place) {
            $isOff = isset($switchedOff[(int) $place->id]);
            $settled = $isOff
                ? ['governing' => [], 'ambiguous' => []]
                : $this->rules->governingOn((int) $place->id, $today->toDateString(), [...ObligationEngine::OBLIGATION_KINDS, ...ObligationEngine::EVENT_KINDS]);
            [$duties, $fromEvents] = [[], 0];

            foreach ($settled['governing'] as [$rule, $version]) {
                if (in_array($rule->kind, ObligationEngine::EVENT_KINDS, true)) {
                    $fromEvents++;

                    continue;
                }

                $pack = self::packOf($version);
                $key = ObligationEngine::keyFor($pack, $rule);

                // Two rules that ask for one filing are one duty, whichever of them is read first.
                $duties[$key] ??= ['rule' => $rule, 'topic' => (string) $pack->topic, 'periods' => array_map(
                    static fn (ObligationPeriod $period): array => [
                        'key' => $period->key, 'from' => $period->start?->toDateString(), 'to' => $period->end?->toDateString(),
                        'on_record' => ($found = $here->get(self::placed((int) $place->id, $key, $period->key))) === null ? null : (int) $found->id,
                    ],
                    self::periodsOf($rule, $version, (int) $place->id, $cycles, $today),
                )];
            }

            $offered[] = [
                'place' => $place, 'is_switched_off' => $isOff, 'duties' => array_values($duties), 'from_events' => $fromEvents,
                'unsettled' => array_map(static fn (array $clash): array => array_intersect_key($clash, ['rule_id' => 1, 'title' => 1, 'title_ar' => 1]), $settled['ambiguous']),
            ];
        }

        return $offered;
    }

    /**
     * Add one. The company has been looked up through the reader's scope by whoever calls, and whoever
     * calls writes it on the trail.
     *
     * @param  array<string, mixed>  $said  `legal_rule_id` and `period`, or `jurisdiction_id`, `topic`, `title` and `title_ar`
     *                                      with perhaps a date and the paper that states it; and always a `basis`
     * @param  string  $origin  `LegalObligation::MANUAL`, or `IMPORTED` for a row of a list the company keeps
     * @param  ?LegalDocument  $list  that list, once it is among the company's papers. It states what its rows say.
     * @return array{0: ?LegalObligation, 1: list<string>} the duty, and what is wrong with what was said. With
     *                                                     `already_recorded:duty` the duty given back is the one that is there.
     */
    public function add(LegalEntity $entity, array $said, User $by, string $origin = LegalObligation::MANUAL, ?LegalDocument $list = null): array
    {
        $said = array_map(static fn (mixed $one): mixed => is_string($one) ? trim($one) : $one, $said);
        $basis = (string) ($said['basis'] ?? '');

        [$identity, $duty, $wrong] = self::isGiven($said['legal_rule_id'] ?? null)
            ? $this->ofARule($entity, $said)
            : $this->ofItsOwn($entity, $said, $origin === LegalObligation::IMPORTED, $list);

        $wrong = [
            ...$wrong,
            ...($basis === '' ? ['missing:basis'] : []),
            ...(mb_strlen($basis) > self::LONGEST_BASIS ? ['too_long:basis'] : []),
        ];

        if ($wrong !== []) {
            return [null, $wrong];
        }

        [$row, $isNew] = $this->registry->bring(
            ['legal_entity_id' => (int) $entity->id, ...$identity],
            ['origin' => $origin, 'manual_provenance' => $basis, ...$duty],
            $by,
        );

        return [$row, $isNew ? [] : ['already_recorded:duty']];
    }

    /**
     * One a rule describes, for one of its periods, under the version that was the law in it.
     *
     * Its date is the one the rule's own dating rule gives, and nobody types another.
     *
     * @param  array<string, mixed>  $said
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: list<string>}
     */
    private function ofARule(LegalEntity $entity, array $said): array
    {
        $rule = is_numeric($said['legal_rule_id']) ? LegalRule::query()->with('pack')->find((int) $said['legal_rule_id']) : null;
        $name = (string) ($said['period'] ?? '');

        if (! $rule instanceof LegalRule || ! $rule->pack instanceof CountryPack) {
            return [[], [], ['unknown:legal_rule_id']];
        }

        if (! in_array($rule->kind, ObligationEngine::OBLIGATION_KINDS, true)) {
            return [[], [], [in_array($rule->kind, ObligationEngine::EVENT_KINDS, true) ? 'begins_with_an_event:legal_rule_id' : 'unknown:legal_rule_id']];
        }

        $place = $rule->pack->jurisdiction()->firstOrFail();

        if ($place->switchedOffWith() !== null) {
            return [[], [], [NotWorkedOut::SWITCHED_OFF.':legal_rule_id']];
        }

        $today = $this->clock->today($entity);
        $day = in_array($name, ['', ObligationPeriod::ONCE], true) ? $today : ObligationPeriod::dayIn($name, $entity);

        if ($day === null) {
            return [[], [], ['no_such_period:period']];
        }

        $place = $rule->pack->jurisdiction()->firstOrFail();
        [$period, $version, $wrong] = $this->lawOf($rule, (int) $place->id, new FilingCycles($entity, $this->rules), $day, $today);

        // A period goes by its name or by any day of it, which is what a spreadsheet makes of `2026-12`.
        // One owed a single time has none to name.
        if ($wrong === [] && $period !== null && ! in_array($period->key, [$name, $name === '' ? ObligationPeriod::ONCE : $name], true) && ! Statement::isDate($name)) {
            $wrong = [$name === '' ? 'missing:period' : 'no_such_period:period'];
        }

        if ($wrong !== [] || $period === null || ! $version instanceof LegalRuleVersion) {
            return [[], [], $wrong !== [] ? $wrong : [FilingCycles::NO_PERIOD.':period']];
        }

        $says = (array) $version->outcome;
        $recurrence = ObligationPeriod::recurrenceFor((string) ObligationEngine::frequencyOf($rule->kind, $says), $period);
        $deadline = $rule->kind === RuleOutcome::FILING_REQUIREMENT
            ? $this->deadlines->resolve($entity, $place, $rule, $says, $period, self::readOn($period, $today))
            : Deadline::none(MissingFacts::RUNS_ON);

        $wrong = match (true) {
            self::isGiven($said['legal_document_id'] ?? null) => ['follows_from_the_rule:legal_document_id'],
            self::isGiven($said['due_on'] ?? null) && $said['due_on'] !== $deadline->on?->toDateString() => ['follows_from_the_rule:due_on'],
            default => [],
        };

        return [
            [
                'jurisdiction_id' => (int) $place->id,
                'obligation_key' => ObligationEngine::keyFor($rule->pack, $rule),
                'period_key' => $period->key,
                'trigger_key' => '',
            ],
            [
                'topic' => (string) $rule->pack->topic,
                'legal_rule_id' => (int) $rule->id,
                'recurrence' => ObligationPeriod::recurrenceIsKnown($recurrence) ? $recurrence : 'conditional',
                'period_start' => $period->start?->toDateString(),
                'period_end' => $period->end?->toDateString(),
                'applicability_reason' => [
                    'deadline' => $deadline->absent,
                    ...($period->cycle === null ? [] : [LegalObligation::PERIOD_GIVEN => $period->cycle->toArray()]),
                ],
                ...$deadline->columns(),
            ],
            $wrong,
        ];
    }

    /**
     * One that no rule describes, by the name it is given.
     *
     * The same name in the same place for the same day is one duty, however its letters and its
     * spaces were typed. A date is taken only with the paper that states it, which for a row of a
     * list is the list where the row names no other.
     *
     * @param  array<string, mixed>  $said
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: list<string>}
     */
    private function ofItsOwn(LegalEntity $entity, array $said, bool $isListed, ?LegalDocument $list): array
    {
        [$title, $arabic, $due] = [(string) ($said['title'] ?? ''), (string) ($said['title_ar'] ?? ''), (string) ($said['due_on'] ?? '')];
        // A name given in Arabic alone is its name in both, until somebody writes the other.
        [$title, $arabic] = $title === '' ? [$arabic, ''] : [$title, $arabic];
        $place = is_numeric($said['jurisdiction_id'] ?? null) ? Jurisdiction::query()->find((int) $said['jurisdiction_id']) : null;
        $paper = is_numeric($said['legal_document_id'] ?? null)
            ? LegalDocument::query()->openToWhoeverAsks()->where('legal_entity_id', $entity->id)->where('state', LegalDocument::ACTIVE)->find((int) $said['legal_document_id'])
            : null;
        $topic = (string) ($said['topic'] ?? '');

        $problems = array_values(array_filter([
            match (true) {
                $place instanceof Jurisdiction => null,
                self::isGiven($said['jurisdiction_id'] ?? null) => 'unknown:jurisdiction_id',
                default => 'missing:jurisdiction_id',
            },
            match (true) {
                in_array($topic, CountryPack::TOPICS, true) => null,
                $topic === '' => 'missing:topic',
                default => 'not_on_the_list:topic',
            },
            $title === '' ? 'missing:title' : null,
            mb_strlen($title) > self::LONGEST_TITLE ? 'too_long:title' : null,
            mb_strlen($arabic) > self::LONGEST_TITLE ? 'too_long:title_ar' : null,
            match (true) {
                $due === '' => $paper instanceof LegalDocument ? 'states_a_date:due_on' : null,
                ! Statement::isDate($due) => 'not_a_date:due_on',
                default => null,
            },
            match (true) {
                $paper instanceof LegalDocument => null,
                self::isGiven($said['legal_document_id'] ?? null) => 'unknown:legal_document_id',
                $due !== '' && ! $isListed => 'needs_the_paper:legal_document_id',
                default => null,
            },
        ]));

        if ($problems !== [] || ! $place instanceof Jurisdiction) {
            return [[], [], $problems];
        }

        // A list that is only being looked at is not on file yet, and a date has nothing to rest on
        // until it is. The day is in the identity all the same, so two rows for two days stay two.
        $statedBy = $due === '' ? null : ($paper ?? $list);

        return [
            [
                'jurisdiction_id' => (int) $place->id,
                'obligation_key' => LegalObligation::OWN_NAME.substr(hash('sha256', self::plain($title)), 0, 32),
                'period_key' => ObligationPeriod::ONCE,
                'trigger_key' => $due === '' ? '' : 'due:'.$due,
            ],
            [
                'topic' => $topic,
                'manual_title' => $title,
                'manual_title_ar' => $arabic === '' ? null : $arabic,
                'recurrence' => 'one_off',
                'applicability_reason' => $due === '' ? ['deadline' => MissingFacts::NOBODY_GAVE_ONE] : [],
                'due_on' => $statedBy === null ? null : $due,
                'due_timezone' => $statedBy === null ? null : $this->clock->zoneIn($place)['zone'],
                'due_document_id' => $statedBy?->id,
            ],
            [],
        ];
    }

    /**
     * The period of a rule that a day falls in, and the version that was the law in it.
     *
     * A period that is over is read as its last day was, one that has not begun as its first will be.
     *
     * @return array{0: ?ObligationPeriod, 1: ?LegalRuleVersion, 2: list<string>}
     */
    private function lawOf(LegalRule $rule, int $place, FilingCycles $cycles, CarbonImmutable $day, CarbonImmutable $today): array
    {
        [$version, $wrong] = $this->versionOn($rule, $day);
        [$period, $whyNone] = self::periodUnder($rule, $version, $place, $cycles, $day);

        // A rule can begin part of the way through a period. Its first day is then before the rule.
        if ($period === null && $version === null && $day->lessThan($today)) {
            [$version, $wrong] = $this->versionOn($rule, $today);
            [$period, $whyNone] = self::periodUnder($rule, $version, $place, $cycles, $day);
        }

        if ($period === null) {
            return [null, null, $wrong !== [] ? $wrong : [$whyNone.':period']];
        }

        $readOn = self::readOn($period, $today);
        [$version, $wrong] = $this->versionOn($rule, $readOn);
        [$period, $whyNone] = self::periodUnder($rule, $version, $place, $cycles, $day, $readOn);

        return [$period, $version, $wrong !== [] || $period !== null ? $wrong : [$whyNone.':period']];
    }

    /** @return array{0: ?LegalRuleVersion, 1: list<string>} */
    private function versionOn(LegalRule $rule, CarbonImmutable $day): array
    {
        $settled = $this->rules->ofRule($rule, $day->toDateString());
        $version = $settled['governing'][0][1] ?? null;

        return [$version, match (true) {
            $settled['ambiguous'] !== [] => ['not_settled:legal_rule_id'],
            $version === null => ['not_in_force_then:period'],
            default => [],
        }];
    }

    /** @return array{0: ?ObligationPeriod, 1: ?string} the period that holds a day, or null with the reason there is none */
    private static function periodUnder(
        LegalRule $rule, ?LegalRuleVersion $version, int $place, FilingCycles $cycles, CarbonImmutable $day, ?CarbonImmutable $readOn = null,
    ): array {
        return $version === null
            ? [null, FilingCycles::NO_PERIOD]
            : $cycles->periodOf($rule, (array) $version->outcome, $place, $day, $readOn);
    }

    /** The day a period is read on: today while it runs, and the nearest day of it otherwise. */
    private static function readOn(ObligationPeriod $period, CarbonImmutable $today): CarbonImmutable
    {
        return match (true) {
            $period->end !== null && $period->end->toDateString() < $today->toDateString() => CarbonImmutable::parse($period->end->toDateString()),
            $period->start !== null && $period->start->toDateString() > $today->toDateString() => CarbonImmutable::parse($period->start->toDateString()),
            default => $today,
        };
    }

    /**
     * The periods of a rule somebody is likely to mean, the latest first.
     *
     * @return list<ObligationPeriod>
     */
    private static function periodsOf(LegalRule $rule, LegalRuleVersion $version, int $place, FilingCycles $cycles, CarbonImmutable $today): array
    {
        $on = static fn (CarbonImmutable $day): ?ObligationPeriod => self::periodUnder($rule, $version, $place, $cycles, $day)[0];
        $now = $on($today);

        if ($now === null || $now->start === null || $now->end === null) {
            return $now === null ? [] : [$now];
        }

        [$ahead, $behind] = [[], []];

        for ($next = $now; count($ahead) < self::AHEAD; $ahead[] = $next) {
            $next = $on($next->end->addDay());

            if ($next?->end === null || ($version->effective_to !== null && $next->start->toDateString() > $version->effective_to->toDateString())) {
                break;
            }
        }

        for ($before = $now; count($behind) < self::MOST_PERIODS - self::AHEAD - 1; $behind[] = $before) {
            $before = $on($before->start->subDay());

            // Only those this version was the law in, and last year's whatever its length.
            if ($before?->start === null || $before->end->toDateString() < $version->effective_from->toDateString()
                || ($behind !== [] && $before->end->lessThan($today->subMonths(self::MONTHS_BACK)))) {
                break;
            }
        }

        return [...array_reverse($ahead), $now, ...$behind];
    }

    private static function packOf(LegalRuleVersion $version): CountryPack
    {
        return $version->packVersion->pack;
    }

    private static function placed(int $place, string $key, string $period): string
    {
        return $place.'|'.$key.'|'.$period;
    }

    private static function isGiven(mixed $said): bool
    {
        return $said !== null && $said !== '';
    }

    /** A name as it is compared: without vowel signs and forms of alif, in small letters, with single spaces. */
    private static function plain(string $said): string
    {
        $said = (string) preg_replace(['/[\x{064B}-\x{0652}\x{0670}\x{0640}]/u', '/[أإآٱ]/u'], ['', 'ا'], $said);

        return mb_strtolower(Str::squish($said));
    }
}
