<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Business\Profiles\BusinessActivity;
use App\Domain\Business\Profiles\BusinessProfile;
use App\Domain\Legal\CrossBorder\RecordedDealings;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\EntityJurisdictions;
use App\Domain\Legal\Industries\ActivityCoverage;
use App\Domain\Legal\Industries\ActivityRequirements;
use App\Domain\Legal\Industries\BusinessScope;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RuleReach;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Jobs\ReevaluateAfterChange;
use App\Models\CountryPack;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * What a legal entity does, what that brings with it, and which approved rule says so.
 *
 * The dashboard has a profile of each company too, set by its owner to choose what the dashboard
 * shows. It is named here beside the record and decides nothing: a duty rests on what somebody
 * confirmed about the legal entity.
 */
final class LegalIndustryController extends Controller
{
    private const CATALOGUE = 'legal_industries';

    /** Pages of the center that say nothing of one kind of business more than of another. */
    private const OF_EVERY_BUSINESS = ['overview', 'approvals', 'industries'];

    public function __construct(private readonly BusinessScope $scope) {}

    public function index(Request $request, int $entity, CompanyContext $companies, RecordedDealings $records): JsonResponse
    {
        $data = $request->validate([
            'as_of' => ['sometimes', 'date_format:Y-m-d'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'activity_code' => ['sometimes', 'nullable', 'string', 'max:64'],
        ]);
        $within = isset($data['jurisdiction_id']) ? Jurisdiction::idsWithin((int) $data['jurisdiction_id']) : null;
        $only = $data['activity_code'] ?? null;
        $row = LegalEntity::query()->whereKey($entity)->first();

        if (! $row instanceof LegalEntity) {
            return Refusal::notFound(self::CATALOGUE);
        }

        $asOf = (new EntityClock)->asked($row, $data['as_of'] ?? null);
        $activities = BusinessScope::activities($row, $asOf);
        $held = BusinessScope::readByRules($activities);
        $places = EntityJurisdictions::idsOn($row, $asOf->toDateString());
        $markets = EntityJurisdictions::dealtWith($row, $asOf, $places, $records->reach($row, $asOf));

        $requirements = array_values(array_filter(
            ActivityRequirements::of($row, $asOf, $held, $markets),
            static fn (array $one): bool => ($within === null || in_array($one['jurisdiction_id'], $within, true))
                && ($only === null || in_array($only, $one['activities'], true)),
        ));
        // Narrowed once everything is worked out: what an activity brings is read beside the others.
        $activities = array_values(array_filter($activities, static fn (array $one): bool => $only === null || $one['code'] === $only));
        $asked = array_values(array_filter(
            [...$places, ...array_keys($markets)],
            static fn (int $place): bool => $within === null || in_array($place, $within, true),
        ));
        $codes = array_values(array_filter(array_column($activities, 'code')));
        $coverage = ActivityCoverage::of($asked, $codes, $asOf->toDateString());

        return response()->json([
            'data' => [
                'legal_entity' => ['id' => (int) $row->id, 'name' => $row->name, 'name_ar' => $row->name_ar],
                'activities' => array_map(static function (array $activity) use ($requirements, $coverage): array {
                    $declared = ActivityRegistry::get((string) $activity['code']);
                    $brings = array_values(array_filter(
                        $requirements,
                        static fn (array $one): bool => in_array($activity['code'], $one['activities'], true),
                    ));

                    return [
                        ...self::named($activity['code'], $activity['label']),
                        'standing' => $activity['standing'],
                        'licensed' => array_map(self::fact(...), $activity['licensed']),
                        'actual' => array_map(self::fact(...), $activity['actual']),
                        // What the law of a country usually asks about for this activity. Questions
                        // worth researching, and never a statement that any of them applies.
                        'topics' => $declared?->obligationFamilies ?? [],
                        // The pages of the center that deal with it, without those every business opens.
                        'pages' => array_values(array_diff($declared?->legalSections ?? [], self::OF_EVERY_BUSINESS)),
                        'requirement_ids' => array_column($brings, 'obligation_id'),
                        'counts' => ActivityRequirements::counts($brings),
                        'coverage' => array_map(
                            static fn (array $place, int $id): array => ['jurisdiction_id' => $id, ...($place['activities'][$activity['code']] ?? [
                                // Nothing to look up: the activity has no code for a rule to name.
                                'coverage' => ActivityCoverage::NONE, 'reason' => ActivityCoverage::NOT_RESEARCHED,
                                'recorded' => 0, 'sourced' => 0, 'approved' => 0,
                            ])],
                            $coverage,
                            array_keys($coverage),
                        ),
                    ];
                }, $activities),
                'markets' => self::dealings(BusinessScope::markets($row, $asOf)),
                'requirements' => $requirements,
                'counts' => ActivityRequirements::counts($requirements),
                'jurisdictions' => self::jurisdictions($asked, $markets, $coverage),
                'dashboard' => self::dashboard($row, $companies, $codes),
            ],
            'meta' => [
                'as_of' => $asOf->toDateString(),
                'activities' => self::onTheList(),
                'kinds' => LegalFactKey::NEEDS_VERIFICATION,
                'topics' => RuleCitation::topics(),
                'note' => __(self::CATALOGUE.'.what_is_listed', locale: 'en'),
                'note_ar' => __(self::CATALOGUE.'.what_is_listed', locale: 'ar'),
            ],
        ]);
    }

    public function store(Request $request, int $entity): JsonResponse
    {
        $row = LegalEntity::query()->whereKey($entity)->first();

        if (! $row instanceof LegalEntity) {
            return Refusal::notFound(self::CATALOGUE);
        }

        $data = $request->validate([
            'kind' => ['required', 'string', 'in:'.implode(',', LegalFactKey::NEEDS_VERIFICATION)],
            // An activity by its name on the platform's own list, which is the name a rule uses. A
            // code typed by hand would be recorded and never read.
            'code' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', ActivityRegistry::keys())],
            'label' => ['sometimes', 'nullable', 'string', 'max:200'],
            'classification' => ['sometimes', 'nullable', 'string', 'max:120'],
            'authority' => ['sometimes', 'nullable', 'string', 'max:200'],
            'country' => ['sometimes', 'nullable', 'string', 'size:2'],
            'jurisdiction_code' => ['sometimes', 'nullable', 'string', 'max:32'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'checked_against' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $isActivity = in_array($data['kind'], RuleReach::ACTIVITY_FACTS, true);

        $value = array_filter($isActivity ? [
            'code' => $data['code'] ?? null,
            'label' => ($data['label'] ?? null) ?: ActivityRegistry::get((string) ($data['code'] ?? ''))?->label,
            'classification' => $data['classification'] ?? null,
            'authority' => $data['kind'] === LegalFactKey::LICENSED_ACTIVITY ? ($data['authority'] ?? null) : null,
        ] : [
            'country' => isset($data['country']) ? strtoupper($data['country']) : null,
            'jurisdiction_code' => $data['jurisdiction_code'] ?? null,
        ]);

        if ($isActivity && ! isset($value['code'])) {
            return Refusal::because(['choose_an_activity_from_the_list'], self::CATALOGUE);
        }

        [$fact, $problems] = $this->scope->record(
            $row,
            $data['kind'],
            $value,
            CarbonImmutable::parse($data['effective_from']),
            ($data['checked_against'] ?? null) ?: null,
            $request->user(),
        );

        if (! $fact instanceof LegalEntityFact) {
            return Refusal::because($problems, self::CATALOGUE);
        }

        ReevaluateAfterChange::ask((int) $row->id);

        return response()->json(['data' => self::fact($fact)], 201);
    }

    public function confirm(Request $request, int $entity, int $fact): JsonResponse
    {
        return $this->settle($request, $entity, $fact, fn (LegalEntityFact $row): array => $this->scope->confirm(
            $row, $request->validate(['checked_against' => ['present', 'nullable', 'string', 'max:500']])['checked_against'], $request->user(),
        ));
    }

    public function end(Request $request, int $entity, int $fact): JsonResponse
    {
        return $this->settle($request, $entity, $fact, fn (LegalEntityFact $row): array => $this->scope->end(
            $row, CarbonImmutable::parse($request->validate(['last_day' => ['required', 'date_format:Y-m-d']])['last_day']), $request->user(),
        ));
    }

    /** What this platform holds about each activity in each country, researched or not. */
    public function coverage(Request $request): JsonResponse
    {
        $data = $request->validate([
            'as_of' => ['sometimes', 'date_format:Y-m-d'],
            'jurisdiction_id' => ['sometimes', 'integer'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $asOf = $data['as_of'] ?? BusinessTime::today()->toDateString();

        // Every country on the register, and any region or zone somebody has opened a pack for. A
        // country with nothing on it is the row this report exists to show.
        $places = Jurisdiction::query()
            ->when(
                isset($data['jurisdiction_id']),
                static fn ($q) => $q->whereKey(Jurisdiction::idsWithin((int) $data['jurisdiction_id'])),
                static fn ($q) => $q->where('level', 'country')
                    ->orWhereIn('id', CountryPack::query()->real()->select('jurisdiction_id')),
            )
            ->orderBy('name')
            ->paginate((int) ($data['per_page'] ?? 50), ['id', 'code', 'level', 'name', 'name_ar']);

        $ids = $places->getCollection()->modelKeys();
        $coverage = ActivityCoverage::of($ids, ActivityRegistry::keys(), $asOf);

        return response()->json([
            'data' => $places->getCollection()->map(static fn (Jurisdiction $place): array => [
                ...self::place($place),
                ...$coverage[(int) $place->id],
            ])->all(),
            'meta' => [
                'as_of' => $asOf,
                'activities' => self::onTheList(),
                'total' => $places->total(),
                'per_page' => $places->perPage(),
                'current_page' => $places->currentPage(),
                'last_page' => $places->lastPage(),
                'note' => __(self::CATALOGUE.'.approved_is_not_complete', locale: 'en'),
                'note_ar' => __(self::CATALOGUE.'.approved_is_not_complete', locale: 'ar'),
            ],
        ]);
    }

    /**
     * Confirm or end one, and have what the entity owes worked out again: a rule reads these.
     *
     * @param  callable(LegalEntityFact): array{0: LegalEntityFact|null, 1: list<string>}  $act
     */
    private function settle(Request $request, int $entity, int $fact, callable $act): JsonResponse
    {
        $row = LegalEntityFact::query()
            ->where('legal_entity_id', $entity)
            ->whereIn('fact_key', LegalFactKey::NEEDS_VERIFICATION)
            ->whereKey($fact)
            ->first();

        if (! $row instanceof LegalEntityFact) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$settled, $problems] = $act($row);

        if (! $settled instanceof LegalEntityFact) {
            return Refusal::because($problems, self::CATALOGUE);
        }

        ReevaluateAfterChange::ask($entity);

        return response()->json(['data' => self::fact($settled)]);
    }

    /**
     * The countries it deals with, each beside this platform's own record of that country.
     *
     * A country the platform holds nothing about brings no requirement and stands in no list of
     * places, so its own row is where a reader has to be told.
     *
     * @param  Collection<int, LegalEntityFact>  $markets
     * @return list<array<string, mixed>>
     */
    private static function dealings(Collection $markets): array
    {
        $country = static fn (LegalEntityFact $fact): string => (string) ($fact->value['country'] ?? '');
        $held = Jurisdiction::query()->where('level', 'country')
            ->whereIn('country_code', $markets->map($country)->unique()->values()->all())
            ->pluck('id', 'country_code');

        return $markets->map(static fn (LegalEntityFact $fact): array => [
            ...self::fact($fact), 'jurisdiction_id' => $held[$country($fact)] ?? null,
        ])->values()->all();
    }

    /**
     * What the dashboard shows for the companies behind this entity, beside what is on record.
     *
     * Only the companies this reader holds: naming what another one does would say that it exists.
     *
     * @param  list<string>  $onRecord
     * @return array{is_set: bool, only_on_the_dashboard: list<array<string, mixed>>}
     */
    private static function dashboard(LegalEntity $entity, CompanyContext $companies, array $onRecord): array
    {
        $profile = BusinessProfile::forCompanies(array_values(array_filter(
            EntityBooks::verifiedCompanies($entity),
            static fn (int $company): bool => in_array($company, $companies->grantedIds(), true),
        )));

        return [
            'is_set' => $profile->isConfigured(),
            'only_on_the_dashboard' => array_map(
                static fn (string $code): array => self::named($code, $code),
                array_values(array_diff($profile->activities, $onRecord)),
            ),
        ];
    }

    /**
     * @param  list<int>  $ids
     * @param  array<int, list<string>>  $markets
     * @param  array<int, array<string, mixed>>  $coverage
     * @return list<array<string, mixed>>
     */
    private static function jurisdictions(array $ids, array $markets, array $coverage): array
    {
        return Jurisdiction::query()->whereKey($ids)->orderBy('name')->get()
            ->map(static fn (Jurisdiction $place): array => [
                ...self::place($place),
                // The kinds of fact that led here, or none where the entity is established there.
                'reached_through' => $markets[(int) $place->id] ?? [],
                'rules_for_everybody' => $coverage[(int) $place->id]['rules_for_everybody'],
                'topics_in_force' => $coverage[(int) $place->id]['topics_in_force'],
            ])->all();
    }

    /** @return array<string, mixed> */
    private static function place(Jurisdiction $place): array
    {
        return [
            'id' => (int) $place->id, 'code' => $place->code, 'level' => $place->level,
            'name' => $place->name, 'name_ar' => $place->name_ar,
        ];
    }

    /**
     * The activities the platform knows by name, for a form and for the columns of the coverage.
     *
     * @return list<array{code: string, label: string, label_ar: string}>
     */
    private static function onTheList(): array
    {
        return array_values(array_map(static fn (BusinessActivity $one): array => [
            'code' => $one->key, 'label' => $one->label, 'label_ar' => $one->labelAr,
        ], ActivityRegistry::all()));
    }

    /** @return array{code: string|null, label: string, label_ar: string, is_listed: bool} */
    private static function named(?string $code, string $label): array
    {
        $listed = ActivityRegistry::get((string) $code);

        return [
            'code' => $code,
            'label' => $listed?->label ?? $label,
            'label_ar' => $listed?->labelAr ?? $label,
            // Off the list it is still on record, and no rule on this platform can name it.
            'is_listed' => $listed !== null,
        ];
    }

    /** @return array<string, mixed> */
    private static function fact(LegalEntityFact $fact): array
    {
        return [
            'id' => (int) $fact->id,
            'kind' => $fact->fact_key,
            'value' => $fact->value,
            'provenance' => $fact->provenance,
            // Whether a rule may be answered from it.
            'is_confirmed' => $fact->provenance === LegalFactKey::VERIFIED,
            'effective_from' => $fact->effective_from?->toDateString(),
            'effective_to' => $fact->effective_to?->toDateString(),
            'recorded_at' => $fact->recorded_at?->toIso8601String(),
            'verified_at' => $fact->verified_at?->toIso8601String(),
            'source_note' => $fact->source_note,
        ];
    }
}
