<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents;

/**
 * The words a government exchange is described in — V4 §23, built once.
 *
 * Classification (R23.2), severity (R23.10), direction and the lifecycle with its declared
 * transitions (R23.14) are all here rather than spread across a controller, for the reason
 * `RiskVocabulary` records about severity: a second list is two screens disagreeing about the same
 * letter, and an owner deciding what to do about the difference.
 *
 * ## The lifecycle, and the line through the middle of it
 *
 * R23.14 names seven states. What matters more than the list is which of them are claims about the
 * world outside this platform:
 *
 *  - `internal_draft` and `approved` are claims about *us*. We wrote something; somebody with
 *    `legal.approve_actions` approved it. Both are true by virtue of rows in this database.
 *  - `sent`, `received`, `rejected` and `accepted` are claims about *the authority*. None of them
 *    can be made true by clicking. {@see EXTERNAL} is that set, and `CorrespondenceThread` refuses
 *    entry to any of them without proof — R23.15, and the owner's own "حفظ إثباتات الرد والاستلام".
 *  - `closed` is a claim about us again: we are done with it.
 *
 * ## The transitions are one-way, and there is no way back to a draft
 *
 * `PlanningAssumptionLog` (in `Domain\Intelligence\CashFlow`) argued this out first: nothing
 * returns to the state it was approved out of, because a draft that can be re-opened after
 * approval is a draft whose approval means nothing. Here that is sharper than a convention —
 * R23.16 requires an edit after approval to invalidate the approval, and the way to guarantee it
 * is to have no edge that re-opens an approved draft at all. A changed reply is a new draft, on a
 * new row, carrying its own approval; the superseded one keeps its history.
 *
 * `withdrawn` is the escape: an approved reply nobody sent, taken off the table. It is terminal,
 * because the alternative is the edge this class exists to refuse.
 *
 * ## Severity is derived and its derivation is stored
 *
 * R23.10 asks for the grade to be "explainable rather than an unexplained model opinion", so
 * {@see CorrespondenceThread::grade()} returns the inputs it used along with the band, and the row
 * keeps both. The bands are the Data Quality Center's five, restated for the reason
 * `RiskVocabulary` gives: `ARCHITECTURE.md` lets `Legal` import `Access`, `Approvals` and `Money`
 * and nothing else, and reaching into the analytics engine for a word would be a real dependency
 * bought for five strings.
 */
final class CorrespondenceVocabulary
{
    /* ── Which way the letter went ───────────────────────────────────────────────────────── */

    public const INCOMING = 'incoming';

    public const OUTGOING = 'outgoing';

    /** @var list<string> */
    public const DIRECTIONS = [self::INCOMING, self::OUTGOING];

    /* ── What kind of official item it is (R23.2) ────────────────────────────────────────── */

    public const TAX_ASSESSMENT = 'tax_assessment';

    public const LICENCE_DEMAND = 'licence_demand';

    public const INSPECTION_NOTICE = 'inspection_notice';

    public const PENALTY_NOTICE = 'penalty_notice';

    public const INFORMATION_REQUEST = 'information_request';

    public const SUMMONS = 'summons';

    public const APPROVAL_NOTICE = 'approval_notice';

    public const OTHER = 'other';

    /** @var list<string> */
    public const CLASSIFICATIONS = [
        self::TAX_ASSESSMENT,
        self::LICENCE_DEMAND,
        self::INSPECTION_NOTICE,
        self::PENALTY_NOTICE,
        self::INFORMATION_REQUEST,
        self::SUMMONS,
        self::APPROVAL_NOTICE,
        self::OTHER,
    ];

    /**
     * The classifications that carry consequence on their face, worst first.
     *
     * Used by the grader as one of its three inputs. A summons and a penalty notice state an
     * exposure in their own terms; an approval notice is the authority saying yes.
     *
     * @var array<string, int> classification => its own weight, 3 is gravest
     */
    public const CLASSIFICATION_WEIGHT = [
        self::SUMMONS => 3,
        self::PENALTY_NOTICE => 3,
        self::TAX_ASSESSMENT => 2,
        self::LICENCE_DEMAND => 2,
        self::INSPECTION_NOTICE => 2,
        self::INFORMATION_REQUEST => 1,
        self::OTHER => 1,
        self::APPROVAL_NOTICE => 0,
    ];

