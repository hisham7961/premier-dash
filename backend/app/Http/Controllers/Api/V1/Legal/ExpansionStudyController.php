<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Expansion\ComparisonMatrix;
use App\Domain\Legal\Expansion\ExpansionDimension;
use App\Domain\Legal\Expansion\ExpansionStudyVersion;
use App\Domain\Legal\Expansion\StudyLibrary;
use App\Domain\Legal\Expansion\StudyRecommendations;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\ExpansionStudy;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * §19's expansion advisor on the wire — V4 R19.1, R19.3, R19.18.
 *
 * Every write goes through {@see StudyLibrary} and every comparison through
 * {@see ComparisonMatrix}; this validates shapes, applies the readability rule and turns a list of
 * problem keys into a 422.
 *
 * ## The readability rule, applied on every action
 *
 * `ExpansionStudy` carries no global scope, and the reason is in its own docblock: its scope column
 * is nullable because the point of a study is a company nobody has formed, and a global scope on a
 * nullable column has a hole in it exactly where the rows it protects are. So `readableBy()` is
 * applied here — on the index, on the detail, and on the comparison — and a study the reader may not
 * open answers 404 rather than 403, because a 403 would confirm it exists.
 *
 * ## Why the comparison is its own route
 *
 * Reading a study is cheap; computing a comparison reads every pack, every rule version in force and
 * every source behind them for two or more jurisdictions. A list that computed each row's comparison
 * would do that work for studies nobody opened.
 *
 * ## What this surface will never do
 *
 * Rank, score or recommend. §19 asks for a comparison, and sixteen incommensurable dimensions have
 * no single number behind them — a platform publishing one would be publishing its own opinion of
 * what matters to this business dressed as arithmetic. The advisor publishes the figures, what each
 * rests on, what it holds under, and R19.18's notice that none of it is advice.
 */
final class ExpansionStudyController extends Controller
{
    public function __construct(
        private readonly StudyLibrary $studies,
        private readonly ComparisonMatrix $matrix,
        private readonly StudyRecommendations $recommendations,
    ) {}

