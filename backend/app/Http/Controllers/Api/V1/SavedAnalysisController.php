<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Intelligence\AnalysisDefinition;
use App\Domain\Intelligence\ComparisonEngine;
use App\Domain\Intelligence\ComparisonMode;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsRequest;
use App\Http\Requests\SavedAnalysisRequest;
use App\Models\SavedAnalysis;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Questions a reader wants to ask again.
 *
 * A saved analysis stores a question — registry identifiers, a period, filters, a sort —
 * and never an answer. Running one revalidates the whole definition against whoever is
 * running it, so a shared analysis shows each reader what their own permissions and company
 * access allow and nothing more. That is why no result is cached here and why sharing is
 * a flag on the question rather than a copy of the data.
 */
class SavedAnalysisController extends Controller
{
    public function __construct(
        private readonly QueryEngine $engine,
        private readonly ComparisonEngine $comparisons,
    ) {}

    /** The reader's own saved work, plus anything somebody shared. */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        /*
         * The kind is this controller's, not the caller's.
         *
         * One table holds two kinds of row behind two route groups and two permissions:
         * analyses under `dashboard.view`, declared reports under `reports.view`. This method
         * took the kind from the request, so `GET /saved-analyses?kind=report` answered a
         * holder of `dashboard.view` with every shared saved REPORT — name, description,
         * author and the whole stored definition — in one request, in bulk, while
         * `GET /reports/saved/{id}` answered that same reader 404 for any one of them. An
         * author's description is free business text and a stored definition carries filter
         * values naming partners and products, so this is not structural metadata.
         *
         * `SavedReportController::index()` lists the other kind and filters it by what the
         * reader may actually run. Nothing needs the parameter, so it is gone rather than
         * validated: an ignored parameter would let a client believe it still worked.
         */
        $rows = SavedAnalysis::query()
            ->where('kind', SavedAnalysis::KIND_ANALYSIS)
            ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('shared', true))
            ->with('user:id,name')
            ->orderByDesc('updated_at')
            ->limit(200)
            ->get();

        return response()->json([
            'data' => $rows->map(fn (SavedAnalysis $row): array => $this->present($row, $user->id))->all(),
            'meta' => ['kind' => SavedAnalysis::KIND_ANALYSIS, 'total' => $rows->count()],
        ]);
    }

    /** Save a question, or replace the reader's own question of the same name. */
    public function store(SavedAnalysisRequest $request): JsonResponse
    {
        $user = $request->user();
        $definition = $request->definition();

        // Prove it answers before storing it, so a saved analysis cannot be a dead end.
        $this->assertRunnable($definition, $request);

        $saved = SavedAnalysis::query()->updateOrCreate(
            [
                'user_id' => $user->id,
                'kind' => $request->kind(),
                'name' => $request->validated('name'),
            ],
            [
                'description' => $request->validated('description'),
                'definition' => $definition->toArray(),
                'definition_version' => SavedAnalysis::DEFINITION_VERSION,
                'shared' => (bool) $request->boolean('shared'),
            ],
        );

        return response()->json(['data' => $this->present($saved->fresh(['user:id,name']), $user->id)], 201);
    }

    public function show(Request $request, SavedAnalysis $savedAnalysis): JsonResponse
    {
        $this->assertVisible($savedAnalysis, $request);

        return response()->json(['data' => $this->present($savedAnalysis->load('user:id,name'), $request->user()->id)]);
    }

    /** Only the author may change it. */
    public function update(SavedAnalysisRequest $request, SavedAnalysis $savedAnalysis): JsonResponse
    {
        $this->assertVisible($savedAnalysis, $request);
        abort_unless($savedAnalysis->isOwnedBy($request->user()), 403, 'Only the person who saved this can change it.');

        $definition = $request->definition();
        $this->assertRunnable($definition, $request);

        $savedAnalysis->update([
            'name' => $request->validated('name'),
            'description' => $request->validated('description'),
            'definition' => $definition->toArray(),
            'definition_version' => SavedAnalysis::DEFINITION_VERSION,
            'shared' => (bool) $request->boolean('shared'),
        ]);

        return response()->json(['data' => $this->present($savedAnalysis->fresh(['user:id,name']), $request->user()->id)]);
    }

    public function destroy(Request $request, SavedAnalysis $savedAnalysis): JsonResponse
    {
        $this->assertVisible($savedAnalysis, $request);
        abort_unless($savedAnalysis->isOwnedBy($request->user()), 403, 'Only the person who saved this can delete it.');

        $savedAnalysis->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }

    /**
     * Run a saved question against this reader.
     *
     * Every identifier in the stored definition is resolved again here, against this
     * reader's permissions and company access. A definition saved by somebody who can see
     * both companies answers for one company when read by somebody granted one.
     */
    public function run(AnalyticsRequest $request, SavedAnalysis $savedAnalysis): JsonResponse
    {
        $user = $request->user();

        $this->assertVisible($savedAnalysis, $request);

        $resolved = AnalysisDefinition::fromStored($savedAnalysis)->resolve(
            $user,
            $request->metricContext(),
            [
                // The interface can reopen a saved analysis over a different period without
                // resaving it. Everything else comes from the definition.
                'range' => $request->input('range'),
                'start' => $request->input('start'),
                'end' => $request->input('end'),
                'currency' => $request->input('currency'),
                'companies' => $request->input('companies'),
            ],
        );

        /** @var AnalysisDefinition $definition */
        $definition = $resolved['definition'];
        $savedAnalysis->forceFill(['last_run_at' => now()])->saveQuietly();

        if ($definition->compare !== ComparisonMode::NONE) {
            $comparison = $this->comparisons->run(
                $resolved['query'],
                $resolved['context'],
                $definition->compare,
                $definition->compareStart,
                $definition->compareEnd,
            );

            return response()->json([
                'data' => [
                    'rows' => $comparison['rows'],
                    'totals' => (object) $comparison['totals'],
                    'metrics' => $comparison['current']->metrics,
                    'total_groups' => $comparison['total_groups'],
                ],
                'meta' => [
                    ...$comparison['current']->meta,
                    'comparison' => $comparison['meta'],
                    'saved_analysis' => $this->present($savedAnalysis, $user->id),
                ],
            ]);
        }

        $result = $this->engine->run($resolved['query'], $resolved['context']);

        return response()->json([
            'data' => $result,
            'meta' => [...$result->meta, 'saved_analysis' => $this->present($savedAnalysis, $user->id)],
        ]);
    }

    /**
     * Whether this row is an ANALYSIS this reader may open — the mirror of
     * {@see SavedReportController::assertVisible()}.
     *
     * `isVisibleTo()` answers "yours, or shared" and says nothing about the kind, and the
     * kind is half the authorisation here: one table, two route groups, two permissions. A
     * saved REPORT addressed through `/saved-analyses/{id}` was therefore answered to a
     * holder of `dashboard.view`, while `/reports/saved/{id}` answered them 404 for the same
     * row. The report side has had this guard since it was written; this side did not, so
     * the symmetry was only ever one way.
     *
     * 404 rather than 403, as on the report side: a reader who may not open the row is not
     * told that it exists.
     */
    private function assertVisible(SavedAnalysis $row, Request $request): void
    {
        abort_unless($row->kind === SavedAnalysis::KIND_ANALYSIS, 404);
        abort_unless($row->isVisibleTo($request->user()), 404);
    }

    /**
     * Refuse to store a question that cannot be answered.
     *
     * The same check that runs on every execution, run once at save time, so the reader
     * finds out now rather than the next time they open it.
     *
     * @throws InvalidAnalyticsQuery
     */
    private function assertRunnable(AnalysisDefinition $definition, AnalyticsRequest|SavedAnalysisRequest $request): void
    {
        if ($definition->metrics === []) {
            throw new InvalidAnalyticsQuery('metrics', 'An analysis needs at least one figure to show.');
        }

        $definition->resolve($request->user(), $request->metricContext());
    }

    /**
     * What the interface gets back.
     *
     * `mine` decides whether the rename, share and delete controls are offered; the server
     * checks it again on every write regardless.
     *
     * @return array<string, mixed>
     */
    private function present(SavedAnalysis $row, int $readerId): array
    {
        return [
            'id' => $row->id,
            'name' => $row->name,
            'description' => $row->description,
            'kind' => $row->kind,
            'definition' => $row->definition,
            'definition_version' => $row->definition_version,
            'shared' => $row->shared,
            'mine' => $row->user_id === $readerId,
            'author' => $row->relationLoaded('user') ? $row->user?->name : null,
            'last_run_at' => $row->last_run_at?->toIso8601String(),
            'updated_at' => $row->updated_at?->toIso8601String(),
        ];
    }
}
