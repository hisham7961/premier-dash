<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Support;

/**
 * Whether Odoo has said what kind of expense every posting behind a figure is.
 *
 * Cost of sales, depreciation and the everyday expenses are told apart by the kind of the account
 * alone. A posting to an account without one is an expense all the same. It is counted with the
 * everyday expenses, and every figure that rests on the difference is an estimate for it. Left out
 * instead, profit would stand too high by it and nothing beside the figure would say why.
 *
 * The profit after all expenses does not rest on the difference and is not doubted for it.
 */
final class ExpenseBasis
{
    /** How many of the postings are to an account whose kind of expense is not known. */
    public const UNKNOWN = 'expenses_of_unknown_kind';

    /** @return array<string, string> */
    public static function columns(string $alias = 'f'): array
    {
        return [self::UNKNOWN => "COUNT(*) FILTER (WHERE {$alias}.account_type is null)"];
    }

    /** @param  array<string, mixed>  $companions */
    public static function decide(Metric $metric, array $companions): Metric
    {
        $unknown = (int) ($companions[self::UNKNOWN] ?? 0);

        return $unknown === 0
            ? $metric
            : $metric->doubted(self::said($unknown)['en'], self::said($unknown)['ar'], [self::UNKNOWN => $unknown]);
    }

    /** @return array{en: string, ar: string} */
    public static function said(int $postings): array
    {
        return $postings === 1 ? [
            'en' => 'Odoo does not say what kind of expense one of the postings of this period is. It is counted with '
                .'the everyday operating expenses, although it may be the cost of what was sold, or depreciation.',
            'ar' => 'لا يقول أودو ما نوع المصروف في قيد واحد من قيود هذه الفترة. وهو محسوب مع المصروفات التشغيلية '
                .'المعتادة، وقد يكون تكلفة ما بيع أو إهلاكاً.',
        ] : [
            'en' => 'Odoo does not say what kind of expense '.$postings.' of the postings of this period are. They are '
                .'counted with the everyday operating expenses, although some may be the cost of what was sold, or depreciation.',
            'ar' => 'لا يقول أودو ما نوع المصروف في '.$postings.' من قيود هذه الفترة. وهي محسوبة مع المصروفات التشغيلية '
                .'المعتادة، وقد يكون بعضها تكلفة ما بيع أو إهلاكاً.',
        ];
    }
}
