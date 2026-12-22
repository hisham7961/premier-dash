<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Domain\Legal\FactField;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\LegalFactKey;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityFact;
use App\Models\User;
use Brick\Math\BigDecimal;

/**
 * Part of a company passing from one holder to another, as one thing that happened on one day.
 *
 * The writer says who gave, who received, how much and since when. What each of them holds
 * afterwards is worked out here, exactly, so the class comes to what it came to before. Both earlier
 * rows stay, closed the day before, and the register of any day before the transfer still reads as
 * it did.
 *
 * This moves rows in a register this platform keeps. It moves no shares: that is done by whoever the
 * law says does it, and the decision it cites carries their proof or does not.
 */
final class ShareTransfers
{
    /** The decisions a holding can move by. */
    public const DECISIONS = [GovernanceActKind::SHARE_TRANSFER, GovernanceActKind::REORGANISATION];

    public function __construct(
        private readonly FactRegister $facts,
        private readonly ChangeLog $changes = new ChangeLog,
    ) {}

    /**
     * @param  int  $giving  the holding it comes out of
     * @param  mixed  $percentage  how much of the class passes, in points of the whole class
     * @param  array<string, mixed>  $receiving  a holding on record by `holding_id`, or who the new
     *                                           holder is
     * @return array{0: ?array{gave: LegalEntityFact, kept: ?LegalEntityFact, received: LegalEntityFact}, 1: list<string>}
     */
    public function move(int $entityId, int $giving, mixed $percentage, array $receiving, Statement $said, User $by): array
    {
        $entity = $this->facts->entity($entityId);

        if ($entity === null) {
            return [null, ['unknown:legal_entity']];
        }

        $problems = [
            ...$this->saidProblems($entityId, $said),
            ...$this->amountProblems($percentage),
            ...$this->receiverProblems($entity, $receiving, $by),
        ];

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        // A transfer happened or it did not. One recorded wrongly is taken back row by row.
        $said = new Statement(
            $said->effectiveOn, $said->provenance, $said->sourceNote, $said->evidenceDocumentId, $said->causedByActId,
            dateField: $said->dateField,
        );

        return $this->facts->alone(
            $entity,
            fn (LegalEntity $entity): array => $this->write($entity, $giving, BigDecimal::of((string) $percentage), $receiving, $said, $by),
        );
    }

    /** @return array{0: ?array{gave: LegalEntityFact, kept: ?LegalEntityFact, received: LegalEntityFact}, 1: list<string>} */
    private function write(LegalEntity $entity, int $giving, BigDecimal $passing, array $receiving, Statement $said, User $by): array
    {
        $giver = $this->facts->find((int) $entity->id, $giving);
        $problems = $this->holdingProblems($giver, $said, 'from');

        if ($giver === null || $problems !== []) {
            return [null, $problems];
        }

        $held = self::percentage($giver);

        if ($passing->isGreaterThan($held)) {
            return [null, ['more_than_they_hold:percentage']];
        }

        [$before, $problems] = $this->receiverOnRecord($entity, $giver, $receiving, $said);

        if ($problems !== []) {
            return [null, $problems];
        }

        $left = $held->minus($passing);
        $kept = $left->isZero() ? null : $this->facts->insert(
            $entity, LegalFactKey::SHAREHOLDER, ['percentage' => self::plain($left)] + $giver->value, $said, $by,
        );
        $received = $this->facts->insert(
            $entity,
            LegalFactKey::SHAREHOLDER,
            $before === null
                ? self::newHolding($receiving, $giver, $passing)
                : ['percentage' => self::plain(self::percentage($before)->plus($passing))] + $before->value,
            $said,
            $by,
        );

        if ($before !== null) {
            $this->facts->close($before, $received, $said, $by);
        }

        // Where nothing is left, what follows the giver's holding is the holding it became.
        $this->facts->close($giver, $kept ?? $received, $said, $by);
        $this->changes->write(
            $entity, LegalEntityChange::OWNERSHIP, (int) $received->id, LegalFactKey::SHAREHOLDER,
            LegalEntityChange::REPLACED, $said, $by, material: true,
        );

        return [['gave' => $giver->refresh(), 'kept' => $kept, 'received' => $received], []];
    }

    /** @return list<string> */
    private function saidProblems(int $entityId, Statement $said): array
    {
        return [
            ...$said->problemsFor($entityId, self::DECISIONS),
            ...(in_array($said->provenance, Statement::BY_A_PERSON, true) ? [] : ['not_recordable_by_a_person:provenance']),
            ...($said->causedByActId === null ? ['missing:caused_by_act_id'] : []),
            ...($said->evidenceDocumentId === null ? ['missing:evidence_document_id'] : []),
        ];
    }

    /** @return list<string> */
    private function amountProblems(mixed $percentage): array
    {
        if ($percentage === null || $percentage === '') {
            return ['missing:percentage'];
        }

        $problem = FactField::problemOfType(FactField::PERCENTAGE, $percentage)
            ?? (FactField::decimal($percentage)?->isPositive() === true ? null : 'out_of_range');

        return $problem === null ? [] : [$problem.':percentage'];
    }