    /**
     * The vocabulary a client needs before it can render a study form or a comparison.
     *
     * The sixteen dimensions with their shapes, the four outcomes an eligibility cell may answer,
     * and the catalogue version a new study will be stamped with. A catalogue rather than anybody's
     * data, so it costs `legal.view` alone.
     */
    public function dimensions(): JsonResponse
    {
        return response()->json([
            'data' => ExpansionDimension::catalogue(),
            'meta' => [
                'shapes' => ExpansionDimension::SHAPES,
                'outcomes' => ExpansionDimension::OUTCOMES,
                'evaluated' => ExpansionDimension::evaluated(),
                'definition_version' => ExpansionStudyVersion::CURRENT,
                'note' => 'Nothing here carries a weight and nothing is ranked. Sixteen '
                    .'incommensurable dimensions have no single number behind them.',
                'note_ar' => 'لا شيء هنا يحمل وزناً ولا شيء يُرتَّب. فستة عشر بُعداً غير متجانسة لا '
                    .'يقوم خلفها رقم واحد.',
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $studies = ExpansionStudy::query()
            ->readableBy($this->user($request))
            ->with(['legalEntity:id,name,name_ar', 'author:id,name'])
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => $studies->map(fn (ExpansionStudy $study): array => $this->present($study))->all(),
            'meta' => [
                'count' => $studies->count(),
                'note' => 'A study holds the question and no figures: the comparison is recomputed '
                    .'from the recorded sources every time it is opened.',
                'note_ar' => 'تحمل الدراسة السؤال ولا تحمل أرقاماً: وتُحتسب المقارنة من المصادر '
                    .'المسجَّلة في كل مرة تُفتح فيها.',
            ],
        ]);
    }

    public function show(Request $request, int $study): JsonResponse
    {
        $row = $this->readable($request, $study);
        $replay = $this->studies->replay($row);

        return response()->json([
            'data' => [
                ...$this->present($row),

                /*
                 * What would stop a comparison being computed, on the study itself rather than only
                 * when one is asked for. A reader opening a study written against a catalogue this
                 * platform no longer replays should be told then, not after waiting for a matrix.
                 */
                'runnable' => $replay['runnable'],
                'problems' => $replay['problems'],
                'profile_problems' => $replay['profile']->problems,
            ],
        ]);
    }

    public function store(Request $request, AuditLogger $audit): JsonResponse
    {
        [$study, $problems] = $this->studies->save($this->payload($request), $this->user($request));

        if ($problems !== [] || $study === null) {
            return $this->refused($problems);
        }

        // Where, and never the title: what a business is thinking of doing next is the study's own.
        $audit->log('legal.expansion_study.saved', $study, context: ['jurisdiction_ids' => $study->jurisdictionIds()]);

        return response()->json(['data' => $this->present($study)], 201);
    }

    /**
     * The comparison itself — R19.3.
     *
     * Its own route because computing it reads every pack, every rule version in force and every
     * source behind them for two or more jurisdictions: a list that computed each row's comparison
     * would do that work for studies nobody opened.
     */
    public function comparison(Request $request, int $study): JsonResponse
    {
        $row = $this->readable($request, $study);
        $replay = $this->studies->replay($row);

        if (! $replay['runnable']) {
            /*
             * 422 and the reasons, not a partial matrix. A comparison missing a column answers a
             * different question from the one asked, and the column that went may be the one the
             * owner was most interested in.
             */
            return $this->refused($replay['problems']);
        }

        return response()->json([
            /*
             * The reader goes in, because R19.22 puts the money cells behind
             * `legal.view_financial_exposure` as well — a formation cost and a renewal schedule are
             * what it costs this business to be somewhere, which is the class of figure §4 gates
             * wherever it appears. Withheld by name rather than zeroed: zero would say the place is
             * free.
             */
            'data' => $this->matrix->for(
                $row,
                $replay['jurisdictions'],
                $replay['profile'],
                $this->user($request),
            ),
        ]);
    }

    /**
     * R19.19's recommendations: what the study's own recorded facts support, each one cited.
     *
     * Its own route rather than a key on the comparison, for the reason the comparison is its own
     * route: this reads `legal_entity_facts` for one entity and the comparison reads every pack and
     * rule version in force for several jurisdictions. A client that wanted one would otherwise pay
     * for both.
     *
     * `legal.view` alone. A citation carries a fact's key, its row id and its provenance — never
     * its value — so no recommendation here discloses what the sensitive-parties key protects.
     */
    public function recommendations(Request $request, int $study): JsonResponse
    {
        $row = $this->readable($request, $study);
        $replay = $this->studies->replay($row);

        if (! $replay['runnable']) {
            return $this->refused($replay['problems']);
        }

        return response()->json([
            'data' => $this->recommendations->for($row, $replay['profile']),
            'meta' => [
                'fact_kinds_read' => StudyRecommendations::KINDS,
                // Said in the envelope, because it is the thing a reader is most likely to assume
                // the other way round: these are observations about the record, not about the law.
                'scope_note' => __('legal.recommendations_are_about_the_record'),
                'exclusion_note' => __('legal.recommendations_exclude_proposals'),
            ],
        ]);
    }

    /**
     * One study, as a reader sees it.
     *
     * @return array<string, mixed>
     */
    private function present(ExpansionStudy $study): array
    {
        return [
            'id' => (int) $study->id,
            'title' => $study->title,
            'title_ar' => $study->title_ar,
            'legal_entity_id' => $study->legal_entity_id === null ? null : (int) $study->legal_entity_id,
            'legal_entity' => $study->legalEntity?->name,
            'legal_entity_ar' => $study->legalEntity?->name_ar,

            // Whether this is about a company that does not exist yet, published rather than left
            // to be inferred from a null — a client greys the entity field rather than showing one.
            'is_about_a_prospect' => $study->isAboutAProspect(),

            'jurisdiction_ids' => $study->jurisdictionIds(),
            'reporting_currency' => (string) $study->reporting_currency,
            'profile' => $study->profile,
            'definition_version' => (int) $study->definition_version,
            'author' => $study->author?->name,
            'recorded_at' => $study->recorded_at?->toJSON(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'title_ar' => ['required', 'string', 'max:255'],
            'legal_entity_id' => ['sometimes', 'nullable', 'integer'],
            // Through `Currency::codeRules()`, so a study cannot be saved in a currency this
            // platform has no rates for — the comparison would refuse every money cell and the
            // owner would learn that only after running it.
            'reporting_currency' => ['required', ...Currency::codeRules()],
            'jurisdiction_ids' => ['required', 'array', 'min:2'],
            'jurisdiction_ids.*' => ['integer'],

            /*
             * The profile is validated as a shape here and READ by `ExpansionProfile`, which names
             * every field it could not read. Two walls, and the second is the one that still stands
             * when a stored study is replayed years later.
             */
            'profile' => ['required', 'array'],
            'profile.activities' => ['required', 'array', 'min:1'],
            'profile.activities.*' => ['string', 'max:64'],
            'profile.target_markets' => ['sometimes', 'array'],
            'profile.target_markets.*' => ['string', 'size:2'],
            'profile.owner_nationalities' => ['required', 'array', 'min:1'],
            'profile.owner_nationalities.*' => ['string', 'size:2'],
            'profile.intended_ownership_percent' => ['required', 'numeric', 'between:0.01,100'],
            'profile.residence_needed' => ['sometimes', 'boolean'],
            'profile.headcount' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'profile.premises_needed' => ['sometimes', 'boolean'],
            'profile.warehousing_needed' => ['sometimes', 'boolean'],
            'profile.turnover_band' => ['sometimes', 'nullable', 'array'],
            'profile.turnover_band.low' => ['required_with:profile.turnover_band', 'numeric', 'min:0'],
            'profile.turnover_band.high' => ['required_with:profile.turnover_band', 'numeric', 'min:0'],
        ]);
    }

    /**
     * The study, or a 404.
     *
     * 404 and not 403, because a 403 would confirm that a study the reader may not open exists —
     * and the thing it would confirm is that somebody in this business is thinking about where to
     * put a company next.
     */
    private function readable(Request $request, int $id): ExpansionStudy
    {
        $study = ExpansionStudy::query()
            ->readableBy($this->user($request))
            ->with(['legalEntity:id,name,name_ar', 'author:id,name'])
            ->whereKey($id)
            ->first();

        abort_unless($study instanceof ExpansionStudy, 404);

        return $study;
    }

    /**
     * @param  list<string>  $problems
     */
    private function refused(array $problems): JsonResponse
    {
        return response()->json(['error' => 'unprocessable', 'problems' => $problems], 422);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
