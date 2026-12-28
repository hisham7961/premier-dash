<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Know;

use App\Domain\Access\AuditLogger;
use App\Domain\Ai\Attachments\AcceptedTypes;
use App\Domain\Ai\Attachments\AttachmentRefused;
use App\Domain\Ai\Attachments\Attachments;
use App\Domain\Legal\EntityBooks;
use App\Domain\Strategy\Profile\Imports\Columns;
use App\Domain\Strategy\Profile\Imports\EvidenceImports;
use App\Domain\Support\Tables\NotATable;
use App\Domain\Support\Tables\TableFile;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Know\BringTableRequest;
use App\Http\Requests\Strategy\Know\MapColumnsRequest;
use App\Http\Resources\Strategy\KnowAnswer;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyEvidenceImport;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Tables a company brings as evidence: looked at row by row, mapped, and only then taken in.
 *
 * The file goes through the one pipeline of documents, where it is scanned and kept. The rows are handed
 * on as plain words.
 */
final class EvidenceImportController extends Controller
{
    public function __construct(private readonly EvidenceImports $imports, private readonly AuditLogger $audit) {}

    public function index(LegalEntity $entity): JsonResponse
    {
        $page = StrategyEvidenceImport::query()->with(['broughtBy', 'takenBy'])->where('legal_entity_id', $entity->id)->orderByDesc('id')->paginate(25);

        return response()->json(['data' => array_map(KnowAnswer::import(...), $page->items()), 'meta' => KnowAnswer::pages($page)]);
    }

    public function show(Request $request, LegalEntity $entity, StrategyEvidenceImport $import): JsonResponse
    {
        $asked = $request->validate(['state' => ['sometimes', Rule::in(EvidenceImports::STATES)], 'page' => ['sometimes', 'integer', 'min:1']]);

        return response()->json(['data' => $this->told($request->user(), $entity, $import, $asked['state'] ?? null, (int) ($asked['page'] ?? 1))]);
    }

    public function store(BringTableRequest $request, LegalEntity $entity, Attachments $attachments): JsonResponse
    {
        $file = $request->file('file');
        $kind = (string) $request->validated('kind');
        $format = strtolower($file->getClientOriginalExtension());

        if (! in_array($format, TableFile::FORMATS, true) || ! AcceptedTypes::holdsATable($file->getClientOriginalName(), $file->getMimeType())) {
            return Refusal::because(['not_a_table'], 'strategy_know');
        }

        $sha256 = (string) hash_file('sha256', (string) $file->getRealPath());
        $before = $this->imports->before($entity, $kind, $sha256);

        if ($before !== null) {
            return Refusal::because(['brought_before'], 'strategy_know', 409);
        }

        $kept = null;

        try {
            $kept = $attachments->storeForLegalEntity((int) $entity->id, $request->user(), EntityBooks::verifiedCompanies($entity), $file);

            // Nothing opens the table before it was scanned.
            if (! $kept->hasBeenRead()) {
                throw $kept->isQuarantined() ? AttachmentRefused::infected() : AttachmentRefused::scannerSilent();
            }

            [$headings, $rows, $problem] = self::read((string) $file->getRealPath(), $format);

            if ($problem !== null) {
                $kept->delete();

                return Refusal::because([$problem], 'strategy_know');
            }

            // Its words are the rows, and those are kept with the import and read by whoever may read it.
            $kept->forceFill(['text' => null])->save();
            $import = $this->imports->bring($entity, $kind, (int) $kept->id, $file->getClientOriginalName(), $sha256, $headings, $rows, TableFile::headings($headings, Columns::named($kind)), $request->user());
        } catch (AttachmentRefused $refused) {
            $kept?->delete();

            throw $refused->asValidation(app()->getLocale());
        } catch (Throwable $broken) {
            $kept?->delete();

            throw $broken;
        }

        $this->audit->log('strategy.evidence_import.brought', $import, context: ['legal_entity_id' => (int) $entity->id, 'kind' => $kind, 'rows' => count($rows), 'file_sha256' => $sha256], actor: $request->user());

        return response()->json(['data' => $this->told($request->user(), $entity, $import->refresh())], 201);
    }

