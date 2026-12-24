<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Notices;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\Evidence\EvidenceLinks;
use App\Domain\Legal\Modules\Notices\NoticeVocabulary as Words;
use App\Domain\Support\HeldRow;
use App\Domain\Support\KeyedDigest;
use App\Models\Approval;
use App\Models\ComplianceNotice;
use App\Models\ComplianceRecord;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Drafting a breach notice or an answer to a person, having its exact text approved, and recording
 * afterwards that somebody delivered it by their own means.
 *
 * There is no way to send one from here, and no configuration that adds one. "Approved" authorises
 * a person; "given" is that person's own account of what they then did, with what proves it.
 */
final readonly class ComplianceNotices
{
    public function __construct(
        private LegalEntityContext $entities,
        private EvidenceLinks $evidence,
        private ApprovalGate $approvals,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: ComplianceNotice|null, 1: list<string>}
     */
    public function draft(ComplianceRecord $record, array $input, User $by): array
    {
        $problems = $this->mayWrite($record, $by);
        $purpose = $input['purpose'] ?? null;

        if (! is_string($purpose) || ! in_array($purpose, $record->definition()?->notices ?? [], true)) {
            $problems[] = 'unknown:purpose';
        }

        if (! $record->isLive()) {
            $problems[] = 'not_open:'.$record->status;
        }

        if ($record->retain_until === null && in_array($purpose, Words::ABOUT_A_PERSON, true)) {
            // A text written to a person names them, so it needs a last day before it is written.
            $problems[] = 'required:retain_until';
        }

        $problems = [...$problems, ...$this->textProblems($input, everything: true)];

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        $notice = ComplianceNotice::query()->create([
            'legal_entity_id' => $record->legal_entity_id,
            'compliance_record_id' => $record->id,
            'purpose' => $purpose,
            'jurisdiction_id' => $input['jurisdiction_id'] ?? $record->jurisdiction_id,
            'authority_id' => $input['authority_id'] ?? null,
            'language' => $input['language'],
            'recipient' => trim((string) $input['recipient']),
            'body' => trim((string) $input['body']),
            'drafted_by' => $by->id,
        ]);

        $this->note('legal.notice.drafted', $notice, null, $by);

        return [$notice->refresh(), []];
    }

    /**
     * Change the text. An approval of the old one is closed, because it was of the old one.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: ComplianceNotice|null, 1: list<string>}
     */
    public function revise(ComplianceNotice $notice, array $input, User $by): array
    {
        $problems = [...$this->mayWrite($notice->record, $by), ...$this->stillOpen($notice), ...$this->textProblems($input, everything: false)];

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        $before = self::stateOf($notice);
        $notice->fill(array_intersect_key($input, array_flip(['recipient', 'body', 'language', 'jurisdiction_id', 'authority_id'])));

        DB::transaction(function () use ($notice, $by): void {
            $notice->save();
            $notice->unsetRelation('approval');

            if ($notice->approval?->isPending() === true && ! self::describes($notice->approval, $notice)) {
                $this->approvals->supersede((int) $notice->approval->id, $by, 'the_text_changed');
            }
        });

        $this->note('legal.notice.revised', $notice->refresh(), $before, $by);

        return [$notice, []];
    }

    /** @return array{0: ComplianceNotice|null, 1: list<string>} */
    public function askForApproval(ComplianceNotice $notice, User $by, ?string $note = null): array
    {
        $problems = [...$this->mayWrite($notice->record, $by), ...$this->stillOpen($notice)];

        if ($problems !== []) {
            return [null, $problems];
        }

        $before = self::stateOf($notice);

        // Approved by somebody who may not any more, it cannot be sent on that and is asked about again.
        if ($before === Words::AWAITING_APPROVAL || ($before === Words::APPROVED && $notice->approval !== null && $this->approvals->stillGivenBy($notice->approval))) {
            return [$notice, []];
        }

        [$approval, $refused] = $this->approvals->request(
            ApprovalOperation::COMPLIANCE_NOTICE_RELEASE,
            $by,
            self::payloadFor($notice),
            legalEntityId: (int) $notice->legal_entity_id,
            jurisdictionId: $notice->jurisdiction_id === null ? null : (int) $notice->jurisdiction_id,
            subjectType: ComplianceNotice::class,
            subjectId: (int) $notice->id,
            note: $note,
        );

        if ($approval === null) {
            return [null, $refused];
        }

        $notice->forceFill(['approval_id' => $approval->id])->save();
        $this->note('legal.notice.approval_requested', $notice->refresh(), $before, $by);

        return [$notice, []];
    }

    /**
     * Record that a person gave the approved text to whoever it is for, outside this platform.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: ComplianceNotice|null, 1: list<string>}
     */
    public function recordGiven(ComplianceNotice $notice, array $input, User $by): array
    {
        $problems = [...$this->mayWrite($notice->record, $by), ...$this->stillOpen($notice)];
        $before = self::stateOf($notice);

        if ($before !== Words::APPROVED) {
            $problems[] = 'not_approved:'.$before;
        }

        foreach (['given_at', 'given_by_name', 'given_how'] as $needed) {
            if (blank($input[$needed] ?? null)) {
                $problems[] = 'required:'.$needed;
            }
        }

        if (filled($input['given_how'] ?? null) && ! in_array($input['given_how'], Words::MEANS, true)) {
            $problems[] = 'unknown:given_how';
        }

        $at = filled($input['given_at'] ?? null) ? CarbonImmutable::parse((string) $input['given_at']) : null;

        if ($at !== null && $at->isFuture()) {
            $problems[] = 'in_the_future:given_at';
        }

        if ($at !== null && $notice->approval?->decided_at !== null && $at->lessThan($notice->approval->decided_at)) {
            // Given before anybody approved it is a different fact, and not one this row can hold.
            $problems[] = 'before_the_approval:given_at';
        }

        $proof = isset($input['proof_document_id'])
            ? $this->evidence->documentOf((int) $notice->legal_entity_id, (int) $input['proof_document_id'])
            : null;

        if (isset($input['proof_document_id']) && $proof === null) {
            $problems[] = 'unknown:proof_document_id';
        }

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        return DB::transaction(function () use ($notice, $input, $by, $at, $proof, $before): array {
            HeldRow::now($notice);

            if (($over = $this->stillOpen($notice)) !== []) {
                return [null, $over];
            }

            [$consumed, $refused] = $this->approvals->consume(ApprovalOperation::COMPLIANCE_NOTICE_RELEASE, (int) $notice->approval_id, $by, self::payloadFor($notice, (array) $notice->approval?->payload), 'notice:'.$notice->id);

            if ($consumed === null || $refused !== []) {
                return [null, $refused];
            }

            $notice->forceFill([
                'given_at' => $at,
                'given_by_name' => trim((string) $input['given_by_name']),
                'given_how' => $input['given_how'],
                'given_reference' => filled($input['given_reference'] ?? null) ? trim((string) $input['given_reference']) : null,
                'proof_document_id' => $proof?->id,
            ])->save();

            if ($proof !== null) {
                $this->evidence->keep($notice, $proof, null, $by);
            }

            $this->note('legal.notice.recorded_as_given', $notice->refresh(), $before, $by);

            return [$notice, []];
        });
    }

    /** @return array{0: ComplianceNotice|null, 1: list<string>} */
    public function withdraw(ComplianceNotice $notice, string $because, User $by): array
    {
        $problems = [...$this->mayWrite($notice->record, $by), ...$this->stillOpen($notice)];

        if (trim($because) === '') {
            $problems[] = 'required:withdrawn_because';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($notice, $because, $by): array {
            HeldRow::now($notice);
            $problems = $this->stillOpen($notice);

            if ($problems !== []) {
                return [null, $problems];
            }

            $before = self::stateOf($notice->unsetRelation('approval'));

            if ($notice->approval?->isPending() === true) {
                $this->approvals->supersede((int) $notice->approval->id, $by, 'the_notice_was_withdrawn');
            }

            $notice->forceFill(['withdrawn_at' => now(), 'withdrawn_because' => mb_substr(trim($because), 0, 255)])->save();
            $this->note('legal.notice.withdrawn', $notice->refresh(), $before, $by);

            return [$notice, []];
        });
    }

    /** Where it stands, worked out from the approval of exactly this text and from what was recorded. */
    public static function stateOf(ComplianceNotice $notice): string
    {
        if ($notice->given_at !== null) {
            return Words::GIVEN;
        }

        if ($notice->withdrawn_at !== null) {
            return Words::WITHDRAWN;
        }

        $approval = $notice->approval;

        if ($approval === null || $notice->erased_at !== null || ! self::describes($approval, $notice)) {
            return Words::DRAFT;
        }

        return match (true) {
            $approval->isPending() => Words::AWAITING_APPROVAL,
            $approval->isUsable() => Words::APPROVED,
            $approval->status === Approval::REJECTED => Words::REFUSED,
            default => Words::DRAFT,
        };
    }

    /**
     * What an approval of a notice is bound to: these words, for this recipient.
     *
     * Keyed digests and not the words. The approvals list is read by people who may not see a name,
     * so whoever decides reads the text on the notice itself.
     *
     * @param  array<array-key, mixed>  $asked  What an approval was asked about, to compare this with
     * @return array<string, mixed>
     */
    public static function payloadFor(ComplianceNotice $notice, array $asked = []): array
    {
        return [
            'notice_id' => (int) $notice->id,
            'record_id' => (int) $notice->compliance_record_id,
            'purpose' => (string) $notice->purpose,
            'language' => (string) $notice->language,
            'jurisdiction_id' => $notice->jurisdiction_id === null ? null : (int) $notice->jurisdiction_id,
            'authority_id' => $notice->authority_id === null ? null : (int) $notice->authority_id,
            'recipient' => KeyedDigest::again((string) $notice->recipient, $asked['recipient'] ?? null),
            'text' => KeyedDigest::again((string) $notice->body, $asked['text'] ?? null),
        ];
    }

    private static function describes(Approval $approval, ComplianceNotice $notice): bool
    {
        $asked = is_array($approval->payload) ? $approval->payload : [];
        $now = self::payloadFor($notice, $asked);
        ksort($asked);
        ksort($now);

        return $asked === $now;
    }

    /** @return list<string> */
    private function mayWrite(?ComplianceRecord $record, User $by): array
    {
        if ($record === null || ! $this->entities->isGranted((int) $record->legal_entity_id)) {
            return ['unknown:legal_entity'];
        }

        // The text is about a person or for one. Nobody writes what they could not read back.
        return $by->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES)
            ? [] : ['needs:'.Permissions::LEGAL_VIEW_SENSITIVE_PARTIES];
    }

    /** @return list<string> */
    private function stillOpen(ComplianceNotice $notice): array
    {
        return match (true) {
            $notice->given_at !== null => ['already_given'],
            $notice->withdrawn_at !== null => ['withdrawn'],
            $notice->erased_at !== null => ['erased'],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function textProblems(array $input, bool $everything): array
    {
        $problems = [];

        foreach (['recipient', 'body', 'language'] as $field) {
            if (($everything || array_key_exists($field, $input)) && blank($input[$field] ?? null)) {
                $problems[] = 'required:'.$field;
            }

            if (($input[$field] ?? null) === LegalFactKey::MASK) {
                $problems[] = 'masked:'.$field;
            }
        }

        if (filled($input['language'] ?? null) && ! in_array($input['language'], ['ar', 'en'], true)) {
            $problems[] = 'unknown:language';
        }

        if (filled($input['jurisdiction_id'] ?? null) && ! Jurisdiction::query()->whereKey((int) $input['jurisdiction_id'])->exists()) {
            $problems[] = 'unknown:jurisdiction_id';
        }

        if (filled($input['authority_id'] ?? null) && ! LegalAuthority::query()->whereKey((int) $input['authority_id'])->exists()) {
            $problems[] = 'unknown:authority_id';
        }

        return $problems;
    }

    /** The move and who made it. Never the words, and never who they are for. */
    private function note(string $action, ComplianceNotice $notice, ?string $before, User $by): void
    {
        $after = self::stateOf($notice);

        $this->audit->log($action, $notice, $before === $after ? [] : ['state' => ['from' => $before, 'to' => $after]], [
            'legal_entity_id' => (int) $notice->legal_entity_id,
            'compliance_record_id' => (int) $notice->compliance_record_id,
            'purpose' => $notice->purpose,
        ], $by);
    }
}
