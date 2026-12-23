<?php

declare(strict_types=1);

namespace App\Domain\Legal\Risk;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use App\Models\LegalRisk;

/**
 * One risk's money as a figure a screen can print: exact, estimated, a range, or why there is none.
 *
 * Only an amount an authority imposed or the business agreed to is exact. Every other one is an
 * estimate and says what it rests on, so that it is never read as something owed.
 */
final class RiskMoney
{
    /** @var array<string, array{0: string, 1: string}> */
    private const RESTS_ON = [
        RiskVocabulary::ESTIMATED_FROM_A_RULE => [
            'Worked out from what a rule charges. Nobody has imposed it.',
            'محسوبة مما تنصّ عليه القاعدة، ولم يفرضها أحد.',
        ],
        RiskVocabulary::ASSUMED => [
            'Somebody\'s working assumption. No rule and no authority states it.',
            'افتراض وضعه أحد المستخدمين، ولا تنصّ عليه قاعدة ولا جهة.',
        ],
    ];

    private const NO_RULE = [
        'No approved rule states what this breach costs.',
        'لا توجد قاعدة معتمدة تحدّد غرامة هذه المخالفة.',
    ];

    private const NOT_RECORDED = [
        'Nobody has recorded an amount for this penalty.',
        'لم يُسجَّل مبلغ لهذه الغرامة.',
    ];

    public static function penalty(LegalRisk $risk): Metric
    {
        $bounds = $risk->penaltyBounds();

        if ($bounds === null) {
            $noRule = $risk->amount_unavailable_reason === Unavailable::NO_RATE_RULE_IN_FORCE;
            [$why, $whyAr] = $noRule ? self::NO_RULE : self::NOT_RECORDED;

            return Metric::unavailable(
                $noRule ? Unavailable::NO_RATE_RULE_IN_FORCE : Unavailable::NOT_YET_MEASURED, $why, [], $whyAr,
            );
        }

        $currency = (string) $risk->penalty_currency;
        [$low, $high] = [Money::of($bounds[0], $currency), Money::of($bounds[1], $currency)];
        [$basis, $basisAr] = self::RESTS_ON[(string) $risk->penalty_basis] ?? [null, null];

        return match (true) {
            $basis === null => Metric::ok($low),
            $risk->isPenaltyBand() => Metric::range($low, $high, $basis, [], $basisAr),
            default => Metric::estimated($low, $basis, [], $basisAr),
        };
    }

    /**
     * What a risk said of its penalty before a decision took over from it: an estimate is one still.
     *
     * @param  array<string, mixed>  $was  as {@see RiskRegister::priced()} kept it
     */
    public static function before(array $was): Metric
    {
        return self::penalty((new LegalRisk)->forceFill(RiskRegister::pricedAs($was)));
    }

    /** What the matter may cost beyond the penalty: always somebody's estimate. */
    public static function impact(LegalRisk $risk): ?Metric
    {
        return $risk->financial_impact === null ? null : Metric::estimated(
            Money::of((string) $risk->financial_impact, (string) $risk->financial_impact_currency),
            'Entered by the person who recorded the risk.',
            [],
            'أدخله من سجّل المخاطرة.',
        );
    }
}
