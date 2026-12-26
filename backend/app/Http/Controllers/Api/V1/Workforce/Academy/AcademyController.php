<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Academy;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Academy\Curricula;
use App\Domain\Workforce\Academy\Curriculum;
use App\Domain\Workforce\Academy\Exercise;
use App\Domain\Workforce\Academy\ExerciseKind;
use App\Domain\Workforce\Academy\Exercises;
use App\Domain\Workforce\Academy\OwnExercises;
use App\Domain\Workforce\Academy\Place\PracticeBooks;
use App\Domain\Workforce\Academy\Point;
use App\Domain\Workforce\Academy\Trial;
use App\Domain\Workforce\Academy\TrialDesk;
use App\Domain\Workforce\Academy\WorkBehind;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Http\Controllers\Controller;
use App\Http\Resources\Workforce\AcademyAnswer;
use App\Http\Resources\Workforce\StaffAnswer;
use App\Http\Support\Refusal;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceExercise;
use App\Models\WorkforceFeedback;
use App\Models\WorkforceLesson;
use App\Models\WorkforceMaterial;
use App\Models\WorkforceOffice;
use App\Models\WorkforceTrial;
use App\Models\WorkforceTrialAnswer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/** How far the employees of an office are taught: what each was tried on, what of it holds, and what is due. */
final class AcademyController extends Controller
{
    use Told;

    /** A trial that ends within these days is said to be due. */
    public const DUE_DAYS = 30;

    public function __construct(private readonly AcademyAnswer $answer, private readonly Curricula $curricula, private readonly StaffDesk $staff, private readonly TemplateCatalogue $templates, private readonly SkillCatalogue $skills, private readonly PracticeBooks $books) {}

