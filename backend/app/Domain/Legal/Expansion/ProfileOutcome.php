<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

use App\Domain\Money\CurrencyConverter;
use App\Domain\Support\Figures;
use App\Models\ExpansionFact;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The four dimensions answered against the study's own profile: what a place allows, and whether
 * what this study intends is within it.
 *
 * A cell saying "foreign ownership up to 49%" is true of the place and says nothing about a study
 * that intends to hold 100%. The narrowed answer travels beside the general one and never instead
 * of it: somebody deciding between two places needs both.
 *
 * `capped` also answers a question that turns on something nobody knows yet, such as an audit limit
 * that falls inside the expected turnover. A cell nobody has looked up stays unknown.
 */
final class ProfileOutcome
{
    /**
     * Narrow one cell against the profile, or say why it cannot be narrowed.
     *
     * @param  string  $currency  the study's own, which its turnover is stated in
     * @return array{outcome: string, reason: string, reason_ar: string, basis: array<string, mixed>}
     */
    public function for(
        string $dimension,
        ?ExpansionFact $fact,
        ExpansionProfile $profile,
        string $currency,
        ?CurrencyConverter $converter = null,
        ?int $ratesOf = null,
    ): array {
        if (! $fact instanceof ExpansionFact || $fact->outcome === null) {
            return $this->answer(
                ExpansionDimension::UNKNOWN,
                'Nobody has looked this up here.',
                'لم يبحث أحد هذا هنا.',
            );
        }

        if ((string) $fact->outcome === ExpansionDimension::UNKNOWN) {
            return $this->answer(
                ExpansionDimension::UNKNOWN,
                'The general position is not known, so this study cannot be answered from it.',
                'الوضع العام غير معروف، فلا يُجاب منه عن هذه الدراسة.',
            );
        }

        return match ($dimension) {
            ExpansionDimension::FOREIGN_OWNERSHIP => $this->ownership($fact, $profile),
            ExpansionDimension::PERMITTED_ACTIVITIES => $this->activities($fact, $profile),
            ExpansionDimension::RESIDENCE => $this->residence($fact, $profile),
            ExpansionDimension::AUDIT_REQUIREMENTS => $this->audit($fact, $profile, $currency, $converter, $ratesOf),
            default => throw new \LogicException("{$dimension} is described and not answered against a profile."),
        };
    }

    /**
     * The intended share against the limit.
     *
     * The comparison is arithmetic and the answer is a word: a reader looking at "up to 49%" beside
     * "you want 100%" should not have to do the subtraction, and whoever does it in their head gets
     * it wrong when the two are close.
     */
    private function ownership(ExpansionFact $fact, ExpansionProfile $profile): array
    {
        $wanted = BigDecimal::of($profile->intendedOwnershipPercent);
        $cap = $fact->cap_percent === null ? null : BigDecimal::of((string) $fact->cap_percent);
        $share = self::percent($wanted);

        if ((string) $fact->outcome === ExpansionDimension::NOT_PERMITTED) {
            return $this->answer(
                ExpansionDimension::NOT_PERMITTED,
                'Foreign ownership is not permitted here at any share.',
                'الملكية الأجنبية غير مسموح بها هنا بأي نسبة.',
            );
        }

        if ((string) $fact->outcome === ExpansionDimension::PERMITTED) {
            return $this->answer(
                ExpansionDimension::PERMITTED,
                "Full foreign ownership is permitted, so the intended {$share} is allowed.",
                "الملكية الأجنبية الكاملة مسموح بها، فنسبة {$share} المقصودة مقبولة.",
                ['intended_percent' => $profile->intendedOwnershipPercent],
            );
        }

        if ($cap === null) {
            return $this->answer(
                ExpansionDimension::UNKNOWN,
                'A limit is recorded without the share it stops at, so the intended share cannot be measured against it.',
                'سُجِّل حدٌّ دون النسبة التي يقف عندها، فلا يمكن قياس النسبة المقصودة عليه.',
            );
        }

        $limit = self::percent($cap);
        $basis = ['intended_percent' => $profile->intendedOwnershipPercent, 'cap_percent' => (string) $fact->cap_percent];

        return $wanted->isLessThanOrEqualTo($cap)
            ? $this->answer(
                ExpansionDimension::PERMITTED,
                "The intended {$share} is within the {$limit} limit.",
                "نسبة {$share} المقصودة ضمن حدّ {$limit}.",
                $basis,
            )
            : $this->answer(
                ExpansionDimension::CAPPED,
                "The intended {$share} is above the {$limit} limit, so a local shareholder or another kind of company would be needed.",
                "نسبة {$share} المقصودة تتجاوز حدّ {$limit}، فيلزم شريك محلي أو نوع آخر من الشركات.",
                $basis,
            );
    }

