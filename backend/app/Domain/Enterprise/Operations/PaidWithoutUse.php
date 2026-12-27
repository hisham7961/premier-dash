<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;
use App\Domain\Strategy\Guard\GuardPages;
use App\Models\StrategyIncident;
use App\Models\User;

/**
 * What somebody should ask about because it is paid and its use is not seen, from every place that finds such a thing, each
 * once. What it was paid for stands beside it, and where nobody told that, it says so: money is not lost by looking odd.
 */
final class PaidWithoutUse
{
    /** What the guardians find that is about money going out and not about income. */
    private const CAUSES = ['costs_outgrow_revenue', 'unusual_expense', 'off_budget', 'too_much_stock', 'supplier_dearer'];

    /**
     * @param  non-empty-list<int>  $companies
     * @return list<array{key: string, company: int, what: array<string, string>|string, from: string, detail: string, since: ?string, amount: ?Metric, link: ?string, seen: string}>
     */
    public static function of(array $companies, User $reader): array
    {
        $found = [];

        foreach (StrategyIncident::query()->whereIn('legal_entity_id', $companies)->whereIn('cause', self::CAUSES)->whereNull('closed_at')->orderByDesc('last_seen_at')->limit(100)->get() as $one) {
            $found['incident-'.$one->id] = [
                'key' => 'incident-'.$one->id, 'company' => (int) $one->legal_entity_id, 'what' => $one->titled, 'from' => 'guardians', 'detail' => $one->cause, 'since' => $one->opened_at?->toDateString(),
                'amount' => null, 'link' => GuardPages::incident($one), 'seen' => 'guardians',
            ];
        }

        if ($reader->hasPermission(Permissions::ENTERPRISE_VIEW_TECHNOLOGY)) {
            foreach (Rented::of($companies) as $one) {
                $unused = Rented::unused($one);
                $unused === null || $found['rented-'.$one['id']] = [
                    'key' => 'rented-'.$one['id'], 'company' => $one['company'], 'what' => $one['name'], 'from' => 'tools', 'detail' => $one['state'] === 'off' ? 'switched_off' : 'free_seats', 'since' => null, 'amount' => $unused, 'link' => null, 'seen' => $one['from'],
                    'thing' => implode('|', [$one['company'], $one['kind'], Rented::sameName($one['name'])]), 'source' => $one['source'],
                    'free' => $one['seats'] === null || $one['used'] === null ? null : max(0, $one['seats'] - $one['used']), 'of' => $one['seats'],
                ];
            }
        }

        return array_values($found);
    }

    /**
     * What it comes to in a month, by currency: amounts of two currencies are two lines. Where two sources of a company tell of
     * a thing of one name and kind it may be one that is paid once, and the sum says from where to where it lies.
     *
     * @param  list<array<string, mixed>>  $found
     * @return array<string, Metric>
     */
    public static function sums(array $found): array
    {
        $its = [];

        foreach ($found as $one) {
            $money = $one['amount']?->money();
            $money === null || $its[$money->currency][$one['thing'] ?? $one['key']][$one['source'] ?? 0][] = $money;
        }

        ksort($its);

        return array_map(static function (array $things): Metric {
            $sum = static fn (array $some): Money => array_reduce(array_slice($some, 1), static fn (Money $sum, Money $one): Money => $sum->plus($one), $some[0]);
            // What each source tells of a thing, and of several that tell the same one the smallest.
            $bySource = array_map(static fn (array $sources): array => array_values(array_map($sum, $sources)), array_values($things));
            $least = $sum(array_map(static fn (array $some): Money => array_reduce($some, static fn (Money $least, Money $one): Money => bccomp((string) $one->amount, (string) $least->amount, 6) < 0 ? $one : $least, $some[0]), $bySource));
            $most = $sum(array_merge(...$bySource));

            return array_any($bySource, static fn (array $some): bool => count($some) > 1)
                ? Metric::range($least, $most, 'Two sources tell of a thing of the same name. It may be one that is paid once.', basisAr: 'يذكر مصدران شيئاً بالاسم نفسه، وقد يكون واحداً يُدفع مرة واحدة.')
                : Metric::ok($most);
        }, $its);
    }
}