    public function index(Request $request, WorkforceOffice $office): JsonResponse
    {
        $staff = WorkforceDeployment::query()->with(['employee', 'department', 'version'])->where('state', '!=', WorkforceDeployment::RETIRED)->orderBy('id')->get();
        // The one that is open now is what somebody has to do something about; otherwise the one in force.
        $newest = WorkforceDeploymentVersion::query()->with('deployment.version')->whereIn('id', WorkforceDeploymentVersion::query()->whereIn('deployment_id', $staff->modelKeys())->groupBy('deployment_id')->selectRaw('max(id)'))->get()->keyBy('deployment_id');
        $trials = WorkforceTrial::query()->with(['deployment.employee', 'version', 'asker:id,name'])->where('is_whole', true)
            ->whereIn('id', WorkforceTrial::query()->where('is_whole', true)->whereIn('deployment_id', $staff->modelKeys())->groupBy('version_id')->selectRaw('max(id)'))->get()->keyBy('version_id');
        // Nothing can hold where nothing was ever tried to its end.
        $tried = WorkforceTrial::query()->where('is_whole', true)->where('state', WorkforceTrial::ENDED)->whereIn('deployment_id', $staff->modelKeys())->distinct()->pluck('deployment_id')->all();
        $soon = CarbonImmutable::parse($this->answer->today($office))->addDays(self::DUE_DAYS)->toDateString();
        // What counts for each is asked of all of them at once, first the tests themselves and then what is told of them.
        TrialDesk::ahead($staff->whereIn('id', $tried)->flatMap(static fn (WorkforceDeployment $one): array => [$newest->get($one->id), $one->version])->filter()->unique('id'));
        $held = $staff->mapWithKeys(fn (WorkforceDeployment $one): array => [(int) $one->id => $this->holds($one, $newest->get($one->id), in_array($one->id, $tried, true))]);
        AcademyAnswer::trials($held->pluck('id')->filter()->values()->all());
        $rows = $staff->map(function (WorkforceDeployment $one) use ($newest, $trials, $soon, $held): array {
            $asked = $newest->get($one->id);
            $trial = $trials->get($asked?->id) ?? $trials->get($one->version_id);
            $holds = $this->answer->holds($held[(int) $one->id]);

            return [
                'employee' => StaffAnswer::employee($one), 'state' => $one->state, 'department' => StaffAnswer::named($one->department), 'version' => $asked === null ? null : ['id' => (int) $asked->id, 'number' => $asked->number, 'state' => $asked->state],
                'role' => $this->answer->role($asked->terms['training']['curriculum'] ?? null), 'skills' => count((array) ($asked->terms['skills'] ?? [])), 'holds' => $holds, 'trial' => $trial === null ? null : $this->answer->trialRow($trial),
                'is_due' => $holds['holds_until'] !== null && $holds['holds_until'] <= $soon,
            ];
        });
        $may = static fn (string $right): bool => OfficesInReach::holdsFor($request->user(), $right, $office);
        // Counted is what this reader is told of: whoever does not teach sees the remarks they made themselves.
        $remarks = WorkforceFeedback::query()->where('state', WorkforceFeedback::OPEN)->when(! $may(Permissions::WORKFORCE_TRAIN), static fn (Builder $q): Builder => $q->where('said_by', $request->user()->id));
        $lessons = static fn (string ...$in): int => WorkBehind::among(WorkforceLesson::query(), $request->user())->whereIn('state', $in)->count();

        return response()->json([
            'data' => $rows->all(),
            'meta' => [
                'counts' => [
                    'employees' => $rows->count(), 'never_tried' => $rows->whereNull('trial')->count(), 'due' => $rows->where('is_due', true)->count(), 'under_way' => WorkforceTrial::query()->whereIn('state', [WorkforceTrial::ASKED, WorkforceTrial::RUNNING])->count(),
                    'materials' => WorkforceMaterial::query()->where('state', WorkforceMaterial::APPROVED)->count(), 'materials_to_read' => WorkforceMaterial::query()->whereIn('state', [WorkforceMaterial::DRAFT, WorkforceMaterial::READ])->count(),
                    'exercises' => WorkforceExercise::query()->where('state', WorkforceExercise::APPROVED)->count(), 'feedback_open' => $remarks->count(),
                    'lessons' => $lessons(WorkforceLesson::ADOPTED), 'lessons_open' => $lessons(WorkforceLesson::DRAFT, WorkforceLesson::REVIEWED, WorkforceLesson::PROPOSED),
                ],
                'may' => ['teach' => $may(Permissions::WORKFORCE_TRAIN), 'keep_lessons' => $may(Permissions::WORKFORCE_KNOWLEDGE), 'change_terms' => $may(Permissions::WORKFORCE_STAFF)],
                'today' => $this->answer->today($office),
            ],
        ]);
    }

    /**
     * What counts for the version somebody has to do something about. As long as nothing does, whoever works goes on
     * with what the version in force passed, and that is told with its number.
     */
    private function holds(WorkforceDeployment $one, ?WorkforceDeploymentVersion $asked, bool $wasTried): Trial
    {
        $holds = $asked === null || ! $wasTried ? Trial::never('never_tried') : $this->staff->trial($asked);
        $force = $holds->passed === null && $wasTried && $one->version !== null && $one->version_id !== $asked?->id ? $this->staff->trial($one->version) : null;

        return $force?->passed === null ? $holds : $force;
    }