    /**
     * The intended activities against the ones this was looked up for.
     *
     * An activity the study intends and the record does not name is not answered as prohibited:
     * nobody looked, and the difference between "this is not allowed" and "nobody checked" is the
     * difference between abandoning a plan and asking a question. The same holds for a prohibition,
     * which is about the activities it was found for and no others.
     */
    private function activities(ExpansionFact $fact, ExpansionProfile $profile): array
    {
        $researched = $this->listOf($fact->conditions()['activities'] ?? []);

        if ($researched === []) {
            return $this->answer(
                ExpansionDimension::UNKNOWN,
                'It is not recorded which activities this was looked up for, so it cannot be read against yours.',
                'لم يُسجَّل لأي أنشطة بُحث هذا، فلا يُقرأ على أنشطتك.',
                ['intended_activities' => $profile->activities],
            );
        }

        $missing = array_values(array_diff($profile->activities, $researched));
        $covered = array_values(array_intersect($profile->activities, $researched));
        $basis = ['intended_activities' => $profile->activities, 'researched_activities' => $researched];
        $outcome = (string) $fact->outcome;

        if ($outcome === ExpansionDimension::NOT_PERMITTED && $covered !== []) {
            return $this->answer(
                $outcome,
                self::named($covered, 'en').(count($covered) === 1 ? ' is' : ' are').' not permitted here.',
                'غير مسموح هنا بما يلي: '.self::named($covered, 'ar').'.',
                [...$basis, 'covered_activities' => $covered],
            );
        }

        if ($missing === []) {
            return $outcome === ExpansionDimension::PERMITTED
                ? $this->answer($outcome, 'Every activity this study intends is permitted here.', 'كل نشاط تقصده هذه الدراسة مسموح به هنا.', $basis)
                : $this->answer($outcome, 'Every activity this study intends is open here, under the condition stated.', 'كل نشاط تقصده هذه الدراسة متاح هنا بالشرط المذكور.', $basis);
        }

        return $this->answer(
            ExpansionDimension::UNKNOWN,
            'Nobody has looked up '.self::named($missing, 'en').' here. That does not mean it is prohibited.',
            'لم يبحث أحد هنا: '.self::named($missing, 'ar').'. وهذا لا يعني أنه محظور.',
            [...$basis, 'unresearched_activities' => $missing, 'covered_activities' => $covered],
        );
    }

