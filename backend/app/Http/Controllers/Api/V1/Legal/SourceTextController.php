<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Ai\Attachments\AcceptedTypes;
use App\Domain\Ai\Attachments\AttachmentRefused;
use App\Domain\Ai\Attachments\Attachments;
use App\Domain\Legal\Capabilities\PlaceSupport;
use App\Domain\Legal\Monitoring\ChangeView;
use App\Domain\Legal\Monitoring\SourceCoverage;
use App\Domain\Legal\SourceRegistry;
use App\Domain\Legal\Worded;
use App\Http\Controllers\Api\V1\Legal\Concerns\SaysWhyRefused;
use App\Http\Controllers\Controller;
use App\Models\AiAttachment;
use App\Models\Jurisdiction;
use App\Models\LegalEvidenceRequest;
use App\Models\LegalSource;
use App\Models\LegalSourceText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The copies of official texts this platform holds, how each one came, and what is still missing.
 */
final class SourceTextController extends Controller
{
    use SaysWhyRefused;

    public function __construct(
        private readonly SourceRegistry $registry,
        private readonly Attachments $attachments,
        private readonly AuditLogger $audit,
    ) {}

    /** Every copy of one source, newest first, without the words. */
    public function index(LegalSource $source): JsonResponse
    {
        return response()->json([
            'data' => LegalSourceText::query()
                ->where('legal_source_id', $source->id)
                ->orderByDesc('obtained_at')
                ->orderByDesc('id')
                ->limit(200)
                ->get()
                ->map(ChangeView::text(...))
                ->all(),
            'meta' => [
                'text_is_permitted' => (bool) $source->text_is_permitted,
                'accepted_types' => AcceptedTypes::extensions(),
            ],
        ]);
    }

    /** One copy with its words, or without them and the reason, where they are no longer what was read. */
    public function show(LegalSource $source, int $text): JsonResponse
    {
        /** @var LegalSourceText $row */
        $row = LegalSourceText::query()->where('legal_source_id', $source->id)->findOrFail($text);

        return response()->json(['data' => ChangeView::text($row) + ['words' => $row->words()]]);
    }

    /**
     * A copy somebody brings: a file, or the words themselves.
     *
     * The file goes through the one uploader with its checks, and the words through the same screen
     * for text that addresses an assistant. It puts nothing in force.
     */
    public function store(Request $request, LegalSource $source): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required_without:text', 'prohibits:text', 'file'],
            'text' => ['required_without:file', 'string', 'max:2000000'],
        ]);

        // Asked before anything is stored: a copy the source does not allow is not kept and removed.
        if (! $source->text_is_permitted) {
            return $this->refused(['text_not_permitted_for_this_source']);
        }

        try {
            $given = $request->hasFile('file')
                ? $this->attachments->storeForLegalSource((int) $source->id, $request->user(), $request->file('file'))
                : (string) $data['text'];
        } catch (AttachmentRefused $refused) {
            throw $refused->asValidation(app()->getLocale());
        }

        // A published text is taken for what it says. One the malware scan has not cleared says nothing
        // yet, and a source is not asked to wait for it.
        if ($given instanceof AiAttachment && ! $given->hasBeenRead()) {
            $why = $given->isQuarantined() ? AttachmentRefused::quarantined() : AttachmentRefused::scannerSilent();
            $given->letGo();

            throw $why->asValidation(app()->getLocale());
        }

        [$text, $problems, $change] = $this->registry->recordText($source, $given, $request->user());

        if ($text === null) {
            return $this->refused($problems);
        }

        $this->audit->log('legal.source_text.recorded', $text, [], [
            'legal_source_id' => (int) $source->id,
            'came_from' => $text->came_from,
            'state' => $text->state,
            'file_digest' => $text->file_digest,
            'legal_source_change_id' => $change?->id,
        ], $request->user());

        return response()->json([
            'data' => ChangeView::text($text) + ['change_id' => $change === null ? null : (int) $change->id],
        ], 201);
    }

    /** Texts somebody has to bring because this platform could not read them. */
    public function requests(Request $request): JsonResponse
    {
        $place = $request->validate(['jurisdiction_id' => ['sometimes', 'nullable', 'integer']])['jurisdiction_id'] ?? null;

        return response()->json([
            'data' => LegalEvidenceRequest::query()
                ->where('state', LegalEvidenceRequest::OPEN)
                ->when($place, fn ($q, $id) => $q->whereHas('source', fn ($s) => $s->whereIn('jurisdiction_id', Jurisdiction::idsWithin((int) $id))))
                ->with('source:id,name,name_ar,country_code,url,text_is_permitted')
                ->orderBy('asked_at')
                ->limit(200)
                ->get()
                ->map(static fn (LegalEvidenceRequest $row): array => [
                    'id' => (int) $row->id,
                    'source' => $row->source?->only(['id', 'name', 'name_ar', 'country_code', 'url', 'text_is_permitted']),
                    'why' => Worded::of('why_asked', $row->why),
                    'asked_at' => $row->asked_at->toIso8601String(),
                ])
                ->all(),
        ]);
    }

    /** What is on record for each jurisdiction, how far it was checked, and who signed for it. */
    public function coverage(Request $request, SourceCoverage $coverage, PlaceSupport $support): JsonResponse
    {
        $place = $request->validate(['jurisdiction_id' => ['sometimes', 'nullable', 'integer']])['jurisdiction_id'] ?? null;
        $earned = $support->ofAll();

        return response()->json([
            'data' => array_map(static fn (array $row): array => $row + [
                'support' => ['level' => PlaceSupport::worded($earned[$row['jurisdiction']['id']]['level'])] + $earned[$row['jurisdiction']['id']],
            ], $coverage->report($place === null ? null : Jurisdiction::idsWithin((int) $place))),
            'meta' => [
                'states' => Worded::all('certification', SourceCoverage::STATES),
                'support_levels' => array_map(PlaceSupport::worded(...), PlaceSupport::LEVELS),
            ],
        ]);
    }

    public function requestCertification(Request $request, Jurisdiction $jurisdiction, SourceCoverage $coverage): JsonResponse
    {
        $note = $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:4000']])['note'] ?? null;

        [$approval, $problems] = $coverage->requestCertification($jurisdiction, $request->user(), $note);

        if ($approval === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => ['approval_id' => (int) $approval->id, 'status' => $approval->status]], 201);
    }

    /** A qualified person signs for the file as it stands, and says what qualifies them. */
    public function certify(Request $request, Jurisdiction $jurisdiction, SourceCoverage $coverage): JsonResponse
    {
        $data = $request->validate([
            'qualification' => ['required', 'string', 'max:255'],
            'note' => ['sometimes', 'nullable', 'string', 'max:4000'],
        ]);

        [$approval, $problems] = $coverage->certify($jurisdiction, $request->user(), $data['qualification'], $data['note'] ?? null);

        if ($approval === null) {
            return $this->refused($problems);
        }

        $this->audit->log('legal.jurisdiction.certified', $jurisdiction, [], [
            'approval_id' => (int) $approval->id,
            'qualification' => $data['qualification'],
            'payload_digest' => $approval->payload_digest,
        ], $request->user());

        return response()->json(['data' => $coverage->certificationOf($jurisdiction)]);
    }
}
