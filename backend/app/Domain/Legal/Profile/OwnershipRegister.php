<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Domain\Legal\FactField;
use App\Domain\Legal\LegalFactKey;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Who holds a company on a day, class by class, and how much of it nobody has said.
 *
 * Read from the dated rows on the legal clock: a holding entered in December and effective from
 * March is March's answer. What is not recorded is reported as unknown, as a figure, and never as
 * nought or as somebody's.
 *
 * Each class of share is its own hundred. Two classes of sixty per cent are not a mistake; two
 * holders of sixty per cent in one class are.
 */
final class OwnershipRegister
{
    public const UNKNOWN = 'unknown';

    public const INCOMPLETE = 'incomplete';

    public const COMPLETE = 'complete';

    /** Recorded before the writer refused it. Shown as it is, since hiding it would hide the error. */
    public const OVER = 'over_one_hundred';

    /** How many companies deep a chain of holdings is followed. */
    private const DEEPEST = 12;

    /**
     * The register on a day.
     *
     * @return array{as_of: string, state: string, classes: list<array{class: ?string, state: string,
     *     total: string, unknown: ?string, holders: list<LegalEntityFact>}>}
     */
    public static function on(int $entityId, string $date): array
    {
        $classes = self::holdings($entityId)
            ->effectiveOn($date)
            ->orderBy('id')
            ->get()
            ->groupBy(static fn (LegalEntityFact $row): string => self::classOf($row->value ?? []))
            ->map(static fn (Collection $rows): array => self::classPosition($rows))
            ->values()
            ->all();

        $states = array_column($classes, 'state');

        return [
            'as_of' => $date,
            'state' => match (true) {
                $classes === [] => self::UNKNOWN,
                in_array(self::OVER, $states, true) => self::OVER,
                in_array(self::INCOMPLETE, $states, true) => self::INCOMPLETE,
                default => self::COMPLETE,
            },
            'classes' => $classes,
        ];
    }

    /**
     * Where a new holding would take its class past the whole, or null where it never does.
     *
     * Every day the holding would run is covered by asking on the day it starts and on each day
     * another holding of the class starts inside it: a total can only rise on one of those.
     *
     * @param  array<string, mixed>  $value  the holding being written
     * @param  list<int>  $leavingOut  rows it corrects, which count on no day
     * @param  array<int, string>  $endingOn  rows it replaces => their last day
     * @return array{class: ?string, on: string, total: string, limit: string}|null
     */
    public static function overTheWhole(
        int $entityId,
        array $value,
        string $from,
        ?string $to,
        array $leavingOut = [],
        array $endingOn = [],
    ): ?array {
        $class = self::classOf($value);
        $mine = FactField::decimal($value['percentage'] ?? null) ?? BigDecimal::zero();

        $others = self::holdings($entityId)
            ->whereNull('withdrawn_at')
            ->whereNotIn('id', $leavingOut)
            ->get()
            ->filter(static fn (LegalEntityFact $row): bool => self::classOf($row->value ?? []) === $class)
            ->map(static fn (LegalEntityFact $row): array => [
                'from' => $row->effective_from->toDateString(),
                'to' => self::earlier($row->effective_to?->toDateString(), $endingOn[(int) $row->id] ?? null),
                'percentage' => self::percentage($row),
            ]);

        $days = $others->pluck('from')
            ->filter(static fn (string $day): bool => $day > $from && ($to === null || $day <= $to))
            ->push($from)->unique()->sort()->values();

        foreach ($days as $day) {
            $total = $others
                ->filter(static fn (array $row): bool => $row['from'] <= $day && ($row['to'] === null || $row['to'] >= $day))
                ->reduce(static fn (BigDecimal $sum, array $row): BigDecimal => $sum->plus($row['percentage']), $mine);

            if ($total->isGreaterThan(100)) {
                return [
                    'class' => self::labelOf($value),
                    'on' => $day,
                    'total' => self::plain($total),
                    'limit' => '100',
                ];
            }
        }

        return null;
    }

    /**
     * The days after one and up to another on which a holding began or had just ended.
     *
     * Between two of them the owners are the same, so a reader who has to know whether they changed in
     * a stretch asks the register on these days and on no other.
     *
     * @return list<string> in order
     */
    public static function daysItMoved(int $entityId, string $after, string $until): array
    {
        return self::holdings($entityId)
            ->whereNull('withdrawn_at')
            ->get(['effective_from', 'effective_to'])
            ->flatMap(static fn (LegalEntityFact $row): array => [
                $row->effective_from->toDateString(),
                $row->effective_to?->addDay()->toDateString(),
            ])
            ->filter(static fn (?string $day): bool => $day !== null && $day > $after && $day <= $until)
            ->unique()->sort()->values()->all();
    }

