<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Documents\DocumentDuties;
use App\Domain\Legal\Documents\DocumentReadings;
use App\Http\Controllers\Controller;
use App\Http\Support\LegalDocumentView;
use App\Jobs\ReadLegalDocument;
use App\Models\Currency;
use App\Models\LegalDocument;
use App\Models\LegalDocumentFinding;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalObligation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What was read out of a document, and what a person says about it.
 *
 * Nothing read here is a fact until somebody confirms it, and a confirmation names what was
 * confirmed by its hash: a page left open while a second reading arrived cannot approve a value its
 * reader never saw.
 *
 * Recording a duty from a clause or an end date is the one act here that reaches past the document,
 * into the register of what the entity owes, so it costs the grant that register costs.
 */
final class LegalDocumentReadingController extends Controller
{
    public function __construct(
        private readonly DocumentReadings $readings,
        private readonly DocumentDuties $duties,
        private readonly LegalDocumentView $view,
    ) {}

    /** Read the stored file again. Answers before it has been read. */
    public function again(Request $request, LegalEntity $entity, LegalDocument $document): JsonResponse
    {
        $this->view->admit($entity, $document);

        $attachment = $document->attachment;

        $problems = match (true) {
            $attachment === null => ['integrity:no_original'],
            // Its words are the draft's own, to the letter. A reader would put its guess in their place.
            $document->isADraft() => ['is_a_draft:document'],
            $attachment->isQuarantined() => ['quarantined:file'],
            $attachment->path === null => ['integrity:bytes_discarded'],
            $attachment->awaitsAScan() => ['waiting:scan'],
            default => [],
        };

        if ($problems !== []) {
            return self::refused($problems);
        }

        ReadLegalDocument::dispatch((int) $entity->id, (int) $document->id, (int) $request->user()->id);

        return response()->json([
            'data' => ['id' => (int) $document->id, 'status' => 'queued'],
            'meta' => [
                'note' => 'The file is being read again. What was confirmed stays as it is.',
                'note_ar' => 'تجري قراءة الملف مرة أخرى، ويبقى ما تم تأكيده كما هو.',
            ],
        ], 202);
    }

    /** Say that a value is right, or what it should have been. */
    public function confirmValue(Request $request, LegalEntity $entity, LegalDocument $document, LegalEntityFact $fact): JsonResponse
    {
        $this->view->admit($entity, $document);
        abort_unless((int) $fact->legal_document_id === (int) $document->id, 404);

        $data = $request->validate([
            'value_sha256' => ['required', 'string', 'size:64'],
            'corrected' => ['sometimes', 'array:number,date,name,days,day_type,runs_from,amount,currency'],
            'corrected.number' => ['sometimes', 'string', 'max:128'],
            'corrected.date' => ['sometimes', 'date_format:Y-m-d'],
            'corrected.name' => ['sometimes', 'string', 'max:255'],
            'corrected.days' => ['sometimes', 'integer', 'min:1', 'max:3650'],
            'corrected.day_type' => ['sometimes', 'string', 'max:32'],
            'corrected.runs_from' => ['sometimes', 'string', 'max:32'],
            'corrected.amount' => ['sometimes', 'decimal:0,6'],
            'corrected.currency' => ['sometimes', ...Currency::codeRules()],
        ]);

        if ($this->isWithheld($fact, $document, $request)) {
            return self::refused(['stale:value']);
        }

        $corrected = $data['corrected'] ?? null;
        $corrected = isset($corrected['amount']) ? [...$corrected, 'amount' => (string) $corrected['amount']] : $corrected;
        [$verified, $problems] = $this->readings->confirmValue($fact, $data['value_sha256'], $corrected, $request->user());

        return $this->answered($verified !== null, $problems, $document, $request);
    }

    public function rejectValue(Request $request, LegalEntity $entity, LegalDocument $document, LegalEntityFact $fact): JsonResponse
    {
        $this->view->admit($entity, $document);
        abort_unless((int) $fact->legal_document_id === (int) $document->id, 404);

        $data = $request->validate([
            'value_sha256' => ['required', 'string', 'size:64'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        if ($this->isWithheld($fact, $document, $request)) {
            return self::refused(['stale:value']);
        }

        [$rejected, $problems] = $this->readings->rejectValue($fact, $data['value_sha256'], $data['reason'] ?? null, $request->user());

        return $this->answered($rejected !== null, $problems, $document, $request);
    }

    public function reviewClause(Request $request, LegalEntity $entity, LegalDocument $document, LegalDocumentFinding $finding): JsonResponse
    {
        $this->view->admit($entity, $document);
        abort_unless((int) $finding->legal_document_id === (int) $document->id, 404);

        $data = $request->validate([
            'confirmed' => ['required', 'boolean'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        [$reviewed, $problems] = $this->readings->reviewFinding($finding, (bool) $data['confirmed'], $data['note'] ?? null, $request->user());

        return $this->answered($reviewed !== null, $problems, $document, $request);
    }

    /** Record what a confirmed clause requires as a duty of the entity, on a date a person gives. */
    public function clauseObligation(Request $request, LegalEntity $entity, LegalDocument $document, LegalDocumentFinding $finding): JsonResponse
    {
        $this->view->admit($entity, $document);
        abort_unless((int) $finding->legal_document_id === (int) $document->id, 404);

        $data = $request->validate(['due_on' => ['required', 'date_format:Y-m-d']]);

        [$obligation, $problems] = $this->duties->fromClause($finding, $data['due_on'], $request->user());

        return $obligation === null
            ? self::refused($problems)
            : response()->json(['data' => self::duty($obligation)], 201);
    }

    /** Record renewing this document as a duty, before the date it ends. */
    public function renewalObligation(Request $request, LegalEntity $entity, LegalDocument $document): JsonResponse
    {
        $this->view->admit($entity, $document);

        $data = $request->validate(['due_on' => ['required', 'date_format:Y-m-d']]);

        [$obligation, $problems] = $this->duties->fromExpiry($document, $data['due_on'], $request->user());

        return $obligation === null
            ? self::refused($problems)
            : response()->json(['data' => self::duty($obligation)], 201);
    }

    /**
     * Whether this reader was not shown the value. It came to them without its hash, and one they made up
     * is answered as any other wrong one is, or trying them out would tell what is withheld.
     */
    private function isWithheld(LegalEntityFact $fact, LegalDocument $document, Request $request): bool
    {
        return DocumentDisclosure::visibleTo($request->user())->withholds($fact, $document);
    }

    /** @return array<string, mixed> */
    private static function duty(LegalObligation $obligation): array
    {
        return [
            'id' => (int) $obligation->id,
            'legal_entity_id' => (int) $obligation->legal_entity_id,
            'title' => $obligation->manualTitle()['en'] ?? null,
            'title_ar' => $obligation->manualTitle()['ar'] ?? null,
            'due_on' => $obligation->due_on?->toDateString(),
            'due_timezone' => $obligation->due_timezone,
            'compliance_status' => (string) $obligation->compliance_status,
        ];
    }

    /** @param  list<string>  $problems */
    private function answered(bool $done, array $problems, LegalDocument $document, Request $request): JsonResponse
    {
        return $done
            ? response()->json(['data' => $this->view->detail($document->refresh(), $request->user())])
            : self::refused($problems);
    }

    /** @param  list<string>  $problems */
    private static function refused(array $problems): JsonResponse
    {
        return response()->json([
            'message' => 'That could not be done as asked.',
            'message_ar' => 'تعذّر تنفيذ ذلك كما طُلب.',
            'problems' => $problems,
        ], 422);
    }
}
