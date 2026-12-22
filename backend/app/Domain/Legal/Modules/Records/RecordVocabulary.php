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

    /** Held and in use, whether or not its dates have run out: that is the standing's to say. */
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

    /** Why a clock is undated when two approved versions of its rule claim the same days. */
    public const CLOCK_CONTESTED = 'two_versions_of_the_dating_rule_claim_the_date';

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

    /** Nobody has approved it, or confirmed what a machine read, where the kind needs that. */
    public const STANDING_NOT_COUNTED = 'not_counted';

    public const STANDING_NOT_STARTED = 'not_started';

    /** Closed, retired or replaced: no date on it runs any more. */
    public const STANDING_ENDED = 'ended';

    /** @var list<string> Worst first, the order a list is read in. */
    public const STANDINGS = [
        self::STANDING_EXPIRED, self::STANDING_INCOMPLETE, self::STANDING_UNDATED, self::STANDING_NOT_COUNTED,
        self::STANDING_EXPIRING, self::STANDING_NOT_STARTED, self::STANDING_CURRENT, self::STANDING_ENDED,
    ];

    /**
     * How long before a date a record counts as running out.
     *
     * This platform's reminder window and nothing else: no law states it, and every answer that
     * uses it publishes it.
     */
    public const WARNING_DAYS = 60;

    /** @return array{en: string, ar: string}|null Why a country's rules give no date, or null where they do. */
    public static function clockWords(string $state, ?string $because): ?array
    {
        [$why] = explode(':', (string) $because, 2);

        return match (true) {
            $state === self::CLOCK_DATED => null,
            $state === self::CLOCK_NO_RULE => [
                'en' => 'No approved rule of this country sets a deadline, so whether there is one is not known.',
                'ar' => 'لا توجد قاعدة معتمدة لهذه الدولة تحدد موعداً، فلا يُعرف إن كان هناك موعد.',
            ],
            $why === self::CLOCK_CONTESTED => [
                'en' => 'Two approved versions of the rule that sets the deadline claim the same dates, so which of them counts is not settled.',
                'ar' => 'نسختان معتمدتان من القاعدة التي تحدد الموعد تشملان التواريخ نفسها، فلم يُحسم أيُّهما يُعتدّ بها.',
            ],
            $why === 'the_dating_rule_does_not_cover_this_entity' => [
                'en' => 'The approved rule that sets the deadline does not cover this legal entity.',
                'ar' => 'القاعدة المعتمدة التي تحدد الموعد لا تشمل هذا الكيان.',
            ],
            $why === 'the_dating_rule_is_undecidable' => [
                'en' => 'The approved rule needs a fact about this legal entity that nobody has verified yet.',
                'ar' => 'تحتاج القاعدة المعتمدة إلى معلومة عن هذا الكيان لم يتحقق منها أحد بعد.',
            ],
            $why === 'no_jurisdiction_in_the_chain_states_a_timezone' => [
                'en' => 'The time zone of this country is not recorded, so its days cannot be counted.',
                'ar' => 'المنطقة الزمنية لهذه الدولة غير مسجلة، فلا يمكن احتساب الأيام.',
            ],
            default => [
                'en' => 'The approved rule does not say what the days are counted from.',
                'ar' => 'لا تذكر القاعدة المعتمدة اليوم الذي تُحتسب منه المدة.',
            ],
        };
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function statusLabels(): array
    {
        return [
            self::OPEN => ['en' => 'Open', 'ar' => 'مفتوح'],
            self::IN_PROGRESS => ['en' => 'In progress', 'ar' => 'قيد المعالجة'],
            self::ACTIVE => ['en' => 'In use', 'ar' => 'قيد الاستخدام'],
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
            self::STANDING_NOT_COUNTED => ['en' => 'Does not count', 'ar' => 'لا يُعتدّ به'],
            self::STANDING_NOT_STARTED => ['en' => 'Not started yet', 'ar' => 'لم يبدأ بعد'],
            self::STANDING_ENDED => ['en' => 'Ended', 'ar' => 'منتهي المفعول'],
        ];
    }
}
