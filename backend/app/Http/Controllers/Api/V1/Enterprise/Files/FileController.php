<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Files;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Attachments\AcceptedTypes;
use App\Domain\Ai\Attachments\AttachmentRefused;
use App\Domain\Ai\Attachments\Attachments;
use App\Domain\Connect\Files\Ceiling;
use App\Domain\Connect\Files\FileRefused;
use App\Domain\Connect\Files\FileSources;
use App\Domain\Connect\Files\Format;
use App\Domain\Connect\Files\ImportRefused;
use App\Domain\Connect\Files\Imports;
use App\Domain\Connect\Files\Kinds\Kind;
use App\Domain\Connect\Files\Kinds\Kinds;
use App\Domain\Connect\Files\Kinds\Template;
use App\Domain\Connect\Files\Sample;
use App\Domain\Connect\Files\Sentences;
use App\Domain\Connect\Files\ShapeDesk;
use App\Domain\Connect\Files\Shapes\Shape;
use App\Domain\Connect\Files\WhoSees;
use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Fabric\Datasets\Datasets;
use App\Http\Controllers\Controller;
use App\Http\Requests\Enterprise\Files\BringFileRequest;
use App\Http\Requests\Enterprise\Files\OpenFileSourceRequest;
use App\Http\Requests\Enterprise\Files\ShapeFileRequest;
use App\Http\Requests\Enterprise\Files\TakeFileRequest;
use App\Http\Support\Refusal;
use App\Http\Support\Words;
use App\Jobs\Enterprise\CarryAFile;
use App\Models\ConnectImport;
use App\Models\ConnectMapping;
use App\Models\ConnectSource;
use App\Models\User;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Statements and tables of one company: brought, looked at, taken in, taken back. How many rows a file had is told to
 * whoever may bring one; what stands in it only to those who may read what it is about, and its lines as they are to {@see WhoSees}.
 */
final class FileController extends Controller
{
    private const PAGE = 25;

    public function __construct(private readonly EnterpriseScope $scope, private readonly Imports $imports, private readonly FileSources $sources, private readonly ShapeDesk $shapes) {}

    public function index(Request $request): JsonResponse
    {
        $company = (int) $this->scope->company()->id;
        $before = $request->integer('before');
        $page = ConnectImport::query()->with(['connectSource', 'takenBy', 'undoneBy', 'lookedBy'])->where('legal_entity_id', $company)->when($before > 0, static fn ($query) => $query->where('id', '<', $before))
            ->when($request->integer('source') > 0, static fn ($query) => $query->where('connect_source_id', $request->integer('source')))->orderByDesc('id')->limit(self::PAGE + 1)->get();
        $reader = $request->user();
        // How far the statements of a bank reach is for those who may see what is in them.
        $all = ConnectImport::query()->where('legal_entity_id', $company)->where('state', ConnectImport::TAKEN)->whereNotNull('dataset')->groupBy('connect_source_id', 'dataset')->selectRaw('connect_source_id, dataset, max(covers_to) as covers_to')->toBase()->get();
        $last = $all->filter(static fn (object $one): bool => CompanyAuthority::holdsForEntity($reader, Datasets::get($one->dataset)->permission, $company))->groupBy('connect_source_id')->map(static fn ($all) => $all->max('covers_to'));

        return response()->json(['data' => [
            'files' => $page->take(self::PAGE)->map(fn (ConnectImport $one): array => $this->brief($one, WhoSees::whatItIsAbout($reader, $one)))->values()->all(),
            'next' => $page->count() > self::PAGE ? (int) $page[self::PAGE - 1]->id : null,
            'sources' => $this->sources->of($company)->map(static fn (ConnectSource $one): array => [...self::source($one), 'covered_to' => $last[$one->id] ?? null, 'has_files' => $all->contains('connect_source_id', $one->id)])->values()->all(),
            'source_kinds' => array_map(static fn (string $kind): array => ['key' => $kind, ...Words::name("enterprise_connect.source.kind.{$kind}")], FileSources::KINDS),
            'kinds' => array_values(array_map(static fn (Kind $kind): array => ['key' => $kind->key, ...Sentences::kind($kind->key), 'source' => $kind->source, 'is_prepared' => $kind->isPrepared], Kinds::all())),
            'accepts' => array_map(static fn (string $one): string => '.'.$one, array_keys(AcceptedTypes::STATEMENTS)),
            'most_bytes' => Ceiling::LARGEST_BYTES,
            'most_rows' => Ceiling::MOST_ROWS,
            'shapes' => $this->shapes->of($company)->count(),
        ]]);
    }

