<?php

declare(strict_types=1);

namespace App\Domain\Legal\Books;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Models\Approval;
use App\Models\LegalAccountingEntry;
use App\Models\LegalAccountingImport;
use App\Models\LegalBookRule;
use App\Models\LegalEntity;
use App\Models\User;
use Closure;
use LogicException;

/**
 * What is brought into books kept here, on its way to being counted: prepared, handed in, reviewed and
 * approved.
 *
 * Whoever wrote it neither reviews nor approves it, whatever they hold. Reviewing and approving are two
 * people's work as well, unless an owner said for this company that one may do both. What was handed in is
 * not changed any more: it is sent back, and what comes again is reviewed again.
 */
final class BooksInTurn
{
    use WritesToOneEntity;

    public function __construct(private readonly LegalEntityContext $entities, private readonly ApprovalGate $gate) {}

    /** Whether one person may both review and approve in the books of this company. */
    public static function oneMayDoBoth(int $entityId): bool
    {
        return LegalBookRule::query()->where('legal_entity_id', $entityId)->orderByDesc('id')->first()?->one_person_reviews_and_approves === true;
    }

    /** @return list<string> what is wrong with it */
    public static function sayWhoAnswers(LegalEntity $entity, bool $oneForBoth, ?string $because, User $by): array
    {
        if ($because === null || trim($because) === '') {
            return ['missing:because'];
        }

        LegalBookRule::query()->create([
            'legal_entity_id' => $entity->id, 'one_person_reviews_and_approves' => $oneForBoth, 'because' => trim($because), 'said_by' => $by->id, 'said_at' => now(),
        ]);

        return [];
    }

    /**
     * Hand it to whoever reviews.
     *
     * @return array{0: ?LegalAccountingImport, 1: list<string>}
     */
    public function handIn(int $entityId, int $importId, User $by): array
    {
        return $this->onImport($entityId, $importId, static function (LegalAccountingImport $import, LegalEntity $entity) use ($by): array {
            if (! in_array($import->state, LegalAccountingImport::IN_HAND, true)) {
                return [null, ['not_the_next_state:import']];
            }

            $problems = match ($import->kind) {
                LegalAccountingImport::FILE => EntriesImport::makeReady($import),
                LegalAccountingImport::NOTHING_BOOKED => TypedEntries::whyNotQuiet($entity, $import),
                default => TypedEntries::whyNotBooked($entity, $import),
            };

            if ($problems !== []) {
                return [null, $problems];
            }

            $import->forceFill([
                'state' => LegalAccountingImport::HANDED_IN, 'handed_in_at' => now(), 'lines_digest' => self::digestOf($import),
                'worked_on_by' => array_values(array_unique([...($import->worked_on_by ?? []), (int) $by->id])),
                'prepared_by' => $import->prepared_by ?? $by->id,
                'reviewed_by' => null, 'reviewed_at' => null, 'approval_id' => null, 'sent_back_by' => null, 'sent_back_at' => null, 'sent_back_reason' => null,
            ])->save();

            return [$import->refresh(), []];
        });
    }

    /**
     * Send it back to whoever prepared it, with why. Whoever prepared it can ask for it back the same way.
     *
     * @return array{0: ?LegalAccountingImport, 1: list<string>}
     */
    public function sendBack(int $entityId, int $importId, ?string $reason, User $by): array
    {
        return $this->onImport($entityId, $importId, function (LegalAccountingImport $import) use ($reason, $by): array {
            $problem = match (true) {
                ! in_array($import->state, LegalAccountingImport::WAITING, true) => 'not_the_next_state:import',
                $reason === null || trim($reason) === '' => 'missing:reason',
                default => null,
            };

            if ($problem !== null) {
                return [null, [$problem]];
            }

            // Whoever would have decided is not left with a question about nothing. Where they have decided, that stands.
            if ($import->approval_id !== null && $this->gate->supersede((int) $import->approval_id, $by)[1] !== []) {
                return [null, ['not_the_next_state:import']];
            }

            self::back($import, trim((string) $reason), $by);

            return [$import->refresh(), []];
        });
    }