    /* ── How serious (R23.10) ────────────────────────────────────────────────────────────── */

    public const CRITICAL = 'critical';

    public const HIGH = 'high';

    public const MEDIUM = 'medium';

    public const LOW = 'low';

    public const NONE = 'none';

    /** @var list<string> Worst first, which is the order an inbox is read in. */
    public const SEVERITIES = [self::CRITICAL, self::HIGH, self::MEDIUM, self::LOW, self::NONE];

    /* ── Where in its life it is (R23.14) ────────────────────────────────────────────────── */

    public const INTERNAL_DRAFT = 'internal_draft';

    public const APPROVED = 'approved';

    public const SENT = 'sent';

    public const RECEIVED = 'received';

    public const REJECTED = 'rejected';

    public const ACCEPTED = 'accepted';

    public const CLOSED = 'closed';

    public const WITHDRAWN = 'withdrawn';

    /** @var list<string> */
    public const STATES = [
        self::INTERNAL_DRAFT,
        self::APPROVED,
        self::SENT,
        self::RECEIVED,
        self::REJECTED,
        self::ACCEPTED,
        self::CLOSED,
        self::WITHDRAWN,
    ];

    /**
     * The states that assert something about the authority rather than about us. R23.15.
     *
     * @var list<string>
     */
    public const EXTERNAL = [self::SENT, self::RECEIVED, self::REJECTED, self::ACCEPTED];

    /**
     * The states of a letter of ours that has not gone, and can still be changed or taken back.
     *
     * @var list<string>
     */
    public const NOT_SENT = [self::INTERNAL_DRAFT, self::APPROVED];

    /**
     * The states nothing leaves.
     *
     * @var list<string>
     */
    public const TERMINAL = [self::CLOSED, self::WITHDRAWN];

    /**
     * Every move that is allowed, and nothing else is. R23.14.
     *
     * Read as "from => the states it may reach". An incoming notice starts at `received` — it
     * arrived, and the stamped envelope is its proof — and our reply to it is a separate outgoing
     * row that starts at `internal_draft`. That is why `received` may reach `closed` directly:
     * an information request answered by filing something elsewhere is closed on this row, and the
     * reply, if there is one, is its own thread.
     *
     * @var array<string, list<string>>
     */
    public const TRANSITIONS = [
        self::INTERNAL_DRAFT => [self::APPROVED, self::WITHDRAWN],
        self::APPROVED => [self::SENT, self::WITHDRAWN],
        self::SENT => [self::RECEIVED, self::REJECTED, self::ACCEPTED, self::CLOSED],
        self::RECEIVED => [self::REJECTED, self::ACCEPTED, self::CLOSED],
        self::REJECTED => [self::CLOSED],
        self::ACCEPTED => [self::CLOSED],
        self::CLOSED => [],
        self::WITHDRAWN => [],
    ];

    /* ── What the letter said about a deadline (R23.8) ───────────────────────────────────── */

    /** The letter states a date, and it has been read off it. */
    public const DEADLINE_STATED = 'stated';

    /** The letter states a period from receipt, and the date is computed from the receipt date. */
    public const DEADLINE_COMPUTED = 'computed_from_receipt';

    /** The letter states nothing. Not a blank, not today, not a guess. §35. */
    public const DEADLINE_UNKNOWN = 'unknown';

    /**
     * The letter gives a period and no date came of it.
     *
     * The day it runs from is not recorded, or it is counted in working days and the weekend or a year's
     * holidays of the letter's place are not on record. There is a deadline and nobody has worked it out,
     * which is neither "states none" nor "not read".
     */
    public const DEADLINE_NOT_COUNTED = 'period_not_counted';

    /** Nobody has read it yet. */
    public const DEADLINE_NOT_READ = 'not_read';

    /** @var list<string> */
    public const DEADLINE_STATES = [
        self::DEADLINE_STATED,
        self::DEADLINE_COMPUTED,
        self::DEADLINE_NOT_COUNTED,
        self::DEADLINE_UNKNOWN,
        self::DEADLINE_NOT_READ,
    ];