    public function openSource(OpenFileSourceRequest $request): JsonResponse
    {
        return $this->doing(fn (): JsonResponse => response()->json(['data' => self::source($this->sources->open($this->scope->company(), $request->user(), (string) $request->validated('kind'), (string) $request->validated('name'), $request->currency(), (string) $request->validated('zone')))], 201));
    }

    public function store(BringFileRequest $request, Attachments $attachments): JsonResponse
    {
        return $this->doing(function () use ($request, $attachments): JsonResponse {
            $source = $this->sources->find((int) $this->scope->company()->id, (int) $request->validated('source')) ?? throw new ImportRefused('source_unknown');
            $file = $attachments->checked($request->file('file'), Ceiling::LARGEST_BYTES);

            return $this->carried($this->imports->bring($source, $request->user(), $file, $request->told()), $request->user(), 201);
        });
    }

    public function show(Request $request, int $entity, int $file): JsonResponse
    {
        $import = $this->find($file);

        return $import === null ? $this->notThere() : response()->json(['data' => $this->whole($import, $request->user())]);
    }

    /** Another kind, another line for the headings, the account that is meant, or what the table does not say itself. */
    public function lookAgain(BringFileRequest $request, int $entity, int $file): JsonResponse
    {
        return $this->with($file, function (ConnectImport $import) use ($request): ConnectImport {
            WhoSees::maySayWhatItIs($request->user(), $import) || throw new ImportRefused('not_theirs_to_explain');

            return $this->imports->lookAgain($import, $request->user(), $request->told());
        }, $request->user());
    }

    public function shape(ShapeFileRequest $request, int $entity, int $file): JsonResponse
    {
        return $this->with($file, function (ConnectImport $import) use ($request): ConnectImport {
            WhoSees::maySayWhatItIs($request->user(), $import) || throw new ImportRefused('not_theirs_to_explain');
            $instead = $request->validated('instead') === null ? null : ($this->shapes->find((int) $import->legal_entity_id, (int) $request->validated('instead')) ?? throw new ImportRefused('shape_changed_meanwhile'));

            return $this->imports->readBy($import, $request->user(), (string) $request->validated('name'), (string) $request->validated('kind'), Shape::of((array) $request->validated('shape')), $request->told(), $instead);
        }, $request->user());
    }

    public function take(TakeFileRequest $request, int $entity, int $file): JsonResponse
    {
        return $this->with($file, function (ConnectImport $import) use ($request): ConnectImport {
            WhoSees::whatItIsAbout($request->user(), $import) || throw new ImportRefused('no_permission_for_it');

            return $this->imports->take($import, $request->user(), (string) $request->validated('digest'), array_values((array) $request->validated('acknowledged', [])), $request->validated('because'));
        }, $request->user());
    }

    public function undo(TakeFileRequest $request, int $entity, int $file): JsonResponse
    {
        return $this->with($file, function (ConnectImport $import) use ($request): ConnectImport {
            WhoSees::whatItIsAbout($request->user(), $import) || throw new ImportRefused('no_permission_for_it');

            return $this->imports->undo($import, $request->user(), $request->validated('because'));
        }, $request->user());
    }

    public function destroy(Request $request, int $entity, int $file): JsonResponse
    {
        return $this->with($file, fn (ConnectImport $import): ConnectImport => $this->imports->letGo($import, $request->user()), $request->user());
    }

    public function shapes(): JsonResponse
    {
        return response()->json(['data' => $this->shapes->of((int) $this->scope->company()->id)->load('confirmedBy')->map(static fn (ConnectMapping $one): array => [
            'id' => (int) $one->id, 'name' => $one->name, 'kind' => ['key' => $one->kind, ...Sentences::kind($one->kind)], 'version' => $one->version, 'columns' => Shape::of($one->body)->headings,
            'confirmed_by' => $one->confirmedBy?->name, 'confirmed_at' => $one->confirmed_at->toIso8601String(),
        ])->values()->all()]);
    }

    public function endShape(Request $request, int $entity, int $shape): JsonResponse
    {
        $mapping = $this->shapes->find((int) $this->scope->company()->id, $shape);

        if ($mapping === null) {
            return $this->notThere();
        }

        $this->shapes->end($mapping, $request->user());

        return $this->shapes();
    }

    /** What the lines of one kind of table can say, for whoever tells which column says it. */
    public function kind(int $entity, string $kind): JsonResponse
    {
        $found = Kinds::find($kind);

        return $found === null ? $this->notThere() : response()->json(['data' => [
            'key' => $found->key, ...Sentences::kind($found->key), 'dataset' => $found->dataset, 'needs' => $found->needs, 'asks' => $found->asks, 'numbered' => $found->number, 'fields' => Template::fields($found), 'parts' => Template::parts($found), 'sums' => (object) $found->sums,
            'days' => self::choices('days'), 'amounts' => self::choices('amounts'),
        ]]);
    }

