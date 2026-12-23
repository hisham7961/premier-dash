<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Filings\PublishedLibrary;
use App\Domain\Legal\Filings\TaxonomyConcept;
use App\Domain\Legal\Filings\TaxonomyLibrary;
use App\Http\Controllers\Concerns\AnswersForFilings;
use App\Http\Controllers\Controller;
use App\Http\Support\ReferencePresenter;
use App\Models\LegalTaxonomy;
use App\Models\LegalTaxonomyFile;
use App\Models\LegalTaxonomyMapping;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The taxonomies authorities publish: which versions there are, the files of each, and what every
 * figure here is called in it.
 *
 * A mapping belongs to one version. Another version starts with none, whatever the one before it had.
 */
class FilingTaxonomyController extends Controller
{
    use AnswersForFilings;

    private const RELATIONS = ['authority', 'jurisdiction', 'approval.decider'];

    public function __construct(
        private readonly PublishedLibrary $library,
        private readonly TaxonomyLibrary $taxonomies,
    ) {}

    /** Which versions of which taxonomies there are, for one authority or for all. */
    public function index(Request $request): JsonResponse
    {
        $asked = $request->validate(['authority_id' => ['sometimes', 'integer']]);

        return response()->json(['data' => LegalTaxonomy::query()
            ->with(self::RELATIONS)
            ->withCount(['files', 'mappings'])
            ->when($asked['authority_id'] ?? null, static fn ($query, $authority) => $query->where('authority_id', '=', (int) $authority))
            ->orderBy('authority_id')->orderBy('code')->orderByDesc('effective_from')->orderByDesc('id')
            ->get()
            ->map(static fn (LegalTaxonomy $taxonomy): array => [
                ...ReferencePresenter::row($taxonomy),
                'entry_point' => (string) $taxonomy->entry_point,
                'file_count' => (int) $taxonomy->files_count,
                'mapping_count' => (int) $taxonomy->mappings_count,
            ])
            ->all()]);
    }

