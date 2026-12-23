<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Models\LegalEntityChange;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * What a record said on a past day.
 *
 * A place, a registration and an entity's identity are one row each, because other records point at
 * them. Their past is in the changes: starting from the row as it stands, every change that took
 * effect after the day is undone, latest first. A correction is not undone, because it says the
 * earlier value was wrong on that day as well.
 */
final class RecordHistory
{
    /**
     * The fields that read differently on that day, with what they read.
     *
     * @return array<string, mixed> empty where nothing has changed since
     */
    public static function differencesOn(Model $row, string $subject, string $date): array
    {
        return self::undo(
            LegalEntityChange::query()
                ->where('legal_entity_id', self::entityIdOf($row, $subject))
                ->where('subject', $subject)
                ->where('subject_id', $row->getKey())
                ->whereDate('effective_on', '>', $date)
                ->orderBy('effective_on')->orderBy('id')
                ->get(),
        );
    }

    /**
     * The same for several rows of one entity, read once.
     *
     * @return array<int, array<string, mixed>> row id => the fields that differ
     */
    public static function differencesForAll(int $entityId, string $subject, string $date): array
    {
        return LegalEntityChange::query()
            ->where('legal_entity_id', $entityId)
            ->where('subject', $subject)
            ->whereDate('effective_on', '>', $date)
            ->orderBy('effective_on')->orderBy('id')
            ->get()
            ->groupBy('subject_id')
            ->map(static fn (Collection $changes): array => self::undo($changes))
            ->filter(static fn (array $fields): bool => $fields !== [])
            ->all();
    }

    /**
     * Everything recorded about the rows of one kind an entity has, for a reader who asks about many
     * days and wants to read it once.
     *
     * @return Collection<int, LegalEntityChange>
     */
    public static function changesOf(int $entityId, string $subject): Collection
    {
        return LegalEntityChange::query()
            ->where('legal_entity_id', $entityId)->where('subject', $subject)
            ->orderBy('effective_on')->orderBy('id')
            ->get()->toBase();
    }

    /**
     * The fields of one row that read differently on a day, from its changes in the order they took effect.
     *
     * @param  Collection<int, LegalEntityChange>  $changes
     * @return array<string, mixed>
     */
    public static function differencesAmong(Collection $changes, string $date): array
    {
        return self::undo($changes->filter(static fn (LegalEntityChange $change): bool => $change->effective_on->toDateString() > $date));
    }

    /**
     * What is wrong with dating a change on this day, given what has changed since.
     *
     * Written under a later change of the same field, it would leave the row saying one thing and its
     * past another. It follows the last one, or it says the last one was wrong.
     *
     * @param  array<string, array{from: mixed, to: mixed}>  $moved
     * @return list<string>
     */
    public static function orderProblems(Model $row, string $subject, array $moved, Statement $said): array
    {
        $changed = array_keys(array_filter($moved, static fn (array $move): bool => $move['from'] !== null));

        if ($changed === [] || $said->isCorrection || ! Statement::isDate($said->effectiveOn)) {
            return [];
        }

        return array_intersect($changed, array_keys(self::differencesOn($row, $subject, $said->effectiveOn))) === []
            ? []
            : ['dated_on_or_before_what_it_replaces:'.$said->dateField];
    }

    /** @param  Collection<int, LegalEntityChange>  $laterFirstToLast */
    private static function undo(Collection $laterFirstToLast): array
    {
        $then = [];

        // Read forwards, and the first word on a field wins: the value before the earliest of the
        // later changes is the value on the day, whatever happened after it.
        foreach ($laterFirstToLast as $change) {
            if ($change->isCorrection() || $change->action === LegalEntityChange::RECORDED) {
                continue;
            }

            foreach ($change->before ?? [] as $field => $value) {
                if (! array_key_exists($field, $then)) {
                    $then[$field] = $value;
                }
            }
        }

        return $then;
    }

    private static function entityIdOf(Model $row, string $subject): int
    {
        return (int) ($subject === LegalEntityChange::IDENTITY ? $row->getKey() : $row->getAttribute('legal_entity_id'));
    }
}
