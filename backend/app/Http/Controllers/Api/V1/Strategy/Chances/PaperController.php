<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Strategy\Chances;

use App\Domain\Analytics\KpiDefinitions;
use App\Domain\Intelligence\Feasibility\InvalidProjectPlan;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Strategy\Chances\ChanceScore;
use App\Domain\Strategy\Chances\ChanceWords as Words;
use App\Domain\Strategy\Chances\PaperDesk;
use App\Domain\Strategy\Chances\WhatAPaperShows;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Support\ArtifactClass;
use App\Http\Controllers\Controller;
use App\Http\Requests\Strategy\Chances\ExportPaperRequest;
use App\Http\Requests\Strategy\Chances\ListPapersRequest;
use App\Http\Requests\Strategy\Chances\WritePaperRequest;
use App\Http\Resources\Strategy\ChanceAnswer;
use App\Http\Resources\Strategy\GuardAnswer;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\StrategyOpportunity;
use App\Models\StrategyOpportunityMove as Move;
use App\Models\StrategyPaper;
use App\Models\StrategyPaperVersion;
use App\Providers\Strategy\FeasibilityFile;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Feasibility papers: written in versions, tried before they are kept, and taken along as a file. */
final class PaperController extends Controller
{
    private const PER_PAGE = 25;

    private const CONFLICTS = ['somebody_wrote_a_newer_one', 'waits_for_an_answer'];

    public function __construct(private readonly PaperDesk $desk, private readonly ChanceAnswer $answer, private readonly CompanyKnowledge $knowledge) {}