    /**
     * What is wrong with how the receiver is named, before anything on record is looked at.
     *
     * @param  array<string, mixed>  $receiving
     * @return list<string>
     */
    private function receiverProblems(LegalEntity $entity, array $receiving, User $by): array
    {
        if ($receiving === []) {
            return ['missing:to'];
        }

        if (array_key_exists('holding_id', $receiving)) {
            return is_int($receiving['holding_id']) && count($receiving) === 1 ? [] : ['not_a_reference:to.holding_id'];
        }

        // Read off the giver and the amount, so a second word on either is refused.
        $said = array_diff_key($receiving, ['percentage' => true, 'share_class' => true]);
        $problems = [
            ...LegalFactKey::problemsWith(LegalFactKey::SHAREHOLDER, ['percentage' => '1'] + $said),
            ...array_map(static fn (string $field): string => 'unexpected:'.$field, array_keys(array_diff_key($receiving, $said))),
        ];

        return array_map(
            static fn (string $problem): string => str_replace(':', ':to.', $problem),
            $problems === []
                ? $this->facts->referenceProblems($entity, LegalFactKey::SHAREHOLDER, FactField::written(LegalFactKey::SHAREHOLDER, $said), $by)
                : $problems,
        );
    }

    /**
     * Whether a holding is there to be moved on that day.
     *
     * @return list<string>
     */
    private function holdingProblems(?LegalEntityFact $row, Statement $said, string $field): array
    {
        return match (true) {
            $row === null, $row->fact_key !== LegalFactKey::SHAREHOLDER, $row->isProposal() => ['unknown:'.$field],
            $row->withdrawn_at !== null, $row->superseded_by_id !== null => ['already_replaced:'.$field],
            $row->effective_to !== null => ['no_longer_held:'.$field],
            $row->effective_from->toDateString() >= $said->effectiveOn => ['dated_on_or_before_what_it_replaces:'.$said->dateField],
            default => [],
        };
    }

    /**
     * The holding the receiver already has in this class, if any, and why it cannot be added to.
     *
     * Found where it was not named, because a second row for one holder reads as two holders.
     *
     * @param  array<string, mixed>  $receiving
     * @return array{0: ?LegalEntityFact, 1: list<string>}
     */
    private function receiverOnRecord(LegalEntity $entity, LegalEntityFact $giver, array $receiving, Statement $said): array
    {
        $named = isset($receiving['holding_id']);
        $row = $named
            ? $this->facts->find((int) $entity->id, (int) $receiving['holding_id'])
            : LegalEntityFact::query()
                ->where('legal_entity_id', $entity->id)->ofKind(LegalFactKey::SHAREHOLDER)
                ->authoritative()->current()->whereNull('withdrawn_at')->whereNull('effective_to')
                ->orderBy('id')->get()
                ->first(static fn (LegalEntityFact $held): bool => self::isTheSameHolder($held->value ?? [], $receiving)
                    && OwnershipRegister::classOf($held->value ?? []) === OwnershipRegister::classOf($giver->value ?? []));

        if ($row === null) {
            return [null, $named ? ['unknown:to.holding_id'] : []];
        }

        if ($row->is($giver)) {
            return [null, ['the_same_holder:to']];
        }

        if (OwnershipRegister::classOf($row->value ?? []) !== OwnershipRegister::classOf($giver->value ?? [])) {
            return [null, ['another_class:to']];
        }

        return [$row, $this->holdingProblems($row, $said, 'to')];
    }

    /**
     * Whether two descriptions are of one holder.
     *
     * By the company they are, then by the number they carry. By name only where neither carries
     * one: two people share a name more often than anybody expects.
     *
     * @param  array<string, mixed>  $one
     * @param  array<string, mixed>  $other
     */
    private static function isTheSameHolder(array $one, array $other): bool
    {
        foreach (['holder_entity_id', 'identifier', 'name'] as $field) {
            $here = mb_strtolower(trim((string) ($one[$field] ?? '')));
            $there = mb_strtolower(trim((string) ($other[$field] ?? '')));

            if ($here !== '' || $there !== '') {
                return $here === $there;
            }
        }

        return false;
    }

    /** @return array<string, mixed> */
    private static function newHolding(array $receiving, LegalEntityFact $giver, BigDecimal $passing): array
    {
        $class = $giver->value['share_class'] ?? null;

        return FactField::written(LegalFactKey::SHAREHOLDER, [
            ...$receiving,
            'percentage' => self::plain($passing),
            ...($class === null || $class === '' ? [] : ['share_class' => $class]),
        ]);
    }

    private static function percentage(LegalEntityFact $row): BigDecimal
    {
        return FactField::decimal($row->value['percentage'] ?? null) ?? BigDecimal::zero();
    }

    private static function plain(BigDecimal $figure): string
    {
        return (string) $figure->strippedOfTrailingZeros();
    }
}