    /** The deadline states that carry an actual date. The others carry none, by definition. */
    public const DEADLINE_DATED = [self::DEADLINE_STATED, self::DEADLINE_COMPUTED];

    /**
     * @return array<string, array{en: string, ar: string}>
     */
    public static function classificationLabels(): array
    {
        return [
            self::TAX_ASSESSMENT => ['en' => 'Tax assessment', 'ar' => 'ربط ضريبي'],
            self::LICENCE_DEMAND => ['en' => 'Licence or renewal demand', 'ar' => 'مطالبة رخصة أو تجديد'],
            self::INSPECTION_NOTICE => ['en' => 'Inspection notice', 'ar' => 'إشعار تفتيش'],
            self::PENALTY_NOTICE => ['en' => 'Penalty notice', 'ar' => 'إشعار غرامة'],
            self::INFORMATION_REQUEST => ['en' => 'Information request', 'ar' => 'طلب معلومات'],
            self::SUMMONS => ['en' => 'Summons', 'ar' => 'استدعاء'],
            self::APPROVAL_NOTICE => ['en' => 'Approval', 'ar' => 'موافقة'],
            self::OTHER => ['en' => 'Other', 'ar' => 'أخرى'],
        ];
    }

    /**
     * @return array<string, array{en: string, ar: string}>
     */
    public static function stateLabels(): array
    {
        return [
            self::INTERNAL_DRAFT => ['en' => 'Internal draft', 'ar' => 'مسوّدة داخلية'],
            self::APPROVED => ['en' => 'Approved', 'ar' => 'معتمدة'],
            self::SENT => ['en' => 'Sent', 'ar' => 'مُرسلة'],
            self::RECEIVED => ['en' => 'Received', 'ar' => 'مُستلمة'],
            self::REJECTED => ['en' => 'Rejected', 'ar' => 'مرفوضة'],
            self::ACCEPTED => ['en' => 'Accepted', 'ar' => 'مقبولة'],
            self::CLOSED => ['en' => 'Closed', 'ar' => 'مغلقة'],
            self::WITHDRAWN => ['en' => 'Withdrawn', 'ar' => 'مسحوبة'],
        ];
    }

    /**
     * @return array<string, array{en: string, ar: string}>
     */
    public static function severityLabels(): array
    {
        return [
            self::CRITICAL => ['en' => 'Critical', 'ar' => 'حرجة'],
            self::HIGH => ['en' => 'High', 'ar' => 'مرتفعة'],
            self::MEDIUM => ['en' => 'Medium', 'ar' => 'متوسطة'],
            self::LOW => ['en' => 'Low', 'ar' => 'منخفضة'],
            self::NONE => ['en' => 'None', 'ar' => 'لا خطورة'],
        ];
    }

    /**
     * @return array<string, array{en: string, ar: string}>
     */
    public static function deadlineStateLabels(): array
    {
        return [
            self::DEADLINE_STATED => ['en' => 'Stated in the letter', 'ar' => 'مذكور في الرسالة'],
            self::DEADLINE_COMPUTED => ['en' => 'Counted from a period in the letter', 'ar' => 'محسوب من مدة ذكرتها الرسالة'],
            self::DEADLINE_NOT_COUNTED => ['en' => 'A period is given and the day is not worked out', 'ar' => 'ذُكرت مدة ولم يُحدَّد يومها'],
            self::DEADLINE_UNKNOWN => ['en' => 'No deadline found in the letter', 'ar' => 'لا يوجد في الرسالة موعد للرد'],
            self::DEADLINE_NOT_READ => ['en' => 'Not read yet', 'ar' => 'لم تُقرأ بعد'],
        ];
    }

    public static function classificationExists(string $classification): bool
    {
        return in_array($classification, self::CLASSIFICATIONS, true);
    }

    public static function stateExists(string $state): bool
    {
        return in_array($state, self::STATES, true);
    }

    public static function isExternal(string $state): bool
    {
        return in_array($state, self::EXTERNAL, true);
    }

    /** May a thread in `$from` move to `$to`? Anything undeclared is refused. R23.14. */
    public static function mayMove(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }
}
