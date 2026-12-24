<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Models\LegalObligation;

/**
 * What the legal officer may do by itself, and what only a person may let happen.
 *
 * The one place that says so. A scheduled run asks it before every step, the door to the outside asks
 * it before every attempt, and the screens print it. An operation that is not in here is refused by
 * name, so something nobody has thought about yet is stopped before it is built.
 */
final class AutonomyCatalogue
{
    /** The officer does it on its own. It reads, or it makes a draft, a proposal or a piece of work. */
    public const AUTONOMOUS = 'autonomous';

    /** It has an effect outside this platform. A person approves it and a person answers for it. */
    public const APPROVAL_REQUIRED = 'approval_required';

    /** @var list<string> */
    public const CLASSES = [self::AUTONOMOUS, self::APPROVAL_REQUIRED];

    public const RESEARCH_THE_LAW = 'research_the_law';

    public const WATCH_THE_LAW = 'watch_the_law';

    public const READ_THE_BOOKS = 'read_the_books';

    public const FIND_DUTIES_AND_RISKS = 'find_duties_and_risks';

    public const OPEN_WORK = 'open_work';

    public const PREPARE_FILINGS = 'prepare_filings';

    public const DRAFT_TEXTS = 'draft_texts';

    public const PROPOSE_REMEDIES = 'propose_remedies';

    public const FOLLOW_DUTIES = 'follow_duties';

    public const SEND_A_LETTER = 'send_a_letter';

    public const SUBMIT_A_FILING = 'submit_a_filing';

    public const PAY = 'pay';

    public const SIGN_A_CONTRACT = 'sign_a_contract';

    public const CHANGE_THE_BOOKS = 'change_the_books';

    /** Anything else done outside with a legal or a financial effect. */
    public const ACT_FOR_THE_COMPANY = 'act_for_the_company';

    public const SHARE_A_DOCUMENT = 'share_a_document';

    /** Refused because it is not on the list. */
    public const NOT_LISTED = 'operation_not_listed';

    /**
     * Where a duty may stand only because somebody outside this platform was given something or said
     * something. No run writes one of these, whatever it has prepared.
     *
     * @var list<string>
     */
    public const STAGES_ONLY_A_PERSON_REPORTS = [
        LegalObligation::SUBMITTED, LegalObligation::ACCEPTED, LegalObligation::REJECTED,
        LegalObligation::REMEDIED, LegalObligation::CLOSED,
    ];

    /**
     * Every operation, with its class, the approval it is spent against and the guarded operation
     * asked about it.
     *
     * `never` means that no approval makes this platform do it. The books are changed in Odoo by a
     * person, and what this platform can do about a wrong entry is recommend that they are.
     *
     * @return array<string, array{class: string, approval: ?string, guardrail: ?string, never: bool}>
     */
    public static function all(): array
    {
        static $declared = null;

        // The same for as long as this release runs, and asked once for every request that waits.
        return $declared ??= self::declared();
    }

