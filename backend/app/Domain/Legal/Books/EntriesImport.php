<?php

declare(strict_types=1);

namespace App\Domain\Legal\Books;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\LegalFactKey;
use App\Models\LegalAccountingEntry;
use App\Models\LegalAccountingImport;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * Accounting entries from a file, for a company whose books are kept somewhere else.
 *
 * A file is read, shown and then accepted or not. Accepting takes the whole file: part of a ledger
 * reads as all of it to whoever comes next, so one bad line sends the file back. Lines that are
 * already here from another file are left out and counted.
 *
 * It writes to the company named in the request and to nothing else. No file can say whose it is,
 * and nothing is sent anywhere.
 */
final class EntriesImport
{
    public function __construct(private readonly LegalEntityContext $entities) {}

    /**
     * Read a file and say what is in it. It counts for nothing yet.
     *
     * @param  array{currency?: mixed, source_note?: mixed, evidence_document_id?: mixed}  $input
     * @return array{0: ?LegalAccountingImport, 1: list<string>}
     */
    public function read(int $entityId, string $path, string $name, array $input, User $by): array
    {
        return $this->onEntity($entityId, function (LegalEntity $entity) use ($path, $name, $input, $by): array {
            $currency = strtoupper(is_string($input['currency'] ?? null) && trim($input['currency']) !== '' ? trim($input['currency']) : (string) $entity->functional_currency);
            $paper = is_numeric($input['evidence_document_id'] ?? null) ? (int) $input['evidence_document_id'] : null;
            $digest = (string) hash_file('sha256', $path);

            $problems = array_values(array_filter([
                preg_match('/^[A-Z]{3}$/', $currency) === 1 ? null : 'missing:currency',
                $paper === null || LegalDocument::query()->where('legal_entity_id', $entity->id)->whereKey($paper)->exists() ? null : 'unknown:evidence_document_id',
                LegalAccountingImport::query()->where('legal_entity_id', $entity->id)->where('state', LegalAccountingImport::ACCEPTED)->where('file_sha256', $digest)->exists()
                    ? 'this_file_is_already_in:file' : null,
            ]));

            if ($problems !== []) {
                return [null, $problems];
            }

            $found = EntriesFile::read($path, strtolower(pathinfo($name, PATHINFO_EXTENSION)), $currency);

            if ($found['read'] === 0 || ($found['lines'] === [] && $found['refused'] === 0)) {
                return [null, array_column($found['problems'], 'problem')];
            }

            $repeated = $this->alreadyHere((int) $entity->id, array_column($found['lines'], 'digest'));
            $new = array_values(array_filter($found['lines'], static fn (array $line): bool => ! isset($repeated[$line['digest']])));
            $days = array_column($found['lines'], 'entry_date');

            /** @var LegalAccountingImport $import */
            $import = LegalAccountingImport::query()->create([
                'legal_entity_id' => $entity->id,
                'file_name' => mb_substr(basename($name), 0, 255),
                'file_sha256' => $digest,
                'currency' => $currency,
                'covers_from' => $days === [] ? null : min($days),
                'covers_to' => $days === [] ? null : max($days),
                'state' => LegalAccountingImport::READ,
                'rows_read' => $found['read'],
                'rows_new' => count($new),
                'rows_repeated' => count($found['lines']) - count($new),
                'rows_refused' => $found['refused'],
                'problems' => $found['problems'],
                'source_note' => is_string($input['source_note'] ?? null) && trim($input['source_note']) !== '' ? trim($input['source_note']) : null,
                'evidence_document_id' => $paper,
                'read_by' => $by->id,
            ]);

            foreach (array_chunk($new, 500) as $some) {
                DB::table('legal_accounting_entries')->insert(array_map(static fn (array $line): array => [
                    'legal_entity_id' => $entity->id, 'legal_accounting_import_id' => $import->id, ...$line,
                ], $some));
            }

            return [$import->refresh(), []];
        });
    }

