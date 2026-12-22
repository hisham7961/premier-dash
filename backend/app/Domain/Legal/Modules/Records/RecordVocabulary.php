<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Records;

/**
 * The closed words a compliance record is described in, whatever its kind.
 *
 * Every kind uses the same six statuses and picks the ones that make sense for it, so a list that
 * mixes trademarks and policies can still be filtered, and a database CHECK can still refuse a
 * seventh word.
 */
final class RecordVocabulary
{
    /** Recorded and waiting for somebody to start on it: a request, an incident. */
    public const OPEN = 'open';

    /** Somebody is working on it. */
    public const IN_PROGRESS = 'in_progress';

    /** In force, or in use. What a register entry normally is. */
    public const ACTIVE = 'active';

    /** Dealt with. The account of it stays. */
    public const CLOSED = 'closed';

    /** No longer in use. */
    public const RETIRED = 'retired';

    /** A later version replaced it. Reached only by recording that version, never by hand. */
    public const SUPERSEDED = 'superseded';

    /** @var list<string> */
    public const STATUSES = [
        self::OPEN, self::IN_PROGRESS, self::ACTIVE, self::CLOSED, self::RETIRED, self::SUPERSEDED,
    ];

    /** The statuses under which a record still counts: its dates run and its findings matter. */
    public const LIVE = [self::OPEN, self::IN_PROGRESS, self::ACTIVE];

    /** The lifecycle of something that happened and has to be dealt with. */
    public const EVENT = [self::OPEN, self::IN_PROGRESS, self::CLOSED];

    /** The lifecycle of something held. */
    public const HOLDING = [self::ACTIVE, self::RETIRED];

    /* ── Where the record came from ──────────────────────────────────────────────────────── */

    /** A person typed it. */
    public const ENTERED = 'entered';

    /** Read out of a document by a machine, and nobody has confirmed it unless `confirmed_by` says so. */
    public const EXTRACTED = 'extracted';

    /** @var list<string> */
    public const PROVENANCES = [self::ENTERED, self::EXTRACTED];

    /* ── What a person decided about it ──────────────────────────────────────────────────── */

    /** No decision is asked for, or none has been asked for yet. */
    public const DECISION_NONE = 'none';

    public const DECISION_PENDING = 'pending';

    public const DECISION_APPROVED = 'approved';

    public const DECISION_REFUSED = 'refused';

    /** @var list<string> */
    public const DECISIONS = [
        self::DECISION_NONE, self::DECISION_PENDING, self::DECISION_APPROVED, self::DECISION_REFUSED,
    ];

    /* ── Whether a country's rules date an event ─────────────────────────────────────────── */

    public const CLOCK_DATED = 'dated';

    /** No approved rule of that country sets this clock. */
    public const CLOCK_NO_RULE = 'no_approved_rule';

    /** A rule is there and no date can be drawn from it: see `absent_because`. */
    public const CLOCK_UNDATED = 'undated';

    /** @var list<string> */
    public const CLOCK_STATES = [self::CLOCK_DATED, self::CLOCK_NO_RULE, self::CLOCK_UNDATED];

    /* ── Where a record stands today, derived and never stored ───────────────────────────── */

    public const STANDING_EXPIRED = 'expired';

    public const STANDING_EXPIRING = 'expiring';

    public const STANDING_CURRENT = 'current';

    /** A part this kind needs before it can be relied on is missing. */
    public const STANDING_INCOMPLETE = 'incomplete';

    /** The kind runs out and nobody recorded when. Never read as current. */
    public const STANDING_UNDATED = 'undated';

    public const STANDING_NOT_STARTED = 'not_started';

    /** Closed, retired or replaced: no date on it runs any more. */
    public const STANDING_ENDED = 'ended';

    /** @var list<string> Worst first, the order a list is read in. */
    public const STANDINGS = [
        self::STANDING_EXPIRED, self::STANDING_INCOMPLETE, self::STANDING_UNDATED,
        self::STANDING_EXPIRING, self::STANDING_NOT_STARTED, self::STANDING_CURRENT, self::STANDING_ENDED,
    ];

    /**
     * How long before a date a record counts as running out.
     *
     * This platform's reminder window and nothing else: no law states it, and every answer that
     * uses it publishes it.
     */
    public const WARNING_DAYS = 60;

    /** @return array<string, array{en: string, ar: string}> */
    public static function statusLabels(): array
    {
        return [
            self::OPEN => ['en' => 'Open', 'ar' => 'مفتوح'],
            self::IN_PROGRESS => ['en' => 'In progress', 'ar' => 'قيد المعالجة'],
            self::ACTIVE => ['en' => 'In force', 'ar' => 'سارٍ'],
            self::CLOSED => ['en' => 'Closed', 'ar' => 'مغلق'],
            self::RETIRED => ['en' => 'No longer used', 'ar' => 'لم يعد مستخدماً'],
            self::SUPERSEDED => ['en' => 'Replaced', 'ar' => 'حلّت محله نسخة أحدث'],
        ];
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function decisionLabels(): array
    {
        return [
            self::DECISION_NONE => ['en' => 'Not decided', 'ar' => 'لم يُتخذ قرار'],
            self::DECISION_PENDING => ['en' => 'Waiting for a decision', 'ar' => 'بانتظار القرار'],
            self::DECISION_APPROVED => ['en' => 'Approved', 'ar' => 'معتمد'],
            self::DECISION_REFUSED => ['en' => 'Refused', 'ar' => 'مرفوض'],
        ];
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function standingLabels(): array
    {
        return [
            self::STANDING_EXPIRED => ['en' => 'Expired', 'ar' => 'منتهٍ'],
            self::STANDING_EXPIRING => ['en' => 'Running out', 'ar' => 'يوشك على الانتهاء'],
            self::STANDING_CURRENT => ['en' => 'Current', 'ar' => 'سارٍ'],
            self::STANDING_INCOMPLETE => ['en' => 'Incomplete', 'ar' => 'غير مكتمل'],
            self::STANDING_UNDATED => ['en' => 'No end date recorded', 'ar' => 'لم يُسجَّل تاريخ انتهاء'],
            self::STANDING_NOT_STARTED => ['en' => 'Not started yet', 'ar' => 'لم يبدأ بعد'],
            self::STANDING_ENDED => ['en' => 'Ended', 'ar' => 'منتهي المفعول'],
        ];
    }
}
