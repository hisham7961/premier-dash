<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\LegalFactKey;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * How a place and a registration are written: one row each, changed in place, because obligations,
 * proofs and documents point at the row.
 *
 * The row says what stands now. What it said before is in the change log, so nothing is lost by
 * writing over it and a past day can still be read.
 *
 * A class using this holds `$entities` and `$changes`, and finds its own rows with `rowOf()`.
 */
trait WritesKeptRows
{
    abstract protected function rowOf(int $entityId, int $rowId): ?Model;

    /**
     * Do this with nobody else writing to the entity, for a writer who reaches it.
     *
     * @param  Closure(LegalEntity): array{0: ?Model, 1: list<string>}  $work
     * @return array{0: ?Model, 1: list<string>}
     */
    private function onEntity(int $entityId, Closure $work): array
    {
        if (! $this->entities->allows($entityId)) {
            return [null, ['unknown:legal_entity']];
        }

        return DB::transaction(static function () use ($entityId, $work): array {
            $entity = LegalEntity::query()->whereKey($entityId)->lockForUpdate()->first();

            return $entity instanceof LegalEntity ? $work($entity) : [null, ['unknown:legal_entity']];
        });
    }

    /**
     * @param  Closure(LegalEntity, Model): array{0: ?Model, 1: list<string>}  $work
     * @return array{0: ?Model, 1: list<string>}
     */
    private function onRow(int $entityId, int $rowId, Closure $work): array
    {
        return $this->onEntity($entityId, function (LegalEntity $entity) use ($rowId, $work): array {
            $row = $this->rowOf((int) $entity->id, $rowId);

            return $row === null ? [null, ['unknown:record']] : $work($entity, $row);
        });
    }

    /**
     * Change a row, and write down what it said before.
     *
     * @param  array<string, array{from: mixed, to: mixed}>  $moved
     */
    private function move(
        LegalEntity $entity,
        Model $row,
        string $subject,
        string $key,
        array $moved,
        Statement $said,
        User $by,
        bool $material,
        ?string $action = null,
    ): void {
        if ($moved === []) {
            return;
        }

        $filled = array_filter($moved, static fn (array $move): bool => $move['from'] === null);
        $onlyFilled = $action === null && count($filled) === count($moved);

        $row->forceFill([
            ...array_map(static fn (array $move): mixed => $move['to'], $moved),
            ...self::saidBy($said, $by),
            // The paper behind the old words is not the paper behind the new ones. Filling in a
            // blank leaves the old words standing, and their paper with them.
            ...($onlyFilled && $said->evidenceDocumentId === null ? ['evidence_document_id' => $row->getAttribute('evidence_document_id')] : []),
        ])->save();

        $steps = $action !== null
            ? [$action => $moved]
            : [
                LegalEntityChange::RECORDED => $filled,
                $said->isCorrection ? LegalEntityChange::CORRECTED : LegalEntityChange::CHANGED => array_diff_key($moved, $filled),
            ];

        foreach ($steps as $what => $fields) {
            if ($fields === []) {
                continue;
            }

            $this->changes->write(
                $entity, $subject, (int) $row->getKey(), $key, $what, $said, $by, $material,
                before: array_map(static fn (array $move): mixed => $move['from'], $fields),
                after: array_map(static fn (array $move): mixed => $move['to'], $fields),
            );
        }
    }

    /**
     * Somebody checked the row against its evidence.
     *
     * @return array{0: ?Model, 1: list<string>}
     */
    private function confirm(LegalEntity $entity, Model $row, string $subject, string $key, Statement $said, User $by): array
    {
        $problems = $row->getAttribute('provenance') === LegalFactKey::VERIFIED
            ? ['already_verified:provenance']
            : $said->problemsFor((int) $entity->id);

        if ($problems !== []) {
            return [null, $problems];
        }

        // A reading nobody had confirmed answered no rule until now. One a person had already stated
        // answered them all, and checking it changes nothing they said.
        $wasNotRead = ! in_array($row->getAttribute('provenance'), LegalFactKey::AUTHORITATIVE, true);

        $row->forceFill([
            'provenance' => LegalFactKey::VERIFIED,
            'verified_by' => $by->id,
            'verified_at' => CarbonImmutable::now(),
            'evidence_document_id' => $said->evidenceDocumentId ?? $row->getAttribute('evidence_document_id'),
        ])->save();

        $this->changes->write(
            $entity, $subject, (int) $row->getKey(), $key, LegalEntityChange::VERIFIED,
            new Statement($said->effectiveOn, LegalFactKey::VERIFIED, $said->sourceNote, $said->evidenceDocumentId), $by, material: $wasNotRead,
        );

        return [$row->refresh(), []];
    }