    /**
     * Read by a second person, who passes it on. The approval is asked for in the name of whoever prepared
     * it, so nobody's yes to it is their own.
     *
     * @return array{0: ?LegalAccountingImport, 1: list<string>}
     */
    public function review(int $entityId, int $importId, User $by): array
    {
        return $this->onImport($entityId, $importId, function (LegalAccountingImport $import, LegalEntity $entity) use ($by): array {
            $problems = match (true) {
                $import->state !== LegalAccountingImport::HANDED_IN => ['not_the_next_state:import'],
                $import->isPreparedBy($by) => ['you_prepared_it:import'],
                default => self::whyItCannotCount($entity, $import),
            };

            if ($problems !== []) {
                return [null, $problems];
            }

            [$asked, $wrong] = $this->gate->request(
                ApprovalOperation::OWN_BOOKS_RECORD,
                $import->preparedBy ?? $by,
                // What is in it is read where it stands. A list of approvals is read by many who may not read books.
                [
                    'import_id' => (int) $import->id, 'legal_entity_id' => (int) $entity->id, 'kind' => (string) $import->kind,
                    'covers_from' => $import->covers_from?->toDateString(), 'covers_to' => $import->covers_to?->toDateString(),
                    'lines' => (int) $import->rows_new, 'lines_digest' => (string) $import->lines_digest,
                    'reverses_id' => $import->reverses_id === null ? null : (int) $import->reverses_id, 'reviewed_by' => (int) $by->id,
                ],
                legalEntityId: (int) $entity->id,
                subjectType: LegalAccountingImport::class,
                subjectId: (int) $import->id,
                subjectVersion: (string) $import->lines_digest,
            );

            if ($asked === null) {
                throw new LogicException('The approval could not be asked for: '.implode(', ', $wrong));
            }

            $import->forceFill([
                'state' => LegalAccountingImport::REVIEWED, 'reviewed_by' => $by->id, 'reviewed_at' => now(), 'approval_id' => $asked->id,
            ])->save();

            return [$import->refresh(), []];
        });
    }

    /**
     * Why a yes to it cannot be given as things are now, or nothing.
     *
     * @return list<string>
     */
    public static function objections(LegalAccountingImport $import, Approval $request, User $by): array
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->findOrFail($import->legal_entity_id);

