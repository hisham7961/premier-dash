<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use App\Models\LegalEntity;

/**
 * What one approved relief takes off the tax on a period's sales, and on how many it is still open.
 *
 * The sales are put to the same decision that works the tax out, three times: as though the relief
 * did not exist, only where the record shows it, and also where the record leaves it open. What it is
 * worth is the difference, so there is no second way of reckoning a tax here.
 *
 * @phpstan-type Part array{lines: int, kind_not_said: int, figure: Metric, not_recorded: list<string>}
 */
final readonly class ReliefOnSales
{
    public function __construct(private RateDecision $decision) {}

    /**
     * @param  list<int>  $companies
     * @param  SoldTo|null  $only  the customers whose sales are meant, where the tax goes by place
     * @return array{covered: ?Part, open: ?Part}
     */
    public function of(string $key, RatesInForce $rates, string $tax, LegalEntity $entity, array $companies, TaxCurrency $in, ?SoldTo $only = null): array
    {
        $parts = ['covered' => null, 'open' => null];

        foreach ($rates->stretches as $stretch) {
            if (! in_array($key, array_map(static fn (array $pair): string => (string) $pair[0]->key, $stretch['governing']), true)) {
                continue;
            }

            [$without, $proved, $possible] = array_map(fn (SupposedRelief $supposing): array => $this->sales(
                $rates, $stretch, $tax, $entity, $companies, $in, $only, $supposing,
            ), [SupposedRelief::absent($key), SupposedRelief::whereProved($key), SupposedRelief::whereverItMay($key)]);

            foreach ($proved as $sale => $group) {
                if (self::isCoveredBy($key, $group)) {
                    $parts['covered'] = self::with($parts['covered'], $group, $without[$sale]['tax'], $group['tax'], false);
                } elseif (isset($group['gaps'][$key])) {
                    $parts['open'] = self::with(
                        $parts['open'], $group, $group['tax'], $possible[$sale]['tax'], true,
                        [...array_keys($group['gaps'][$key]['attributes']), ...$group['gaps'][$key]['inputs_unanswered']],
                    );
                }
            }
        }

        return $parts;
    }

    /**
     * @param  array<string, mixed>  $stretch
     * @param  list<int>  $companies
     * @return array<string, array<string, mixed>> by what the rules read of each sale
     */
    private function sales(RatesInForce $rates, array $stretch, string $tax, LegalEntity $entity, array $companies, TaxCurrency $in, ?SoldTo $only, SupposedRelief $supposing): array
    {
        $answer = $this->decision->over(
            $companies, $stretch['from'], $stretch['to'], $stretch['governing'], $in,
            RatesInForce::contestedRates($tax, $stretch['ambiguous']), $only,
            RatesInForce::contestedReliefs($stretch['ambiguous']), $entity, supposing: $supposing,
        );
        $groups = [];

        foreach ($answer['groups'] as $group) {
            $groups[(string) json_encode($group['attributes'])] = $group;
        }

        return $groups;
    }

    /** @param  array<string, mixed>  $group */
    private static function isCoveredBy(string $key, array $group): bool
    {
        return $group['relief'] !== null
            && ($group['relief']['rule_key'] === $key || in_array($key, $group['agreed_with'], true));
    }

    /**
     * @param  Part|null  $sofar
     * @param  array<string, mixed>  $group
     * @param  list<string>  $notRecorded
     * @return Part
     */
    private static function with(?array $sofar, array $group, Metric $before, Metric $after, bool $isOpen, array $notRecorded = []): array
    {
        return [
            'lines' => ($sofar['lines'] ?? 0) + $group['lines'],
            'kind_not_said' => ($sofar['kind_not_said'] ?? 0) + $group['kind_not_said'],
            'figure' => self::together($sofar['figure'] ?? null, self::less($before, $after, $isOpen), $isOpen),
            'not_recorded' => array_values(array_unique([...($sofar['not_recorded'] ?? []), ...$notRecorded])),
        ];
    }

    /** One part nobody could price leaves the whole without a figure: the rest would read as all of it. */
    public static function together(?Metric $sofar, Metric $more, bool $isOpen): Metric
    {
        return match (true) {
            $sofar === null, ! $more->isAvailable() => $more,
            ! $sofar->isAvailable() => $sofar,
            default => self::estimate($sofar->money()->plus($more->money()), $isOpen),
        };
    }

    /** What the tax falls by from one answer to the other, or why the two cannot be compared. */
    public static function less(Metric $before, Metric $after, bool $isOpen): Metric
    {
        return match (true) {
            $before->money() === null => self::cannotCompare($before),
            $after->money() === null => self::cannotCompare($after),
            default => self::estimate($before->money()->minus($after->money()), $isOpen),
        };
    }

    private static function estimate(Money $falls, bool $isOpen): Metric
    {
        return $isOpen
            ? Metric::estimated(
                $falls, 'What the tax would fall by if every condition were shown to hold. No tax here counts it.', [],
                'ما تنخفض به الضريبة لو ثبت تحقّق كل شرط. ولا تحتسبه أي ضريبة هنا.',
            )
            : Metric::estimated(
                $falls, 'What the approved rate would charge without this relief, less what the relief leaves.', [],
                'ما تفرضه النسبة المعتمدة بغير هذا الإعفاء، ناقص ما يُبقيه الإعفاء.',
            );
    }

    private static function cannotCompare(Metric $why): Metric
    {
        $because = Unavailable::because($why);

        return Metric::unavailable(
            Unavailable::WORKED_OUT_FROM_AN_UNKNOWN,
            'The tax to compare with is not settled. '.$because['en'], [],
            'الضريبة التي تُقارن بها لم تُحسم. '.$because['ar'],
        );
    }
}
