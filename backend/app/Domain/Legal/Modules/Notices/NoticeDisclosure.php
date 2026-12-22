<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Notices;

use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\Evidence\EvidenceDisclosure;
use App\Domain\Legal\Modules\Records\RecordDisclosure;
use App\Models\ComplianceNotice;
use App\Models\User;

/** A notice as one reader may see it: the text and who it is for are names, and are withheld as names. */
final readonly class NoticeDisclosure
{
    public const WITH = ['jurisdiction', 'authority', 'approval.decider:id,name', 'approval.requester:id,name', 'proof.attachment', 'drafter:id,name'];

    private function __construct(
        private bool $people,
        private EvidenceDisclosure $evidence,
    ) {}

    public static function visibleTo(User $user): self
    {
        return new self($user->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES), EvidenceDisclosure::visibleTo($user));
    }

    /**
     * What a page has to say beside a notice: that nothing leaves from here, and how a person may
     * say they gave it.
     *
     * @return array<string, mixed>
     */
    public static function words(): array
    {
        $choices = static fn (array $labels): array => array_map(
            static fn (string $value): array => ['value' => $value, 'label' => $labels[$value]['en'], 'label_ar' => $labels[$value]['ar']],
            array_keys($labels),
        );

        return [
            'delivery_note' => __('legal.notice_is_never_delivered_from_here', [], 'en'),
            'delivery_note_ar' => __('legal.notice_is_never_delivered_from_here', [], 'ar'),
            'means' => $choices(NoticeVocabulary::meansLabels()),
            'purposes' => $choices(NoticeVocabulary::purposeLabels()),
        ];
    }

    /** @return array<string, mixed> */
    public function payload(ComplianceNotice $notice): array
    {
        $state = ComplianceNotices::stateOf($notice);
        $purpose = NoticeVocabulary::purposeLabels()[$notice->purpose];
        $label = NoticeVocabulary::stateLabels()[$state];
        $shown = fn (?string $words): ?string => $words === null || $this->people ? $words : LegalFactKey::MASK;

        return [
            'id' => (int) $notice->id,
            'record_id' => (int) $notice->compliance_record_id,
            'purpose' => $notice->purpose,
            'purpose_label' => $purpose['en'],
            'purpose_label_ar' => $purpose['ar'],
            'state' => $state,
            'state_label' => $label['en'],
            'state_label_ar' => $label['ar'],
            'language' => $notice->language,
            'jurisdiction' => RecordDisclosure::place($notice->jurisdiction),
            'authority' => $notice->authority === null ? null : [
                'id' => (int) $notice->authority->id,
                'name' => $notice->authority->name,
                'name_ar' => $notice->authority->name_ar ?? $notice->authority->name,
            ],
            'recipient' => $shown($notice->recipient),
            'body' => $shown($notice->body),
            'withheld' => ! $this->people && $notice->erased_at === null,
            'erased_at' => $notice->erased_at?->toIso8601String(),
            'approval' => $notice->approval === null || $state === NoticeVocabulary::DRAFT ? null : [
                'id' => (int) $notice->approval->id,
                'requested_by' => $notice->approval->requester?->name,
                'requested_at' => $notice->approval->requested_at?->toIso8601String(),
                'decided_by' => $notice->approval->decider?->name,
                'decided_at' => $notice->approval->decided_at?->toIso8601String(),
                'note' => $notice->approval->decision_note,
                'expires_at' => $notice->approval->expires_at?->toIso8601String(),
            ],
            'given_at' => $notice->given_at?->toIso8601String(),
            'given_by_name' => $notice->given_by_name,
            'given_how' => $notice->given_how,
            'given_reference' => $notice->given_reference,
            'proof' => $this->evidence->document($notice->proof),
            'withdrawn_at' => $notice->withdrawn_at?->toIso8601String(),
            'withdrawn_because' => $notice->withdrawn_because,
            'drafted_by' => $notice->drafter?->name,
            'drafted_at' => $notice->created_at?->toIso8601String(),
        ];
    }
}
