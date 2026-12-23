<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

/**
 * What kind of record a line about a tax is.
 *
 * A registration that ended, a return that was handed in, an amount a rule works out to and a tax that
 * was paid are different things, and a list that shows them alike lets one be taken for another. Every
 * answer that names a tax says which it is with these words, and the clients make up none of their own.
 */
final class TaxRecordKind
{
    public const ACTIVE_REGISTRATION = 'active_registration';

    public const INACTIVE_REGISTRATION = 'inactive_registration';

    /** A return that was handed in, an assessment or an entry of the books says it is owed. */
    public const RECORDED_LIABILITY = 'recorded_liability';

    /** No record says it. A rule works it out, or nobody could yet. */
    public const ESTIMATED_OBLIGATION = 'estimated_obligation';

    /** It was recorded, and nothing of it is left to pay. */
    public const SETTLED_LIABILITY = 'settled_liability';

    /** A return asks money back and nothing of it has come. It is in no total of what is owed. */
    public const OWED_BACK = 'owed_back';

    /** @var list<string> */
    public const ALL = [
        self::ACTIVE_REGISTRATION, self::INACTIVE_REGISTRATION, self::RECORDED_LIABILITY, self::ESTIMATED_OBLIGATION, self::SETTLED_LIABILITY, self::OWED_BACK,
    ];

    /** @var array<string, array{0: string, 1: string, 2: string, 3: string}> what it is called and what that means, in both languages */
    private const SAID = [
        self::ACTIVE_REGISTRATION => [
            'Active registration', 'تسجيل سارٍ',
            'The registration is in force on this day.', 'التسجيل سارٍ في هذا اليوم.',
        ],
        self::INACTIVE_REGISTRATION => [
            'Inactive registration', 'تسجيل غير سارٍ',
            'The registration is not in force on this day. What was recorded under it stays on record.',
            'التسجيل غير سارٍ في هذا اليوم، ويبقى كل ما سُجِّل في ظله محفوظاً.',
        ],
        self::RECORDED_LIABILITY => [
            'Recorded liability', 'التزام مسجَّل',
            'A return that was handed in, an assessment or an entry in the books says it is owed.',
            'يثبته إقرار مقدَّم أو ربط ضريبي أو قيد في الدفاتر.',
        ],
        self::ESTIMATED_OBLIGATION => [
            'Estimated obligation', 'التزام مقدَّر',
            'No record says it is owed. It is worked out from approved rules, or could not be worked out yet.',
            'لا يثبته أي سجل، وهو محتسَب من القواعد المعتمدة أو تعذّر احتسابه بعد.',
        ],
        self::SETTLED_LIABILITY => [
            'Settled liability', 'التزام مسوّى',
            'It was recorded, and payments or a documented event leave nothing of it to pay.',
            'كان مسجَّلاً، ولم يبقَ منه ما يُدفع بعد السداد أو بعد حدث موثَّق.',
        ],
        self::OWED_BACK => [
            'Owed back, not received', 'مستحق استرداده ولم يُستلم',
            'What is on record asks money back from the authority, and it is not on record as received. It is counted in no total.',
            'ما هو مسجَّل يطلب استرداد مبلغ من الجهة، ولم يُسجَّل استلامه. ولا يُحتسب في أي مجموع.',
        ],
    ];

    /** @return array{key: string, label: string, label_ar: string, note: string, note_ar: string} */
    public static function named(string $kind): array
    {
        [$label, $labelAr, $note, $noteAr] = self::SAID[$kind];

        return ['key' => $kind, 'label' => $label, 'label_ar' => $labelAr, 'note' => $note, 'note_ar' => $noteAr];
    }

    /** What a registration is on the day somebody asks about. {@see TaxRegistrations::standsOn()} */
    public static function ofRegistration(string $stands): string
    {
        return $stands === TaxRegistrations::IN_FORCE ? self::ACTIVE_REGISTRATION : self::INACTIVE_REGISTRATION;
    }
}
