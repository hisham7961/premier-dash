<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Correspondence;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Documents\CorrespondenceThread;
use App\Domain\Legal\Documents\DocumentRegister;
use App\Domain\Legal\Documents\Reading\Clause;
use App\Domain\Legal\Products\WordsAboutAPerson;
use App\Models\LegalCorrespondence;
use App\Models\LegalCorrespondenceRequirement;
use App\Models\LegalDocument;
use App\Models\LegalDocumentFinding;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * What the authority asked to be sent, and how much of it has been found.
 *
 * An item is found only by naming a document whose file is there and intact. "Missing" is somebody's
 * answer and "still to look for" is nobody's, and neither is ever counted as found.
 */
final class Checklist
{
    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly CompanyContext $companies,
        private readonly DocumentRegister $documents,
        private readonly CorrespondenceThread $letters,
        private readonly WordsAboutAPerson $words,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /**
     * @param  array{title: string, title_ar?: ?string, is_required?: bool, finding_id?: ?int}  $attributes
     * @return array{0: LegalCorrespondenceRequirement|null, 1: list<string>}
     */
    public function add(LegalCorrespondence $letter, array $attributes, User $by): array
    {
        if (! $this->entities->isGranted((int) $letter->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        if (! $this->isOpen($letter)) {
            return [null, ['not_editable:'.(string) $letter->state]];
        }

        if ($this->words->repeatInLetter($letter, [$attributes['title'], $attributes['title_ar'] ?? null], $by)) {
            return [null, [CorrespondenceThread::ABOUT_A_PERSON]];
        }

        $place = [];

        if (($attributes['finding_id'] ?? null) !== null) {
            $finding = LegalDocumentFinding::query()
                ->whereKey((int) $attributes['finding_id'])
                ->where('legal_document_id', $letter->legal_document_id)
                ->where('clause', Clause::DEMAND)
                ->where('found', true)
                ->first();

            if ($finding === null) {
                return [null, ['unknown:passage']];
            }

            $place = ['quote' => $finding->quote, 'cited_page' => $finding->cited_page, 'cited_line' => $finding->cited_line];
        }

        $item = LegalCorrespondenceRequirement::query()->create([
            'legal_entity_id' => (int) $letter->legal_entity_id,
            'legal_correspondence_id' => (int) $letter->id,
            'title' => trim($attributes['title']),
            'title_ar' => trim((string) ($attributes['title_ar'] ?? '')) ?: null,
            'is_required' => $attributes['is_required'] ?? true,
            'state' => LegalCorrespondenceRequirement::OUTSTANDING,
            'added_by' => $by->id,
        ] + $place);

        $this->record('requirement_added', $letter, $item, $by);

        return [$item, []];
    }

    /**
     * Say that an item was found, that there is none, or that it is still to be looked for.
     *
     * @return array{0: LegalCorrespondenceRequirement|null, 1: list<string>}
     */
    public function decide(LegalCorrespondenceRequirement $item, string $state, ?int $documentId, ?string $note, User $by): array
    {
        if (! $this->entities->isGranted((int) $item->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        $letter = $item->correspondence()->firstOrFail();

        if (! $this->isOpen($letter)) {
            return [null, ['not_editable:'.(string) $letter->state]];
        }

        if ($this->words->repeatInLetter($letter, [$note], $by)) {
            return [null, [CorrespondenceThread::ABOUT_A_PERSON]];
        }

        if (($state === LegalCorrespondenceRequirement::SATISFIED) !== ($documentId !== null)) {
            return [null, [$documentId === null ? 'required:document' : 'unexpected:document']];
        }

        if ($documentId !== null) {
            $document = LegalDocument::query()
                ->whereKey($documentId)
                ->where('legal_entity_id', $item->legal_entity_id)
                ->with('attachment')
                ->first();

            if ($document === null || ($document->attachment !== null && ! $document->attachment->stillReadableBy($this->companies->grantedIds()))) {
                return [null, ['unknown:document']];
            }

            if ((string) $document->state !== LegalDocument::ACTIVE) {
                return [null, ['not_active:document']];
            }

            if ($document->privileged_at !== null) {
                return [null, ['privileged:document']];
            }

            // It is going to an authority, so the file is looked at and not taken on trust.
            [$intact, $problems] = $this->documents->verifyBytes($document);

            if (! $intact) {
                return [null, $problems];
            }
        }

        $item->forceFill([
            'state' => $state,
            'legal_document_id' => $documentId,
            'note' => trim((string) $note) === '' ? null : mb_substr(trim((string) $note), 0, 2000),
            'decided_by' => $state === LegalCorrespondenceRequirement::OUTSTANDING ? null : $by->id,
            'decided_at' => $state === LegalCorrespondenceRequirement::OUTSTANDING ? null : CarbonImmutable::now(),
        ])->save();

        $this->record('requirement_decided', $letter, $item, $by);

        return [$item, []];
    }

    /** @return array{0: bool, 1: list<string>} */
    public function remove(LegalCorrespondenceRequirement $item, User $by): array
    {
        if (! $this->entities->isGranted((int) $item->legal_entity_id)) {
            return [false, ['unknown:legal_entity']];
        }

        $letter = $item->correspondence()->firstOrFail();

        if (! $this->isOpen($letter)) {
            return [false, ['not_editable:'.(string) $letter->state]];
        }

        $item->delete();
        $this->record('requirement_removed', $letter, $item, $by);

        return [true, []];
    }

    /**
     * How much of what is required has been found.
     *
     * `complete` is null while nothing is listed. An empty list means nobody has said what the
     * letter asks for, which is not the same as having all of it.
     *
     * @param  iterable<LegalCorrespondenceRequirement>  $items
     * @return array{required: int, satisfied: int, missing: int, outstanding: int, complete: bool|null}
     */
    public static function standing(iterable $items): array
    {
        $all = collect($items);
        $required = $all->filter(static fn (LegalCorrespondenceRequirement $item): bool => $item->is_required);
        $found = $required->filter(static fn (LegalCorrespondenceRequirement $item): bool => $item->isAnswered())->count();
        $missing = $required->where('state', LegalCorrespondenceRequirement::MISSING)->count();

        return [
            'required' => $required->count(),
            'satisfied' => $found,
            'missing' => $missing,
            'outstanding' => $required->count() - $found - $missing,
            'complete' => $all->isEmpty() ? null : $found === $required->count(),
        ];
    }

    /** A list is worked on while the letter is. Once a reply is settled, what goes with it is too. */
    private function isOpen(LegalCorrespondence $letter): bool
    {
        return $letter->isOutgoing() ? $letter->isDraft() : ! $letter->isTerminal();
    }

    private function record(string $act, LegalCorrespondence $letter, LegalCorrespondenceRequirement $item, User $by): void
    {
        $this->audit->log('legal.correspondence.'.$act, $letter, [], [
            'legal_entity_id' => (int) $letter->legal_entity_id,
            'requirement_id' => (int) $item->id,
            'state' => (string) $item->state,
            'document_id' => $item->legal_document_id === null ? null : (int) $item->legal_document_id,
        ], $by);

        $this->letters->contentsChanged($letter, $by);
    }
}
