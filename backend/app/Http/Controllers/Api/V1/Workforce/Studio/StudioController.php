<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Studio;

use App\Domain\Access\Permissions as P;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Rhythm\TriggerCatalogue;
use App\Domain\Workforce\Skills\Ability;
use App\Domain\Workforce\Skills\SkillDesk;
use App\Domain\Workforce\Skills\SkillStandings;
use App\Domain\Workforce\Staff\RightsOfEmployees;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Domain\Workforce\Staff\Template;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Domain\Workforce\Staff\Terms;
use App\Domain\Workforce\Staff\TermsCheck;
use App\Domain\Workforce\Studio\Beginnings;
use App\Domain\Workforce\Studio\Builder;
use App\Domain\Workforce\Studio\Preview;
use App\Domain\Workforce\Studio\ProposalAnswers;
use App\Domain\Workforce\Studio\Proposals;
use App\Domain\Workforce\Studio\RolesHere;
use App\Domain\Workforce\Studio\TermsInWords;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Studio\BeginningRequest;
use App\Http\Resources\Workforce\StaffAnswer;
use App\Http\Resources\Workforce\StudioAnswer;
use App\Http\Support\Refusal;
use App\Models\StrategyBrand;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceOffice;
use App\Models\WorkforceTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/** The studio of an office: what is being written and what waits, the roles as they stand here, and how somebody new would begin. */
final class StudioController extends Controller
{
    /** What is settled when somebody is named, and stops nobody from looking. */
    private const ABOUT_THE_NAME = ['name_it', 'name_is_taken', 'name_of_a_colleague'];

    /** Of so many at each stage it is told at once what comes next. Of the others the page of their version tells it. */
    private const TOLD_WHAT_IS_NEXT = 8;

    public function __construct(private readonly StaffDesk $desk, private readonly StaffAnswer $staff, private readonly StudioAnswer $answer) {}

    /** Every employee that is on its way, by the stage it waits at, and later versions of those at work. */
    public function show(Request $request, WorkforceOffice $office, Proposals $proposals, ProposalAnswers $answers): JsonResponse
    {
        $reader = $request->user();
        $rows = WorkforceDeployment::query()->where('state', '<>', WorkforceDeployment::RETIRED)->with(StaffAnswer::ROW)->orderByDesc('state_at')->orderBy('id')->get();
        $latest = WorkforceDeploymentVersion::query()->whereIn('deployment_id', $rows->modelKeys())->selectRaw('DISTINCT ON (deployment_id) *')->with(['maker', 'approver', 'deployment.employee', 'deployment.department', 'deployment.version'])->orderBy('deployment_id')->orderByDesc('number')->get()->keyBy('deployment_id');
        OfficesInReach::named([...$rows->pluck('manager_user_id'), ...$rows->pluck('reviewer_user_id'), ...$rows->pluck('responsible_user_id')]);
        $stages = [WorkforceDeploymentVersion::DRAFT => [], WorkforceDeploymentVersion::TESTING => [], WorkforceDeploymentVersion::IN_REVIEW => [], WorkforceDeploymentVersion::APPROVED => []];

        foreach ($rows as $row) {
            $last = $latest->get($row->id);

            // One that was refused is a draft without anything written, and is written anew.
            if ($last !== null && ($this->desk->isOpen($last) || $row->state === WorkforceDeployment::APPROVED || $row->state === WorkforceDeployment::DRAFT)) {
                $stage = $row->state === WorkforceDeployment::APPROVED && ! $this->desk->isOpen($last) ? WorkforceDeploymentVersion::APPROVED : ($this->desk->isOpen($last) ? $last->state : WorkforceDeploymentVersion::DRAFT);
                $stages[$stage][] = ['employee' => $this->staff->row($row, $office, $reader), 'version' => $this->staff->versionRow($last, $office, $reader), 'since' => $row->state_at?->toIso8601String(), 'is_new' => $row->version_id === null, ...(count($stages[$stage]) < self::TOLD_WHAT_IS_NEXT ? ['next' => $this->answer->nextOf($last, $row, $office, $reader)] : [])];
            }
        }

        $staffs = OfficesInReach::holdsFor($reader, P::WORKFORCE_STAFF, $office);
        $aside = $staffs ? $answers->aside($office) : collect();
        $proposed = $staffs ? array_filter($proposals->in($office, $reader), static fn (array $one): bool => ! ProposalAnswers::isAside($one, $aside->get($one['key']))) : null;

        return response()->json(['data' => [
            'stages' => array_map(static fn (string $key): array => ['key' => $key, 'count' => count($stages[$key]), 'employees' => $stages[$key]], array_keys($stages)),
            'held' => array_map(static fn (string $state): array => ['state' => $state, 'count' => $rows->where('state', $state)->count()], [WorkforceDeployment::LIMITED, WorkforceDeployment::SUSPENDED]),
            'templates' => WorkforceTemplate::query()->whereNull('archived_at')->count(),
            // Null where this reader is not told of proposals.
            'proposals' => $proposed === null ? null : count($proposed),
            'may' => $staffs ? ['begin'] : [],
        ]]);
    }

