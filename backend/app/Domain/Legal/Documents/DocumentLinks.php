<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\Obligations\ObligationRegistry;
use App\Domain\Legal\RecordPage;
use App\Models\ComplianceControl;
use App\Models\LegalCase;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalDocumentLink;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityRegistration;
use App\Models\LegalGovernanceAct;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalRisk;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Saying which other records a document bears on.
 *
 * One paper, several uses: a renewed licence closes an obligation, answers a letter and belongs to
 * a branch. Each link is to a record of the same legal person, which the foreign keys hold and
 * which is asked first here, so that an id belonging to somebody else reads as no such record.
 *
 * Filing a document as the evidence for a duty is a link and also a claim, so the file is checked
 * against the hash it arrived with before it is accepted as one.
 */
final class DocumentLinks
{
    /** How many records are offered when choosing what to link to. */
    private const OFFERED = 100;

    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly DocumentRegister $documents,
        private readonly ObligationRegistry $obligations,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /** @return array{0: LegalDocumentLink|null, 1: list<string>} */
    public function link(LegalDocument $document, string $kind, int $targetId, ?string $note, bool $asEvidence, User $by): array
    {
        if (! $this->entities->isGranted((int) $document->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        [$column, $model] = LegalDocumentLink::KINDS[$kind] ?? [null, null];

        if ($column === null) {
            return [null, ['unknown:kind']];
        }

        $target = $model::query()->whereKey($targetId)->where('legal_entity_id', $document->legal_entity_id)->first();

        if ($target === null) {
            return [null, ['unknown:record']];
        }

        if ($asEvidence && ! $target instanceof LegalObligation) {
            return [null, ['not_applicable:as_evidence']];
        }

        if ($asEvidence) {
            [$intact, $problems] = $this->documents->verifyBytes($document);

            if (! $intact) {
                return [null, $problems];
            }
        }

        [$link, $problems] = DB::transaction(function () use ($document, $column, $target, $note, $asEvidence, $by): array {
            // Held, so that two people linking the same paper to the same record make one link.
            LegalDocument::query()->whereKey($document->id)->lockForUpdate()->first();

            if (LegalDocumentLink::query()->where('legal_document_id', $document->id)->where($column, $target->getKey())->exists()) {
                return [null, ['already_linked']];
            }

            if ($asEvidence && $target instanceof LegalObligation) {
                // Offered, and it proves nothing until somebody accepts it. The file goes with it by
                // its hash, so that one replaced later can be told from the one that was read.
                [, $problems] = $this->obligations->recordEvidence($target, [
                    'kind' => LegalObligationEvidence::DOCUMENT,
                    // The document by number. Its title may name somebody.
                    'reference' => sprintf('Document %1$d, version %2$d / المستند %1$d، الإصدار %2$d', $document->id, $document->version),
                    'legal_document_id' => (int) $document->id,
                    'occurred_on' => $document->issued_on?->toDateString(),
                    'valid_until' => $document->expires_on?->toDateString(),
                ], $by);

                if ($problems !== []) {
                    return [null, $problems];
                }
            }

            return [LegalDocumentLink::query()->create([
                'legal_entity_id' => (int) $document->legal_entity_id,
                'legal_document_id' => (int) $document->id,
                $column => (int) $target->getKey(),
                'note' => $note === null || trim($note) === '' ? null : trim($note),
                'linked_by' => $by->id,
                'linked_at' => CarbonImmutable::now(),
            ]), []];
        });

        if ($link === null) {
            return [null, $problems];
        }

        $this->audit->log('legal.document.linked', $document, [], [
            'legal_entity_id' => (int) $document->legal_entity_id,
            'kind' => $kind,
            'record_id' => (int) $target->getKey(),
            'as_evidence' => $asEvidence,
        ], $by);

        return [$link, []];
    }

    /** @return array{0: bool, 1: list<string>} */
    public function unlink(LegalDocumentLink $link, User $by): array
    {
        if (! $this->entities->isGranted((int) $link->legal_entity_id)) {
            return [false, ['unknown:legal_entity']];
        }

        $document = $link->document()->first();
        $kind = $link->kind();
        $recordId = (int) $link->getAttribute(LegalDocumentLink::KINDS[$kind][0]);
        $link->delete();

        $this->audit->log('legal.document.unlinked', $document, [], [
            'legal_entity_id' => (int) $link->legal_entity_id,
            'kind' => $kind,
            'record_id' => $recordId,
        ], $by);

        return [true, []];
    }

    /**
     * The records a document is linked to, as this reader may see each of them.
     *
     * @return list<array<string, mixed>>
     */
    public function of(LegalDocument $document, DocumentDisclosure $disclosure): array
    {
        return LegalDocumentLink::query()
            ->where('legal_document_id', $document->id)
            ->with('linker:id,name')
            ->orderBy('id')
            ->get()
            ->map(static function (LegalDocumentLink $link) use ($disclosure): ?array {
                $target = $link->target();

                if ($target === null) {
                    return null;
                }

                $described = self::described($target, $disclosure);

                return [
                    'id' => (int) $link->id,
                    ...$described,
                    'page' => $described['masked'] ? null : RecordPage::of(RecordPage::about($target), (int) $link->legal_entity_id),
                    'note' => $disclosure->parties ? $link->note : ($link->note === null ? null : DocumentDisclosure::MASK),
                    'linked_by' => $link->linker?->name,
                    'linked_at' => $link->linked_at?->toIso8601String(),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * The documents linked to a record, for the record's own screen.
     *
     * @return list<LegalDocument>
     */
    public function documentsFor(string $kind, int $recordId): array
    {
        [$column] = LegalDocumentLink::KINDS[$kind];

        return LegalDocument::query()
            ->whereIn('id', LegalDocumentLink::query()->where($column, $recordId)->select('legal_document_id'))
            ->with(['attachment', 'jurisdiction:id,name,name_ar', 'authority:id,name,name_ar'])
            ->orderByDesc('id')
            ->get()
            ->all();
    }

    /**
     * What a document could be linked to, for a person choosing.
     *
     * @return list<array<string, mixed>>
     */
    public function candidates(int $entityId, string $kind, DocumentDisclosure $disclosure): array
    {
        [, $model] = LegalDocumentLink::KINDS[$kind];

        return $model::query()
            ->where('legal_entity_id', $entityId)
            // A duty worked out from a rule is called what the rule is called.
            ->when($model === LegalObligation::class, static fn (Builder $duties): Builder => $duties->with('rule'))
            ->orderByDesc('id')
            ->limit(self::OFFERED)
            ->get()
            ->map(static fn (Model $row): array => self::described($row, $disclosure))
            ->all();
    }

    /**
     * One record in a line: its kind, what it is called, and one thing that tells it apart.
     *
     * Each is masked by the rule its own screen follows. A link is not a second way to read the
     * title of a dispute.
     *
     * @return array{kind: string, record_id: int, title: ?string, title_ar: ?string, detail: ?string, masked: bool}
     */
    private static function described(Model $row, DocumentDisclosure $disclosure): array
    {
        [$kind, $masked, $title, $titleAr, $detail] = match (true) {
            $row instanceof LegalObligation => [
                'obligation', false,
                $row->called()['en'],
                $row->called()['ar'],
                $row->due_on?->toDateString(),
            ],
            $row instanceof LegalCorrespondence => ['correspondence', ! $disclosure->parties, $row->subject, $row->subject_ar, $row->authority_reference],
            $row instanceof LegalCase => ['case', ! $disclosure->parties, $row->title, $row->title_ar, $row->reference],
            $row instanceof LegalRisk => ['risk', ! $disclosure->parties, $row->title, $row->title_ar, null],
            $row instanceof LegalGovernanceAct => [
                'governance_act', ! $disclosure->parties && GovernanceActKind::isSensitive((string) $row->kind),
                $row->title, $row->title_ar ?? $row->title, $row->decided_on?->toDateString(),
            ],
            $row instanceof ComplianceControl => ['control', false, $row->title, $row->title_ar, $row->control_key],
            $row instanceof LegalEntityRegistration => ['registration', ! $disclosure->names($row), $row->kind, $row->kind, $row->number],
            $row instanceof LegalEntityEstablishment => ['establishment', false, $row->name, $row->name_ar ?? $row->name, $row->licence_number],
            default => ['unknown', true, null, null, null],
        };

        return [
            'kind' => $kind,
            'record_id' => (int) $row->getKey(),
            'title' => $masked ? null : (string) $title,
            'title_ar' => $masked ? null : (string) $titleAr,
            'detail' => $masked || $detail === null ? null : (string) $detail,
            'masked' => $masked,
        ];
    }
}
