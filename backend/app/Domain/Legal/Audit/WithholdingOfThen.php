<?php

declare(strict_types=1);

namespace App\Domain\Legal\Audit;

use App\Domain\Access\Book;
use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\TaxesOnRecord;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\Tax\WithholdingSchedule;
use App\Models\LegalAuditRun;
use App\Models\LegalEntity;

/**
 * The tax that was to be held back from suppliers, beside what is on record of it.
 *
 * What was to be held back is what the tax page works out: each document at the rate of its own day, by
 * the country of its supplier. It is set beside the return or the assessment of the same days, and where
 * there is neither beside what the suppliers' own documents show as held back.
 *
 * A business that holds the tax back when it pays shows nothing of it on a document. So where nothing at
 * all is on record that is what is said, and never that nothing was held back.
 */
final readonly class WithholdingOfThen implements PeriodCheck
{
    public function __construct(private RulesInForce $rules, private TaxesOnRecord $known) {}

    public function of(LegalAuditRun $run, LegalEntity $entity, AuditPeriod $period, array $scope): PeriodOutcome
    {
        [$from, $to] = [$period->start->toDateString(), $period->end->toDateString()];
        $schedule = WithholdingSchedule::of($this->rules, $entity, $run->companyIds(), $from, $to, $run->currency_code);
        $asked = $schedule->estimated();

        if ($asked->money() === null) {
            return PeriodOutcome::because($asked);
        }

        $place = (int) $entity->jurisdiction_id;
        $rates = $schedule->rates->rates;
        $versions = array_map(static fn (array $pair): int => (int) $pair[1]->id, $rates->governing());
        $recordOf = fn (Book $book): RecordOfATax => RecordOfATax::of($this->known, $entity, $book, LawOfAPlace::reaching($place), TaxType::WITHHOLDING, $from, $to);
        $compared = TaxBesideItsRecord::of(
            $asked->money(),
            RecordOfATax::together(array_map(static fn (int $company): RecordOfATax => $recordOf(Book::ofCompany($company)), $run->companyIds()))
                ->orFromBefore(static fn (): RecordOfATax => $recordOf(Book::ofEntity($entity))),
            $schedule->withheldOnDocuments()->money(),
            TaxType::WITHHOLDING, $rates->listed(), $period, $scope,
            [
                'en' => 'Look for the returns of these days and record them, or what the authority set the tax at. Tax that was held back when a supplier was paid is not visible on the supplier\'s document, so it may have been held back and handed over all the same.',
                'ar' => 'ابحث عن إقرارات هذه الأيام وسجّلها، أو سجّل ما ربطته الجهة. والضريبة التي تُستقطع عند سداد المورّد لا تظهر في مستنده، فقد تكون استُقطعت وورِّدت رغم ذلك.',
            ],
        );
        $line = ['items' => [[
            'tax' => TaxType::WITHHOLDING, 'jurisdiction_id' => $place,
            'stands' => $compared->stands, 'beside' => $compared->beside, 'reason' => $compared->reason,
        ]]];

        return $compared->reason !== null
            ? PeriodOutcome::notChecked($compared->reason['code'], $compared->reason, $line)
            : PeriodOutcome::examined($versions, array_values(array_filter([
                self::withoutACountry($schedule, $versions, $period, $scope, (string) $run->currency_code), $compared->finding,
            ])), $line);
    }

    /**
     * @param  list<int>  $versions
     * @param  array<string, mixed>  $scope
     */
    private static function withoutACountry(WithholdingSchedule $schedule, array $versions, AuditPeriod $period, array $scope, string $currency): ?AuditFinding
    {
        $left = $schedule->excluded();

        if ($left === null) {
            return null;
        }

        $amount = $left['amount']->decimal();

        return new AuditFinding(
            type: FindingType::SUPPLIERS_WITHOUT_A_COUNTRY,
            scope: $scope,
            evidence: [[
                'kind' => 'suppliers_without_a_country', 'period_key' => $period->key,
                'documents' => $left['documents'], 'rule_version_ids' => $versions,
            ]],
            methodologyByLocale: FindingType::describe(FindingType::SUPPLIERS_WITHOUT_A_COUNTRY),
            confidence: FindingConfidence::INCOMPLETE_EVIDENCE,
            affectedPeriods: [$period->key],
            remediation: [
                'en' => 'Record the country of these suppliers in the accounting source and look at the period again. They are listed on the page about tax held back from suppliers.',
                'ar' => 'سجِّل بلد هؤلاء المورّدين في المصدر المحاسبي ثم افحص الفترة من جديد. وهم مذكورون في صفحة الضريبة المستقطَعة من المورّدين.',
            ],
            figures: $amount === null ? [] : ['purchases_without_a_country' => $amount],
            ruleVersionIds: $versions,
            currency: $amount === null ? null : $currency,
        );
    }
}