        return match (true) {
            $import->state !== LegalAccountingImport::REVIEWED || (int) $import->approval_id !== (int) $request->id => ['not_the_next_state:import'],
            self::isClosedTo($by, (int) $entity->id, (int) $import->id) => ['some_of_it_is_closed_to_you:import'],
            default => self::whyItCannotCount($entity, $import),
        };
    }

    /** What the last person said, written on the record in the same breath as their decision. */
    public function decided(LegalAccountingImport $import, Approval $decision, User $by): void
    {
        if (! $decision->isApproved()) {
            self::back($import, $decision->decision_note ?? 'It was not approved. / لم يُعتمد.', $by);

            return;
        }

        $this->gate->consume(ApprovalOperation::OWN_BOOKS_RECORD, (int) $decision->id, $by, (array) $decision->payload, sprintf('own_books:%d', $import->id));
        $import->forceFill(['state' => LegalAccountingImport::ACCEPTED, 'accepted_by' => $by->id, 'accepted_at' => now()])->save();
    }

    /** The request was taken back on the page of approvals, so there is nothing to wait for. */
    public static function dropped(LegalAccountingImport $import, Approval $request, ?User $by): void
    {
        if ($request->status === Approval::WITHDRAWN && $import->state === LegalAccountingImport::REVIEWED) {
            self::back($import, 'The request to approve it was taken back. / سُحب طلب اعتماده.', $by);
        }
    }

    /** The record a request is about, for a reader who reaches the company it is in. */
    public static function behind(Approval $request): ?LegalAccountingImport
    {
        return $request->subject_type === LegalAccountingImport::class && $request->subject_id !== null
            ? LegalAccountingImport::query()->where('legal_entity_id', $request->legal_entity_id)->find($request->subject_id)
            : null;
    }

    /** Everything that makes a record what it is. A yes is to this and to nothing that came after. */
    public static function digestOf(LegalAccountingImport $import): string
    {
        $lines = LegalAccountingEntry::query()->where('legal_accounting_import_id', $import->id)->orderBy('line')->get()
            ->map(static fn (LegalAccountingEntry $line): array => [
                $line->entry_date->toDateString(), $line->account_code, $line->account_name, $line->account_type,
                (string) $line->debit, (string) $line->credit, $line->currency, $line->description, $line->reference,
            ])->all();

        return hash('sha256', (string) json_encode([
            $import->kind, $import->covers_from?->toDateString(), $import->covers_to?->toDateString(), $import->source_note,
            $import->evidence_document_id, $import->reverses_id, $import->reversal_reason, $import->file_sha256, $lines,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * What this person could read and pass on now, by entity: nothing they prepared, and nothing with an
     * account in it that is closed to them.
     *
     * @return array<int, array{records: int, since: string}>
     */
    public static function toReview(User $by): array
    {
        $handedIn = LegalAccountingImport::query()->where('state', LegalAccountingImport::HANDED_IN)->orderBy('id')->get()->groupBy('legal_entity_id');
        $found = [];

        foreach ($handedIn as $entityId => $records) {
            if (! CompanyAuthority::holdsForEntity($by, Permissions::BOOKS_REVIEW, (int) $entityId)) {
                continue;
            }

            $theirs = $records->filter(static fn (LegalAccountingImport $one): bool => ! $one->isPreparedBy($by) && ! self::isClosedTo($by, (int) $entityId, (int) $one->id));

            if ($theirs->isNotEmpty()) {
                $found[(int) $entityId] = ['records' => $theirs->count(), 'since' => (string) $theirs->map(self::handedInAt(...))->min()];
            }
        }

        return $found;
    }

    /** Whether something of a record stands on an account this person may not see. */
    public static function isClosedTo(User $by, int $entityId, int $importId): bool
    {
        return ! CompanyAuthority::holdsForEntity($by, Permissions::BOOKS_VIEW_SENSITIVE, $entityId) && AccountsClosed::areIn($entityId, $importId);
    }

    private static function handedInAt(LegalAccountingImport $record): string
    {
        return (string) ($record->handed_in_at ?? $record->created_at)?->toIso8601String();
    }

    /**
     * What waits in the books of an entity for somebody else to answer, dated in some days.
     *
     * @return array{handed_in: int, reviewed: int}
     */
    public static function waiting(int $entityId, ?string $from = null, ?string $to = null): array
    {
        $counted = LegalAccountingImport::query()->where('legal_entity_id', $entityId)->whereIn('state', LegalAccountingImport::WAITING)
            ->when($to !== null, static fn ($some) => $some->whereDate('covers_from', '<=', $to))
            ->when($from !== null, static fn ($some) => $some->whereDate('covers_to', '>=', $from))
            ->toBase()->selectRaw('state, count(*) as records')->groupBy('state')->pluck('records', 'state');

        return ['handed_in' => (int) ($counted[LegalAccountingImport::HANDED_IN] ?? 0), 'reviewed' => (int) ($counted[LegalAccountingImport::REVIEWED] ?? 0)];
    }

    /**
     * Asked by whoever reviews and again when it is approved, because the books go on in between.
     *
     * @return list<string>
     */
    private static function whyItCannotCount(LegalEntity $entity, LegalAccountingImport $import): array
    {
        if (! hash_equals((string) $import->lines_digest, self::digestOf($import))) {
            return ['changed_since_it_was_handed_in:import'];
        }

        return match ($import->kind) {
            LegalAccountingImport::FILE => EntriesImport::whyNotTakenIn($import),
            LegalAccountingImport::NOTHING_BOOKED => TypedEntries::whyNotQuiet($entity, $import),
            default => TypedEntries::whyNotBooked($entity, $import),
        };
    }

    private static function back(LegalAccountingImport $import, string $reason, ?User $by): void
    {
        $import->forceFill([
            'state' => LegalAccountingImport::SENT_BACK, 'sent_back_by' => $by?->id, 'sent_back_at' => now(), 'sent_back_reason' => $reason,
            'approval_id' => null, 'reviewed_by' => null, 'reviewed_at' => null,
        ])->save();
    }

    /**
     * @param  Closure(LegalAccountingImport, LegalEntity): array{0: ?LegalAccountingImport, 1: list<string>}  $work
     * @return array{0: ?LegalAccountingImport, 1: list<string>}
     */
    private function onImport(int $entityId, int $importId, Closure $work): array
    {
        return $this->onEntity($entityId, static function (LegalEntity $entity) use ($importId, $work): array {
            $import = LegalAccountingImport::query()->where('legal_entity_id', $entity->id)->whereKey($importId)->first();

            return $import instanceof LegalAccountingImport ? $work($import, $entity) : [null, ['unknown:record']];
        });
    }
}
