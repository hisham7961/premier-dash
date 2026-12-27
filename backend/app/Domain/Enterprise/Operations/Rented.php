<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Process\Capacity;
use App\Domain\Money\Money;
use Illuminate\Support\Facades\DB;

/**
 * What companies pay for month after month as their tools tell it: servers, plans with seats, licences, domains. Each with
 * its price, when it renews, how much of it is used and who connected it. A thing whose use nobody tells is not unused.
 */
final class Rented
{
    /** So many at once. More than that is told as a gap. */
    public const MOST = 2_000;

    /**
     * @param  non-empty-list<int>  $companies
     * @return list<array{id: int, company: int, source: int, from: string, by: ?string, kind: string, name: string, project: ?string, state: string, price: ?Money, seats: ?int, used: ?int, renews: ?string, ends: ?string, capacity: Capacity}>
     */
    public static function of(array $companies): array
    {
        $found = DB::select('select r.id, r.legal_entity_id, r.connect_source_id, r.kind, r.name, r.project_key, coalesce(r.state, \'unknown\') as state, r.price_month, r.currency, r.seats, r.seats_used, r.renews_on::text, r.ends_on::text, s.name as source, a.name as account, u.name as by_name
            from fabric_resources r join connect_sources s on s.legal_entity_id = r.legal_entity_id and s.id = r.connect_source_id join connect_accounts a on a.legal_entity_id = s.legal_entity_id and a.id = s.connect_account_id left join users u on u.id = a.created_by
            where r.legal_entity_id = any(?::bigint[]) and r.gone_at is null and coalesce(r.state, \'\') <> \'ended\' order by r.price_month desc nulls last, r.id limit '.(self::MOST + 1), ['{'.implode(',', $companies).'}']);

        return array_map(static function (object $one): array {
            $price = $one->price_month === null || $one->currency === null ? null : Money::fromDatabase($one->price_month, trim($one->currency));

            return [
                'id' => (int) $one->id, 'company' => (int) $one->legal_entity_id, 'source' => (int) $one->connect_source_id, 'from' => $one->account.' · '.$one->source, 'by' => $one->by_name, 'kind' => $one->kind, 'name' => $one->name, 'project' => $one->project_key,
                'state' => $one->state, 'price' => $price, 'seats' => $one->seats, 'used' => $one->seats_used, 'renews' => $one->renews_on, 'ends' => $one->ends_on, 'capacity' => Capacity::of($one->seats, $one->seats_used, $price),
            ];
        }, $found);
    }

    /**
     * What is paid and not used, a month: free seats, and what is switched off and still has a price.
     *
     * @param  array<string, mixed>  $one  as {@see of} gives it
     */
    public static function unused(array $one): ?Metric
    {
        return match (true) {
            $one['state'] === 'off' && $one['price'] !== null => Metric::ok($one['price']),
            $one['capacity']->free->isAvailable() && bccomp((string) $one['capacity']->free->decimal(), '0', 6) > 0 => $one['capacity']->unusedCost,
            default => null,
        };
    }

    /**
     * The same tool in one place with room and in another one that is full. Only a question: who may move there a person says.
     *
     * @param  list<array<string, mixed>>  $rented
     * @return list<array{full: array<string, mixed>, free: array<string, mixed>}>
     */
    public static function couldBeMoved(array $rented): array
    {
        $found = [];
        $share = static fn (array $one): ?string => $one['capacity']->share->isAvailable() ? (string) $one['capacity']->share->decimal() : null;

        foreach (self::together($rented) as $same) {
            $full = array_values(array_filter($same, static fn (array $one): bool => $share($one) !== null && bccomp($share($one), '90', 1) >= 0));
            $free = array_values(array_filter($same, static fn (array $one): bool => $share($one) !== null && bccomp($share($one), '50', 1) <= 0));
            $full === [] || $free === [] || $found[] = ['full' => $full[0], 'free' => $free[0]];
        }

        return $found;
    }

    /**
     * The same thing by its name and kind, wherever it is kept.
     *
     * @param  list<array<string, mixed>>  $rented
     * @return list<list<array<string, mixed>>> those that are there more than once
     */
    public static function together(array $rented): array
    {
        $by = [];

        foreach ($rented as $one) {
            in_array($one['kind'], ['licence', 'seat_plan', 'app', 'domain', 'certificate'], true) && $by[$one['kind'].'|'.self::sameName($one['name'])][] = $one;
        }

        return array_values(array_filter($by, static fn (array $some): bool => count($some) > 1));
    }

    /** A name without its marks and spaces: "Acme CRM" and "acme-crm" are one. */
    public static function sameName(string $name): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]+/u', '', mb_strtolower($name));
    }

    public static function price(array $one): Metric
    {
        return $one['price'] === null ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok($one['price']);
    }
}