    public function show(Request $request, LegalTaxonomy $taxonomy): JsonResponse
    {
        return $this->answer($request, $taxonomy);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'authority_id' => ['required', 'integer'],
            'code' => ['required', 'string', 'max:64'],
            'version' => ['required', 'string', 'max:32'],
            'test_only' => ['sometimes', 'boolean'],
            ...self::described('required'),
        ]);

        [$taxonomy, $problems] = $this->library->describe(LegalTaxonomy::class, $data, self::reader($request));

        return $taxonomy instanceof LegalTaxonomy
            ? response()->json(['data' => $this->presented($request, $taxonomy)], 201)
            : self::refused($problems);
    }

    public function update(Request $request, LegalTaxonomy $taxonomy): JsonResponse
    {
        $problems = $this->library->change($taxonomy, $request->validate(self::described('sometimes')), self::reader($request));

        return $problems === [] ? $this->answer($request, $taxonomy) : self::refused($problems);
    }

    public function destroy(Request $request, LegalTaxonomy $taxonomy): JsonResponse|Response
    {
        $problems = $this->library->remove($taxonomy, self::reader($request));

        return $problems === [] ? response()->noContent() : self::refused($problems);
    }

    public function requestApproval(Request $request, LegalTaxonomy $taxonomy): JsonResponse
    {
        [$approval, $problems] = $this->library->requestApproval($taxonomy, self::reader($request));

        return $approval === null ? self::refused($problems) : response()->json(['data' => $this->presented($request, $taxonomy)], 201);
    }

    public function retire(Request $request, LegalTaxonomy $taxonomy): JsonResponse
    {
        $problems = $this->library->retire($taxonomy, self::reader($request));

        return $problems === [] ? $this->answer($request, $taxonomy) : self::refused($problems);
    }

    /** One of its schemas or linkbases, as published. */
    public function upload(Request $request, LegalTaxonomy $taxonomy): JsonResponse
    {
        $data = $request->validate([
            'path' => ['sometimes', 'nullable', 'string', 'max:200'],
            'contents' => ['required', 'file', 'max:8192'],
        ]);

        [$file, $problems] = $this->taxonomies->addFile(
            $taxonomy,
            (string) ($data['path'] ?? $data['contents']->getClientOriginalName()),
            (string) $data['contents']->get(),
            self::reader($request),
        );

        return $file === null ? self::refused($problems) : response()->json(['data' => $this->presented($request, $taxonomy)], 201);
    }

    public function removeUpload(Request $request, LegalTaxonomy $taxonomy, int $part): JsonResponse
    {
        $file = LegalTaxonomyFile::query()->where('taxonomy_id', '=', $taxonomy->id)->findOrFail($part);
        $problems = $this->taxonomies->removeFile($file, $taxonomy, self::reader($request));

        return $problems === [] ? $this->answer($request, $taxonomy) : self::refused($problems);
    }

    /** What its schemas declare, for whoever is choosing a name for a figure: only what takes a value like it. */
    public function concepts(Request $request, LegalTaxonomy $taxonomy): JsonResponse
    {
        $asked = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'figure' => ['sometimes', 'nullable', 'string', 'max:128'],
        ]);
        $search = mb_strtolower(trim((string) ($asked['search'] ?? '')));
        $found = array_filter(
            $this->taxonomies->concepts($taxonomy, $asked['figure'] ?? null),
            static fn (TaxonomyConcept $concept): bool => $search === '' || str_contains(mb_strtolower($concept->name), $search),
        );

        return response()->json([
            'data' => array_map(static fn (TaxonomyConcept $concept): array => [
                'namespace' => $concept->namespace,
                'name' => $concept->name,
                'holds' => $concept->holds,
                'period_type' => $concept->periodType,
                'unit' => $concept->unit(),
            ], array_slice(array_values($found), 0, 100)),
            'meta' => ['total' => count($found)],
        ]);
    }

    /** What one of its concepts is broken down by, for whoever is choosing the part a figure is reported for. */
    public function breakdown(Request $request, LegalTaxonomy $taxonomy): JsonResponse
    {
        $asked = $request->validate([
            'concept_namespace' => ['required', 'string', 'max:255'],
            'concept_name' => ['required', 'string', 'max:160'],
        ]);
        $axes = TaxonomyLibrary::breakdown($taxonomy, $asked['concept_namespace'], $asked['concept_name']);

        return $axes === null ? self::refused(['concept_unknown:'.$asked['concept_name']]) : response()->json(['data' => $axes]);
    }

    /** Say what one figure is called in this version, or one part of it. */
    public function map(Request $request, LegalTaxonomy $taxonomy): JsonResponse
    {
        $data = $request->validate([
            'figure' => ['required', 'string', 'max:128'],
            'concept_namespace' => ['required', 'string', 'max:255'],
            'concept_name' => ['required', 'string', 'max:160'],
            'decimals' => ['sometimes', 'nullable', 'string', 'max:4'],
            'sign' => ['sometimes', 'integer', 'in:1,-1'],
            'entity_scheme' => ['required', 'string', 'max:255'],
            'entity_identifier' => ['required', 'string', 'max:48'],
            'members' => ['sometimes', 'array', 'max:20'],
            'members.*' => ['array:axis_namespace,axis_name,member_namespace,member_name'],
            'members.*.axis_namespace' => ['required', 'string', 'max:255'],
            'members.*.axis_name' => ['required', 'string', 'max:160'],
            'members.*.member_namespace' => ['required', 'string', 'max:255'],
            'members.*.member_name' => ['required', 'string', 'max:160'],
            'replaces' => ['sometimes', 'integer'],
        ]);
        $earlier = isset($data['replaces'])
            ? LegalTaxonomyMapping::query()->where('taxonomy_id', '=', $taxonomy->id)->findOrFail((int) $data['replaces'])
            : null;

        [$mapping, $problems] = $this->taxonomies->map($taxonomy, $data, self::reader($request), $earlier);

        return $mapping === null ? self::refused($problems) : $this->answer($request, $taxonomy);
    }

    public function unmap(Request $request, LegalTaxonomy $taxonomy, int $mapping): JsonResponse
    {
        $row = LegalTaxonomyMapping::query()->where('taxonomy_id', '=', $taxonomy->id)->findOrFail($mapping);
        $problems = $this->taxonomies->unmap($row, $taxonomy, self::reader($request));

        return $problems === [] ? $this->answer($request, $taxonomy) : self::refused($problems);
    }

    /** @return array<string, list<mixed>> */
    private static function described(string $presence): array
    {
        return [
            'title' => [$presence, 'string', 'max:255'],
            'title_ar' => [$presence, 'string', 'max:255'],
            'published_at' => [$presence, 'string', 'max:2000'],
            'entry_point' => [$presence, 'url:http,https', 'max:255'],
            'effective_from' => [$presence, 'date_format:Y-m-d'],
            'effective_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ];
    }

    private function answer(Request $request, LegalTaxonomy $taxonomy): JsonResponse
    {
        return response()->json(['data' => $this->presented($request, $taxonomy)]);
    }

    /** @return array<string, mixed> */
    private function presented(Request $request, LegalTaxonomy $taxonomy): array
    {
        $taxonomy = ($taxonomy->fresh() ?? $taxonomy)->load([...self::RELATIONS, 'files:id,taxonomy_id,path,role,sha256', 'mappings']);

        return [
            ...ReferencePresenter::whole($taxonomy, self::reader($request)),
            'still_needs' => $this->library->stillNeeds($taxonomy, self::reader($request)),
            'entry_point' => (string) $taxonomy->entry_point,
            'files' => $taxonomy->files->map(static fn (LegalTaxonomyFile $file): array => [
                'id' => (int) $file->id, 'path' => (string) $file->path, 'role' => (string) $file->role, 'sha256' => (string) $file->sha256,
            ])->all(),
            'mappings' => $taxonomy->mappings->map(static fn (LegalTaxonomyMapping $mapping): array => [
                'id' => (int) $mapping->id, 'members' => [], ...$mapping->meaning(),
            ])->all(),
        ];
    }
}