    /**
     * Take the file in, whole.
     *
     * @return array{0: ?LegalAccountingImport, 1: list<string>}
     */
    public function accept(int $entityId, int $importId, User $by): array
    {
        return $this->onImport($entityId, $importId, function (LegalAccountingImport $import) use ($entityId, $by): array {
            // Somebody may have taken in another file between this one being read and now.
            $lines = LegalAccountingEntry::query()->where('legal_accounting_import_id', $import->id);
            $repeated = array_keys($this->alreadyHere($entityId, (clone $lines)->pluck('digest')->all()));

            $problem = match (true) {
                $import->state !== LegalAccountingImport::READ => 'not_the_next_state:import',
                $import->rows_refused > 0 => 'some_lines_cannot_be_read:import',
                (int) $import->rows_new === count($repeated) => 'nothing_new_in_it:import',
                LegalAccountingImport::query()->where('legal_entity_id', $entityId)->where('state', LegalAccountingImport::ACCEPTED)->where('file_sha256', $import->file_sha256)->exists() => 'this_file_is_already_in:import',
                self::sourceOf($entityId) === null => 'say_where_the_books_are_first:import',
                default => null,
            };

            if ($problem !== null) {
                return [null, [$problem]];
            }

            foreach (array_chunk($repeated, 500) as $some) {
                LegalAccountingEntry::query()->where('legal_accounting_import_id', $import->id)->whereIn('digest', $some)->delete();
            }

            $import->forceFill([
                'state' => LegalAccountingImport::ACCEPTED, 'accepted_by' => $by->id, 'accepted_at' => now(),
                'rows_new' => $import->rows_new - count($repeated), 'rows_repeated' => $import->rows_repeated + count($repeated),
            ])->save();

            return [$import->refresh(), []];
        });
    }

    /**
     * Not this file: before it is accepted that needs no reason, and afterwards it does.
     *
     * @return array{0: ?LegalAccountingImport, 1: list<string>}
     */
    public function close(int $entityId, int $importId, ?string $reason, User $by): array
    {
        return $this->onImport($entityId, $importId, static function (LegalAccountingImport $import) use ($reason, $by): array {
            $reason = $reason === null || trim($reason) === '' ? null : trim($reason);
            $counted = $import->state === LegalAccountingImport::ACCEPTED;

            $problem = match (true) {
                ! $counted && $import->state !== LegalAccountingImport::READ => 'not_the_next_state:import',
                $counted && $reason === null => 'missing:reason',
                default => null,
            };

            if ($problem !== null) {
                return [null, [$problem]];
            }

            if (! $counted) {
                // It never counted, so its lines are nobody's record of anything.
                LegalAccountingEntry::query()->where('legal_accounting_import_id', $import->id)->delete();
            }

            $import->forceFill([
                'state' => $counted ? LegalAccountingImport::WITHDRAWN : LegalAccountingImport::DISCARDED,
                'closed_by' => $by->id, 'closed_at' => now(), 'closing_reason' => $reason,
            ])->save();

            return [$import->refresh(), []];
        });
    }

    /** What somebody said about where this company's books are kept, today. */
    public static function sourceOf(int $entityId): ?LegalEntityFact
    {
        $entity = LegalEntity::query()->find($entityId);

        return $entity === null ? null : LegalEntityFact::query()
            ->where('legal_entity_id', $entityId)
            ->ofKind(LegalFactKey::ACCOUNTING_SOURCE)
            ->authoritative()
            ->whereNull('withdrawn_at')
            ->effectiveOn((new EntityClock)->date($entity))
            ->orderByDesc('effective_from')->orderByDesc('id')
            ->first();
    }

    /**
     * @param  list<string>  $digests
     * @return array<string, true>
     */
    private function alreadyHere(int $entityId, array $digests): array
    {
        $here = [];

        foreach (array_chunk($digests, 1000) as $some) {
            foreach (LegalAccountingEntry::query()->accepted()->where('legal_entity_id', $entityId)->whereIn('digest', $some)->pluck('digest') as $digest) {
                $here[(string) $digest] = true;
            }
        }

        return $here;
    }

    /**
     * @param  Closure(LegalEntity): array{0: ?LegalAccountingImport, 1: list<string>}  $work
     * @return array{0: ?LegalAccountingImport, 1: list<string>}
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
     * @param  Closure(LegalAccountingImport): array{0: ?LegalAccountingImport, 1: list<string>}  $work
     * @return array{0: ?LegalAccountingImport, 1: list<string>}
     */
    private function onImport(int $entityId, int $importId, Closure $work): array
    {
        return $this->onEntity($entityId, static function (LegalEntity $entity) use ($importId, $work): array {
            $import = LegalAccountingImport::query()->where('legal_entity_id', $entity->id)->whereKey($importId)->first();

            return $import instanceof LegalAccountingImport ? $work($import) : [null, ['unknown:record']];
        });
    }
}
