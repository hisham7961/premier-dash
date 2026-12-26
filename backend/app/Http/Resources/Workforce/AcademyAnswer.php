<?php

declare(strict_types=1);

namespace App\Http\Resources\Workforce;

use App\Domain\Access\Permissions;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\Academy\Curriculum;
use App\Domain\Workforce\Academy\Exercise;
use App\Domain\Workforce\Academy\Exercises;
use App\Domain\Workforce\Academy\FeedbackDesk;
use App\Domain\Workforce\Academy\LessonDesk;
use App\Domain\Workforce\Academy\Materials;
use App\Domain\Workforce\Academy\OwnCurricula;
use App\Domain\Workforce\Academy\Shelf;
use App\Domain\Workforce\Academy\Trial;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Knowledge\OfficeDay;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Skills\SkillStandings;
use App\Domain\Workforce\Skills\Words;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Http\Support\WorkforceOrderView;
use App\Models\User;
use App\Models\WorkforceCurriculum;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceExercise;
use App\Models\WorkforceFeedback;
use App\Models\WorkforceLesson;
use App\Models\WorkforceMaterial;
use App\Models\WorkforceOffice;
use App\Models\WorkforceTrial;
use App\Models\WorkforceTrialAnswer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** How the academy of an office is told: every key with its words in both languages, and beside a figure where it comes from. */
final readonly class AcademyAnswer
{
    public function __construct(private SkillCatalogue $skills, private TemplateCatalogue $templates, private Materials $materials, private OfficeDay $day) {}

    /** @return array{key: string, en: string, ar: string} */
    public static function say(string $of, string $key): array
    {
        $at = "workforce_academy.words.{$of}.{$key}";
        $said = static fn (string $language): string => is_string($one = __($at, [], $language)) && $one !== $at ? $one : $key;

        return ['key' => $key, 'en' => $said('en'), 'ar' => $said('ar')];
    }

    /** @return array{key: string, en: string, ar: string}|null a reason, in the words of the piece it comes from */
    public static function why(?string $key): ?array
    {
        if ($key === null) {
            return null;
        }

        foreach (['workforce_academy.words.why.', 'workforce_academy.problems.', 'workforce_skills.why.', 'workforce_gov.why.', 'workforce_work.why.', 'workforce_board.why.', 'workforce_base.problems.', 'workforce_board.problems.'] as $in) {
            if (is_string($en = __($in.$key, [], 'en')) && $en !== $in.$key) {
                return ['key' => $key, 'en' => $en, 'ar' => (string) __($in.$key, [], 'ar')];
            }
        }

        return ['key' => $key, 'en' => (string) __('workforce_academy.words.why.not_said', [], 'en'), 'ar' => (string) __('workforce_academy.words.why.not_said', [], 'ar')];
    }

    /** @return array{key: string, name: array{en: string, ar: string}}|null */
    public function skill(?string $key): ?array
    {
        return $key === null ? null : ['key' => $key, 'name' => $this->skills->get($key)?->definition()->names ?? ['en' => $key, 'ar' => $key]];
    }

    /** @return array{key: string, name: array{en: string, ar: string}} */
    public static function right(string $key): array
    {
        $its = SkillStandings::right($key);

        return ['key' => $key, 'name' => ['en' => $its['name'], 'ar' => $its['name_ar']]];
    }

    /** @return array{key: string, name: array{en: string, ar: string}}|null */
    public function role(?string $key): ?array
    {
        return $key === null ? null : ['key' => $key, 'name' => $this->templates->get($key)?->title ?? ['en' => $key, 'ar' => $key]];
    }

    /** @return array<string, mixed> an exercise as it is set, whoever set it */
    public function exercise(Exercise $one): array
    {
        return [
            'key' => $one->key, 'id' => $one->id, 'version' => $one->version, 'kind' => self::say('kind', $one->kind->value), 'skill' => $this->skill($one->skill), 'title' => $one->title, 'reckoning' => $one->reckoning,
            'expects' => array_map(self::expected(...), array_map(strval(...), array_keys($one->expects)), $one->expects), 'is_of_the_office' => $one->id !== null, 'is_a_gate' => $one->skill === null && $one->kind->guards(),
        ];
    }

    /** @return array{at: string, what: array{en: string, ar: string}, is: string, said: array{en: string, ar: string}|null} */
    private static function expected(string $at, string $is): array
    {
        return ['at' => $at, 'what' => self::place($at), 'is' => $is, 'said' => AcademyWords::value($at, $is)];
    }

    /** @return array{en: string, ar: string} a place of a result in words */
    public static function place(string $at): array
    {
        return AcademyWords::place($at);
    }

    /** @return array<string, mixed> */
    public function curriculum(Curriculum $one): array
    {
        return [
            'key' => $one->key, 'role' => $one->key === 'own' ? null : $this->role($one->key), 'version' => $one->version(), 'holds_days' => $one->holdsDays, 'kinds' => array_map(static fn (string $kind): array => self::say('kind', $kind), $one->kinds()),
            'added' => $one->added, 'counts' => ['exercises' => count($one->exercises), 'of_the_office' => count(array_filter($one->exercises, static fn (Exercise $its): bool => $its->id !== null))],
        ];
    }

    /** @return array<string, mixed> */
    public function trialRow(WorkforceTrial $one): array
    {
        $over = $one->holds_until !== null && $one->holds_until->isPast() && ! $one->holds_until->isToday();

        return [
            'id' => (int) $one->id, 'employee' => StaffAnswer::employee($one->deployment), 'version' => $one->version === null ? null : ['id' => (int) $one->version_id, 'number' => $one->version->number],
            'state' => self::say('trial', $one->state), 'is_whole' => $one->is_whole, 'passed' => $one->passed, 'verdict' => self::say('verdict', self::verdict($one)), 'covers' => array_map($this->skill(...), $one->covers),
            'counts' => ['right' => $one->right_count, 'wrong' => $one->wrong_count, 'not_run' => $one->not_run_count], 'why' => self::why($one->why), 'curriculum' => ['key' => $one->curriculum, 'version' => $one->curriculum_version],
            'asked_by' => StaffAnswer::person($one->asker), 'asked_at' => $one->asked_at->toIso8601String(), 'ended_at' => $one->ended_at?->toIso8601String(), 'holds_until' => $one->holds_until?->toDateString(), 'ran_out' => $over,
        ];
    }

    /** @return array<string, mixed> */
    public function trial(WorkforceTrial $one): array
    {
        return $this->trialRow($one) + [
            'skills_not_covered' => $one->state !== WorkforceTrial::ENDED ? [] : array_values(array_map($this->skill(...), array_diff(array_column((array) ($one->version->terms['skills'] ?? []), 'key'), $one->covers))),
            'answers' => $one->answers->map(fn (WorkforceTrialAnswer $its): array => $this->answer($its))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function answer(WorkforceTrialAnswer $one): array
    {
        $known = array_find([...Exercises::of((string) $one->skill), ...Exercises::ofEverybody()], static fn (Exercise $its): bool => $its->key === $one->exercise);
        $own = $one->exercise_id === null ? null : WorkforceExercise::query()->find($one->exercise_id);

        return [
            'exercise' => $one->exercise, 'exercise_id' => $one->exercise_id, 'exercise_version' => $one->exercise_version, 'title' => $known->title ?? ['en' => $own->title ?? $one->exercise, 'ar' => $own->title ?? $one->exercise],
            'reckoning' => $known->reckoning ?? ['en' => $own->reckoning ?? '', 'ar' => $own->reckoning ?? ''], 'kind' => self::say('kind', $one->kind), 'skill' => $this->skill($one->skill), 'state' => self::say('answer', $one->state), 'why' => self::why($one->why),
            'points' => array_map(static fn (array $its): array => ['at' => $its['at'], 'what' => self::place($its['at']), 'expected' => $its['expected'], 'expected_said' => AcademyWords::value($its['at'], $its['expected']), 'got' => $its['got'], 'got_said' => AcademyWords::value($its['at'], $its['got']), 'right' => $its['right']], $one->points), 'took_ms' => $one->took_ms,
        ];
    }

    /**
     * The tests that count for many employees, looked up together before each of them is told.
     *
     * @param  list<int>  $ids
     * @return array<int, WorkforceTrial|null>
     */
    public static function trials(array $ids): array
    {
        return ReadOnce::among('test that counts ', $ids, static fn (array $of): array => WorkforceTrial::query()->with('version')->whereKey($of)->get()->keyBy('id')->all());
    }

    /** What the programmes of a list are made of, looked up together before each of them is told. */
    public static function ahead(Collection $curricula): void
    {
        foreach ([WorkforceExercise::class => 'exercises', WorkforceMaterial::class => 'materials', WorkforceCurriculum::class => 'comes_first'] as $of => $column) {
            ReadOnce::isGoingOn() && self::these($of, $curricula->flatMap(static fn (WorkforceCurriculum $one): array => $one->{$column})->map(intval(...))->all());
        }
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $of
     * @param  list<int>  $ids
     * @return Collection<int, T> in their order, without those that are not there for this reader
     */
    private static function these(string $of, array $ids): Collection
    {
        return collect(ReadOnce::among($of.' of the academy ', array_map(intval(...), $ids), static fn (array $some): array => $of::query()->whereKey($some)->get()->keyBy('id')->all()))->filter()->sortKeys();
    }

    /** @return array<string, mixed> the test that counts for a version, which may be that of an earlier one, and what it lets an employee do */
    public function holds(Trial $holds): array
    {
        $row = $holds->id === null ? null : self::trials([$holds->id])[$holds->id];
        $over = $row?->holds_until !== null && $row->holds_until->isPast() && ! $row->holds_until->isToday();

        return [
            'was_tried' => $holds->passed !== null, 'passed' => $holds->passed, 'covers' => array_map($this->skill(...), $holds->covers), 'why' => self::why($holds->passed === null ? $holds->why : null),
            'trial_id' => $holds->id, 'verdict' => $row === null ? null : self::say('verdict', self::verdict($row)), 'version' => $row?->version === null ? null : ['id' => (int) $row->version_id, 'number' => $row->version->number],
            'holds_until' => $row?->holds_until?->toDateString(), 'ran_out' => $over,
        ];
    }

    /** What a trial lets an employee do, in one word. */
    public static function verdict(WorkforceTrial $one): string
    {
        return match (true) {
            $one->state !== WorkforceTrial::ENDED => $one->state,
            ! $one->is_whole => $one->wrong_count + $one->not_run_count === 0 ? 'some_were_right' : 'some_were_not_right',
            $one->passed === true => 'passed',
            $one->covers !== [] => 'passed_in_part',
            default => 'not_passed',
        };
    }

    /** @return array<string, mixed> */
    public function ownExercise(WorkforceExercise $one, WorkforceOffice $office, User $reader): array
    {
        return $this->made($one, 'exercise', $office, $reader) + [
            'title' => $one->title, 'kind' => self::say('kind', $one->kind), 'skill' => $this->skill($one->skill), 'input' => $one->input, 'asked' => self::asked((array) $one->input), 'reckoning' => $one->reckoning, 'feedback_id' => $one->feedback_id,
            'expects' => array_map(static fn (array $its): array => self::expected((string) $its['at'], (string) $its['is']), $one->expects),
        ];
    }

    /**
     * What an exercise asks its skill with, in words: a month moves with the calendar and is called by where it stands.
     *
     * @param  array<string, mixed>  $input
     * @return list<array{key: string, name: array{en: string, ar: string}, is: string, said: array{en: string, ar: string}|null}>
     */
    private static function asked(array $input): array
    {
        $month = is_string($input['from'] ?? null) ? AcademyWords::month($input['from']) : null;
        $said = $month === null ? [] : [['key' => 'period', 'name' => Words::both('takes.period'), 'is' => (string) $input['from'], 'said' => $month]];

        foreach ($month === null ? $input : array_diff_key($input, ['from' => 1, 'to' => 1]) as $key => $is) {
            $known = is_string($is) && Words::has('called.'.$is) ? Words::called($is) : null;
            $said[] = ['key' => (string) $key, 'name' => match (true) {
                Words::has('takes.'.$key) => Words::both('takes.'.$key), in_array($key, ['from', 'to'], true) => self::pair('asked', (string) $key), default => Words::called((string) $key),
            }, 'is' => is_scalar($is) ? (string) $is : (string) json_encode($is, JSON_UNESCAPED_UNICODE), 'said' => $known];
        }

        return $said;
    }

    /** @return array{en: string, ar: string} */
    private static function pair(string $of, string $key): array
    {
        return array_diff_key(self::say($of, $key), ['key' => 1]);
    }

    /** @return array<string, mixed> */
    public function ownCurriculum(WorkforceCurriculum $one, WorkforceOffice $office, User $reader): array
    {
        return $this->made($one, 'curriculum', $office, $reader) + [
            'title' => ['en' => $one->title_en ?? $one->title_ar, 'ar' => $one->title_ar ?? $one->title_en], 'knows' => $one->knows, 'holds_days' => $one->holds_days,
            'exercises' => self::these(WorkforceExercise::class, $one->exercises)->map(static fn (WorkforceExercise $its): array => ['id' => (int) $its->id, 'title' => $its->title, 'state' => self::say('state', $its->state)])->values()->all(),
            'materials' => self::these(WorkforceMaterial::class, $one->materials)->map(static fn (WorkforceMaterial $its): array => ['id' => (int) $its->id, 'title' => $its->title, 'state' => self::say('state', $its->state)])->values()->all(),
            // Papers that take a right this reader has not: that they are there, and nothing of them.
            'papers_closed_to_you' => count(OwnCurricula::closedPapers($one)),
            'comes_first' => self::these(WorkforceCurriculum::class, $one->comes_first)->map(static fn (WorkforceCurriculum $its): array => ['id' => (int) $its->id, 'title' => ['en' => $its->title_en ?? $its->title_ar, 'ar' => $its->title_ar ?? $its->title_en]])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function material(WorkforceMaterial $one, WorkforceOffice $office, User $reader): array
    {
        return ['standing' => self::say('state', $this->materials->standing($one, $office))] + $this->made($one, 'material', $office, $reader) + [
            'title' => $one->title, 'kind' => self::say('material', $one->kind), 'language' => $one->language, 'needs' => $one->needs, 'needs_said' => array_map(self::right(...), $one->needs), 'has_a_paper' => $one->attachment_id !== null, 'attempts_to_give_orders' => count($one->flags),
            'read_by' => StaffAnswer::person($one->reader), 'read_at' => $one->read_at?->toIso8601String(), 'effective_from' => $one->effective_from?->toDateString(), 'until' => $one->until?->toDateString(), 'knowledge_id' => $one->knowledge_id,
        ];
    }

    /** @return array<string, mixed> */
    public function wholeMaterial(WorkforceMaterial $one, WorkforceOffice $office, User $reader): array
    {
        $proposed = in_array($one->state, [WorkforceMaterial::DRAFT, WorkforceMaterial::READ], true) ? $this->materials->proposed($one) : null;

        return $this->material($one, $office, $reader) + [
            'today' => $this->today($office), 'text' => $one->text, 'proposed' => $proposed === null ? null : ['state' => self::say('reading', $proposed['state']), 'text' => $proposed['text'], 'attempts_to_give_orders' => count($proposed['flags']), 'cut_off' => $proposed['cut_off']],
        ];
    }

    /** @return array<string, mixed> */
    public function feedback(WorkforceFeedback $one, WorkforceOffice $office, User $reader): array
    {
        // Of work about a record that is closed to this reader it is told that something was said, and not what.
        $isKept = $one->order !== null && WorkforceOrderView::closed([$one->order], $reader) !== [];

        return [
            'id' => (int) $one->id, 'lock_version' => $one->lock_version, 'is_kept' => $isKept, 'is_mine' => (int) $one->said_by === (int) $reader->id, 'state' => self::say('feedback', $one->state), 'verdict' => self::say('said', $one->verdict), 'reason' => $isKept ? null : $one->reason, 'right_answer' => $isKept ? null : $one->right_answer, 'step' => $one->step_key,
            'order' => ['id' => (int) $one->order_id, 'title' => $isKept ? null : $one->order?->task?->title], 'result_id' => $one->deliverable_id, 'version_id' => $one->version_id, 'employee' => StaffAnswer::employee($one->deployment),
            'said_by' => StaffAnswer::person($one->sayer), 'said_at' => $one->said_at->toIso8601String(), 'became' => $one->became === null ? null : self::say('became', $one->became), 'review_note' => $isKept ? null : $one->review_note,
            'reviewed_by' => StaffAnswer::person($one->reviewer), 'reviewed_at' => $one->reviewed_at?->toIso8601String(), 'by_one_person' => $one->reviewed_by !== null && $one->reviewed_by === $one->said_by,
            'knowledge_id' => $one->knowledge_id, 'new_version_id' => $one->new_version_id, 'exercise_id' => FeedbackDesk::exerciseOf($one)?->id,
            'may' => ['review' => ! $isKept && $one->state === WorkforceFeedback::OPEN && OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_TRAIN, $office)],
        ];
    }

    /** @return array<string, mixed> */
    public function lesson(WorkforceLesson $one, WorkforceOffice $office, User $reader): array
    {
        $keeps = OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_KNOWLEDGE, $office);
        $amount = static fn (?string $value): ?array => $value === null ? null : ['value' => $value, 'unit' => $one->unit];

        return [
            'id' => (int) $one->id, 'lock_version' => $one->lock_version, 'state' => self::say('lesson', $one->state), 'title' => $one->title, 'language' => $one->language, 'order_id' => $one->order_id, 'result_id' => $one->deliverable_id,
            'decision_id' => $one->decision_id, 'employee' => StaffAnswer::employee($one->deployment), 'department' => $one->department_id === null ? null : self::department($one->department_id),
            'recommended' => $one->recommended, 'assumed' => $one->assumed, 'decided' => $one->decided, 'decided_on' => $one->decided_on?->toDateString(), 'measure' => $one->measure, 'before' => $amount($one->before), 'forecast' => $amount($one->forecast),
            'observed' => $amount($one->observed), 'observed_on' => $one->observed_on?->toDateString(), 'difference' => $amount(LessonDesk::difference($one)), 'came_of_it' => $one->source['said'] ?? null, 'measured_by_the_board' => ($one->source['kind'] ?? null) === 'strategy_outcome',
            'cause' => $one->cause === null ? null : self::say('cause', $one->cause), 'cause_note' => $one->cause_note, 'better' => $one->better, 'made_by' => StaffAnswer::person($one->maker), 'reviewed_by' => StaffAnswer::person($one->reviewer),
            'reviewed_at' => $one->reviewed_at?->toIso8601String(), 'approval_id' => $one->approval_id, 'settled_by' => StaffAnswer::person($one->settler), 'settled_at' => $one->settled_at?->toIso8601String(), 'settled_note' => $one->settled_note, 'knowledge_id' => $one->knowledge_id,
            'may' => [
                'change' => $keeps && in_array($one->state, [WorkforceLesson::DRAFT, WorkforceLesson::REVIEWED], true), 'review' => $keeps && in_array($one->state, [WorkforceLesson::DRAFT, WorkforceLesson::REVIEWED], true),
                'propose' => $keeps && $one->state === WorkforceLesson::REVIEWED, 'end' => $keeps && ! in_array($one->state, [WorkforceLesson::ENDED, WorkforceLesson::REFUSED], true), 'offer_to_all' => $keeps && $one->state === WorkforceLesson::ADOPTED,
            ],
        ];
    }

    /** @return array{id: int, name: string|null, name_ar: string|null} */
    private static function department(int $id): array
    {
        // There are few of them, and a list names them again and again.
        $one = ReadOnce::of('departments of the academy', static fn (): Collection => WorkforceDepartment::query()->get()->keyBy('id'))->get($id);

        return ['id' => $id, 'name' => $one?->name_en, 'name_ar' => $one?->name_ar];
    }

    /** @return array<string, mixed> what materials, exercises and curricula have in common */
    private function made(WorkforceMaterial|WorkforceExercise|WorkforceCurriculum $one, string $what, WorkforceOffice $office, User $reader): array
    {
        $teaches = OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_TRAIN, $office);
        $isReady = $teaches && $one->state === ($what === 'material' ? 'read' : 'draft');
        $waits = $isReady && Shelf::waitsForAnother($one, $reader);

        return [
            'id' => (int) $one->id, 'lock_version' => $one->lock_version, 'version' => $one->version, 'replaces_id' => $one->replaces_id, 'state' => self::say('state', $one->state),
            'for' => ['department' => $one->department_id === null ? null : self::department($one->department_id), 'role' => $this->role($one->role), 'employee' => StaffAnswer::employee($one->deployment)],
            'made_by' => StaffAnswer::person($one->maker), 'created_at' => $one->created_at?->toIso8601String(), 'approved_by' => StaffAnswer::person($one->approver), 'approved_at' => $one->approved_at?->toIso8601String(),
            'by_one_person' => $one->approved_by !== null && $one->approved_by === $one->made_by, 'waits_for_another' => $waits, 'ended_at' => $one->ended_at?->toIso8601String(), 'ended_why' => $one->ended_why,
            'may' => [
                'change' => $teaches && $one->state === 'draft', 'approve' => $isReady && ! $waits, 'end' => $teaches && $one->state !== 'ended', 'replace' => $teaches && $one->state === 'approved',
                ...($what === 'material' ? ['read' => $teaches && in_array($one->state, ['draft', 'read'], true)] : []),
            ],
        ];
    }

    public function today(WorkforceOffice $office): string
    {
        return $this->day->of($office);
    }
}
