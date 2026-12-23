<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;
use App\Models\LegalTaxLiabilityEvent;

/**
 * What each tax adds to everything that is owed, so that no part of it is in the sum twice.
 *
 * The return of a year takes in what its quarters were charged. Each is true by itself, and added
 * together the quarters are there twice. So of two periods one inside the other:
 *
 * - where the longer one is on record and the shorter one is only an estimate, the record speaks for
 *   both, and what was paid on the shorter one comes off the longer;
 * - otherwise the shorter one stands, because it is asked for first, and the longer one adds what it
 *   comes to beyond it.
 *
 * Two periods that share some days and not all of them cannot be told apart by any figure here. Both
 * stand, and both say that they overlap.
 */
final readonly class TaxCountedOnce
{
    /** Counted as it stands. */
    public const ITSELF = 'itself';

    /** Counted for what it comes to beyond the shorter periods inside it. */
    public const BEYOND_ITS_PARTS = 'beyond_its_parts';

    /** The shorter periods inside it come to all of it. */
    public const IN_ITS_PARTS = 'in_its_parts';

    /** A longer period that is on record says what is owed for these days too. */
    public const IN_A_LONGER_PERIOD = 'in_a_longer_period';

    private const BASIS = 'What this period comes to beyond the shorter ones inside it, which are counted by themselves.';

    private const BASIS_AR = 'ما تزيد به هذه الفترة على الفترات الأقصر داخلها، وهي محتسبة بمفردها.';

    /**
     * @param  list<array{record: TaxOnRecord, balance: array<string, Metric>}>  $taxes  each with its {@see TaxBalance::of()}
     * @return list<array{counted: ?Metric, how: string, overlaps: bool}> in the same order
     */
    public static function of(array $taxes): array
    {
        $records = array_column($taxes, 'record');
        $covers = array_map(static fn (int $at): ?int => self::coverOf($at, $records), array_keys($records));

        return array_map(static fn (int $at): array => self::one($at, $taxes, $records, $covers), array_keys($taxes));
    }

    /**
     * @param  list<array{record: TaxOnRecord, balance: array<string, Metric>}>  $taxes
     * @param  list<TaxOnRecord>  $records
     * @param  list<?int>  $covers  which longer record speaks for each
     * @return array{counted: ?Metric, how: string, overlaps: bool}
     */
    private static function one(int $at, array $taxes, array $records, array $covers): array
    {
        $balance = $taxes[$at]['balance'];
        $left = $balance['outstanding'];

        if ($covers[$at] !== null) {
            // What was added to it by itself is in no other period.
            return ['counted' => $balance['charged']->money()?->isPositive() ? $balance['charged'] : null, 'how' => self::IN_A_LONGER_PERIOD, 'overlaps' => false];
        }

        $overlaps = array_filter($records, static fn (TaxOnRecord $other): bool => self::cross($records[$at], $other)) !== [];
        [$due, $owed] = [$balance['due']->money(), $left->money()];

        if ($due === null || $owed === null) {
            return ['counted' => $left, 'how' => self::ITSELF, 'overlaps' => $overlaps];
        }

        $spokenFor = $paid = Money::zero($due->currency);
        $estimated = $left->isEstimated();

        foreach (array_keys($records) as $where) {
            if (! self::holds($records[$at], $records[$where])) {
                continue;
            }

            $part = $taxes[$where]['balance'];
            $isKnown = $covers[$where] === null && $part['due']->money() !== null;

            // A part of a part is counted with the larger of the two.
            if ($covers[$where] === null ? self::isWithinAPartOf($where, $at, $records, $covers) : $covers[$where] !== $at) {
                continue;
            }

            $share = $isKnown ? self::shareOf($part['due'], $records[$where]) : self::netPaid($part);

            if ($share === null) {
                continue;
            }
            if ($share->currency !== $due->currency) {
                $overlaps = true;
            } elseif ($isKnown) {
                $spokenFor = $spokenFor->plus($share);
                $estimated = $estimated || $part['due']->isEstimated();
            } else {
                $paid = $paid->plus($share);
            }
        }

        if ($spokenFor->isZero() && $paid->isZero()) {
            return ['counted' => $left, 'how' => self::ITSELF, 'overlaps' => $overlaps];
        }

        // Its own penalties and payments stay its own, however little of the tax is left to it.
        $rest = $due->minus($spokenFor);
        $beyond = ($rest->isNegative() ? Money::zero($due->currency) : $rest)->plus($owed->minus($due))->minus($paid);

        return match (true) {
            ! $beyond->isPositive() => ['counted' => null, 'how' => self::IN_ITS_PARTS, 'overlaps' => $overlaps],
            $estimated => ['counted' => Metric::estimated($beyond, self::BASIS, [], self::BASIS_AR), 'how' => self::BEYOND_ITS_PARTS, 'overlaps' => $overlaps],
            default => ['counted' => Metric::ok($beyond), 'how' => self::BEYOND_ITS_PARTS, 'overlaps' => $overlaps],
        };
    }

    /**
     * The shortest longer period on record that speaks for an estimate, or null.
     *
     * @param  list<TaxOnRecord>  $records
     */
    private static function coverOf(int $at, array $records): ?int
    {
        if ($records[$at]->isRecorded()) {
            return null;
        }

        $cover = null;

        foreach ($records as $where => $other) {
            if ($other->isRecorded() && self::holds($other, $records[$at]) && ($cover === null || self::holds($records[$cover], $other))) {
                $cover = $where;
            }
        }

        return $cover;
    }

    /**
     * Whether something counted by itself stands between a part and the longer period it is laid beside.
     *
     * @param  list<TaxOnRecord>  $records
     * @param  list<?int>  $covers
     */
    private static function isWithinAPartOf(int $part, int $longer, array $records, array $covers): bool
    {
        foreach ($records as $where => $other) {
            if ($covers[$where] === null && self::holds($records[$longer], $other) && self::holds($other, $records[$part])) {
                return true;
            }
        }

        return false;
    }

    /** How much of a longer period's tax a shorter one speaks for: what is due on it, unless that was undone. */
    private static function shareOf(Metric $due, TaxOnRecord $part): ?Money
    {
        $share = $due->money();

        foreach ($part->events as $event) {
            // Settled another way is settled. Reversed or cancelled, the charge is gone and speaks for nothing.
            if ($share !== null && in_array($event->kind, [LegalTaxLiabilityEvent::REVERSED, LegalTaxLiabilityEvent::CANCELLED], true)) {
                $share = (string) $event->currency_code === $share->currency ? $share->minus($event->money()) : null;
            }
        }

        return $share?->isPositive() ? $share : null;
    }

    /** @param  array<string, Metric>  $balance */
    private static function netPaid(array $balance): ?Money
    {
        $paid = $balance['paid']->money();
        $back = $balance['given_back']->money();

        return match (true) {
            $paid === null => null,
            $back === null || $back->currency !== $paid->currency => $paid,
            default => $paid->minus($back),
        };
    }

    private static function holds(TaxOnRecord $longer, TaxOnRecord $shorter): bool
    {
        return self::areOfOneTax($longer, $shorter) && $longer->from <= $shorter->from && $longer->to >= $shorter->to;
    }

    private static function cross(TaxOnRecord $one, TaxOnRecord $other): bool
    {
        return self::areOfOneTax($one, $other) && $one->from <= $other->to && $one->to >= $other->from
            && ! self::holds($one, $other) && ! self::holds($other, $one);
    }

    /** The same tax in the same place, of two different periods. */
    private static function areOfOneTax(TaxOnRecord $one, TaxOnRecord $other): bool
    {
        return $one !== $other && $one->tax === $other->tax && $one->place === $other->place
            && [$one->from, $one->to] !== [$other->from, $other->to];
    }
}
