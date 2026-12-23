<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Models\ConsolidationMember;
use App\Models\ConsolidationStructure;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * How one company was held on each day of a period, by the version of the structure that governed then.
 *
 * A report takes a company in as the version of its last day says. Where only the share was another one
 * before, every stretch is counted at its own. Where the company was taken in another way before, or was
 * not there, or nobody had said anything yet, no figure of this report says what those days were, and
 * the day it changed is what the report names.
 */
final class DayByDay
{
    /**
     * @param  list<array{from: string, to: string, structure: ConsolidationStructure|null}>  $versions  that governed in the period, one after the other
     * @param  ConsolidationMember  $last  what the version of the last day says of the company
     * @param  bool  $counts  whether the report takes the company in
     * @return array{stretches?: list<array{from: string, to: string, ownership: string, share: string}>, changed_on?: string, not_said_before?: string} what there is to say, and nothing where all of it was the same
     */
    public static function of(array $versions, ConsolidationMember $last, bool $counts, string $from, string $to): array
    {
        // The company at the head is the group. It is owned in full on every day there is.
        if ($last->control === ConsolidationMember::HEAD) {
            return [];
        }

        $company = (int) $last->company_id;
        $joined = $last->joined_on?->toDateString();
        $first = $joined !== null && $joined > $from ? $joined : $from;
        $said = array_map(static fn (array $one): array => $one + ['member' => $one['structure']?->members->firstWhere('company_id', $company)], $versions);
        $found = $stretches = [];
        $ownership = (string) $last->ownership;

        // From the last day back, so that days nobody spoke of have the share that was stated next.
        foreach (array_reverse(self::stretches($said, $first, $from, $to)) as [$since, $until]) {
            ['structure' => $structure, 'member' => $member] = self::on($said, $since);
            $isTaken = $counts && $since >= $first;
            $wasTaken = $member !== null && Prerequisites::whyLeftOut($member, $since) === null;
            $next = CarbonImmutable::parse($until)->addDay()->toDateString();

            if ($structure === null) {
                $found += $isTaken ? ['not_said_before' => $next] : [];
            } elseif ($wasTaken !== $isTaken || ($isTaken && $member?->method !== $last->method)) {
                $found += ['changed_on' => $next];
            } elseif ($isTaken) {
                $ownership = (string) $member?->ownership;
            }

            if ($isTaken) {
                $later = $stretches[0] ?? null;
                $isSame = $later !== null && BigDecimal::of($later['ownership'])->isEqualTo($ownership);
                $stretch = ['from' => $since, 'to' => $isSame ? $later['to'] : $until, 'ownership' => $ownership, 'share' => Taken::shareBy((string) $last->method, $ownership)];
                $stretches = [$stretch, ...$isSame ? array_slice($stretches, 1) : $stretches];
            }
        }

        return $found + (count($stretches) > 1 ? ['stretches' => $stretches] : []);
    }

    /**
     * The period, cut on every day on which something about the company may have changed.
     *
     * @param  list<array<string, mixed>>  $said
     * @return list<array{0: string, 1: string}>
     */
    private static function stretches(array $said, string $first, string $from, string $to): array
    {
        $days = [$from, $first];

        foreach ($said as $one) {
            array_push($days, $one['from'], ...array_filter([$one['member']?->joined_on?->toDateString(), $one['member']?->left_on?->toDateString()]));
        }

        $days = array_values(array_unique(array_filter($days, static fn (string $day): bool => $day >= $from && $day <= $to)));
        sort($days);

        return array_map(static fn (int $at): array => [
            $days[$at], isset($days[$at + 1]) ? CarbonImmutable::parse($days[$at + 1])->subDay()->toDateString() : $to,
        ], array_keys($days));
    }

    /**
     * @param  list<array<string, mixed>>  $said
     * @return array<string, mixed>
     */
    private static function on(array $said, string $day): array
    {
        foreach ($said as $one) {
            if ($day >= $one['from'] && $day <= $one['to']) {
                return $one;
            }
        }

        return ['structure' => null, 'member' => null];
    }
}