    /** @return array<string, array{class: string, approval: ?string, guardrail: ?string, never: bool}> */
    private static function declared(): array
    {
        $alone = static fn (?string $guardrail = null): array => [
            'class' => self::AUTONOMOUS, 'approval' => null, 'guardrail' => $guardrail, 'never' => false,
        ];
        $asked = static fn (?string $approval, bool $never = false): array => [
            'class' => self::APPROVAL_REQUIRED,
            'approval' => $approval,
            // Granting the approval is what a guardrail watches: without one the door stays shut.
            'guardrail' => $approval === null ? null : GuardedOperation::APPROVAL,
            'never' => $never,
        ];

        return [
            self::RESEARCH_THE_LAW => $alone(),
            self::WATCH_THE_LAW => $alone(),
            self::READ_THE_BOOKS => $alone(),
            self::FIND_DUTIES_AND_RISKS => $alone(),
            self::OPEN_WORK => $alone(),
            // The draft is made alone. Finishing one is a person's act, and guarded.
            self::PREPARE_FILINGS => $alone(GuardedOperation::DRAFT),
            self::DRAFT_TEXTS => $alone(GuardedOperation::DRAFT),
            self::PROPOSE_REMEDIES => $alone(),
            self::FOLLOW_DUTIES => $alone(),

            self::SEND_A_LETTER => $asked(ApprovalOperation::CORRESPONDENCE_SEND),
            self::SUBMIT_A_FILING => $asked(ApprovalOperation::FILING_SUBMIT_EXTERNAL),
            self::PAY => $asked(ApprovalOperation::PAYMENT_AUTHORISE),
            self::SIGN_A_CONTRACT => $asked(ApprovalOperation::CONTRACT_SIGN),
            self::CHANGE_THE_BOOKS => $asked(null, never: true),
            self::ACT_FOR_THE_COMPANY => $asked(ApprovalOperation::PROCEDURE_PERFORM),
            self::SHARE_A_DOCUMENT => $asked(ApprovalOperation::DOCUMENT_SHARE_EXTERNAL),
        ];
    }

    public static function has(string $operation): bool
    {
        return isset(self::all()[$operation]);
    }

    /** @return list<string> */
    public static function autonomous(): array
    {
        return self::of(self::AUTONOMOUS);
    }

    /** @return list<string> */
    public static function approvalRequired(): array
    {
        return self::of(self::APPROVAL_REQUIRED);
    }

    public static function mayRunAlone(string $operation): bool
    {
        return (self::all()[$operation]['class'] ?? null) === self::AUTONOMOUS;
    }

    /** Whether it has an effect outside, so that only the door may carry it. */
    public static function isOutward(string $operation): bool
    {
        return (self::all()[$operation]['class'] ?? null) === self::APPROVAL_REQUIRED;
    }

    public static function isNeverDoneHere(string $operation): bool
    {
        return (self::all()[$operation]['never'] ?? false) === true;
    }

    /** The approval an outward operation is spent against, or null where none could allow it. */
    public static function approvalFor(string $operation): ?string
    {
        return self::all()[$operation]['approval'] ?? null;
    }

    /**
     * Why a run may not do this by itself, or null where it may. Asked before every step.
     */
    public static function whyNotAlone(string $operation): ?string
    {
        return match (true) {
            ! self::has($operation) => self::NOT_LISTED,
            ! self::mayRunAlone($operation) => 'a_person_has_to_allow_this',
            default => null,
        };
    }

    /**
     * The list as a screen prints it, in both languages.
     *
     * @return list<array<string, mixed>>
     */
    public static function manifest(): array
    {
        $out = [];

        foreach (self::all() as $key => $entry) {
            $out[] = [
                'key' => $key,
                'class' => $entry['class'],
                'label' => OfficerWords::plain('operation.'.$key, 'en'),
                'label_ar' => OfficerWords::plain('operation.'.$key, 'ar'),
                'about' => OfficerWords::plain('operation_about.'.$key, 'en'),
                'about_ar' => OfficerWords::plain('operation_about.'.$key, 'ar'),
                'approval_operation' => $entry['approval'],
                'approval_label' => $entry['approval'] === null ? null : self::approvalLabel($entry['approval'], 'en'),
                'approval_label_ar' => $entry['approval'] === null ? null : self::approvalLabel($entry['approval'], 'ar'),
                'guarded_operation' => $entry['guardrail'],
                'never_done_here' => $entry['never'],
            ];
        }

        return $out;
    }

    /** @return list<string> */
    private static function of(string $class): array
    {
        return array_keys(array_filter(self::all(), static fn (array $entry): bool => $entry['class'] === $class));
    }

    private static function approvalLabel(string $operation, string $locale): string
    {
        // The keys carry dots, so the whole list is read and the entry taken out of it.
        $labels = __('legal.approval_operation', [], $locale);

        return is_array($labels) ? (string) ($labels[$operation] ?? $operation) : $operation;
    }
}
