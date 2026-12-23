<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\ActivityNames;
use App\Domain\Legal\Expansion\ComparisonMatrix;
use App\Domain\Legal\Expansion\ExpansionDimension;
use App\Domain\Legal\Expansion\ExpansionProfile;
use App\Domain\Legal\Expansion\ExpansionStudyVersion;
use App\Domain\Legal\Expansion\PlaceRemarks;
use App\Domain\Legal\Expansion\StudyChoices;
use App\Domain\Legal\Expansion\StudyLibrary;
use App\Domain\Legal\Expansion\StudyProblems;
use App\Domain\Legal\Expansion\StudyRates;
use App\Domain\Legal\Expansion\StudyRecommendations;
use App\Domain\Legal\Modules\Records\Places;
use App\Domain\Legal\NamedPlaces;
use App\Http\Controllers\Controller;
use App\Models\Currency;
use App\Models\ExpansionStudy;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The expansion advisor on the wire.
 *
 * Every write goes through {@see StudyLibrary} and every comparison through
 * {@see ComparisonMatrix}; this validates shapes and turns a list of problems into a 422. Who may
 * read a study is decided by the model's own scope, so a study outside it is a 404 here: a 403
 * would confirm that somebody is thinking about where to put a company next.
 *
 * The comparison is its own route because it reads every rule in force and every researched cell
 * for two or more places, and a list that did that per row would do it for studies nobody opened.
 *
 * Nothing here ranks, scores or recommends a place. Sixteen things that share no unit have no single
 * number behind them, and publishing one would be this platform's opinion dressed as arithmetic. What
 * it does say of the places is what to find out or to do next, each with what it rests on.
 */