    /**
     * Residence, asked only where the study needs it.
     *
     * A study that does not need residence gets the general answer and a sentence saying the
     * question was not asked, rather than `permitted`, which would read as an assurance about a
     * thing nobody enquired into.
     */
    private function residence(ExpansionFact $fact, ExpansionProfile $profile): array
    {
        $outcome = (string) $fact->outcome;

        [$said, $saidAr] = match (true) {
            ! $profile->residenceNeeded => [
                'This study does not need residence, so this is shown and not applied.',
                'لا تحتاج هذه الدراسة إلى إقامة، فيُعرض هذا ولا يُطبَّق.',
            ],
            $outcome === ExpansionDimension::NOT_PERMITTED => [
                'Residence is not available through a company here, and this study needs it.',
                'لا تتاح الإقامة هنا عن طريق شركة، وهذه الدراسة تحتاجها.',
            ],
            $outcome === ExpansionDimension::CAPPED => [
                'Residence is available under the condition stated, which this study would have to meet.',
                'الإقامة متاحة بالشرط المذكور، وعلى هذه الدراسة استيفاؤه.',
            ],
            default => [
                'Residence is available through a company here, which this study needs.',
                'الإقامة متاحة هنا عن طريق شركة، وهو ما تحتاجه هذه الدراسة.',
            ],
        };

        return $this->answer($outcome, $said, $saidAr, [
            'residence_needed' => $profile->residenceNeeded,
            ...$profile->residenceNeeded ? ['cap_percent' => $fact->cap_percent === null ? null : (string) $fact->cap_percent] : [],
        ]);
    }

    /**
     * The size at which an audit becomes compulsory, against the expected turnover and headcount.
     *
     * Nobody knows the turnover of a company that does not exist, so a study states a band. Where
     * the limit falls inside it the honest answer is that it depends on where in the band the
     * company lands; answering yes or no would be picking an end of the band and calling it the
     * figure.
     */
    private function audit(ExpansionFact $fact, ExpansionProfile $profile, string $studyCurrency, ?CurrencyConverter $converter, ?int $ratesOf): array
    {
        if ((string) $fact->outcome === ExpansionDimension::NOT_PERMITTED) {
            return $this->answer(
                ExpansionDimension::NOT_PERMITTED,
                'An audit is required here whatever the size of the company.',
                'التدقيق مطلوب هنا أياً كان حجم الشركة.',
            );
        }

        $conditions = $fact->conditions();
        $threshold = $conditions['turnover_threshold'] ?? null;
        $headcountThreshold = $conditions['headcount_threshold'] ?? null;
        $currency = $fact->currency;

        $basis = [
            'turnover_band' => $profile->turnoverBandLow === null ? null : [
                'low' => $profile->turnoverBandLow,
                'high' => $profile->turnoverBandHigh,
            ],
            'headcount' => $profile->headcount,
            'turnover_threshold' => $threshold === null ? null : (string) $threshold,
            'headcount_threshold' => $headcountThreshold === null ? null : (int) $headcountThreshold,
            'threshold_currency' => $currency,
            'as_of' => $fact->as_of?->toDateString(),
        ];

        if ($threshold === null && $headcountThreshold === null) {
            return $this->answer(
                ExpansionDimension::UNKNOWN,
                'Nobody has recorded the size at which an audit becomes compulsory here, so this study cannot be measured against it.',
                'لم يُسجَّل الحجم الذي يصبح عنده التدقيق إلزامياً هنا، فلا يمكن قياس هذه الدراسة عليه.',
                $basis,
            );
        }

        // The headcount is a plain comparison: a number against a number.
        if ($headcountThreshold !== null && $profile->headcount !== null
            && $profile->headcount >= (int) $headcountThreshold) {
            return $this->answer(
                ExpansionDimension::NOT_PERMITTED,
                "The expected number of employees, {$profile->headcount}, reaches the limit of {$headcountThreshold}, so an audit is required.",
                "عدد الموظفين المتوقع {$profile->headcount} يبلغ الحدّ {$headcountThreshold}، فالتدقيق مطلوب.",
                $basis,
            );
        }

        if ($threshold === null || $profile->turnoverBandLow === null) {
            return $this->answer(
                ExpansionDimension::UNKNOWN,
                'There is a limit, but this study does not say what turnover is expected.',
                'يوجد حدٌّ، لكن هذه الدراسة لا تذكر الإيراد المتوقع.',
                $basis,
            );
        }

        // The turnover is in the study's currency and the threshold is in the place's own. Set side
        // by side as bare numbers they would answer a question about neither.
        $limit = $this->thresholdIn($studyCurrency, (string) $threshold, $fact, $converter, $ratesOf);

        if ($limit === null) {
            return $this->answer(
                ExpansionDimension::UNKNOWN,
                'The limit is in '.($currency ?? 'a currency nobody recorded').' and the expected turnover in '.$studyCurrency.', with no exchange rate on file to compare them.',
                'الحدّ بعملة '.($currency ?? 'لم تُسجَّل').' والإيراد المتوقع بعملة '.$studyCurrency.'، ولا يوجد سعر صرف مسجَّل للمقارنة بينهما.',
                $basis,
            );
        }

        $basis['threshold_in_study_currency'] = $currency === $studyCurrency ? null : (string) $limit;
        $low = BigDecimal::of($profile->turnoverBandLow);
        $high = BigDecimal::of((string) $profile->turnoverBandHigh);
        $written = (string) Figures::money((string) $threshold, $currency);

        return match (true) {
            $low->isGreaterThanOrEqualTo($limit) => $this->answer(
                ExpansionDimension::NOT_PERMITTED,
                "Even the lowest expected turnover reaches the limit of {$written}, so an audit is required.",
                "حتى أدنى إيراد متوقع يبلغ الحدّ {$written}، فالتدقيق مطلوب.",
                $basis,
            ),
            $high->isLessThan($limit) => $this->answer(
                ExpansionDimension::PERMITTED,
                "The whole expected turnover is below the limit of {$written}, so its size does not call for an audit.",
                "الإيراد المتوقع كله دون الحدّ {$written}، فلا يستدعي حجمه تدقيقاً.",
                $basis,
            ),
            default => $this->answer(
                ExpansionDimension::CAPPED,
                "The limit of {$written} falls inside the expected turnover, so whether an audit is required depends on how much the company sells.",
                "يقع الحدّ {$written} داخل نطاق الإيراد المتوقع، فوجوب التدقيق يتوقف على حجم المبيعات.",
                $basis,
            ),
        };
    }

