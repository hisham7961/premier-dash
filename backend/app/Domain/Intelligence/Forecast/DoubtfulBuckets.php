<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Forecast;

use App\Domain\Analytics\Support\CommercialBasis;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Support\Figures;

/**
 * The buckets of a history that are estimates or have no figure, and what may be said in spite of them.
 *
 * A quantity counted off invoice lines is an estimate while some of those lines may be the cost of a
 * sale. Months read again since stand beside months that were not, so a line through both can fall or
 * rise with the reading of the lines and with nothing the business did. A series of bare values cannot
 * show that, which is why the figures themselves are kept here beside it.
 */
final class DoubtfulBuckets
{
    /**
     * @param  array<string, Metric>  $estimates  By bucket, oldest first.
     * @param  array<string, Metric>  $missing  Buckets whose figure was refused, oldest first.
     * @param  list<string>  $measured  Every bucket the series holds, the estimates among them.
     */
    public function __construct(
        private readonly array $estimates,
        private readonly array $missing,
        private readonly array $measured,
    ) {}

    /** The projection, or why there is none where most of what it was fitted on may hold the cost of a sale. */
    public function judge(Projection $projection): Projection
    {
        $fitted = array_values(array_diff($this->measured, $projection->excluded));
        $holding = count(array_intersect($fitted, $this->holdingCosts()));
        $all = count($fitted);

        if (! $projection->available || $holding * 2 <= $all) {
            return $projection;
        }

        return Projection::insufficient(
            ($holding === $all ? 'All '.$all.' periods' : $holding.' of the '.$all.' periods')
                .' this projection would be fitted on may hold the cost of a sale beside the sale, so more '
                .'may have been counted in them than was sold. A line through them would carry that on into '
                .'periods that have not happened. A reconciliation of the invoice lines settles it, not an '
                .'incremental synchronisation.',
            ($holding === $all ? 'كل الفترات الـ'.$all.' التي' : $holding.' من أصل '.Figures::periods($all))
                .' كان الإسقاط سيُبنى عليها قد تضمّ تكلفة البيع إلى جانب البيع نفسه، فقد يزيد ما عُدّ فيها '
                .'على ما بيع. والخطّ الممدود عبرها يحمل ذلك إلى فترات لم تأتِ بعد. ومطابقة سطور الفواتير '
                .'تحسم ذلك، لا المزامنة التزايدية.',
        );
    }

    /**
     * The unusual buckets, without those whose own figure may be too high for this reason alone.
     *
     * @param  list<Anomaly>  $anomalies
     * @return list<Anomaly>
     */
    public function sureEnough(array $anomalies): array
    {
        if ($this->baselineUnknown()) {
            return [];
        }

        $holding = $this->holdingCosts();

        return array_values(array_filter(
            $anomalies,
            static fn (Anomaly $found): bool => ! in_array($found->bucket, $holding, true),
        ));
    }

    /** Why nothing is called unusual at all, where most of the history may hold the cost of a sale. */
    public function noBaseline(): ?Unavailable
    {
        return ! $this->baselineUnknown() ? null : new Unavailable(Unavailable::NO_BASELINE, [
            'en' => 'Most of these periods may hold the cost of a sale beside the sale, so there is no figure '
                .'to call another one unusual against.',
            'ar' => 'أغلب هذه الفترات قد تضمّ تكلفة البيع إلى جانب البيع نفسه، فلا رقم يُقاس عليه غير المعتاد.',
        ]);
    }

    /**
     * What a reader of the chart, of the table or of the answer has to be told, whole sentences.
     *
     * @return list<array{en: string, ar: string}>
     */
    public function notes(Projection $projection): array
    {
        $notes = [];

        if ($this->estimates !== []) {
            $count = count($this->estimates);
            $all = count($this->measured);
            $last = self::last($this->estimates, static fn (Metric $figure, string $locale): ?string => $figure->basisIn($locale));

            $notes[] = [
                'en' => ($count === $all
                    ? ($all === 1 ? 'The one period of this history is an estimate' : 'All '.$all.' periods of this history are estimates')
                    : $count.' of the '.$all.' periods of this history '.($count === 1 ? 'is an estimate' : 'are estimates'))
                    .' and not '.($count === 1 ? 'a measured figure' : 'measured figures').'.'
                    .($projection->available ? ' What is projected from this history is no surer than that.' : '')
                    .($this->holdingCosts() === [] || $this->baselineUnknown() ? '' : ' A period that may hold the cost of a sale is not marked as unusual.')
                    .$last['en'],
                'ar' => ($count === $all
                    ? ($all === 1 ? 'الفترة الوحيدة في هذا التاريخ تقدير لا رقم مقاس' : 'كل الفترات الـ'.$all.' في هذا التاريخ تقديرات لا أرقام مقاسة')
                    : 'في هذا التاريخ '.$count.' من أصل '.Figures::periods($all).' تقدير لا رقم مقاس').'.'
                    .($projection->available ? ' وما يُسقَط من هذا التاريخ ليس أوثق منها.' : '')
                    .($this->holdingCosts() === [] || $this->baselineUnknown() ? '' : ' والفترة التي قد تضمّ تكلفة البيع لا تُعلَّم غير معتادة.')
                    .$last['ar'],
            ];
        }

        if ($this->missing !== []) {
            $last = self::last($this->missing, static fn (Metric $figure, string $locale): ?string => $figure->explained()[$locale]);

            if ($last['en'] !== '') {
                $notes[] = ['en' => 'Why a period has no figure.'.$last['en'], 'ar' => 'لماذا لا رقم لفترة.'.$last['ar']];
            }
        }

        return $notes;
    }

    /**
     * What one point of the history says of itself. Nothing where it was measured.
     *
     * @return array{state?: string, basis?: ?string, basis_ar?: ?string}
     */
    public function stateOf(string $bucket): array
    {
        $figure = $this->estimates[$bucket] ?? null;

        return $figure === null ? [] : [
            'state' => $figure->state,
            'basis' => $figure->basis,
            'basis_ar' => $figure->basisAr ?? $figure->basis,
        ];
    }

    /** @return list<string> */
    private function holdingCosts(): array
    {
        return array_keys(array_filter($this->estimates, CommercialBasis::mayHoldCosts(...)));
    }

    private function baselineUnknown(): bool
    {
        return count($this->holdingCosts()) * 2 > count($this->measured);
    }

    /**
     * The newest of them by name and in its own words, because each period has its own.
     *
     * @param  array<string, Metric>  $figures
     * @param  callable(Metric, string): ?string  $words
     * @return array{en: string, ar: string}
     */
    private static function last(array $figures, callable $words): array
    {
        $bucket = (string) array_key_last($figures);
        $named = str_ends_with($bucket, ' 00:00:00') ? substr($bucket, 0, -9) : $bucket;
        $en = $words($figures[$bucket], 'en');
        $ar = $words($figures[$bucket], 'ar');

        return [
            'en' => $en === null ? '' : ' '.$named.': '.$en,
            'ar' => $ar === null ? '' : ' '.Figures::inline($named).': '.$ar,
        ];
    }
}
