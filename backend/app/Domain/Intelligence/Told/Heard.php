<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

use Carbon\CarbonImmutable;

/**
 * Whose word a row in a question is, said as SQL: whether its source is believed for its day, and whether another row
 * tells the same fact and is the one that counts.
 */
final readonly class Heard
{
    /** Connectors of gateways that count by their own prices what the provider of a model bills: the same money, told a second time. */
    private const array GATEWAYS = ['litellm'];

    /**
     * @param  list<Voice>  $voices  of the companies asked about, and of those that had one of their sources before or after them
     */
    public function __construct(private array $voices, private Lives $lives) {}

    /**
     * What a gateway counted of the calls of models, in a month in which a provider that is believed told what its models
     * cost. The bill is what is charged, so it is the one that counts.
     */
    private function isBilledByItsProvider(string $row): string
    {
        $gateways = "select via.id from connect_sources via join connect_accounts of_it on of_it.id = via.connect_account_id where of_it.provider in ('".implode("','", self::GATEWAYS)."')";

        return "({$row}.category = 'ai' and {$row}.connect_source_id in ({$gateways}) and exists (select 1 from fabric_cost_lines as billed where billed.legal_entity_id = {$row}.legal_entity_id and billed.category = 'ai' and billed.gone_at is null
            and billed.on_day >= date_trunc('month', {$row}.on_day)::date and billed.on_day < (date_trunc('month', {$row}.on_day) + interval '1 month')::date and billed.connect_source_id not in ({$gateways}) and ".$this->isBelieved('billed', 'billed.on_day').'))';
    }

    /** Whether the source of this row is believed for this day. */
    public function isBelieved(string $row, string $day): string
    {
        $together = [];

        foreach ($this->voices as $one) {
            $together[$one->from.'|'.$one->to] ??= [$one->from, $one->to, []];
            $together[$one->from.'|'.$one->to][2][] = $one->source;
        }

        $anyOf = array_map(static fn (array $these): string => '('.implode(' and ', array_filter([
            "{$row}.connect_source_id in (".implode(',', array_unique($these[2])).')',
            $these[0] === null ? null : "{$day} >= ".self::date($these[0]),
            $these[1] === null ? null : "{$day} <= ".self::date($these[1]),
        ])).')', array_values($together));

        return $anyOf === [] ? 'false' : '('.implode(' or ', $anyOf).')';
    }

    /**
     * Whether another row of the same source at the provider tells this fact and is the one that counts. In one company
     * that is the last that was given, whatever it says by now; between two companies it is that of the company that
     * had the source on the day of the fact. Nothing where no source here was ever anybody else's.
     *
     * @param  string  $table  where the fact stands
     * @param  string  $row  its alias
     */
    public function isToldAgain(string $table, string $row): ?string
    {
        $sources = array_values(array_unique(array_map(static fn (Voice $one): int => $one->source, $this->voices)));
        $again = $row.'_again';
        $ways = [];

        foreach ($sources as $one) {
            foreach (array_intersect($this->lives->others($one), $sources) as $other) {
                [$its, $theirs] = [$this->lives->company($one), $this->lives->company($other)];
                $counts = match (true) {
                    $its === $theirs => $other > $one ? 'true' : null,
                    $other > $one => "{$again}.gone_at is null and not ".$this->had($its, $one, $row),
                    default => "{$again}.gone_at is null and ".$this->had($theirs, $one, $row),
                };

                if ($counts !== null) {
                    $ways[] = "({$row}.connect_source_id = {$one} and {$again}.connect_source_id = {$other} and {$counts})";
                }
            }
        }

        $isAgain = $ways === [] ? null : "exists (select 1 from {$table} as {$again} where {$again}.key = {$row}.key and (".implode(' or ', $ways).') and '.$this->isBelieved($again, $again.'.on_day').')';
        $isBilled = $table === 'fabric_cost_lines' && count($sources) > 1 ? $this->isBilledByItsProvider($row) : null;

        return $isAgain === null || $isBilled === null ? $isAgain ?? $isBilled : "({$isAgain} or {$isBilled})";
    }

    /** Whether two sources of one company are heard. Where every company has one alone, no other source of its own tells the same fact again. */
    public function hasTwoOfACompany(): bool
    {
        $of = [];

        foreach ($this->voices as $one) {
            $of[$this->lives->company($one->source)][$one->source] = true;
        }

        return array_any($of, static fn (array $its): bool => count($its) > 1);
    }

    /** Whether an order is there to stand for another: believed, not gone, no trial, and not told again by the row that counts. */
    public function isAnOrder(string $order): string
    {
        $again = $this->isToldAgain('fabric_orders', $order);

        return "{$order}.gone_at is null and {$order}.is_test is not true and ".$this->isBelieved($order, $order.'.on_day').($again === null ? '' : " and not {$again}");
    }

    /** Whether this company had the source on the day of the row. */
    private function had(int $company, int $source, string $row): string
    {
        $days = array_map(static fn (array $its): string => '('.implode(' and ', array_filter([
            $its[0] === null ? null : "{$row}.on_day >= ".self::date($its[0]), $its[1] === null ? null : "{$row}.on_day < ".self::date($its[1]),
        ]) ?: ['true']).')', $this->lives->heldBy($company, $source));

        return $days === [] ? 'false' : '('.implode(' or ', $days).')';
    }

    private static function date(string $day): string
    {
        return "date '".CarbonImmutable::parse($day)->toDateString()."'";
    }
}