    /** An empty table to fill in, with the names of the columns in the language of the reader and one invented line. */
    public function template(Request $request, int $entity, string $kind): JsonResponse|Response
    {
        $found = Kinds::find($kind);

        if ($found === null) {
            return $this->notThere();
        }

        $out = fopen('php://temp', 'w+b');
        // A spreadsheet program takes a file without this mark for one in the letters of its own country.
        fwrite($out, "\u{FEFF}");

        foreach (Template::of($found, $request->query('language') === 'ar' ? 'ar' : 'en') as $row) {
            fputcsv($out, $row, escape: '');
        }

        rewind($out);

        return response((string) stream_get_contents($out), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="'.$found->key.'.csv"', 'Cache-Control' => 'no-store']);
    }

    /** @param  Closure(ConnectImport): ConnectImport  $do */
    private function with(int $file, Closure $do, User $by): JsonResponse
    {
        $import = $this->find($file);

        return $import === null ? $this->notThere() : $this->doing(fn (): JsonResponse => $this->carried($do($import), $by));
    }

    private function carried(ConnectImport $import, User $by, int $status = 200): JsonResponse
    {
        CarryAFile::now($import, $by);

        return response()->json(['data' => $this->whole($this->find((int) $import->id) ?? $import, $by)], $status);
    }

    /** @param  Closure(): JsonResponse  $do */
    private function doing(Closure $do): JsonResponse
    {
        try {
            return $do();
        } catch (ImportRefused $refused) {
            return self::refused($refused->problems);
        } catch (FileRefused $refused) {
            return self::refused([$refused->why]);
        } catch (AttachmentRefused $refused) {
            return response()->json(['message' => $refused->said['en'], 'message_ar' => $refused->said['ar'], 'problems' => [$refused->reason], 'details' => [['code' => $refused->reason, ...$refused->said]]], 422);
        }
    }

    /** @param  list<string>  $problems */
    private static function refused(array $problems): JsonResponse
    {
        $said = array_map(Sentences::problem(...), $problems);

        return response()->json([
            'message' => __('enterprise_files.not_saved', locale: 'en'), 'message_ar' => __('enterprise_files.not_saved', locale: 'ar'), 'problems' => array_column($said, 'code'),
            'details' => array_map(static fn (array $one): array => ['code' => $one['code'], 'en' => $one['text'], 'ar' => $one['text_ar']], $said),
        ], 422);
    }

    private function find(int $file): ?ConnectImport
    {
        return ConnectImport::query()->with(['connectSource', 'connectMapping', 'takenBy', 'undoneBy', 'lookedBy'])->where('legal_entity_id', $this->scope->company()->id)->whereKey($file)->first();
    }

    /** @return array<string, mixed> */
    private function brief(ConnectImport $import, bool $mayRead): array
    {
        return [
            'id' => (int) $import->id, 'name' => $import->file_name, 'source' => $import->connectSource === null ? null : self::source($import->connectSource), 'kind' => $import->kind === null ? null : ['key' => $import->kind, ...Sentences::kind($import->kind)],
            'format' => ['key' => $import->format, ...Words::name("enterprise_files.formats.{$import->format}")], 'state' => ['key' => $import->state, ...Words::name("enterprise_files.states.{$import->state}")], 'why' => Sentences::why($import->state_why),
            'rows' => ['read' => $import->rows_read, 'fresh' => $import->rows_fresh, 'changed' => $import->rows_changed, 'same' => $import->rows_same, 'older' => $import->rows_older, 'refused' => $import->rows_refused, 'gone' => $import->rows_gone],
            'from' => $mayRead ? $import->covers_from?->toDateString() : null, 'to' => $mayRead ? $import->covers_to?->toDateString() : null, 'account' => $mayRead ? $import->account_hint : null,
            'looked' => self::who($import->lookedBy, $import->looked_at), 'taken' => self::who($import->takenBy, $import->taken_at), 'undone' => self::who($import->undoneBy, $import->undone_at),
        ];
    }

    /** @return array<string, mixed> */
    private function whole(ConnectImport $import, User $reader): array
    {
        $mayRead = WhoSees::whatItIsAbout($reader, $import);
        $found = $import->found;
        $withDetails = CompanyAuthority::holdsForEntity($reader, Permissions::ENTERPRISE_VIEW_BANK_DETAILS, (int) $import->legal_entity_id);
        $sample = $mayRead ? app(Sample::class)->of($import, $withDetails) : null;
        $seesItsLines = WhoSees::itsLines($reader, $import);
        $maySay = WhoSees::maySayWhatItIs($reader, $import);
        $findings = array_map(Sentences::finding(...), $mayRead ? $found['findings'] ?? [] : []);
        $waits = $import->state === ConnectImport::LOOKED;

        return [
            ...$this->brief($import, $mayRead),
            'dataset' => $import->dataset, 'may_read' => $mayRead, 'digest' => $mayRead ? $import->looked_digest : null, 'kept_until' => $import->kept_until?->toIso8601String(), 'findings' => $findings,
            'may' => array_keys(array_filter([
                'take' => $mayRead && ($waits || $import->state === ConnectImport::STOPPED) && $import->looked_digest !== null && $import->file_path !== null,
                'undo' => $mayRead && in_array($import->state, [ConnectImport::TAKEN, ConnectImport::STOPPED], true), 'let_go' => $waits, 'shape' => $waits && $seesItsLines && ! Format::isAStatement($import->format),
            ])),
            'because' => $import->told['because'] ?? null, 'undone_because' => $import->undone_because, 'given' => (object) ($import->told['given'] ?? []),
            'asked' => array_map(static fn (string $field): array => ['key' => $field, ...Sentences::named($field), ...($field === 'key' ? ['type' => 'key', 'words' => []] : self::typed($import, $field))], $maySay ? $found['asked'] ?? [] : []),
            'accounts' => $mayRead && $maySay ? $found['accounts'] ?? [] : [],
            'statements' => $mayRead ? array_map(static fn (array $one): array => array_diff_key($one, ['account' => true]), $found['sections'] ?? []) : [],
            'seen' => isset($found['seen']) ? [
                'read' => $found['seen']['read'], 'refused' => $found['seen']['refused'], 'there' => array_sum(array_column($found['seen']['datasets'], 'there')), 'currencies' => (object) ($mayRead ? $found['seen']['currencies'] : []),
                'lines' => array_map(static fn (array $one): array => ['line' => $one['line'], 'field' => $one['field'] === null ? null : Sentences::named($one['field']), ...Sentences::line($one['why'])], $found['seen']['lines']),
            ] : null,
            'sample' => $sample === null ? null : [...$sample, 'columns' => array_map(static fn (string $field): array => ['key' => $field, ...Sentences::named($field), ...self::typed($import, $field)], $sample['columns'])],
            'table' => $waits && $seesItsLines ? app(Sample::class)->raw($import) : null,
            'shape' => $seesItsLines && $waits ? [
                'proposal' => $found['proposal'] ?? ($import->connectMapping?->body), 'open' => array_map(static fn (string $one): array => Sentences::problem('shape.'.$one), $found['open'] ?? []), 'days' => $found['days'] ?? [], 'amounts' => $found['amounts'] ?? [],
                'headings_at' => $found['headings_at'] ?? null, 'left_out' => $found['left_out'] ?? [], 'used' => $import->connectMapping === null ? null : ['id' => (int) $import->connectMapping->id, 'name' => $import->connectMapping->name, 'version' => $import->connectMapping->version],
            ] : null,
        ];
    }

    /** @return array{type: string, words: list<array{key: string, name: string, name_ar: string}>} */
    private static function typed(ConnectImport $import, string $field): array
    {
        $its = Datasets::get((string) $import->dataset)->fields[$field];

        return ['type' => $its->type, 'words' => Template::words($its)];
    }

    /** @return array<string, mixed> */
    private static function source(ConnectSource $source): array
    {
        return ['id' => (int) $source->id, 'name' => $source->name, 'kind' => ['key' => $source->kind, ...Words::name("enterprise_connect.source.kind.{$source->kind}")], 'currency' => $source->currency, 'zone' => $source->zone];
    }

    /** @return array{by: ?string, at: string}|null */
    private static function who(?User $by, ?\DateTimeInterface $at): ?array
    {
        return $at === null ? null : ['by' => $by?->name, 'at' => $at->format(DATE_ATOM)];
    }

    /** @return list<array{key: string, name: string, name_ar: string}> */
    private static function choices(string $of): array
    {
        return array_map(static fn (string $key): array => ['key' => $key, ...Words::name("enterprise_files.{$of}.{$key}")], array_keys((array) __("enterprise_files.{$of}", locale: 'en')));
    }

    private function notThere(): JsonResponse
    {
        return Refusal::notFound('enterprise_files');
    }
}