    public function index(ListPapersRequest $request, LegalEntity $entity): JsonResponse
    {
        $state = $request->validated('state', 'all');
        $steps = static fn (string $in) => Move::query()->whateverItNeeds()->where('state', $in)->whereNotNull('paper_version_id')->select('paper_version_id');
        $page = StrategyPaper::query()->whereHas('opportunity')->with('opportunity')
            ->when(in_array($state, ['waiting', 'approved'], true), static fn (Builder $all): Builder => $all->whereHas('versions', static fn (Builder $its): Builder => $its->whereIn('id', $steps($state))))
            ->when($state === 'draft', static fn (Builder $all): Builder => $all->whereDoesntHave('versions', static fn (Builder $its): Builder => $its->whereIn('id', $steps('waiting'))->orWhereIn('id', $steps('approved'))))
            ->orderByDesc('updated_at')->orderByDesc('id')->paginate((int) $request->validated('per_page', self::PER_PAGE));

        return response()->json(['data' => array_map(fn (StrategyPaper $one): array => $this->answer->paperRow($one, $entity, $request->user()), $page->items()), 'meta' => ['total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage(), 'withheld' => $this->answer->isWithheld($request->user(), $entity)]]);
    }

    /** The measures and the figures a paper may name. */
    public function choices(Request $request, LegalEntity $entity, CompanyFigures $figures, ChanceScore $score): JsonResponse
    {
        $may = array_values(array_filter($figures->offered($entity), static fn (string $id): bool => $score->mayRead($request->user(), (int) $entity->id, $figures->needs($entity, [$id]))));

        return response()->json(['data' => [
            'criteria' => Words::list('measures', WhatAPaperShows::CRITERIA), 'metrics' => $may, 'metric_names' => array_map(static fn (string $id): array => ['value' => $id, ...self::nameOf($id)], $may),
        ]]);
    }

    /** @return array{name: string, name_ar: string} */
    private static function nameOf(string $figure): array
    {
        if (MetricRegistry::has($figure)) {
            return GuardAnswer::metricName($figure);
        }
        // A figure of a period has its name where the first page has it; the bank balances go by another there.
        $said = KpiDefinitions::all()[['cash' => 'cash_position'][$figure] ?? $figure];

        return ['name' => $said['name'], 'name_ar' => $said['name_ar']];
    }

    public function show(Request $request, LegalEntity $entity, StrategyPaper $paper): JsonResponse
    {
        return $this->told($paper->versions()->orderByDesc('version')->firstOrFail(), $paper, $entity, $request);
    }

    public function version(Request $request, LegalEntity $entity, StrategyPaper $paper, int $version): JsonResponse
    {
        return $this->told($paper->versions()->where('version', $version)->firstOrFail(), $paper, $entity, $request);
    }

    /** What it would come to. Nothing is kept. */
    public function try(WritePaperRequest $request, LegalEntity $entity, StrategyOpportunity $opportunity): JsonResponse
    {
        return $this->planned($request, function () use ($request, $entity, $opportunity): JsonResponse {
            $made = $this->desk->work($this->knowledge->of($entity), $opportunity, $request->validated('content'), app()->getLocale(), $request->user());

            return is_array($made) ? Refusal::because($made, 'strategy_chances') : response()->json(['data' => $this->answer->version($made, $entity, $request->user())]);
        });
    }

    public function store(WritePaperRequest $request, LegalEntity $entity, StrategyOpportunity $opportunity): JsonResponse
    {
        return $this->kept($request, $entity, $opportunity, null);
    }

    public function update(WritePaperRequest $request, LegalEntity $entity, StrategyPaper $paper): JsonResponse
    {
        return $this->kept($request, $entity, $paper->opportunity()->firstOrFail(), $paper);
    }

    public function export(ExportPaperRequest $request, LegalEntity $entity, StrategyPaper $paper, int $version, FeasibilityFile $file): JsonResponse
    {
        $made = $file->make($paper->versions()->where('version', $version)->firstOrFail(), $paper, $entity, $request->user(), $request->validated('format'), app()->getLocale());

        return response()->json(['data' => [
            'id' => (int) $made->id, 'format' => $made->format, 'bytes' => (int) $made->file_size, 'sha256' => $made->content_sha256, 'artifact_class' => $made->artifact_class, 'artifact_label' => ArtifactClass::label((string) $made->artifact_class),
            'expires_at' => $made->expires_at?->toIso8601String(), 'download_url' => url('/api/v1/exports/download/'.$made->download_token),
        ]], 201);
    }

    private function kept(WritePaperRequest $request, LegalEntity $entity, StrategyOpportunity $of, ?StrategyPaper $paper): JsonResponse
    {
        return $this->planned($request, function () use ($request, $entity, $of, $paper): JsonResponse {
            $made = $this->desk->write($this->knowledge->of($entity), $of, $paper, $request->validated('name'), $request->validated('content'), app()->getLocale(), $request->validated('after_version'), $request->user());

            return is_array($made) ? Refusal::because($made, 'strategy_chances', array_intersect($made, self::CONFLICTS) === [] ? 422 : 409) : $this->told($made->refresh(), $made->paper()->firstOrFail(), $entity, $request, $paper === null ? 201 : 200);
        });
    }

    /** @param  Closure(): JsonResponse  $do */
    private function planned(WritePaperRequest $request, Closure $do): JsonResponse
    {
        try {
            return $do();
        } catch (InvalidProjectPlan $e) {
            // @redaction-exempt A sentence of the engine about a field of the plan, written here and never by a server.
            return response()->json(['message' => $e->getMessage(), 'message_ar' => $e->arabic, 'errors' => ['plan.'.$e->field => [$e->getMessage()]], 'errors_ar' => ['plan.'.$e->field => [$e->arabic]]], 422);
        }
    }

    private function told(StrategyPaperVersion $version, StrategyPaper $paper, LegalEntity $entity, Request $request, int $status = 200): JsonResponse
    {
        return response()->json(['data' => [
            ...$this->answer->paperRow($paper->refresh(), $entity, $request->user()), 'shown' => $this->answer->version($version, $entity, $request->user(), $paper),
            'versions' => $paper->versions()->with('madeBy')->orderByDesc('version')->get()->map(static fn (StrategyPaperVersion $one): array => ['version' => (int) $one->version, 'written_on' => $one->created_at->toIso8601String(), 'by' => $one->madeBy?->name, 'review' => ChanceAnswer::reviewed($one, $paper)])->all(),
        ]], $status);
    }
}
