<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Access\AuditLogger;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\IntercompanyLink;
use App\Models\IntercompanyRelationship;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Asking for two of the owner's entities to be read together, allowing it, and taking it back.
 *
 * It opens nothing by itself: {@see TwoSides} still asks each reader for both entities. It merges no
 * figures, and it says nothing about consolidating accounts.
 */
final readonly class IntercompanyRelationships
{
    public function __construct(private TwoSides $sides, private ApprovalGate $approvals, private AuditLogger $audit) {}

    /** @return array<string, mixed> */
    public static function payload(IntercompanyRelationship $row): array
    {
        return [
            'operation' => ApprovalOperation::INTERCOMPANY_RELATE,
            'relationship_id' => (int) $row->id,
            'legal_entity_ids' => [(int) $row->legal_entity_id, (int) $row->counterparty_legal_entity_id],
            'purpose' => $row->purpose,
        ];
    }

    /** @return array{0: IntercompanyRelationship|null, 1: Approval|null, 2: list<string>} */
    public function request(int $one, int $other, string $purpose, User $by): array
    {
        $both = $one !== $other && $this->sides->held($one) !== null && $this->sides->held($other) !== null;
        $standing = $both ? $this->sides->between($one, $other)?->state : null;

        $problems = array_keys(array_filter([
            'choose_two_entities_you_hold' => ! $both,
            'say_what_it_is_for' => trim($purpose) === '',
            'the_two_are_already_linked' => $standing === CrossBorderVocabulary::RELATIONSHIP_IN_FORCE,
            'a_request_is_already_waiting' => $standing === CrossBorderVocabulary::RELATIONSHIP_REQUESTED,
        ]));

        if ($problems !== []) {
            return [null, null, $problems];
        }

        return DB::transaction(function () use ($one, $other, $purpose, $by): array {
            $row = IntercompanyRelationship::query()->create([
                'legal_entity_id' => min($one, $other),
                'counterparty_legal_entity_id' => max($one, $other),
                'state' => CrossBorderVocabulary::RELATIONSHIP_REQUESTED,
                'purpose' => trim($purpose),
                'requested_by' => (int) $by->id,
            ]);

            [$approval, $problems] = $this->approvals->request(
                ApprovalOperation::INTERCOMPANY_RELATE,
                $by,
                self::payload($row),
                legalEntityId: (int) $row->legal_entity_id,
                subjectType: IntercompanyRelationship::class,
                subjectId: (int) $row->id,
                idempotencyKey: 'intercompany:'.$row->id,
            );

            if (! $approval instanceof Approval) {
                $row->delete();

                return [null, null, $problems];
            }

            $this->say('requested', $row, $by);

            return [$row, $approval, []];
        });
    }

    /** @return array{0: IntercompanyRelationship|null, 1: list<string>} */
    public function approve(IntercompanyRelationship $row, int $approvalId, User $by): array
    {
        if ($row->state !== CrossBorderVocabulary::RELATIONSHIP_REQUESTED) {
            return [null, ['this_is_not_waiting_for_an_answer']];
        }

        return DB::transaction(function () use ($row, $approvalId, $by): array {
            [$approval, $refused] = $this->approvals->consume(ApprovalOperation::INTERCOMPANY_RELATE, $approvalId, $by, self::payload($row), 'intercompany:'.$row->id);

            if (! $approval instanceof Approval) {
                return [null, $refused];
            }

            $row->forceFill([
                'state' => CrossBorderVocabulary::RELATIONSHIP_IN_FORCE,
                'approval_id' => (int) $approval->id,
                'approved_by' => $approval->decided_by === null ? null : (int) $approval->decided_by,
                'approved_at' => CarbonImmutable::now(),
            ])->save();

            $this->say('approved', $row, $by);

            return [$row, []];
        });
    }

    /**
     * Take it back. The next read of either side already finds it closed.
     *
     * @return array{0: IntercompanyRelationship|null, 1: list<string>}
     */
    public function revoke(IntercompanyRelationship $row, string $because, User $by): array
    {
        $problems = array_keys(array_filter([
            'it_was_already_taken_back' => $row->state === CrossBorderVocabulary::RELATIONSHIP_REVOKED,
            'say_why_it_is_taken_back' => trim($because) === '',
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        $row->forceFill([
            'state' => CrossBorderVocabulary::RELATIONSHIP_REVOKED,
            'revoked_by' => (int) $by->id,
            'revoked_at' => CarbonImmutable::now(),
            'revoked_because' => trim($because),
        ])->save();

        $this->say('revoked', $row, $by);

        return [$row, []];
    }

    /**
     * Say that two rows, one in each side's books, are one transaction. Neither is written to.
     *
     * @param  array{relationship: IntercompanyRelationship, theirs: LegalEntity, links: Collection<int, IntercompanyLink>}  $open  what {@see TwoSides::open()} gave
     * @return array{0: IntercompanyLink|null, 1: list<string>}
     */
    public function pair(LegalEntity $ours, array $open, string $what, int $ourRow, int $theirRow, ?string $note, User $by): array
    {
        [$one, $other] = [
            IntercompanyLedgers::rowOf($ours, $open['theirs'], $what, $ourRow),
            IntercompanyLedgers::rowOf($open['theirs'], $ours, $what, $theirRow),
        ];

        $columns = $what === 'document' ? ['invoice_id', 'counterparty_invoice_id'] : ['payment_id', 'counterparty_payment_id'];
        $ids = (int) $open['relationship']->legal_entity_id === (int) $ours->id ? [$ourRow, $theirRow] : [$theirRow, $ourRow];

        $problems = array_keys(array_filter([
            'that_row_is_not_between_these_two' => $one === null || $other === null,
            'they_are_not_two_ends_of_one_movement' => $one !== null && $other !== null && ! IntercompanyLedgers::face($one, $other),
            'one_of_them_is_already_paired' => $open['links']->contains($columns[0], $ids[0]) || $open['links']->contains($columns[1], $ids[1]),
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        $link = IntercompanyLink::query()->create([
            'legal_entity_id' => (int) $open['relationship']->legal_entity_id,
            'intercompany_relationship_id' => (int) $open['relationship']->id,
            ...array_combine($columns, $ids),
            'note' => $note,
            'linked_by' => (int) $by->id,
        ]);

        $this->audit->log('legal.intercompany_pair.made', $link, [], [
            'legal_entity_id' => (int) $link->legal_entity_id, 'relationship_id' => (int) $open['relationship']->id, 'what' => $what,
        ], $by);

        return [$link, []];
    }

    public function unpair(IntercompanyLink $link, User $by): void
    {
        $this->audit->log('legal.intercompany_pair.undone', $link, [], [
            'legal_entity_id' => (int) $link->legal_entity_id, 'relationship_id' => (int) $link->intercompany_relationship_id,
        ], $by);

        $link->delete();
    }

    private function say(string $what, IntercompanyRelationship $row, User $by): void
    {
        $this->audit->log('legal.intercompany_relationship_'.$what, $row, [], [
            'legal_entity_id' => (int) $row->legal_entity_id,
            'counterparty_legal_entity_id' => (int) $row->counterparty_legal_entity_id,
        ], $by);
    }
}
