<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Support\PeriodName;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;

/**
 * What one set of books has to hold back from its suppliers and hand to the authority, one line for
 * each document.
 *
 * The lines are those of {@see WithholdingSchedule}. A document is named by its number and its
 * supplier by the country, and by no name: who was paid is on the schedule, for whoever may read it.
 *
 * For a place abroad only the documents that fall under it are read, and the ones nobody can place are
 * a line with no figure.
 */
final readonly class WithholdingReturn
{
    public const KIND = 'withholding_tax';

    public const TOTAL = 'withholding_due';

    public const FIGURES = [self::TOTAL];

    public function __construct(private RulesInForce $rules = new RulesInForce) {}

    /**
     * @param  ?DocumentsThere  $there  for a place abroad: its documents, beside the entity as
     *                                  {@see RegisteredPlace::seen()} gives it
     */
    public function of(Company $book, LegalEntity $entity, string $from, string $to, ?DocumentsThere $there = null): TaxComputation
    {
        $currency = strtoupper((string) $book->currency_code);
        $schedule = WithholdingSchedule::of($this->rules, $entity, [(int) $book->id], $from, $to, $currency, $there);
        $refuse = static fn (string $key, Metric $why): TaxComputation => TaxComputation::refused(
            self::KIND, $from, $to, $currency, $key, (string) $why->detail, (string) $why->detailAr, (string) $why->reason,
        );

        if ($schedule->currency instanceof Metric) {
            return $refuse('currency_not_settled', $schedule->currency);
        }

        $total = $schedule->estimated();

        if (! $total->isAvailable() && $total->reason === Unavailable::NO_RATE_RULE_IN_FORCE) {
            return $refuse('no_approved_rate', $total);
        }

        if ($schedule->currency === null) {
            return $refuse('books_not_complete', $schedule->base());
        }

        $countries = Jurisdiction::query()->where('level', 'country')
            ->whereIn('country_code', array_filter(array_column(array_column($schedule->lines, 'supplier'), 'country')))
            ->get()->keyBy('country_code');
        $lines = array_map(static fn (array $line): TaxComputationLine => self::line($line, $countries->get((string) $line['supplier']['country'])), $schedule->lines);
        [$name, $nameAr] = $there?->place->names() ?? ['', ''];
        $open = $there?->whyOpen(ofSales: false);

        if ($open !== null) {
            $lines[] = new TaxComputationLine(
                'documents:open', TaxComputationLine::LINE, 'Suppliers\' documents not settled to fall under '.$name, 'مستندات موردين لم يُحسم خضوعها للضريبة في '.$nameAr,
                Metric::missing(Unavailable::RULES_DO_NOT_SETTLE_IT, $open[0], $open[1], ['documents' => count($there->openPurchases)]),
            );
        }

        // What a branch there pays to a third country is connected with it by nothing the books say.
        [$beyond, $beyondAr] = $there === null ? ['', ''] : [
            ' A document that nothing on record connects with '.$name.' is not among them.',
            ' ولا تدخل فيها مستندات لا يربطها بـ'.$nameAr.' شيء مسجَّل.',
        ];

        return new TaxComputation(self::KIND, $from, $to, $schedule->currency->code, [
            ...$lines,
            new TaxComputationLine(self::TOTAL, TaxComputationLine::TOTAL, 'Withholding due', 'ضريبة الاستقطاع المستحقة', TaxComputation::total(
                $lines, $schedule->currency->code,
                'The approved rate on each supplier\'s document. Suppliers are taken to be resident in the country recorded for them.'.$beyond,
                'النسبة المعتمدة على كل مستند مورّد. ويُعدّ المورّد مقيماً في الدولة المسجَّلة له.'.$beyondAr,
            ), madeOf: TaxComputation::adding($lines)),
        ]);
    }

    /** @param  array<string, mixed>  $line  of the schedule */
    private static function line(array $line, ?Jurisdiction $country): TaxComputationLine
    {
        $code = $line['supplier']['country'];
        $working = $line['working'] instanceof TaxWorking ? $line['working'] : null;
        [$how, $howAr] = match (true) {
            $working !== null => $working->inWords(),
            $line['working'] instanceof Metric => [(string) $line['working']->detail, (string) $line['working']->detailAr],
            $line['why'] !== null => $line['why'],
            default => [
                'The country of this supplier is not recorded, so whether a rate reaches it is not known. It is left out of the total.',
                'لم تُسجَّل دولة هذا المورّد، فلا يُعرف هل تشمله نسبة. وقد تُرك خارج المجموع.',
            ],
        };

        return new TaxComputationLine(
            'document:'.$line['document']['id'],
            in_array($line['state'], [WithholdingSchedule::NOT_COVERED, WithholdingSchedule::NO_COUNTRY], true) ? TaxComputationLine::MEMO : TaxComputationLine::LINE,
            implode(', ', array_filter([$line['document']['number'], PeriodName::day((string) $line['document']['date'], 'en')])),
            implode('، ', array_filter([$line['document']['number'], PeriodName::day((string) $line['document']['date'], 'ar')])),
            match (true) {
                $line['working'] instanceof TaxWorking => Metric::estimated($line['working']->tax, $how, [], $howAr),
                $line['working'] instanceof Metric => $line['working'],
                $line['state'] === WithholdingSchedule::OPEN => Metric::unavailable(Unavailable::RATE_NOT_SETTLED, $how, $line['meta'], $howAr),
                default => null,
            },
            $line['base'],
            $working?->steps['rate'],
            $line['settled']['rule_key'] ?? null,
            $line['settled']['rule_version_id'] ?? null,
            $how, $howAr,
            $country?->name ?? $code,
            $country?->name_ar ?? $country?->name ?? $code,
            $working,
        );
    }
}
