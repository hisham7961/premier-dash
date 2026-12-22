<?php

declare(strict_types=1);

namespace App\Domain\Support;

/**
 * What everything this platform says about the law is, in one sentence and both languages.
 *
 * Here because three modules say it that may not import each other: the assistant beside an answer,
 * the center on its pages, and the writer on every file that names a legal entity or a rule.
 */
final class ReviewAid
{
    public const EN = 'A review aid prepared from this platform\'s own records and the '
        .'rule versions in force. It is not licensed legal advice and not a binding '
        .'determination; a qualified adviser signs off on the position itself.';

    public const AR = 'أداة مراجعة أُعدّت من سجلات هذه المنصة ونسخ القواعد السارية. '
        .'وهي ليست استشارة قانونية مرخَّصة ولا قراراً مُلزِماً؛ والموقف نفسه يعتمده مستشار مؤهَّل.';

    /** @return array{en: string, ar: string} */
    public static function statement(): array
    {
        return ['en' => self::EN, 'ar' => self::AR];
    }
}
