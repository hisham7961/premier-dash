<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Domain\Legal\FactField;
use App\Domain\Legal\LegalFactKey;
use App\Models\LegalEntityFact;
use Illuminate\Support\Collection;

/**
 * A company's capital on a day, class by class, and how it came to be that.
 *
 * Read from the dated rows, like the holdings beside it. Classes are not added together: each has
 * a nominal value and rights of its own, and one figure for two of them would be neither.
 */
final class CapitalRegister
{
    public const FIRST = 'first';

    public const INCREASE = 'increase';

    public const REDUCTION = 'reduction';

    /** The issued amount did not move. What was authorised or paid up did. */
    public const SAME = 'same';

    /** Stated in another currency than the one before it, so the two are not compared. */
    public const RESTATED = 'restated';

    public const MOVES = [self::FIRST, self::INCREASE, self::REDUCTION, self::SAME, self::RESTATED];

    /**
     * @return array{as_of: string, state: string,
     *     classes: list<array{class: ?string, fact: ?LegalEntityFact}>,
     *     history: list<array{fact: LegalEntityFact, move: string, by: ?string}>}
     */
    public static function on(int $entityId, string $date): array
    {
        $byClass = LegalEntityFact::query()
            ->where('legal_entity_id', $entityId)
            ->ofKind(LegalFactKey::SHARE_CAPITAL)
            ->authoritative()
            ->whereNull('withdrawn_at')
            ->orderBy('effective_from')->orderBy('id')
            ->get()->toBase()
            ->groupBy(static fn (LegalEntityFact $row): string => self::classOf($row));

        $classes = $byClass->map(static fn (Collection $rows): array => [
            'class' => self::labelOf($rows->last()),
            'fact' => $rows->last(static fn (LegalEntityFact $row): bool => self::runsOn($row, $date)),
        ])->values()->all();

        return [
            'as_of' => $date,
            'state' => array_filter(array_column($classes, 'fact')) === [] ? 'unknown' : 'recorded',
            'classes' => $classes,
            'history' => $byClass->flatMap(static fn (Collection $rows): array => self::moves($rows))
                ->sortByDesc(static fn (array $row): string => $row['fact']->effective_from->toDateString().'/'.$row['fact']->id)
                ->values()->all(),
        ];
    }

    /**
     * @param  Collection<int, LegalEntityFact>  $rows  one class, oldest first
     * @return list<array{fact: LegalEntityFact, move: string, by: ?string}>
     */
    private static function moves(Collection $rows): array
    {
        $moves = [];
        $before = null;

        foreach ($rows as $row) {
            [$move, $by] = self::between($before, $row);
            $moves[] = ['fact' => $row, 'move' => $move, 'by' => $by];
            $before = $row;
        }

        return $moves;
    }

    /** @return array{0: string, 1: ?string} what happened to the issued amount, and by how much */
    private static function between(?LegalEntityFact $before, LegalEntityFact $row): array
    {
        $then = FactField::decimal($before?->value['amount'] ?? null);
        $now = FactField::decimal($row->value['amount'] ?? null);

        if ($then === null || $now === null) {
            return [self::FIRST, null];
        }

        if (($before->value['currency'] ?? null) !== ($row->value['currency'] ?? null)) {
            return [self::RESTATED, null];
        }

        $by = $now->minus($then);

        return match (true) {
            $by->isPositive() => [self::INCREASE, (string) $by->strippedOfTrailingZeros()],
            $by->isNegative() => [self::REDUCTION, (string) $by->negated()->strippedOfTrailingZeros()],
            default => [self::SAME, null],
        };
    }

    private static function runsOn(LegalEntityFact $row, string $date): bool
    {
        return $row->effective_from->toDateString() <= $date
            && ($row->effective_to === null || $row->effective_to->toDateString() >= $date);
    }

    private static function classOf(LegalEntityFact $row): string
    {
        return mb_strtolower(trim((string) ($row->value['class'] ?? '')));
    }

    private static function labelOf(LegalEntityFact $row): ?string
    {
        $label = trim((string) ($row->value['class'] ?? ''));

        return $label === '' ? null : $label;
    }
}
