<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\Money;
use App\Domain\Support\PeriodName;
use App\Models\LegalEntity;

/**
 * The credits on the register, as lines of a computation and what they take off it.
 *
 * Every credit for the tax and period is listed, the ones that count for nothing included, each
 * with why. What counts is decided by {@see CreditsApplied} and not again here.
 */
final readonly class CreditLines
{
    public function __construct(private CreditsApplied $credits = new CreditsApplied) {}

    /**
     * @param  Metric  $before  what the credits are taken from
     * @param  ?int  $place  the jurisdiction it is owed in, where that is not the entity's own
     * @param  list<int>|null  $elsewhere  jurisdictions whose credits stand with a liability of their
     *                                     own; null where every other one's do
     * @param  CreditsAbroad|null  $abroad  what a rule says of tax paid in other countries, for a tax on a profit
     * @return array{0: list<TaxComputationLine>, 1: Metric} the lines, and what they come to
     */
    public function against(LegalEntity $entity, string $tax, string $from, string $to, string $currency, Metric $before, ?int $place = null, ?array $elsewhere = [], ?CreditsAbroad $abroad = null): array
    {
        $register = $this->credits->against($entity, $tax, $from, $to, $before, $currency, new TaxDisclosure(recorded: true, modelled: true), $place, $elsewhere, $abroad);
        $books = count(EntityBooks::verifiedCompanies($entity));
        $listed = [...$register['counted'], ...$register['review_required'], ...$register['excluded']];

        $lines = [
            ...array_map(static fn (array $credit): TaxComputationLine => self::line($credit, $books > 1), $listed),
            ...array_map(self::ofALimit(...), $register['limits']),
        ];

        return [$lines, match (true) {
            $listed === [] => Metric::estimated(
                Money::zero($currency),
                'No credit for this tax and period is on the register. One that nobody recorded is not known here.',
                [],
                'لا يوجد في السجل ائتمان على هذه الضريبة لهذه الفترة. ولا يُعرف هنا ما لم يسجّله أحد.',
            ),
            $before->money() === null => $before,
            $books > 1 && $register['counted'] !== [] => Metric::unavailable(
                Unavailable::RULES_DO_NOT_SETTLE_IT,
                'Nothing says which of the entity\'s books the credits on the register are for.',
                [],
                'لا يبيّن شيء لأي دفاتر الكيان تعود الائتمانات المسجَّلة.',
            ),
            default => Metric::estimated(
                $register['credits_applied']->money() ?? Money::zero($currency),
                'The credits that count, up to what there is to reduce.',
                [],
                'الائتمانات المحتسبة، بقدر ما يوجد ليُخفَّض.',
            ),
        }];
    }

    /** @param  array<string, mixed>  $credit */
    private static function line(array $credit, bool $sharedBooks): TaxComputationLine
    {
        $reasons = $credit['reasons'];

        // A credit is the entity's. Counted against each of two books, it would be used twice.
        if ($reasons === [] && $sharedBooks) {
            $reasons = [[
                'reason' => 'This credit belongs to the entity, which keeps more than one set of books, and nothing says which of them it is for.',
                'reason_ar' => 'يعود هذا الائتمان إلى الكيان الذي يمسك أكثر من مجموعة دفاتر، ولا يبيّن شيء لأيها هو.',
            ]];
        }

        return new TaxComputationLine(
            'credit:'.$credit['credit_id'], TaxComputationLine::MEMO,
            'Credit '.$credit['credit_id'].', '.PeriodName::between($credit['period']['from'], $credit['period']['to'], 'en', within: true),
            'ائتمان '.$credit['credit_id'].'، '.PeriodName::between($credit['period']['from'], $credit['period']['to'], 'ar'),
            $credit['amount'],
            how: $reasons === [] ? trim('Counted. '.($credit['remark'] ?? '')) : 'Not counted. '.implode(' ', array_column($reasons, 'reason')),
            howAr: $reasons === [] ? trim('محتسَب. '.($credit['remark_ar'] ?? '')) : 'غير محتسَب. '.implode(' ', array_column($reasons, 'reason_ar')),
        );
    }

    /**
     * The most that counts of the tax paid in one country, or in all of them, with how that was worked out.
     *
     * @param  array<string, mixed>  $limit
     */
    private static function ofALimit(array $limit): TaxComputationLine
    {
        $in = $limit['country'] ?? ['name' => 'other countries', 'name_ar' => 'دول أخرى'];

        return new TaxComputationLine(
            $limit['key'], TaxComputationLine::MEMO, 'Most that counts of the tax paid in '.$in['name'], 'أقصى ما يُحتسب من الضريبة المدفوعة في '.$in['name_ar'],
            $limit['limit'], $limit['income'], null, $limit['rule_key'], $limit['rule_version_id'], $limit['how'], $limit['how_ar'],
        );
    }
}