    public function map(MapColumnsRequest $request, LegalEntity $entity, StrategyEvidenceImport $import): JsonResponse
    {
        $problems = $this->imports->map($entity, $import, array_filter($request->validated('mapping'), static fn (mixed $at): bool => $at !== null), $request->user());

        if ($problems !== []) {
            return Refusal::because($problems, 'strategy_know');
        }

        $this->audit->log('strategy.evidence_import.mapped', $import, context: ['legal_entity_id' => (int) $entity->id, 'columns' => array_keys($request->validated('mapping'))], actor: $request->user());

        return response()->json(['data' => $this->told($request->user(), $entity, $import->refresh())]);
    }

    public function take(Request $request, LegalEntity $entity, StrategyEvidenceImport $import): JsonResponse
    {
        [$counts, $problems] = $this->imports->take($entity, $import, $request->user());

        if ($problems !== []) {
            return Refusal::because($problems, 'strategy_know');
        }

        $this->audit->log('strategy.evidence_import.taken', $import, context: ['legal_entity_id' => (int) $entity->id, 'kind' => $import->kind, ...$counts], actor: $request->user());

        return response()->json(['data' => KnowAnswer::import($import->refresh()->load(['broughtBy', 'takenBy']))]);
    }

    public function drop(Request $request, LegalEntity $entity, StrategyEvidenceImport $import): JsonResponse
    {
        $problems = $this->imports->drop($import);

        if ($problems !== []) {
            return Refusal::because($problems, 'strategy_know');
        }

        $this->audit->log('strategy.evidence_import.dropped', $import, context: ['legal_entity_id' => (int) $entity->id, 'kind' => $import->kind], actor: $request->user());

        return response()->json(['data' => KnowAnswer::import($import->refresh()->load(['broughtBy', 'takenBy']))]);
    }

    /** @return array{0: list<string>, 1: list<array{line: int, cells: list<string>}>, 2: string|null} */
    private static function read(string $path, string $format): array
    {
        [$headings, $rows, $sheet] = [null, [], null];

        try {
            foreach (TableFile::rows($path, $format) as $row) {
                $sheet ??= $row['sheet'];

                // One table is one sheet. The others are other tables.
                if ($row['sheet'] !== $sheet) {
                    break;
                }

                if ($headings === null) {
                    $headings = array_map(static fn (string $one): string => mb_substr($one, 0, 255), $row['cells']);

                    continue;
                }

                if (count($rows) >= EvidenceImports::MOST_ROWS) {
                    return [[], [], 'too_many_rows'];
                }

                $rows[] = ['line' => $row['line'], 'cells' => array_map(static fn (string $one): string => mb_substr($one, 0, 2000), $row['cells'])];
            }
        } catch (NotATable) {
            return [[], [], 'not_a_table'];
        }

        return $rows === [] ? [[], [], 'no_rows'] : [$headings, $rows, null];
    }

    /** @return array<string, mixed> */
    private function told(User $reader, LegalEntity $company, StrategyEvidenceImport $import, ?string $state = null, int $page = 1): array
    {
        $import->load(['broughtBy', 'takenBy']);
        // Taken in, a row is what the registers say, and is not worked out again beside them.
        $rows = $import->state === StrategyEvidenceImport::READ ? $this->imports->looked($company, $import, $reader) : [];
        $rows = $state === null ? $rows : array_values(array_filter($rows, static fn (array $one): bool => $one['state'] === $state));

        return [
            ...KnowAnswer::import($import), 'headings' => $import->columns, 'mapping' => (object) $import->mapping, 'may_say' => Columns::of($import->kind),
            'missing' => Columns::missing($import->kind, $import->mapping),
            'rows' => array_map(static fn (array $one): array => [...$one, 'said' => (object) $one['said'], 'details' => Refusal::sentences($one['problems'], 'strategy_know')], array_slice($rows, ($page - 1) * 50, 50)),
            'meta' => ['total' => count($rows), 'page' => $page, 'pages' => $pages = max(1, (int) ceil(count($rows) / 50)), 'last_page' => $pages, 'per_page' => 50],
        ];
    }
}
