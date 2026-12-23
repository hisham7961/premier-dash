<?php

declare(strict_types=1);

namespace App\Domain\Legal\Audit;

use App\Domain\Access\Book;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Filings\FilingFigures;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\CorporateTaxComputation as Working;
use App\Domain\Legal\Tax\FiledTax;
use App\Domain\Legal\Tax\ProfitTaxPlaces;
use App\Domain\Legal\Tax\RatesInForce;
use App\Domain\Legal\Tax\TaxesOnRecord;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalAuditRun;
use App\Models\LegalEntity;

/**
 * The tax on the profit of one of the company's own years, beside what is on record of it.
 *
 * Worked out as the tax report works it out: from the books of one company on Odoo, or from its own entries
 * where it is not there, by the rules in force on the last day of the year, for each place that taxed the
 * profit then. Two companies of one business, and two places, are two lines and are never added together. A
 * line that could not be worked out says why, and the year is said to have been compared only where at least
 * one could.
 */
final readonly class ProfitTaxOfThen implements PeriodCheck
{
    /** What the tax is worked out from, in its order. The first that has no figure is why the tax has none. */
    private const PARTS = [Working::ACCOUNTING_PROFIT, Working::LOSSES, Working::CHARGE, Working::CREDITS, Working::DUE];

    public function __construct(
        private RulesInForce $rules,
        private FilingFigures $figures,
        private TaxesOnRecord $known,
    ) {}

    /** The name of the figure, for whoever asks who may read it. */
    public static function figure(): string
    {
        return FiledTax::DUE[TaxType::CORPORATE_INCOME][0];
    }

    public function of(LegalAuditRun $run, LegalEntity $entity, AuditPeriod $period, array $scope): PeriodOutcome
    {
        if (! $period->isAFinancialYear()) {
            return PeriodOutcome::notChecked(Unavailable::FINANCIAL_YEAR_NOT_RECORDED, [
                'en' => 'Nobody has recorded when this company\'s financial year opened on these days, so the year its profit is taxed over is not known.',
                'ar' => 'لم يسجّل أحد متى بدأت السنة المالية لهذه الشركة في هذه الأيام، فلا تُعرف السنة التي يُحتسب عليها ضريبة ربحها.',
            ]);
        }

        [$from, $to] = [$period->start->toDateString(), $period->end->toDateString()];
        $places = ProfitTaxPlaces::of($entity, $to)->taxing;

        if ($places === []) {
            return PeriodOutcome::notChecked(Unavailable::NO_RATE_RULE_IN_FORCE, [
                'en' => 'No approved rule states a rate of tax on profit on the last day of this year for any place this company was in. That is not the same as no tax being owed.',
                'ar' => 'لا تنص أي قاعدة معتمَدة على نسبة لضريبة الأرباح في آخر يوم من هذه السنة لأي مكان كانت فيه هذه الشركة. وهذا لا يعني عدم استحقاق ضريبة.',
            ]);
        }

        $books = $run->companyIds() === [] ? [$entity] : Company::query()->whereKey($run->companyIds())->orderBy('id')->get()->all();
        $items = [];
        $findings = [];
        $versions = [];

        foreach ($books as $book) {
            foreach ($places as $place) {
                [$item, $behind, $finding] = $this->line($entity, $book, $place, $period, $scope);
                $items[] = $item;
                $versions = [...$versions, ...$behind];
                $findings = [...$findings, ...($finding === null ? [] : [$finding])];
            }
        }

        $why = array_values(array_filter(array_column($items, 'reason')));

        // Every line lacks something: nothing of this year was compared, whatever the last one says.
        return count($why) === count($items)
            ? PeriodOutcome::notChecked(
                $why[0]['code'] ?? Unavailable::NO_COMPANY_IN_SCOPE,
                $why[0] ?? Unavailable::describe(Unavailable::NO_COMPANY_IN_SCOPE),
                ['items' => $items],
            )
            : PeriodOutcome::examined($versions, $findings, ['items' => $items], $to);
    }

    /**
     * @param  array<string, mixed>  $scope
     * @return array{0: array<string, mixed>, 1: list<int>, 2: ?AuditFinding}
     */
    private function line(LegalEntity $entity, Company|LegalEntity $book, Jurisdiction $place, AuditPeriod $period, array $scope): array
    {
        [$from, $to] = [$period->start->toDateString(), $period->end->toDateString()];
        // A company that is not on Odoo has no number there to be named by.
        $about = [...($book instanceof Company ? ['company_id' => (int) $book->id] : []), 'jurisdiction_id' => (int) $place->id];
        $recordOf = fn (Book $of): RecordOfATax => RecordOfATax::of($this->known, $entity, $of, [(int) $place->id], TaxType::CORPORATE_INCOME, $from, $to);
        $worked = $this->figures->of(array_map(static fn (string $part): string => Working::KIND.'.'.$part, self::PARTS), $book, $from, $to, $place);
        $asked = $worked['figures'][self::figure()]->money();

        if ($asked === null) {
            $figure = array_find($worked['figures'], static fn (Metric $part): bool => $part->money() === null) ?? $worked['figures'][self::figure()];
            $usual = Unavailable::describe((string) $figure->reason);

            return [[
                'tax' => TaxType::CORPORATE_INCOME, ...$about, 'stands' => ComparedLine::NOT_SETTLED, 'beside' => null,
                'reason' => ['code' => (string) $figure->reason, 'en' => $figure->detail ?? $usual['en'], 'ar' => $figure->detailAr ?? $usual['ar']],
            ], [], null];
        }

        $record = $recordOf(Book::of($book));
        $compared = TaxBesideItsRecord::of(
            $asked,
            $book instanceof Company ? $record->orFromBefore(static fn (): RecordOfATax => $recordOf(Book::ofEntity($entity))) : $record,
            null,
            TaxType::CORPORATE_INCOME,
            RatesInForce::in($this->rules, (int) $place->id, TaxType::CORPORATE_INCOME, $from, $to)->listed(),
            $period, $scope,
            [
                'en' => 'Look for the return of this year and record it, or what the authority set the tax at. Where none was handed in, take the year to whoever advises the company on tax.',
                'ar' => 'ابحث عن إقرار هذه السنة وسجّله، أو سجّل ما ربطته الجهة. وإن لم يُقدَّم إقرار فاعرض السنة على من يقدّم للشركة المشورة الضريبية.',
            ],
            $about,
        );

        return [[
            'tax' => TaxType::CORPORATE_INCOME, ...$about,
            'stands' => $compared->stands, 'beside' => $compared->beside, 'reason' => $compared->reason,
        ], $worked['rule_version_ids'], $compared->finding];
    }
}
