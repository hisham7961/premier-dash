<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Feasibility;

/** How an amount of a plan is known: seen on paper, offered, seen in public, or supposed. */
final class AmountBasis
{
    public const VERIFIED = 'verified';

    public const QUOTED = 'quoted';

    public const OBSERVED = 'observed';

    public const ASSUMED = 'assumed';

    /** @var list<string> The surest first. */
    public const ALL = [self::VERIFIED, self::QUOTED, self::OBSERVED, self::ASSUMED];

    private const WORDS = [
        self::VERIFIED => ['verified', 'مؤكد'],
        self::QUOTED => ['quoted', 'بعرض سعر'],
        self::OBSERVED => ['observed in public', 'مرصود علناً'],
        self::ASSUMED => ['assumed', 'مفترض'],
    ];

    /**
     * How many lines rest on which basis.
     *
     * @param  list<PlanLine>  $lines
     * @return array<string, int>
     */
    public static function countedIn(array $lines): array
    {
        $counted = array_fill_keys(self::ALL, 0);

        foreach ($lines as $line) {
            $counted[$line->basis]++;
        }

        return array_filter($counted);
    }

    /**
     * What a figure of a plan rests on, as a sentence of each language.
     *
     * @param  list<PlanLine>  $lines
     * @return array{en: string, ar: string}
     */
    public static function said(array $lines): array
    {
        $en = $ar = [];

        foreach (self::countedIn($lines) as $basis => $count) {
            $en[] = self::WORDS[$basis][0].': '.$count;
            $ar[] = self::WORDS[$basis][1].': '.$count;
        }

        return [
            'en' => 'Worked out from the lines of the plan ('.implode(', ', $en).').',
            'ar' => 'محسوب من بنود الخطة ('.implode('، ', $ar).').',
        ];
    }
}