final class ExpansionStudyController extends Controller
{
    public function __construct(
        private readonly StudyLibrary $studies,
        private readonly ComparisonMatrix $matrix,
        private readonly StudyRates $rates,
        private readonly StudyRecommendations $recommendations,
        private readonly PlaceRemarks $remarks,
        private readonly ActivityNames $activities,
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

    /** What the form offers. An activity that is not here may still be typed. */
    public function choices(): JsonResponse
    {
        return response()->json(['data' => [
            'activities' => StudyChoices::activities($this->activities),
            'countries' => StudyChoices::countries(),
            'places' => array_values(NamedPlaces::of()),
            'currencies' => Currency::codes(),
        ]]);
    }

    /** The latest version of each study. A place narrows the list and never widens who reads it. */
    public function index(Request $request): JsonResponse
    {
        $place = $request->validate(['jurisdiction_id' => ['sometimes', 'integer']])['jurisdiction_id'] ?? null;

        $studies = ExpansionStudy::query()
            ->whereDoesntHave('revisedBy')
            ->when($place !== null, static fn ($query) => $query->whereJsonContains('jurisdiction_ids', (int) $place))
            ->with(['legalEntity:id,jurisdiction_id,name,name_ar,kind', 'author:id,name'])
            ->orderByDesc('id')
            ->get();

        $places = NamedPlaces::of($studies->flatMap(static fn (ExpansionStudy $study): array => $study->jurisdictionIds())->unique()->values()->all());
        $versions = $this->studies->versionNumbers();
        $called = $this->activities->of($studies->flatMap(static fn (ExpansionStudy $study): array => self::profileOf($study)->activities)->unique()->values()->all());

        return response()->json([
            'data' => $studies->map(fn (ExpansionStudy $study): array => [
                ...$this->present($study, $places, $called),
                'version' => $versions[$study->id] ?? 1,
            ])->all(),
            'meta' => [
                'count' => $studies->count(),
                'note' => 'A study holds the question and no figures: the comparison is recomputed '
                    .'from the recorded sources every time it is opened.',
                'note_ar' => 'تحمل الدراسة السؤال ولا تحمل أرقاماً: وتُحتسب المقارنة من المصادر '
                    .'المسجَّلة في كل مرة تُفتح فيها.',
            ],
        ]);
    }

    public function show(int $study): JsonResponse
    {
        $row = $this->readable($study);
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
                'details' => StudyProblems::explain($replay['problems']),
                'profile_problems' => $replay['profile']->problems,

                'versions' => array_map(static fn (array $version): array => [
                    'id' => (int) $version['study']->id,
                    'version' => $version['version'],
                    'is_this' => $version['study']->is($row),
                    'changed' => $version['changed'],
                    'author' => $version['study']->author?->name,
                    'recorded_at' => $version['study']->recorded_at?->toJSON(),
                ], $this->studies->versionsOf($row)),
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
     *
     * `as_of` is the day whose rules are read. A company opened next year is taxed by next year's.
     */
    public function comparison(Request $request, int $study): JsonResponse
    {
        $row = $this->readable($study);
        $on = $this->dayAsked($request);
        $replay = $this->studies->replay($row);

        if (! $replay['runnable']) {
            /*
             * 422 and the reasons, not a partial matrix. A comparison missing a column answers a
             * different question from the one asked, and the column that went may be the one the
             * owner was most interested in.
             */
            return $this->refused($replay['problems']);
        }

        return response()->json(['data' => $this->compared($request, $row, $replay, $on)]);
    }

    /**
     * What to find out or to do next: about each place compared, and about the company's own file.
     *
     * What is said of the places is drawn from the comparison this reader may see, on the same day,
     * so it needs no company to exist and can tell nobody what the comparison withheld from them. It
     * is a route of its own because a comparison is kept free of anything that reads as advice.
     *
     * `legal.view` alone. A fact is cited by its key, its row and how it is known, and never by its
     * value, so nothing here discloses what the sensitive-parties key protects.
     */
    public function recommendations(Request $request, int $study): JsonResponse
    {
        $row = $this->readable($study);
        $on = $this->dayAsked($request);
        $replay = $this->studies->replay($row);

        if (! $replay['runnable']) {
            return $this->refused($replay['problems']);
        }

        return response()->json([
            'data' => [
                ...$this->recommendations->for($row, $replay['profile']),
                'about_the_places' => $this->remarks->for($this->compared($request, $row, $replay, $on), $row, $replay['profile']),
            ],
            'meta' => [
                'fact_kinds_read' => StudyRecommendations::KINDS,
                // Said in the envelope, because it is the thing a reader is most likely to assume
                // the other way round: what is said of the file is about the record, not the law.
                'scope_note' => __('legal.recommendations_are_about_the_record', [], 'en'),
                'scope_note_ar' => __('legal.recommendations_are_about_the_record', [], 'ar'),
                'exclusion_note' => __('legal.recommendations_exclude_proposals', [], 'en'),
                'exclusion_note_ar' => __('legal.recommendations_exclude_proposals', [], 'ar'),
                'places_note' => __('legal_studies.about_the_places', [], 'en'),
                'places_note_ar' => __('legal_studies.about_the_places', [], 'ar'),
            ],
        ]);
    }

    /** The day whose rules are read, where the reader asked for another than today. */
    private function dayAsked(Request $request): ?string
    {
        return $request->validate(['as_of' => ['sometimes', 'nullable', 'date_format:Y-m-d']])['as_of'] ?? null;
    }

    /**
     * The comparison as this reader may see it.
     *
     * The reader goes in, because R19.22 puts the money cells behind `legal.view_financial_exposure`
     * as well: a formation cost and a renewal schedule are what it costs this business to be
     * somewhere, which is the class of figure §4 gates wherever it appears. Withheld by name rather
     * than zeroed: zero would say the place is free.
     *
     * @param  array<string, mixed>  $replay
     * @return array<string, mixed>
     */
    private function compared(Request $request, ExpansionStudy $study, array $replay, ?string $on): array
    {
        return $this->matrix->for(
            $study,
            $replay['jurisdictions'],
            $replay['profile'],
            $this->user($request),
            $this->rates->companyFor($study),
            $on,
        );
    }

    /**
     * One study, as a reader sees it.
     *
     * @param  array<int, array<string, mixed>>|null  $places  already read, by id
     * @param  array<string, array{en: string, ar: string}>|null  $activities  already read, by code
     * @return array<string, mixed>
     */
    private function present(ExpansionStudy $study, ?array $places = null, ?array $activities = null): array
    {
        $places ??= NamedPlaces::of($study->jurisdictionIds());

        return [
            'id' => (int) $study->id,
            'title' => $study->title,
            'title_ar' => $study->title_ar,
            'legal_entity_id' => $study->legal_entity_id === null ? null : (int) $study->legal_entity_id,
            'legal_entity' => $study->legalEntity?->name,
            'legal_entity_ar' => $study->legalEntity?->name_ar,

            // `planned` or `registered`: a study may be about a company still being formed.
            'legal_entity_kind' => $study->legalEntity?->kind,
            'is_about_a_prospect' => $study->isAboutAProspect(),
            'revises_id' => $study->revises_id === null ? null : (int) $study->revises_id,

            'jurisdiction_ids' => $study->jurisdictionIds(),

            // In the order they were written, each with whether anything reviewed is on file.
            'places' => array_values(array_filter(array_map(
                static fn (int $id): ?array => $places[$id] ?? null,
                $study->jurisdictionIds(),
            ))),
            'reporting_currency' => (string) $study->reporting_currency,
            'profile' => $study->profile,
            'named' => $this->named($study, $activities),
            'definition_version' => (int) $study->definition_version,
            'author' => $study->author?->name,
            'recorded_at' => $study->recorded_at?->toJSON(),
        ];
    }

    /**
     * The codes of the question as a person reads them.
     *
     * @param  array<string, array{en: string, ar: string}>|null  $called
     * @return array<'activities'|'target_markets'|'owner_nationalities', list<array{code: string, name: string, name_ar: string}>>
     */
    private function named(ExpansionStudy $study, ?array $called): array
    {
        $profile = self::profileOf($study);

        return [
            'activities' => array_map(
                static fn (string $code, array $name): array => ['code' => $code, 'name' => $name['en'], 'name_ar' => $name['ar']],
                $profile->activities,
                ActivityNames::among($called ?? $this->activities->of($profile->activities), $profile->activities),
            ),
            'target_markets' => array_map(Places::named(...), $profile->targetMarkets),
            'owner_nationalities' => array_map(Places::named(...), $profile->ownerNationalities),
        ];
    }

    private static function profileOf(ExpansionStudy $study): ExpansionProfile
    {
        return ExpansionProfile::fromArray(is_array($study->profile) ? $study->profile : []);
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
            'revises_id' => ['sometimes', 'nullable', 'integer'],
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

    private function readable(int $id): ExpansionStudy
    {
        $study = ExpansionStudy::query()
            ->with(['legalEntity:id,jurisdiction_id,name,name_ar,kind', 'author:id,name'])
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
        return response()->json([
            'error' => 'unprocessable',
            'problems' => $problems,
            'details' => StudyProblems::explain($problems),
        ], 422);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
