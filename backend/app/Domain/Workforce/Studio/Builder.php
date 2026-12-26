<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Studio;

use App\Domain\Support\CanonicalJson;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Contracts\Trials;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Rhythm\TriggerCatalogue;
use App\Domain\Workforce\Skills\SkillDesk;
use App\Domain\Workforce\Staff\EmployeeDraft;
use App\Domain\Workforce\Staff\OnlyForeseen;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Domain\Workforce\Staff\StaffMoves;
use App\Domain\Workforce\Staff\StaffPlaces;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Domain\Workforce\Staff\Terms;
use App\Models\User;
use App\Models\WorkforceDeployment as D;
use App\Models\WorkforceDeploymentVersion as V;
use App\Models\WorkforceOffice;
use App\Models\WorkforceTemplate;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * An employee as it is written down, step by step: what is said in each, what it began from, what is still missing and
 * what is worth a thought before the next stage. It writes nothing. Every word is written by {@see StaffDesk}, and what
 * stands in the way of a stage is what the desk itself would say.
 */
final readonly class Builder
{
    public function __construct(private StaffDesk $desk, private SkillCatalogue $skills, private Approvers $approvers, private Trials $trials) {}

    /** @return array<string, mixed> */
    public function of(V $version, WorkforceOffice $office, User $reader): array
    {
        $row = $version->deployment()->with(['employee', 'version', 'department'])->firstOrFail();
        $terms = Terms::whole($version->terms);
        $its = $this->beganWith($row);
        $began = Terms::whole($its);
        $isFromNothing = $its === [];
        $here = RolesHere::in($office, $reader)->of($row->employee->template_key, array_column($terms['skills'], 'key'));
        $missing = $this->ofEachStep($version->state === V::DRAFT ? $this->desk->missing($version) : []);
        $thoughts = $this->thoughts($version, $row, $terms, $here);
        $field = $this->approvers->fieldOf($version);
        $reads = Comparison::readsInstructions($office, $reader);
        $place = array_replace($row->only(StaffPlaces::KEYS), ['from_on' => $row->from_on?->toDateString(), 'until_on' => $row->until_on?->toDateString()]);

        return [
            'steps' => array_map(static function (string $step) use ($isFromNothing, $row, $terms, $began, $missing, $thoughts, $place, $reads): array {
                $said = array_intersect_key($terms, array_flip(Steps::terms($step)));
                $before = array_intersect_key($began, array_flip(Steps::terms($step)));

                if (! $reads && array_key_exists('instructions', $said)) {
                    [$said['instructions'], $before['instructions']] = [null, null];
                }

                $lacks = $missing[$step] ?? [];
                $isOnlyUsual = CanonicalJson::encode($said) === CanonicalJson::encode($before);

                return [
                    'key' => $step, 'state' => match (true) {
                        $lacks !== [] => 'missing',
                        // One written from nothing began with no role and no other employee: what stands there is what everybody new has.
                        $said !== [] && $isOnlyUsual => $isFromNothing ? 'as_usual' : 'as_it_began',
                        default => 'said',
                    },
                    'terms' => (object) $said, 'began_with' => (object) $before,
                    'words' => (object) match ($step) {
                        'who' => $row->employee->only(Steps::words($step)),
                        'where' => $place,
                        default => [],
                    },
                    'missing' => $lacks, 'thoughts' => $thoughts[$step] ?? [],
                ];
            }, Steps::all()),
            'next' => $this->next($version, $row, $office, $reader),
            'way' => $this->way($version, $row),
            'role' => $here, 'approved_by' => ['field' => $field, 'named' => $field === null ? [] : $this->approvers->whoCan($office, $field)],
            'has_instructions' => $terms['instructions'] !== null, 'kept_from_you' => $terms['instructions'] !== null && ! $reads,
        ];
    }

    /**
     * How somebody new would begin, before anybody is made: the very draft that would be written, written and taken back.
     * The name may be taken by then, and is asked for again.
     *
     * @param  Closure(V, D): array<string, mixed>  $tell
     * @return array{0: array<string, mixed>|null, 1: list<string>}
     */
    public function beginning(WorkforceOffice $office, EmployeeDraft $draft, User $by, Closure $tell): array
    {
        [$told, $problems] = [null, []];

        try {
            DB::transaction(function () use ($office, $draft, $by, $tell, &$told, &$problems): void {
                [$row, $problems] = $this->desk->draft($office, $draft, $by);
                $told = $row === null ? null : $tell($row->versions()->firstOrFail(), $row);

                throw new OnlyForeseen;
            });
        } catch (OnlyForeseen) {
            // It never happened.
        }

        return [$told, $problems];
    }

    /**
     * What it began from says today, for whoever wants to see what was changed since.
     *
     * @return array<string, mixed>
     */
    private function beganWith(D $row): array
    {
        $from = $row->begun_from;
        $template = ($from['what'] ?? null) === 'template' ? WorkforceTemplate::query()->find($from['id']) : null;
        $copied = ($from['what'] ?? null) === 'copy' ? V::query()->where(['deployment_id' => $from['id'], 'number' => $from['version']])->first() : null;

        return match (true) {
            $template !== null => Templates::termsOf($template, (int) $from['version']),
            $copied !== null => Templates::withoutPeople($copied->terms),
            default => TemplateCatalogue::get($row->employee->template_key)?->terms() ?? [],
        };
    }

    /**
     * What stops nobody and is better known before somebody else reads it.
     *
     * @param  array<string, mixed>  $terms
     * @param  array<string, mixed>  $here
     * @return array<string, list<string>> by step
     */
    private function thoughts(V $version, D $row, array $terms, array $here): array
    {
        $skills = array_filter(array_map(fn (array $one) => $this->skills->get($one['key']), $terms['skills']));
        $is = array_map(static fn (Skill $one) => $one->definition(), $skills);
        $asked = array_values(array_unique(array_merge(...[[], ...array_map(SkillDesk::takes(...), array_values($skills))])));
        $isPaid = array_any($is, static fn ($one): bool => $one->cost !== 'none');
        $hasMoney = array_filter([$terms['budget']['run'], $terms['budget']['day'], $terms['budget']['month']], static fn (?string $one): bool => $one !== null) !== [];

        return $this->ofEachStep(array_keys(array_filter([
            'does_not_fit_what_the_company_does' => $here['fits'] === false,
            'nobody_said_what_the_company_does' => $here['fits'] === null && $row->employee->template_key !== null,
            'what_it_needs_is_not_there' => array_any($here['needs'], static fn (array $one): bool => $one['there'] === false),
            'skills_are_not_ready' => $here['skills']['not_ready'] !== [],
            'skills_read_beyond_its_ceiling' => array_diff($asked, $terms['permissions']) !== [],
            'paid_skills_without_money' => $isPaid && ! $hasMoney,
            'no_result_is_named' => $terms['results'] === [],
            'goals_without_a_measure' => $terms['goals'] !== [] && array_all($terms['goals'], static fn (array $one): bool => $one['measure'] === null),
            'governs_who_approves_this_level' => $terms['level'] >= Terms::BEGINS_FROM,
            'may_begin_nothing_named' => $terms['level'] >= Terms::BEGINS_FROM && $terms['may_begin'] === [],
            'hears_of_what_it_has_no_work_for' => array_any($terms['triggers'], static fn (string $one): bool => TriggerCatalogue::isKnown($one) && TriggerCatalogue::workFor($one, array_column($terms['skills'], 'key')) === null),
            'approved_in_its_field' => $this->approvers->fieldOf($version) !== null,
        ])), 'workforce_studio.thoughts', self::STEP_OF_A_THOUGHT);
    }

    private const STEP_OF_A_THOUGHT = [
        'does_not_fit_what_the_company_does' => 'where', 'nobody_said_what_the_company_does' => 'where', 'what_it_needs_is_not_there' => 'skills', 'skills_are_not_ready' => 'skills', 'skills_read_beyond_its_ceiling' => 'skills',
        'paid_skills_without_money' => 'costs', 'no_result_is_named' => 'results', 'goals_without_a_measure' => 'duties', 'governs_who_approves_this_level' => 'level', 'may_begin_nothing_named' => 'level', 'hears_of_what_it_has_no_work_for' => 'rhythm', 'approved_in_its_field' => 'who',
    ];

    /**
     * @param  list<string>  $keys
     * @param  array<string, string>  $steps
     * @return array<string, list<array{key: string, said: string, said_ar: string}>>
     */
    private function ofEachStep(array $keys, string $words = 'workforce_staff.problems', array $steps = []): array
    {
        $said = [];

        foreach ($keys as $key) {
            $said[$steps[$key] ?? Steps::ofProblem($key)][] = ['key' => $key, 'said' => (string) __($words.'.'.$key, [], 'en'), 'said_ar' => (string) __($words.'.'.$key, [], 'ar')];
        }

        return $said;
    }

    /**
     * The next stage, who may give it, and what stands in its way. Null where a version is done.
     *
     * @return array{to: string, of: string, takes: list<array{key: string, name: string, name_ar: string}>, you_may: bool, in_the_way: list<string>}|null
     */
    public function next(V $version, D $row, WorkforceOffice $office, User $reader): ?array
    {
        $begins = $version->state === V::APPROVED && (int) $row->version_id === (int) $version->id && $row->state === D::APPROVED;
        $to = $begins ? ($this->desk->trial($version)->passed === false ? D::LIMITED : D::ACTIVE) : (StaffMoves::OF_A_VERSION[$version->state][0] ?? null);

        if ($to === null || $row->state === D::RETIRED) {
            return null;
        }

        $takes = StaffMoves::takes($begins ? D::APPROVED : $version->state, $to);

        return [
            'to' => $to, 'of' => $begins ? 'employee' : 'version', 'takes' => $takes,
            'you_may' => array_any($takes, static fn (string $one): bool => OfficesInReach::holdsFor($reader, $one, $office)),
            'in_the_way' => match (true) {
                $begins => $this->desk->wouldChange($row, 'move', ['to' => $to], $reader)->problems,
                $to === V::TESTING => $this->desk->missing($version),
                $to === V::IN_REVIEW => match ($this->desk->trial($version)->passed) {
                    null => ['not_tested'],
                    false => $this->desk->trial($version)->covers === [] ? ['tests_not_passed'] : [],
                    true => [],
                },
                default => $this->desk->whyNotToBeApproved($version, $office, $reader, $version->digest === null ? null : trim($version->digest)),
            },
        ];
    }

    /**
     * How far a version has come, from what is on record and from nothing else.
     *
     * @return list<array{key: string, done: bool, at: string|null}>
     */
    private function way(V $version, D $row): array
    {
        $trial = $this->desk->trial($version);
        $isPast = in_array($version->state, [V::APPROVED, V::REPLACED], true);
        $tried = $this->trials->last($version);
        // A test before it was handed in is of words that may still change.

        return [
            ['key' => 'written', 'done' => $version->state !== V::DRAFT, 'at' => $version->created_at?->toIso8601String()],
            ['key' => 'tested', 'done' => $version->state !== V::DRAFT && $trial->passed !== null, 'at' => ($tried->at ?? $trial->at)?->format(DATE_ATOM)],
            ['key' => 'reviewed', 'done' => $isPast, 'at' => null],
            ['key' => 'approved', 'done' => $isPast, 'at' => $version->approved_at?->toIso8601String()],
            ['key' => 'at_work', 'done' => $version->effective_at !== null, 'at' => $version->effective_at?->toIso8601String()],
        ];
    }
}