    /** What the lists of a form are filled from. */
    public function choices(Request $request, WorkforceOffice $office): JsonResponse
    {
        $say = static fn (string $of, array $keys): array => array_map(static fn (string $key): array => AcademyAnswer::say($of, $key), $keys);

        $rights = array_filter(array_keys(Permissions::catalogue()), static fn (string $one): bool => str_contains($one, '.view') && OfficesInReach::holdsFor($request->user(), $one, $office));

        return response()->json(['data' => [
            'rights' => array_map(AcademyAnswer::right(...), array_values($rights)),
            'exercise_kinds' => array_map(static fn (string $key): array => AcademyAnswer::say('kind', $key) + ['may_be_set' => in_array($key, OwnExercises::KINDS, true)], ExerciseKind::names()),
            'states' => $say('state', WorkforceMaterial::STATES), 'feedback_states' => $say('feedback', WorkforceFeedback::STATES), 'lesson_states' => $say('lesson', WorkforceLesson::STATES),
            'places' => $say('place', Point::PLACES), 'material_kinds' => $say('material', WorkforceMaterial::KINDS), 'verdicts' => $say('said', WorkforceFeedback::VERDICTS), 'became' => $say('became', WorkforceFeedback::BECAME), 'causes' => $say('cause', WorkforceLesson::CAUSES),
            'roles' => array_values(array_map(fn ($one): ?array => $this->answer->role($one->key), $this->templates->all())),
        ]]);
    }

    /**
     * What somebody needs in front of them to set an exercise: the books of the invented company the answer is worked out
     * from, and of the skill it is for, what it is asked with and which places of its answer are looked at already.
     */
    public function practice(Request $request, WorkforceOffice $office): JsonResponse
    {
        $asked = $request->validate(['skill' => ['nullable', 'string', 'max:64']]);
        $skill = isset($asked['skill']) ? $this->skills->get($asked['skill'])?->definition() : null;

        if (isset($asked['skill']) && $skill === null) {
            return Refusal::notFound(self::WORDS);
        }

        $places = $skill === null ? [] : array_unique(array_merge(...array_map(static fn (Exercise $one): array => array_map(strval(...), array_keys($one->expects)), Exercises::of($skill->key))));

        return response()->json(['data' => [
            'companies' => $this->books->told(CarbonImmutable::parse($this->answer->today($office)), $office->isOfAGroup()),
            'skill' => $skill === null ? null : $this->answer->skill($skill->key) + ['asks' => $this->books->asks($skill->input), 'places' => array_values(array_map(static fn (string $at): array => ['at' => $at, 'what' => AcademyAnswer::place($at)], $places))],
        ]]);
    }

    /** What an employee is to know, and how it did in each exercise the last time all of them were tried. */
    public function employee(Request $request, WorkforceOffice $office, WorkforceDeployment $deployment): JsonResponse
    {
        $asked = $request->validate(['version_id' => ['nullable', 'integer', 'min:1']]);
        $versions = WorkforceDeploymentVersion::query()->where('deployment_id', $deployment->id)->orderByDesc('number');
        $version = isset($asked['version_id']) ? $versions->whereKey($asked['version_id'])->first() : $versions->first();

        if ($version === null) {
            return Refusal::notFound(self::WORDS);
        }

        $curriculum = $this->curricula->of($version);
        $own = WorkforceTrial::query()->with(['answers', 'deployment.employee', 'version', 'asker:id,name'])->where('version_id', $version->id)->where('digest', $version->digest);
        $whole = (clone $own)->where('is_whole', true)->where('state', WorkforceTrial::ENDED)->orderByDesc('id')->first();
        $under = (clone $own)->whereIn('state', [WorkforceTrial::ASKED, WorkforceTrial::RUNNING])->first();
        $answers = $whole?->answers->keyBy('exercise') ?? collect();

        return response()->json(['data' => [
            'employee' => StaffAnswer::employee($deployment), 'version' => ['id' => (int) $version->id, 'number' => $version->number, 'state' => $version->state],
            'curriculum' => ['added' => $this->steps($curriculum, $answers)] + $this->answer->curriculum($curriculum),
            // What counts for this version, which may be the test of an earlier one that it does not differ from.
            'holds' => $this->answer->holds($this->staff->trial($version)),
            'trial' => $whole === null ? null : $this->answer->trialRow($whole), 'under_way' => $under === null ? null : $this->answer->trialRow($under),
            'skills' => $this->parts($curriculum, $answers, array_map(strval(...), array_column((array) ($version->terms['skills'] ?? []), 'key'))),
            'gates' => $this->items(array_values(array_filter($curriculum->exercises, static fn (Exercise $one): bool => $one->skill === null)), $answers),
            'may' => ['try' => OfficesInReach::holdsFor($request->user(), Permissions::WORKFORCE_TRAIN, $office) && $deployment->state !== WorkforceDeployment::RETIRED && $under === null && $version->digest !== null && ($version->terms['skills'] ?? []) !== []
                && ! in_array($version->state, [WorkforceDeploymentVersion::REFUSED, WorkforceDeploymentVersion::REPLACED], true)],
        ]]);
    }