    /**
     * What the recorded holdings come to for the people behind the companies in them.
     *
     * Follows a holder that is itself an entity here, under the reader's own scope: a company out of
     * their view ends the chain by saying so. This is arithmetic on what is recorded and decides
     * nothing about who the beneficial owner is, which is a finding a person records.
     *
     * @return list<array{holder: LegalEntityFact, path: list<int>, percentage: ?string, ends: string}>
     */
    public static function throughTheChain(int $entityId, string $date): array
    {
        return self::follow($entityId, $date, BigDecimal::of(100), [$entityId]);
    }

    /** The class a holding is in, as it is compared. A holding that names none is in one unnamed class. */
    public static function classOf(array $value): string
    {
        return mb_strtolower(trim((string) ($value['share_class'] ?? '')));
    }

    /** @return Builder<LegalEntityFact> */
    private static function holdings(int $entityId): Builder
    {
        return LegalEntityFact::query()
            ->where('legal_entity_id', $entityId)
            ->ofKind(LegalFactKey::SHAREHOLDER)
            ->authoritative();
    }

    /** @param  Collection<int, LegalEntityFact>  $rows */
    private static function classPosition(Collection $rows): array
    {
        $total = $rows->reduce(
            static fn (BigDecimal $sum, LegalEntityFact $row): BigDecimal => $sum->plus(self::percentage($row)),
            BigDecimal::zero(),
        );
        $left = BigDecimal::of(100)->minus($total);

        return [
            'class' => self::labelOf($rows->first()->value ?? []),
            'state' => match (true) {
                $left->isNegative() => self::OVER,
                $left->isZero() => self::COMPLETE,
                default => self::INCOMPLETE,
            },
            'total' => self::plain($total),
            'unknown' => $left->isNegative() ? null : self::plain($left),
            'holders' => $rows->values()->all(),
        ];
    }

    /**
     * @param  ?BigDecimal  $share  the part of the first company this one stands for, or null where
     *                              it cannot be said
     * @param  list<int>  $path
     * @return list<array{holder: LegalEntityFact, path: list<int>, percentage: ?string, ends: string}>
     */
    private static function follow(int $entityId, string $date, ?BigDecimal $share, array $path): array
    {
        $register = self::on($entityId, $date);
        $found = [];

        foreach ($register['classes'] as $class) {
            foreach ($class['holders'] as $row) {
                // A part of one class is not a part of the company where there are two.
                $held = count($register['classes']) > 1
                    ? null
                    : $share?->multipliedBy(self::percentage($row))->withPointMovedLeft(2);
                $next = (int) ($row->value['holder_entity_id'] ?? 0);

                $ends = match (true) {
                    $next === 0 => 'here',
                    in_array($next, $path, true) => 'in_a_circle',
                    count($path) >= self::DEEPEST => 'too_deep',
                    ! LegalEntity::query()->whereKey($next)->exists() => 'out_of_view',
                    default => null,
                };

                if ($ends === null) {
                    $behind = self::follow($next, $date, $held, [...$path, $next]);

                    if ($behind !== []) {
                        array_push($found, ...$behind);

                        continue;
                    }

                    $ends = 'nobody_recorded_behind_it';
                }

                $found[] = [
                    'holder' => $row,
                    'path' => $path,
                    'percentage' => $held === null ? null : self::plain($held),
                    'ends' => $ends,
                ];
            }
        }

        return $found;
    }

    private static function percentage(LegalEntityFact $row): BigDecimal
    {
        return FactField::decimal($row->value['percentage'] ?? null) ?? BigDecimal::zero();
    }

    private static function labelOf(array $value): ?string
    {
        $label = trim((string) ($value['share_class'] ?? ''));

        return $label === '' ? null : $label;
    }

    private static function earlier(?string $one, ?string $other): ?string
    {
        return match (true) {
            $one === null => $other,
            $other === null => $one,
            default => min($one, $other),
        };
    }

    private static function plain(BigDecimal $figure): string
    {
        return (string) $figure->strippedOfTrailingZeros();
    }
}