    /** Every word that can be chosen when an employee is written down. */
    public function choices(WorkforceOffice $office, SkillCatalogue $skills): JsonResponse
    {
        $words = static fn (string $group, array $keys): array => array_map(static fn (string $key): array => TermsInWords::word($group, $key), $keys);
        $measures = array_values(array_unique(array_merge(...array_map(static fn (Template $one): array => $one->measures(), array_values(TemplateCatalogue::all())))));

        return response()->json(['data' => [
            'steps' => array_map(static fn (string $key): array => StudioAnswer::said('steps', $key), array_keys((array) __('workforce_studio.steps', [], 'en'))),
            'languages' => $words('language', Terms::LANGUAGES), 'tones' => $words('tone', Terms::TONES), 'sources' => $words('sources', Terms::SOURCES), 'may_begin' => $words('may_begin', Terms::MAY_BEGIN),
            'levels' => array_map(static fn (int $level): array => ['key' => $level] + Arr::mapWithKeys(['name' => 'en', 'name_ar' => 'ar'], static fn (string $language, string $as): array => [$as => (string) __('workforce_gov.levels.'.$level.'.name', [], $language), str_replace('name', 'says', $as) => (string) __('workforce_gov.levels.'.$level.'.says', [], $language)]), [1, 2, 3, 4]),
            'models' => $words('model', Terms::MODELS), 'rhythms' => $words('rhythms', Terms::RHYTHMS), 'triggers' => array_map(static fn (string $key): array => ['key' => $key, 'name' => ($names = TriggerCatalogue::names($key))['en'], 'name_ar' => $names['ar']], TriggerCatalogue::all()), 'results' => $words('results', Terms::RESULTS), 'recipients' => $words('recipients', Terms::RECIPIENTS),
            'reviews' => $words('review', Terms::REVIEWS), 'risks' => $words('risks', array_keys(Terms::UNSAID['review'])),
            'limits' => array_map(static fn (array $one): array => $one + ['most' => Terms::ceilings()[$one['key']]], $words('limits', Terms::LIMITS)),
            'permissions' => array_map(SkillStandings::right(...), RightsOfEmployees::MAY_HOLD),
            // What each skill asks for, so that a ceiling can be given with the skill and not hunted for beside it.
            'asks' => (object) array_filter(array_map(static fn ($one): array => array_values(array_intersect(SkillDesk::takes($one), RightsOfEmployees::MAY_HOLD)), $skills->all())),
            // Without these it answers with less, and with nothing where all that is asked lies behind them.
            'more_with' => (object) array_filter(array_map(static fn (Skill $one): array => $one instanceof Ability ? array_values(array_diff(array_intersect($one->opens, RightsOfEmployees::MAY_HOLD), SkillDesk::takes($one))) : [], $skills->all())),
            'measures' => array_map(static fn (string $key): array => ['key' => $key, 'name' => (string) __('workforce_staff.measures.'.$key, [], 'en'), 'name_ar' => (string) __('workforce_staff.measures.'.$key, [], 'ar')], $measures),
            'activities' => array_values(array_map(static fn ($one): array => ['key' => $one->key, 'name' => $one->label, 'name_ar' => $one->labelAr], ActivityRegistry::all())),
            'brands' => StrategyBrand::query()->whereIn('legal_entity_id', $office->companyIds())->orderBy('name')->limit(200)->get()->map(static fn (StrategyBrand $one): array => ['key' => (int) $one->id, 'name' => $one->name, 'name_ar' => $one->name_ar ?? $one->name])->all(),
            'departments' => StudioAnswer::departments(), 'longest_instructions' => TermsCheck::MOST_INSTRUCTIONS,
        ]]);
    }