    /**
     * What a request says of these fields: trimmed, with a blank meaning nothing.
     *
     * @param  array<string, mixed>  $input
     * @param  list<string>  $fields
     * @param  list<string>  $codes  held in capitals
     * @param  list<string>  $ids
     * @return array<string, mixed>
     */
    private static function onlyThese(array $input, array $fields, array $codes = [], array $ids = []): array
    {
        $given = [];

        foreach (array_intersect_key($input, array_flip($fields)) as $field => $value) {
            $value = is_string($value) ? trim($value) : $value;
            $value = $value === '' ? null : $value;

            $given[$field] = match (true) {
                $value === null => null,
                in_array($field, $codes, true) => strtoupper((string) $value),
                // Not cast where it is not a number: a word cast to nought names nothing, and the
                // writer should be told it names nothing rather than have it quietly dropped.
                in_array($field, $ids, true) => is_numeric($value) ? (int) $value : 0,
                default => $value,
            };
        }

        return $given;
    }

    /**
     * @param  array<string, mixed>  $given
     * @return array<string, array{from: mixed, to: mixed}>
     */
    private static function differences(Model $row, array $given): array
    {
        $moved = [];

        foreach ($given as $field => $value) {
            $now = $row->getAttribute($field);
            $now = $now instanceof \DateTimeInterface ? $now->format('Y-m-d') : $now;

            if ($now !== $value) {
                $moved[$field] = ['from' => $now, 'to' => $value];
            }
        }

        return $moved;
    }

    /**
     * @param  array<string, mixed>  $given
     * @return list<string>
     */
    private static function placeProblems(array $given, ?string $country): array
    {
        if (($given['jurisdiction_id'] ?? null) === null) {
            return [];
        }

        $place = Jurisdiction::query()->whereKey($given['jurisdiction_id'])->first();

        return match (true) {
            $place === null => ['unknown:jurisdiction_id'],
            $country !== null && strtoupper((string) $place->country_code) !== $country => ['not_in_that_country:jurisdiction_id'],
            default => [],
        };
    }

    /**
     * Two dates that open and close something: real days, in order, and not ones yet to come.
     *
     * @param  array<string, mixed>  $given
     * @param  array{0: string, 1: string}  $fields
     * @param  list<string>  $mayBeAhead  dates an authority fixes in advance
     * @return list<string>
     */
    private static function dateProblems(LegalEntity $entity, array $given, array $fields, ?Model $existing, array $mayBeAhead = []): array
    {
        $problems = [];
        $days = [];

        foreach ($fields as $field) {
            $value = array_key_exists($field, $given) ? $given[$field] : $existing?->getAttribute($field);
            $value = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;

            if ($value === null) {
                continue;
            }

            if (! is_string($value) || ! Statement::isDate($value)) {
                $problems[] = 'not_a_date:'.$field;

                continue;
            }

            if (! in_array($field, $mayBeAhead, true) && (new EntityClock)->isYetToCome($entity, $value)) {
                $problems[] = 'not_yet:'.$field;
            }

            $days[$field] = $value;
        }

        [$from, $to] = $fields;

        if (isset($days[$from], $days[$to]) && $days[$to] < $days[$from]) {
            $problems[] = 'out_of_order:'.$to;
        }

        return $problems;
    }

    /** @return list<string> */
    private static function sayingProblems(Statement $said): array
    {
        return in_array($said->provenance, Statement::BY_A_PERSON, true) ? [] : ['not_recordable_by_a_person:provenance'];
    }

    /** @return array<string, mixed> */
    private static function saidBy(Statement $said, User $by): array
    {
        return [
            'provenance' => $said->provenance,
            'verified_by' => $said->isVerified() ? $by->id : null,
            'verified_at' => $said->isVerified() ? CarbonImmutable::now() : null,
            'evidence_document_id' => $said->evidenceDocumentId,
        ];
    }

    /**
     * These rows as they were described on a day, keeping the ones that answer for it.
     *
     * @template T of Model
     *
     * @param  Collection<int, T>  $rows
     * @param  Closure(T): bool  $answers
     * @return list<T>
     */
    private static function asTheyStood(Collection $rows, int $entityId, string $subject, string $date, Closure $answers): array
    {
        $then = RecordHistory::differencesForAll($entityId, $subject, $date);

        return $rows
            // A copy, since what is read is a past day and must never be saved over the present one.
            ->map(static fn (Model $row): Model => tap(clone $row, static fn (Model $copy) => $copy->forceFill($then[(int) $row->getKey()] ?? [])))
            ->filter($answers)
            ->values()
            ->all();
    }
}
