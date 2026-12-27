<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Datasets\Read;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * What a billing service charged subscribers, by its words: billed, collected, credited, asked for once. A bill is not
 * income that was recognised and none of these is what is subscribed by the month.
 */
final readonly class Billed
{
    /** @return array<string, array{billed: Metric, collected: Metric, once: Metric, credited: Metric, unpaid: Metric}> by currency */
    public function of(LegalEntity $company, DateRange $days): array
    {
        $rows = Read::of('bills', [(int) $company->id], self::span($days))->toBase()->select([])->selectRaw("currency, coalesce(sum(total) filter (where state in ('open', 'paid', 'written_off')), 0) as billed, coalesce(sum(paid) filter (where state in ('open', 'paid', 'written_off')), 0) as collected,
                coalesce(sum(total) filter (where subscription_key is null and state in ('open', 'paid', 'written_off')), 0) as once, coalesce(sum(credit) filter (where state <> 'void'), 0) as credited, coalesce(sum(total - coalesce(paid, 0)) filter (where state in ('open', 'written_off')), 0) as unpaid,
                count(*) filter (where paid is null and state in ('open', 'paid', 'written_off')) as untold, count(*) filter (where state in ('open', 'paid', 'written_off')) as all")
            ->groupBy('currency')->orderBy('currency')->get();
        $told = [];

        foreach ($rows as $row) {
            $currency = trim($row->currency);
            $amount = static fn (string $what): Metric => Metric::ok(Money::fromDatabase($row->{$what}, $currency));
            $doubted = static fn (Metric $figure): Metric => (int) $row->untold === 0 ? $figure : $figure->doubted((string) __('enterprise_tech.untold.paid', ['n' => $row->untold, 'of' => $row->all], 'en'), (string) __('enterprise_tech.untold.paid', ['n' => $row->untold, 'of' => $row->all], 'ar'));
            $told[$currency] = ['billed' => $amount('billed'), 'collected' => $doubted($amount('collected')), 'unpaid' => $doubted($amount('unpaid')), 'once' => $amount('once'), 'credited' => $amount('credited')];
        }

        return $told;
    }

    /**
     * Two paid bills for one subscription and the same days: most likely one too many.
     *
     * @return list<array{numbers: array{0: string, 1: string}, amount: string, currency: string}>
     */
    public function twice(LegalEntity $company, DateRange $days): array
    {
        return Read::of('bills', [(int) $company->id], self::span($days))->toBase()->select([])->whereNotNull('subscription_key')->whereNotNull('from_day')->whereNotNull('to_day')->where('state', 'paid')->where('total', '>', 0)
            ->selectRaw('min(coalesce(number, key)) as one, max(coalesce(number, key)) as other, total, currency')->groupBy('connect_source_id', 'subscription_key', 'from_day', 'to_day', 'total', 'currency')->havingRaw('count(*) > 1')->orderByDesc('total')->limit(5)->get()
            ->map(static fn (object $one): array => ['numbers' => [$one->one, $one->other], 'amount' => $one->total, 'currency' => trim($one->currency)])->all();
    }

    private static function span(DateRange $days): Span
    {
        return new Span(CarbonImmutable::parse($days->startDate()), CarbonImmutable::parse($days->endDate()));
    }
}
