<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Know;

use App\Domain\Access\AuditLogger;
use App\Domain\Ai\Attachments\AttachmentRefused;
use App\Domain\Ai\Attachments\Attachments;
use App\Domain\Legal\EntityBooks;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Profile\Registers\Gtin;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Know\BringPaperRequest;
use App\Http\Support\Refusal;
use App\Models\AiAttachment;
use App\Models\LegalEntity;
use App\Models\StrategyEvidence;
use App\Models\StrategyOffer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;

/**
 * Catalogues, product sheets and guides to a brand, kept and read by the one pipeline of documents.
 *
 * A paper says nothing by itself: a person reads it here and names it as what a statement rests on. The
 * barcodes in it are looked up, so that what it lists and what the register has can be laid side by side.
 */
final class PaperController extends Controller
{
    private const MOST_WORDS = 60000;

    private const MOST_NUMBERS = 500;

    public function __construct(private readonly EvidenceDesk $evidence, private readonly AuditLogger $audit) {}

    public function index(LegalEntity $entity): JsonResponse
    {
        $page = $this->papers($entity)->orderByDesc('id')->paginate(25);
        $files = $this->files($entity, array_map(static fn (StrategyEvidence $one): int => (int) $one->source['attachment_id'], $page->items()));

        return response()->json(['data' => array_map(static fn (StrategyEvidence $one): array => self::told($one, $files[(int) $one->source['attachment_id']] ?? null), $page->items()),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage()]]);
    }

    public function show(LegalEntity $entity, int $paper): JsonResponse
    {
        $one = $this->papers($entity)->findOrFail($paper);
        $file = $this->files($entity, [(int) $one->source['attachment_id']])[(int) $one->source['attachment_id']] ?? null;
        $words = $file !== null && $file->hasBeenRead() ? (string) $file->text : '';

        return response()->json(['data' => [
            ...self::told($one, $file), 'text' => $words === '' ? null : mb_substr($words, 0, self::MOST_WORDS), 'is_cut' => mb_strlen($words) > self::MOST_WORDS, 'numbers' => $this->numbers($entity, $words),
        ]]);
    }

    public function store(BringPaperRequest $request, LegalEntity $entity, Attachments $attachments): JsonResponse
    {
        try {
            $file = $attachments->storeForLegalEntity((int) $entity->id, $request->user(), EntityBooks::verifiedCompanies($entity), $request->file('file'));
        } catch (AttachmentRefused $refused) {
            throw $refused->asValidation(app()->getLocale());
        }

        if ($file->isQuarantined()) {
            return Refusal::because(['file_held_back'], 'strategy_know');
        }

        $title = trim((string) $request->validated('title')) ?: (string) $file->original_name;
        $paper = $this->evidence->keep($entity, new EvidenceDraft(EvidenceKind::DOCUMENT, ['attachment_id' => (int) $file->id, 'is_a_paper' => true], Standing::OWNER_STATED, said: Said::of('strategy_know.rests_on.paper', ['title' => $title])));
        $this->audit->log('strategy.paper.brought', $paper, context: ['legal_entity_id' => (int) $entity->id, 'file_sha256' => $file->sha256], actor: $request->user());

        return response()->json(['data' => self::told($paper, $file)], 201);
    }

    /** @return Builder<StrategyEvidence> */
    private function papers(LegalEntity $company): Builder
    {
        return StrategyEvidence::query()->where('legal_entity_id', $company->id)->where('kind', EvidenceKind::DOCUMENT)->where('source->is_a_paper', true);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, AiAttachment>
     */
    private function files(LegalEntity $company, array $ids): array
    {
        return AiAttachment::query()->where('legal_entity_id', $company->id)->whereKey($ids)->get()->keyBy('id')->all();
    }

    /**
     * Every barcode in the paper whose last digit is right, with its line and the offer that has it here.
     *
     * @return list<array{gtin: string, line: string, offer_id: int|null}>
     */
    private function numbers(LegalEntity $company, string $words): array
    {
        $found = [];

        foreach (preg_split('/\R/u', $words) ?: [] as $line) {
            preg_match_all('/(?<!\d)\d{8,14}(?!\d)/', $line, $in);

            foreach ($in[0] as $number) {
                $gtin = Gtin::of($number);

                if ($gtin !== null && count($found) < self::MOST_NUMBERS) {
                    $found[$gtin] ??= mb_substr(trim($line), 0, 255);
                }
            }
        }

        $here = StrategyOffer::query()->where('legal_entity_id', $company->id)->whereIn('gtin', array_map(strval(...), array_keys($found)))->pluck('id', 'gtin');

        return array_map(static fn (int|string $gtin, string $line): array => ['gtin' => (string) $gtin, 'line' => $line, 'offer_id' => isset($here[$gtin]) ? (int) $here[$gtin] : null], array_keys($found), $found);
    }

    /** @return array<string, mixed> */
    private static function told(StrategyEvidence $one, ?AiAttachment $file): array
    {
        return [
            'id' => (int) $one->id, 'title' => $one->said === null ? null : ($one->said['with']['title'] ?? null), 'file_name' => $file?->original_name, 'pages' => $file?->pages, 'has_been_read' => $file?->hasBeenRead() ?? false,
            'state' => $file?->state, 'brought_at' => $one->observed_at?->toIso8601String(),
        ];
    }
}
