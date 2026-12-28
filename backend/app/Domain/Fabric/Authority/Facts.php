<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Authority;

use Carbon\CarbonImmutable;

/**
 * The facts somebody is believed for, where each stands, and in which order the kinds of a source are believed until
 * somebody decided: the shop for its orders, whoever takes the payment for the payment, the bank for what moved, the
 * carrier for the parcel, the books for what was posted.
 */
final class Facts
{
    /** By fact: the datasets it is told in, and whether the books of the mirror hold it. */
    public const array ALL = [
        'order_amount' => ['datasets' => ['orders'], 'books' => false],
        'order_state' => ['datasets' => ['returns'], 'books' => false],
        'recognised_revenue' => ['datasets' => [], 'books' => true],
        'capture' => ['datasets' => ['charges', 'refunds', 'disputes'], 'books' => false],
        'processor_fee' => ['datasets' => ['payouts'], 'books' => false],
        'settlement' => ['datasets' => ['payouts'], 'books' => false],
        'bank_movement' => ['datasets' => ['movements'], 'books' => false],
        'delivery_state' => ['datasets' => ['parcels'], 'books' => false],
        'stock' => ['datasets' => ['stock'], 'books' => true],
        'unit_cost' => ['datasets' => [], 'books' => true],
        'ad_spend' => ['datasets' => ['ad_days'], 'books' => false],
        'attributed_sales' => ['datasets' => ['ad_days'], 'books' => false],
        'subscription_state' => ['datasets' => ['subscriptions'], 'books' => false],
        'service_cost' => ['datasets' => ['cost_lines', 'usage_days', 'service_checks'], 'books' => false],
    ];

    /** Kinds of a source by dataset, those that are believed first before the others. One that is not named comes after all of them. */
    private const array USUAL = [
        'orders' => [['store', 'marketplace', 'app']],
        'returns' => [['store', 'marketplace', 'app']],
        'charges' => [['payment_account'], ['store', 'marketplace']],
        'refunds' => [['payment_account'], ['store', 'marketplace']],
        'disputes' => [['payment_account'], ['store', 'marketplace']],
        'payouts' => [['payment_account', 'marketplace', 'carrier']],
        'movements' => [['bank_account'], ['payment_account']],
        'parcels' => [['carrier'], ['warehouse'], ['store', 'marketplace']],
        'ad_days' => [['ad_account', 'marketplace']],
        'subscriptions' => [['app', 'system', 'payment_account']],
        'stock' => [['warehouse', 'carrier', 'marketplace'], ['store']],
    ];

    /** The first day of one that told nothing yet. */
    private const string NEVER = '9999-12-31';

    /** @return list<string> */
    public static function datasetsOf(string $fact): array
    {
        return self::ALL[$fact]['datasets'];
    }

    public static function isInTheBooks(string $fact): bool
    {
        return self::ALL[$fact]['books'];
    }

    /** The fact a dataset is told for first, or none where every source tells of something of its own. */
    public static function of(string $dataset): ?string
    {
        return self::allOf($dataset)[0] ?? null;
    }

    /** @return list<string> every fact a dataset is told for: a payout tells the fee and what was settled */
    public static function allOf(string $dataset): array
    {
        return array_keys(array_filter(self::ALL, static fn (array $one): bool => in_array($dataset, $one['datasets'], true)));
    }

    /** From nought on: the smaller, the sooner believed. Where a dataset has no order all are heard alike. */
    public static function rank(string $dataset, string $kind): int
    {
        $order = self::USUAL[$dataset] ?? [];

        return array_find_key($order, static fn (array $together): bool => in_array($kind, $together, true)) ?? count($order);
    }

    /** Whether somebody of this kind did it, and does not only pass on what another one told. */
    public static function isFirstHand(string $dataset, string $kind): bool
    {
        return ! isset(self::USUAL[$dataset]) || self::rank($dataset, $kind) === 0;
    }

    /**
     * Those that speak until somebody decided. Two of the same standing are two things, as two shops are, and both speak.
     * Whoever comes next in the order speaks on the days before the first of them told anything, if it knows them, and
     * after the last of them ended here.
     *
     * @param  array<int, string>  $kinds  the kind of each source that tells of it, by its number
     * @param  array<int, string>  $ended  the day those ended here that did, by their number
     * @param  array<int, array{read: string, told: ?string}>  $began  the first day each is known from, and the first it told anything of; none where that makes no difference
     * @return list<array{0: int, 1: ?string, 2: ?string}> a source, the first day it speaks for and the last; none is ever
     */
    public static function usual(string $dataset, array $kinds, array $ended = [], array $began = []): array
    {
        [$ranks, $speaks, $free] = [[], [], [[null, null]]];

        foreach ($kinds as $source => $kind) {
            $ranks[self::rank($dataset, $kind)][] = $source;
        }

        ksort($ranks);

        while ($ranks !== [] && $free !== []) {
            $together = array_shift($ranks);
            $beside = array_merge(...$ranks);
            $isTold = self::first($beside, $began, true) < ($first = self::first($together, $began, true));
            $known = $isTold ? self::first($together, $began, false) : '';

            foreach ($free as [$from, $to]) {
                $from = $known > ($from ?? '') ? $known : $from;

                if ($to === null || ($from ?? '') <= $to) {
                    $speaks = [...$speaks, ...array_map(static fn (int $one): array => [$one, $from, $to], $together)];
                }
            }

            $before = $isTold ? ($first === self::NEVER ? null : CarbonImmutable::parse($first)->subDay()->toDateString()) : '';
            $after = array_any($together, static fn (int $one): bool => ! isset($ended[$one])) ? null
                : CarbonImmutable::parse(max(array_map(static fn (int $one): string => $ended[$one], $together)))->addDay()->toDateString();
            $left = [];

            foreach ($free as [$from, $to]) {
                $isBefore = $before === null || $before >= ($from ?? '0001-01-01');
                $isBefore && $left[] = [$from, WhichHolds::earlier($to, $before)];
                $isAfter = $before !== null && $after !== null && ($to === null || $after <= $to);
                $isAfter && $left[] = [WhichHolds::later($from, $after), $to];
            }

            $free = $left;
        }

        return $speaks;
    }

    /**
     * @param  list<int>  $sources
     * @param  array<int, array{read: string, told: ?string}>  $began
     */
    private static function first(array $sources, array $began, bool $isTold): string
    {
        $days = array_map(static fn (int $one): string => $isTold ? max($began[$one]['told'] ?? self::NEVER, $began[$one]['read'] ?? '') : ($began[$one]['read'] ?? ''), $sources);

        return $days === [] ? self::NEVER : min($days);
    }
}