    /** The roles of the catalogue as they stand here: whether they fit, what they need and lack, and who has one already. */
    public function roles(Request $request, WorkforceOffice $office): JsonResponse
    {
        $here = RolesHere::in($office, $request->user());
        $held = WorkforceDeployment::query()->where('state', '<>', WorkforceDeployment::RETIRED)->with('employee')->orderBy('id')->get()->groupBy('employee.template_key');

        return response()->json(['data' => [
            'activities' => $here->activities,
            'roles' => array_values(array_map(static fn (Template $one): array => Arr::except(StaffAnswer::template($one), ['needs', 'duties', 'goals', 'measures']) + ['here' => $here->of($one->key), 'employees' => ($held[$one->key] ?? collect())->map(StaffAnswer::employee(...))->values()->all()], TemplateCatalogue::all())),
        ]]);
    }

    /** What somebody new would begin with. Nobody is made, and what stood in the way is told. */
    public function beginning(BeginningRequest $request, WorkforceOffice $office, Beginnings $beginnings, Builder $builder, Preview $preview): JsonResponse
    {
        $asked = $request->validated();
        // Beside it in words what the employee would do, see and cost, before anybody is made.
        $tell = fn (WorkforceDeploymentVersion $version): array => $this->answer->builder($version, $office, $request->user()) + Arr::only($preview->of($version, $office, $request->user()), ['says', 'level']);
        // A copy is given its name when it is made. Until then it is shown without one.
        $invented = array_fill_keys(['name_en', 'name_ar', ...(array_filter(Arr::except($asked, ['for_user_id'])) === [] ? ['title_en', 'title_ar'] : [])], $name = 'New '.Str::random(12));
        [$draft, $problems] = $beginnings->asked($office, $asked + (isset($asked['copy_of_deployment_id']) ? $invented : []));
        [$told, $problems] = $problems === [] ? $builder->beginning($office, $draft, $request->user(), $tell) : [null, $problems];
        $aboutTheName = array_values(array_intersect($problems, self::ABOUT_THE_NAME));

        if ($aboutTheName !== []) {
            [$draft] = $beginnings->asked($office, $asked + $invented);
            [$told, $problems] = $builder->beginning($office, $draft, $request->user(), $tell);
        }

        if ($told === null) {
            return Refusal::because(array_values(array_diff($problems, self::ABOUT_THE_NAME)) ?: $problems, StaffAnswer::WORDS, in_array('not_permitted', $problems, true) ? 403 : 422);
        }

        // Its numbers were given back with it.
        $steps = array_map(static fn (array $one): array => $one['key'] !== 'who' ? $one : ['words' => (object) array_map(static fn (mixed $word): mixed => $word === $name ? null : $word, (array) $one['words'])] + $one, $told['steps']);

        return response()->json(['data' => ['steps' => $steps, 'name' => Refusal::sentences($aboutTheName, StaffAnswer::WORDS)] + Arr::only($told, ['begun_from', 'names', 'role', 'approved_by', 'says', 'level'])]);
    }
}
