<?php

declare(strict_types=1);

namespace App\Domain\Legal\Governance;

use App\Domain\Legal\FactField;
use App\Domain\Legal\Obligations\EntityVerdict;
use App\Domain\Legal\Profile\OwnershipRegister;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalGovernanceAct;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * What a recorded meeting comes to: who stood there, for how much of the company, and whether that
 * was enough.
 *
 * The share represented is read from the ownership register on the day of the meeting. Whether it
 * made a quorum is a question about the law of the place, so it is answered from an approved rule
 * or it is not answered: a meeting with everybody in the room still reads as unknown where no rule
 * says how many it takes.
 */
final readonly class Meeting
{
    public const UNKNOWN = 'unknown';

    public const RECORDED = 'recorded';

    public const MET = 'met';

    public const NOT_MET = 'not_met';

    /** Why one of the answers is not known, each with a sentence of its own. */
    public const REASONS = [
        'no_date', 'nobody_recorded', 'no_owners_recorded', 'several_classes', 'not_held_that_day',
        'owners_over_one_hundred', 'no_jurisdiction', 'no_rule', 'rules_conflict', 'not_enough_recorded',
        'the_rule_is_silent', 'no_notice_rule', 'no_notice_date',
    ];

    public function __construct(private RulesInForce $rules) {}

    /**
     * @return array{
     *     held_on: ?string, notice_on: ?string, notice_days: ?int, agenda: list<string>,
     *     attendance: list<array{holding: ?LegalEntityFact, name: ?string, represented_by: ?string, percentage: ?string}>,
     *     represented: array{state: string, because: ?string, percentage: ?string},
     *     quorum: array{state: string, because: ?string, needed: ?string, rule_version_id: ?int},
     *     notice: array{state: string, because: ?string, needed: ?int},
     * }
     */
    public function of(LegalGovernanceAct $act, LegalEntity $entity): array
    {
        $said = is_array($act->particulars) ? $act->particulars : [];
        $on = $act->decided_on?->toDateString();
        $noticeOn = ActField::dateIn($said, 'notice_on');
        $noticeDays = $on === null || $noticeOn === null
            ? null
            : (int) CarbonImmutable::parse($noticeOn)->diffInDays(CarbonImmutable::parse($on));

        $attendance = self::attendance((int) $entity->id, $said['attendance'] ?? [], $on);
        $represented = self::represented((int) $entity->id, $attendance, $on);
        [$rule, $because] = $on === null ? [null, 'no_date'] : $this->ruleFor($entity, $act, $on);

        return [
            'held_on' => $on,
            'notice_on' => $noticeOn,
            'notice_days' => $noticeDays,
            'agenda' => is_array($said['agenda'] ?? null) ? array_values($said['agenda']) : [],
            'attendance' => $attendance,
            'represented' => $represented,
            'quorum' => self::quorum($represented, $rule, $because),
            'notice' => self::notice($noticeDays, $rule, $because),
        ];
    }

    /**
     * Each person who stood there, and the share of the company behind them that day.
     *
     * @return list<array{holding: ?LegalEntityFact, name: ?string, represented_by: ?string, percentage: ?string}>
     */
    private static function attendance(int $entityId, mixed $rows, ?string $on): array
    {
        return array_map(static function (array $row) use ($entityId, $on): array {
            $holding = isset($row['holding_id']) ? self::asItIsNow($entityId, (int) $row['holding_id']) : null;
            $held = $holding !== null && $on !== null && self::heldOn($holding, $on);

            return [
                'holding' => $holding,
                'name' => $row['name'] ?? null,
                'represented_by' => ($row['represented_by'] ?? '') === '' ? null : $row['represented_by'],
                'percentage' => $held
                    ? (string) FactField::decimal($holding->value['percentage'] ?? null)?->strippedOfTrailingZeros()
                    : null,
            ];
        }, is_array($rows) ? array_values($rows) : []);
    }

    /**
     * The holding a signed minute names, as the register has it today.
     *
     * The minute is frozen and a register is corrected. A row found to be wrong was never true, so
     * what stood at the meeting is what replaced it, and not the mistake.
     */
    private static function asItIsNow(int $entityId, int $id): ?LegalEntityFact
    {
        $seen = [];

        do {
            $seen[$id] = true;
            $row = LegalEntityFact::query()->where('legal_entity_id', $entityId)->whereKey($id)->first();
            $id = $row?->withdrawn_at === null ? null : $row->superseded_by_id;
        } while ($id !== null && ! isset($seen[(int) $id]));

        return $row;
    }

    private static function heldOn(LegalEntityFact $row, string $day): bool
    {
        return $row->withdrawn_at === null
            && ! $row->isProposal()
            && $row->effective_from->toDateString() <= $day
            && ($row->effective_to === null || $row->effective_to->toDateString() >= $day);
    }

    /**
     * How much of the company was in the room.
     *
     * @param  list<array{holding: ?LegalEntityFact, percentage: ?string}>  $attendance
     * @return array{state: string, because: ?string, percentage: ?string}
     */
    private static function represented(int $entityId, array $attendance, ?string $on): array
    {
        $unknown = static fn (string $why): array => ['state' => self::UNKNOWN, 'because' => $why, 'percentage' => null];

        if ($on === null) {
            return $unknown('no_date');
        }

        $register = OwnershipRegister::on($entityId, $on);
        $shares = array_column(array_filter($attendance, static fn (array $row): bool => $row['holding'] !== null), 'percentage');

        return match (true) {
            $attendance === [] => $unknown('nobody_recorded'),
            $register['classes'] === [] => $unknown('no_owners_recorded'),
            $register['state'] === OwnershipRegister::OVER => $unknown('owners_over_one_hundred'),
            // A part of one class is not a part of the company where there are two, and how each
            // class votes is in its articles and not here.
            count($register['classes']) > 1 => $unknown('several_classes'),
            in_array(null, $shares, true) => $unknown('not_held_that_day'),
            default => ['state' => self::RECORDED, 'because' => null, 'percentage' => (string) array_reduce(
                $shares,
                static fn (BigDecimal $sum, string $share): BigDecimal => $sum->plus($share),
                BigDecimal::zero(),
            )->strippedOfTrailingZeros()],
        };
    }

    /**
     * The one approved rule that says how many it takes, or why there is none to go by.
     *
     * The company's own registry is asked first and then what stands above it, because a free zone
     * may have a rule of its own and most have none.
     *
     * @return array{0: ?LegalRuleVersion, 1: ?string}
     */
    private function ruleFor(LegalEntity $entity, LegalGovernanceAct $act, string $on): array
    {
        if ($entity->jurisdiction === null) {
            return [null, 'no_jurisdiction'];
        }

        foreach ($entity->jurisdiction->lineage() as $place) {
            ['governing' => $governing, 'ambiguous' => $ambiguous] = $this->rules->governingOn(
                (int) $place->id, $on, [RuleOutcome::MEETING_QUORUM],
            );

            if ($ambiguous !== []) {
                return [null, 'rules_conflict'];
            }

            $applies = [];

            foreach ($governing as [, $version]) {
                if (! in_array($version->outcome['body'] ?? null, [null, $act->decided_by_body], true)) {
                    continue;
                }

                $verdict = EntityVerdict::of($entity, $version, $on);

                if ($verdict->isUnknown()) {
                    return [null, 'not_enough_recorded'];
                }

                if ($verdict->isYes()) {
                    $applies[] = $version;
                }
            }

            if ($applies !== []) {
                return count($applies) === 1 ? [$applies[0], null] : [null, 'rules_conflict'];
            }
        }

        return [null, 'no_rule'];
    }

    /**
     * @param  array{percentage: ?string, because: ?string}  $represented
     * @return array{state: string, because: ?string, needed: ?string, rule_version_id: ?int}
     */
    private static function quorum(array $represented, ?LegalRuleVersion $rule, ?string $because): array
    {
        $needed = FactField::decimal($rule?->outcome['share'] ?? null);

        if ($rule === null || $needed === null) {
            return ['state' => self::UNKNOWN, 'because' => $because ?? 'no_rule', 'needed' => null, 'rule_version_id' => null];
        }

        $there = $represented['percentage'];

        return [
            'state' => match (true) {
                $there === null => self::UNKNOWN,
                $needed->isLessThanOrEqualTo($there) => self::MET,
                default => self::NOT_MET,
            },
            'because' => $represented['because'],
            'needed' => (string) $needed->strippedOfTrailingZeros(),
            'rule_version_id' => (int) $rule->id,
        ];
    }

    /** @return array{state: string, because: ?string, needed: ?int} */
    private static function notice(?int $given, ?LegalRuleVersion $rule, ?string $because): array
    {
        $needed = $rule?->outcome['notice_days'] ?? null;

        return match (true) {
            // The one rule answers both questions. Where there is none, each is told what it asked.
            $rule === null => ['state' => self::UNKNOWN, 'because' => $because === 'no_rule' ? 'no_notice_rule' : $because, 'needed' => null],
            $needed === null => ['state' => self::UNKNOWN, 'because' => 'the_rule_is_silent', 'needed' => null],
            $given === null => ['state' => self::UNKNOWN, 'because' => 'no_notice_date', 'needed' => (int) $needed],
            default => ['state' => $given >= (int) $needed ? self::MET : self::NOT_MET, 'because' => null, 'needed' => (int) $needed],
        };
    }
}
