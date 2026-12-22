<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

use App\Domain\Money\CurrencyConverter;
use App\Models\ExpansionFact;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The four dimensions answered against the study's own profile — V4 §19 R19.11, R19.12, R19.14.
 *
 * *"Evaluate the eligibility-shaped dimensions — foreign ownership cap, permitted activities,
 * residence — against the study's own profile and return a per-jurisdiction outcome (permitted /
 * capped / not permitted / unknown) naming the rule version it came from, rather than displaying
 * prose."*
 *
 * ## Why the general answer is not the answer
 *
 * A cell says what a jurisdiction allows: *"foreign ownership capped at 49%."* That is true of the
 * jurisdiction and says nothing about THIS study, which intends to hold 100%. The general answer and
 * the answer to the question asked are different claims, and a comparison that showed only the first
 * would leave every reader doing the same arithmetic in their head — getting it wrong whenever the
 * cap and the intention are close.
 *
 * So each of the four is narrowed here: the cap against the intended share, the permitted activities
 * against the intended activities, residence against whether residence is needed at all, and the
 * audit threshold against the turnover band and the headcount. The narrowed answer travels beside
 * the general one, never instead of it, because a reader deciding between two jurisdictions needs to
 * know both what is allowed and whether what they want is.
 *
 * ## A band crossing a threshold answers `capped`
 *
 * Nobody knows the turnover of a company that does not exist, which is why R19.1 asks for a band
 * rather than a figure. When a statutory audit threshold falls INSIDE that band, the honest answer
 * is neither "you will need an audit" nor "you will not" — it is that the question turns on where in
 * the band the business lands, and `capped` with the threshold stated is how this vocabulary says
 * so.
 *
 * ## And `unknown` stays `unknown`
 *
 * A cell nobody has researched cannot be narrowed. The narrowing answers `unknown` and says the
 * general answer was unknown too, rather than assuming either that the restriction does not exist or
 * that it does.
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
    ): array {
        if (! $fact instanceof ExpansionFact || $fact->outcome === null) {
            return $this->answer(
                ExpansionDimension::UNKNOWN,
                'Nobody has researched this, so it cannot be answered against your own profile.',
                'لم يبحث أحد هذا، فلا يمكن الإجابة عنه بحسب ملفك.',
            );
        }

        $general = (string) $fact->outcome;

        if ($general === ExpansionDimension::UNKNOWN) {
            return $this->answer(
                ExpansionDimension::UNKNOWN,
                'The general position is not researched, so your own case cannot be read from it.',
                'الوضع العام غير مبحوث، فلا تُقرأ حالتك منه.',
            );
        }

        if ($general === ExpansionDimension::NOT_PERMITTED) {
            // Nothing in a profile makes a prohibition permissive. Answered without narrowing, and
            // said so, rather than silently returning the general answer as though it had been.
            return $this->answer(
                ExpansionDimension::NOT_PERMITTED,
                'Not permitted here at all, whatever the profile asks for.',
                'غير مسموح به هنا أصلاً، مهما طلب الملف.',
            );
        }

        return match ($dimension) {
            ExpansionDimension::FOREIGN_OWNERSHIP => $this->ownership($fact, $profile),
            ExpansionDimension::PERMITTED_ACTIVITIES => $this->activities($fact, $profile),
            ExpansionDimension::RESIDENCE => $this->residence($fact, $profile),
            ExpansionDimension::AUDIT_REQUIREMENTS => $this->audit($fact, $profile, $currency, $converter),

            // A dimension that is not evaluated has no narrowed answer, and saying it is `unknown`
            // would be saying something false about a cell that may be perfectly well researched.
            default => $this->answer(
                $general,
                'This dimension is described rather than answered against a profile.',
                'يُوصَف هذا البُعد ولا يُجاب عنه بحسب ملف.',
            ),
        };
    }

    /**
     * The intended share against the cap — R19.11's own example.
     *
     * The comparison is arithmetic and the answer is a word, which is the whole point of the
     * permission shape: a reader looking at "capped at 49%" beside "you want 100%" should not have
     * to do the subtraction, and whoever does it in their head gets it wrong when the two are close.
     */
    private function ownership(ExpansionFact $fact, ExpansionProfile $profile): array
    {
        $wanted = BigDecimal::of($profile->intendedOwnershipPercent);
        $cap = $fact->cap_percent === null ? null : BigDecimal::of((string) $fact->cap_percent);

        if ((string) $fact->outcome === ExpansionDimension::PERMITTED) {
            return $this->answer(
                ExpansionDimension::PERMITTED,
                'Full foreign ownership is permitted, so the intended '.$profile->intendedOwnershipPercent.'% is within it.',
                'الملكية الأجنبية الكاملة مسموح بها، فنسبة '.$profile->intendedOwnershipPercent.'% المقصودة داخلها.',
                ['intended_percent' => $profile->intendedOwnershipPercent],
            );
        }

        if ($cap === null) {
            return $this->answer(
                ExpansionDimension::UNKNOWN,
                'A cap is recorded without the share it caps at, so your intended share cannot be measured against it.',
                'سُجِّل قيدٌ دون النسبة التي يقف عندها، فلا يمكن قياس نسبتك المقصودة عليه.',
            );
        }

        if ($wanted->isLessThanOrEqualTo($cap)) {
            return $this->answer(
                ExpansionDimension::PERMITTED,
                'The intended '.$profile->intendedOwnershipPercent.'% is within the '.$fact->cap_percent.'% cap.',
                'نسبة '.$profile->intendedOwnershipPercent.'% المقصودة داخل حدّ '.$fact->cap_percent.'%.',
                ['intended_percent' => $profile->intendedOwnershipPercent, 'cap_percent' => (string) $fact->cap_percent],
            );
        }

        return $this->answer(
            ExpansionDimension::CAPPED,
            'The intended '.$profile->intendedOwnershipPercent.'% is above the '.$fact->cap_percent.'% cap, so a local shareholder or another entity form would be needed.',
            'نسبة '.$profile->intendedOwnershipPercent.'% المقصودة تتجاوز حدّ '.$fact->cap_percent.'%، فيلزم شريك محلي أو شكل قانوني آخر.',
            ['intended_percent' => $profile->intendedOwnershipPercent, 'cap_percent' => (string) $fact->cap_percent],
        );
    }

    /**
     * The intended activities against the permitted ones.
     *
     * The cell's own applicability names which activities it was researched for. An activity the
     * study intends and the cell does not name is NOT answered as prohibited: nobody researched it,
     * and the difference between "this is not allowed" and "nobody checked whether this is allowed"
     * is the difference between abandoning a plan and commissioning a question.
     */
    private function activities(ExpansionFact $fact, ExpansionProfile $profile): array
    {
        $researched = $this->listOf($fact->conditions()['activities'] ?? []);

        if ($researched === []) {
            return $this->answer(
                ExpansionDimension::UNKNOWN,
                'The cell does not say which activities it was researched for, so it cannot be read against yours.',
                'لا تذكر الخانة الأنشطة التي بُحثت من أجلها، فلا تُقرأ على أنشطتك.',
                ['intended_activities' => $profile->activities],
            );
        }

        $missing = array_values(array_diff($profile->activities, $researched));
        $covered = array_values(array_intersect($profile->activities, $researched));

        if ($missing === []) {
            return $this->answer(
                (string) $fact->outcome,
                'Every activity this study intends is among those researched here.',
                'كل نشاط تقصده هذه الدراسة من بين ما بُحث هنا.',
                ['intended_activities' => $profile->activities, 'researched_activities' => $researched],
            );
        }

        return $this->answer(
            ExpansionDimension::UNKNOWN,
            'Nobody has researched '.implode(', ', $missing).' here. That is not a statement that it is prohibited.',
            'لم يبحث أحد هنا: '.implode('، ', $missing).'. وليس هذا قولاً بأنه محظور.',
            [
                'intended_activities' => $profile->activities,
                'researched_activities' => $researched,
                'unresearched_activities' => $missing,
                'covered_activities' => $covered,
            ],
        );
    }

    /**
     * Residence, asked only where the study needs it.
     *
     * A study that does not need residence gets the general answer and a sentence saying the
     * question was not asked — rather than `permitted`, which would read as an assurance about a
     * thing nobody enquired into.
     */
    private function residence(ExpansionFact $fact, ExpansionProfile $profile): array
    {
        if (! $profile->residenceNeeded) {
            return $this->answer(
                (string) $fact->outcome,
                'This study does not ask for residence, so the position is shown and not applied.',
                'لا تطلب هذه الدراسة إقامة، فيُعرض الوضع ولا يُطبَّق.',
                ['residence_needed' => false],
            );
        }

        return $this->answer(
            (string) $fact->outcome,
            (string) $fact->outcome === ExpansionDimension::CAPPED
                ? 'Residence is available under the condition this cell states, which this study needs to meet.'
                : 'Residence is available through this entity form, which this study needs.',
            (string) $fact->outcome === ExpansionDimension::CAPPED
                ? 'الإقامة متاحة بالشرط الذي تذكره هذه الخانة، وعلى هذه الدراسة استيفاؤه.'
                : 'الإقامة متاحة عبر هذا الشكل القانوني، وهو ما تحتاجه هذه الدراسة.',
            ['residence_needed' => true, 'cap_percent' => $fact->cap_percent === null ? null : (string) $fact->cap_percent],
        );
    }

    /**
     * The statutory audit threshold against the turnover band and the headcount — R19.12.
     *
     * The band is the reason this cannot be a yes or a no. Nobody knows the turnover of a company
     * that does not exist, so §19 asks for a band — and when the threshold falls inside it, the
     * honest answer is that the question turns on where in the band the business lands. `capped`
     * with the threshold stated is how that is said; answering `permitted` or `not_permitted` would
     * be picking an end of the band and calling it the figure.
     */
    private function audit(ExpansionFact $fact, ExpansionProfile $profile, string $studyCurrency, ?CurrencyConverter $converter): array
    {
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
                'No statutory audit threshold is researched here, so this study cannot be measured against one.',
                'لا يوجد حدّ تدقيق نظامي مبحوث هنا، فلا يمكن قياس هذه الدراسة عليه.',
                $basis,
            );
        }

        // The headcount is a plain comparison: a number against a number.
        if ($headcountThreshold !== null && $profile->headcount !== null
            && $profile->headcount >= (int) $headcountThreshold) {
            return $this->answer(
                ExpansionDimension::NOT_PERMITTED,
                'A headcount of '.$profile->headcount.' reaches the statutory threshold of '.$headcountThreshold.', so an audit is required.',
                'عدد موظفين قدره '.$profile->headcount.' يبلغ الحدّ النظامي '.$headcountThreshold.'، فالتدقيق مطلوب.',
                $basis,
            );
        }

        if ($threshold === null || $profile->turnoverBandLow === null) {
            return $this->answer(
                ExpansionDimension::UNKNOWN,
                'There is a threshold but this study states no turnover band to measure against it.',
                'يوجد حدٌّ لكن هذه الدراسة لا تذكر نطاق إيرادات يُقاس عليه.',
                $basis,
            );
        }

        // The turnover is in the study's currency and the threshold is in the place's own. Set side
        // by side as bare numbers they would answer a question about neither.
        $limit = $this->thresholdIn($studyCurrency, (string) $threshold, $fact, $converter);

        if ($limit === null) {
            return $this->answer(
                ExpansionDimension::UNKNOWN,
                'The threshold is in '.($currency ?? 'a currency nobody recorded').' and the expected turnover in '.$studyCurrency.', with no exchange rate on file to compare them.',
                'الحدّ بعملة '.($currency ?? 'لم تُسجَّل').' والإيرادات المتوقعة بعملة '.$studyCurrency.'، ولا يوجد سعر صرف مسجَّل للمقارنة بينهما.',
                $basis,
            );
        }

        $basis['threshold_in_study_currency'] = $currency === $studyCurrency ? null : (string) $limit;
        $low = BigDecimal::of($profile->turnoverBandLow);
        $high = BigDecimal::of((string) $profile->turnoverBandHigh);

        if ($low->isGreaterThanOrEqualTo($limit)) {
            return $this->answer(
                ExpansionDimension::NOT_PERMITTED,
                'Even the low end of the expected turnover is at or above the threshold of '.$threshold.' '.$currency.', so an audit is required.',
                'حتى الطرف الأدنى من الإيرادات المتوقعة يبلغ الحدّ '.$threshold.' '.$currency.' أو يتجاوزه، فالتدقيق مطلوب.',
                $basis,
            );
        }

        if ($high->isLessThan($limit)) {
            return $this->answer(
                ExpansionDimension::PERMITTED,
                'The whole expected turnover band is below the threshold of '.$threshold.' '.$currency.', so no statutory audit is triggered by turnover.',
                'نطاق الإيرادات المتوقعة كله دون الحدّ '.$threshold.' '.$currency.'، فلا يترتب تدقيق نظامي على الإيرادات.',
                $basis,
            );
        }

        return $this->answer(
            ExpansionDimension::CAPPED,
            'The threshold of '.$threshold.' '.$currency.' falls inside the expected turnover band, so whether an audit is required turns on where in that band the business lands.',
            'يقع الحدّ '.$threshold.' '.$currency.' داخل نطاق الإيرادات المتوقعة، فوجوب التدقيق يتوقف على موضع المنشأة داخل ذلك النطاق.',
            $basis,
        );
    }

    /** The threshold in the study's currency, on the day it was read, or null where no rate says. */
    private function thresholdIn(string $studyCurrency, string $threshold, ExpansionFact $fact, ?CurrencyConverter $converter): ?BigDecimal
    {
        if ($fact->currency === null) {
            return null;
        }

        try {
            return $fact->currency === $studyCurrency
                ? BigDecimal::of($threshold)
                : ($converter ?? CurrencyConverter::make())
                    ->convertRaw($threshold, (string) $fact->currency, $studyCurrency, $fact->as_of ?? CarbonImmutable::now())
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
