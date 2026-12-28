<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Technology\MayBeOne;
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

        return array_map(MayBeOne::sum(...), $its);
    }
}
