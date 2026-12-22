<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Notices;

/** What a notice is for, how a person gave it to somebody, and where it stands. */
final class NoticeVocabulary
{
    public const AUTHORITY_NOTICE = 'authority_notice';

    public const SUBJECT_NOTICE = 'subject_notice';

    public const REQUEST_ANSWER = 'request_answer';

    /** @var list<string> */
    public const PURPOSES = [self::AUTHORITY_NOTICE, self::SUBJECT_NOTICE, self::REQUEST_ANSWER];

    /** Addressed to a person, so the text itself is personal data. */
    public const ABOUT_A_PERSON = [self::SUBJECT_NOTICE, self::REQUEST_ANSWER];

    /** How a person delivered it, by their own hand. This platform has no part in any of them. */
    public const MEANS = ['official_portal', 'email', 'letter', 'in_person', 'other'];

    public const DRAFT = 'draft';

    public const AWAITING_APPROVAL = 'awaiting_approval';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    /** A person recorded that they gave it to whoever it is for. */
    public const GIVEN = 'given';

    public const WITHDRAWN = 'withdrawn';

    /** @var list<string> Worked out from the approval and the dates, never stored. */
    public const STATES = [
        self::DRAFT, self::AWAITING_APPROVAL, self::APPROVED, self::REFUSED, self::GIVEN, self::WITHDRAWN,
    ];

    /** @return array<string, array{en: string, ar: string}> */
    public static function purposeLabels(): array
    {
        return [
            self::AUTHORITY_NOTICE => ['en' => 'Notice to the authority', 'ar' => 'إخطار الجهة المختصة'],
            self::SUBJECT_NOTICE => ['en' => 'Notice to the people affected', 'ar' => 'إخطار الأشخاص المتأثرين'],
            self::REQUEST_ANSWER => ['en' => 'Answer to the person', 'ar' => 'الرد على صاحب الطلب'],
        ];
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function stateLabels(): array
    {
        return [
            self::DRAFT => ['en' => 'Draft', 'ar' => 'مسودة'],
            self::AWAITING_APPROVAL => ['en' => 'Waiting for approval', 'ar' => 'بانتظار الاعتماد'],
            self::APPROVED => ['en' => 'Approved, not given to anybody yet', 'ar' => 'معتمد ولم يُسلَّم بعد'],
            self::REFUSED => ['en' => 'Refused', 'ar' => 'مرفوض'],
            self::GIVEN => ['en' => 'Given outside this platform', 'ar' => 'سُلِّم خارج المنصة'],
            self::WITHDRAWN => ['en' => 'Withdrawn', 'ar' => 'مسحوب'],
        ];
    }

    /** @return array<string, array{en: string, ar: string}> */
    public static function meansLabels(): array
    {
        return [
            'official_portal' => ['en' => 'The authority\'s own portal', 'ar' => 'بوابة الجهة المختصة'],
            'email' => ['en' => 'Email', 'ar' => 'بريد إلكتروني'],
            'letter' => ['en' => 'Letter', 'ar' => 'رسالة ورقية'],
            'in_person' => ['en' => 'In person', 'ar' => 'حضورياً'],
            'other' => ['en' => 'Another way', 'ar' => 'طريقة أخرى'],
        ];
    }
}