    /** A share as a person writes it: 49%, not 49.0000%. */
    private static function percent(BigDecimal $share): string
    {
        return $share->strippedOfTrailingZeros().'%';
    }

    /**
     * Activities in a sentence. A code written with underscores is read as the words in it.
     *
     * @param  list<string>  $activities
     */
    private static function named(array $activities, string $language): string
    {
        return implode($language === 'ar' ? '، ' : ', ', array_map(
            static fn (string $activity): string => (string) Figures::name(str_replace('_', ' ', $activity)),
            $activities,
        ));
    }

    /** The threshold in the study's currency, on the day it was read, or null where no rate says. */
    private function thresholdIn(string $studyCurrency, string $threshold, ExpansionFact $fact, ?CurrencyConverter $converter, ?int $ratesOf): ?BigDecimal
    {
        if ($fact->currency === null) {
            return null;
        }

        try {
            return $fact->currency === $studyCurrency
                ? BigDecimal::of($threshold)
                : ($converter ?? CurrencyConverter::make())
                    ->convertRaw($threshold, (string) $fact->currency, $studyCurrency, $fact->as_of ?? CarbonImmutable::now(), $ratesOf)
                    ->amount;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $basis
     * @return array{outcome: string, reason: string, reason_ar: string, basis: array<string, mixed>}
     */
    private function answer(string $outcome, string $reason, string $reasonAr, array $basis = []): array
    {
        return ['outcome' => $outcome, 'reason' => $reason, 'reason_ar' => $reasonAr, 'basis' => $basis];
    }

    /**
     * @return list<string>
     */
    private function listOf(mixed $raw): array
    {
        if (! is_array($raw)) {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn (mixed $v): string => is_string($v) ? trim($v) : '',
            $raw,
        ), static fn (string $v): bool => $v !== ''));
    }
}