    /** What a role is tried on before an office added anything. */
    public function role(WorkforceOffice $office, string $role): JsonResponse
    {
        $template = $this->templates->get($role);

        if ($template === null) {
            return Refusal::notFound(self::WORDS);
        }

        $skills = array_map(strval(...), $template->skills);
        $curriculum = $this->curricula->ofRole($role, $skills);

        return response()->json(['data' => [
            'curriculum' => $this->answer->curriculum($curriculum), 'skills' => $this->parts($curriculum, collect(), $skills),
            'gates' => $this->items(array_values(array_filter($curriculum->exercises, static fn (Exercise $one): bool => $one->skill === null)), collect()),
        ]]);
    }

    /**
     * How far it is with what the office added. It is through with one when every exercise of it was right the last
     * time, and with one that has none nobody can say.
     *
     * @param  Collection<string, WorkforceTrialAnswer>  $answers
     * @return list<array<string, mixed>>
     */
    private function steps(Curriculum $curriculum, Collection $answers): array
    {
        $through = [];

        foreach ($curriculum->added as $one) {
            $its = array_filter($curriculum->exercises, static fn (Exercise $its): bool => in_array($its->id, $one['exercises'], true));
            $right = count(array_filter($its, static fn (Exercise $its): bool => ($last = $answers->get($its->key)) !== null && $last->exercise_version === $its->version && $last->state === WorkforceTrialAnswer::RIGHT));
            $through[$one['id']] = ['of' => count($its), 'right' => $right, 'is_through' => $its === [] ? null : $right === count($its)];
        }

        // Named are the papers this reader may open; one that rests on a right they lack is left out by the table itself.
        $papers = WorkforceMaterial::query()->whereKey(array_merge([], ...array_column($curriculum->added, 'materials')))->orderBy('id')->get(['id', 'title', 'needs']);

        // What comes first and is not among what is meant for this employee asks nothing of it.
        return array_map(static fn (array $one): array => $one + $through[$one['id']] + ['papers' => $papers->whereIn('id', $one['materials'])->map(static fn (WorkforceMaterial $its): array => ['id' => (int) $its->id, 'title' => $its->title])->values()->all(), 'waits_for' => array_values(array_filter($one['comes_first'], static fn (int $first): bool => ($through[$first]['is_through'] ?? true) === false))], $curriculum->added);
    }

    /**
     * @param  Collection<string, WorkforceTrialAnswer>  $answers
     * @param  list<string>  $skills
     * @return list<array<string, mixed>>
     */
    private function parts(Curriculum $curriculum, Collection $answers, array $skills): array
    {
        return array_map(fn (string $key): array => ['skill' => $this->answer->skill($key), 'exercises' => $this->items($curriculum->of($key), $answers)], $skills);
    }

    /**
     * @param  list<Exercise>  $these
     * @param  Collection<string, WorkforceTrialAnswer>  $answers
     * @return list<array<string, mixed>>
     */
    private function items(array $these, Collection $answers): array
    {
        return array_map(function (Exercise $one) use ($answers): array {
            $last = $answers->get($one->key);

            return $this->answer->exercise($one) + ['last' => $last === null || $last->exercise_version !== $one->version ? null : ['state' => AcademyAnswer::say('answer', $last->state), 'why' => AcademyAnswer::why($last->why)]];
        }, $these);
    }
}
