<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Rhythm;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Schedules;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Domain\Workforce\Staff\Terms;
use App\Domain\Workforce\Work\Methods;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceOffice;
use App\Models\WorkforceSchedule;
use Closure;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The writer of schedules. Those a version names begin and end with it; the others are set by a person, and a proposal
 * of an employee or of the platform does nothing until a person turns it on. What comes of a time that is due is
 * written by {@see ScheduleTurns}.
 */
final readonly class ScheduleBook implements Schedules
{
    public const CHANGED = 'changed_meanwhile';

    /** What a person may say of one, beside whom it is for. @var list<string> */
    public const SAYS = ['names', 'purpose', 'every', 'at', 'on_day', 'from_on', 'skill_key', 'method_key', 'input', 'priority'];

    public function __construct(private OfficeHours $hours, private OfficeTrail $trail, private SkillCatalogue $skills) {}

    public function follow(WorkforceDeploymentVersion $version): void
    {
        $office = WorkforceOffice::query()->whateverTheOffice()->with('members')->findOrFail($version->office_id);
        $who = WorkforceDeployment::query()->whateverTheOffice()->findOrFail($version->deployment_id);
        $terms = Terms::read($version->terms);
        $said = $terms->level < 2 ? [] : array_column($terms->schedules, null, 'key');
        $there = WorkforceSchedule::query()->whateverTheOffice()->where('deployment_id', $who->id)->whereNotNull('key')->where('state', '<>', WorkforceSchedule::ENDED)->get()->keyBy('key');

        foreach ($there as $key => $one) {
            if (! isset($said[$key])) {
                $this->end($one, 'the_terms_no_longer_name_it');
            }
        }

        foreach ($said as $key => $is) {
            $one = $there[$key] ?? new WorkforceSchedule(['office_id' => $office->id, 'deployment_id' => $who->id, 'key' => $key, 'state_at' => now()]);
            $one->version_id = $version->id;

            // Said as before: the hour a person set meanwhile stays. The order of the words is nothing.
            if (! $one->exists || $one->said != $is) {
                $one->fill(['said' => $is, 'names' => $this->called($is['skill'], $key), 'every' => $is['every'], 'at' => $is['at'], 'on_day' => $is['on'], 'skill_key' => $is['skill']]);
                $this->reckon($one, $office);
            }

            $one->save();
        }
    }

    public function next(WorkforceDeployment $deployment): ?DateTimeImmutable
    {
        return WorkforceSchedule::query()->where('deployment_id', $deployment->id)->inForce()->orderBy('next_at')->first()?->next_at?->toDateTimeImmutable();
    }

    /**
     * @param  array<string, mixed>  $says  keys of {@see self::SAYS}
     * @return array{0: WorkforceSchedule|null, 1: list<string>}
     */
    public function add(WorkforceOffice $office, ?WorkforceDeployment $who, array $says, User $by): array
    {
        $one = new WorkforceSchedule(['office_id' => $office->id, 'does' => $who === null ? WorkforceSchedule::DAY_END : WorkforceSchedule::WORK, 'deployment_id' => $who?->id, 'on_behalf_of' => $by->id, 'created_by' => $by->id, 'state' => WorkforceSchedule::ON, 'state_at' => now()] + $says);
        $problems = [...$this->whyNotBy($office, $by), ...$this->whyNot($one, $office)];

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($one, $office, $by): array {
            WorkforceOffice::query()->whereKey($office->id)->lockForUpdate()->first();

            if (WorkforceSchedule::query()->where('office_id', $office->id)->where('state', '<>', WorkforceSchedule::ENDED)->count() >= (int) config('premier.workforce.schedules.of_an_office')) {
                return [null, ['too_many_schedules']];
            }

            if ($one->does === WorkforceSchedule::DAY_END && WorkforceSchedule::query()->where(['office_id' => $office->id, 'does' => WorkforceSchedule::DAY_END, 'on_behalf_of' => $by->id])->where('state', '<>', WorkforceSchedule::ENDED)->exists()) {
                return [null, ['it_stands_already']];
            }

            $this->reckon($one, $office)->save();
            $this->onTheTrail('workforce.schedule.set', $one, $office, $by);

            return [$one->refresh(), []];
        });
    }

    /** By an employee, in the course of its work. It waits for a person. */
    public function propose(ActingFor $acting, array $says): WorkforceSchedule
    {
        $one = new WorkforceSchedule($says + [
            'office_id' => $acting->office->id, 'deployment_id' => $acting->deployment?->id, 'does' => WorkforceSchedule::WORK, 'on_behalf_of' => $acting->user->id, 'proposed_by' => $acting->deployment?->id,
            'state' => WorkforceSchedule::PROPOSED, 'state_at' => now(),
        ]);
        $one->fill(['zone' => $this->hours->of($acting->office)['zone'], 'next_at' => null])->save();

        return $one->refresh();
    }

    /**
     * @param  array<string, mixed>  $says
     * @return list<string>
     */
    public function change(WorkforceSchedule $schedule, WorkforceOffice $office, array $says, User $by, int $seen): array
    {
        return $this->act($schedule, $office, $by, $seen, function (WorkforceSchedule $one) use ($says, $office, $by): array {
            // Of what the terms name, the time is for whoever keeps the hours. What is done is for whoever approves the terms.
            if ($one->version_id !== null && array_diff(array_keys($says), ['at', 'on_day', 'every', 'from_on']) !== []) {
                return ['the_terms_say_what_it_does'];
            }

            if ($one->state === WorkforceSchedule::ENDED) {
                return ['it_has_ended'];
            }

            $before = $one->only(['every', 'at', 'on_day']);
            $one->fill($says);
            // Whoever says what is done has it done for themselves, and never with the rights of whoever set it first.
            $one->version_id === null && array_diff(array_keys($says), ['at', 'on_day', 'every', 'from_on', 'names']) !== [] && $one->on_behalf_of = (int) $by->id;
            $problems = $this->whyNot($one, $office);

            if ($problems !== []) {
                return $problems;
            }

            $one->state === WorkforceSchedule::ON && $this->reckon($one, $office);
            $one->save();
            $this->onTheTrail('workforce.schedule.changed', $one, $office, $by, $before);

            return [];
        });
    }

    /** A proposal, or one that stopped, goes on for whoever turns it on. @return list<string> */
    public function turnOn(WorkforceSchedule $schedule, WorkforceOffice $office, User $by, int $seen): array
    {
        return $this->act($schedule, $office, $by, $seen, function (WorkforceSchedule $one) use ($office, $by): array {
            if (! in_array($one->state, [WorkforceSchedule::PROPOSED, WorkforceSchedule::STOPPED], true)) {
                return [$one->state === WorkforceSchedule::ON ? 'it_is_on_already' : 'it_has_ended'];
            }

            $one->version_id === null && $one->on_behalf_of = (int) $by->id;
            $problems = $this->whyNot($one, $office);

            if ($problems === []) {
                $one->fill(['state' => WorkforceSchedule::ON, 'state_why' => null, 'state_at' => now(), 'created_by' => $one->created_by ?? ($one->version_id === null ? $by->id : null), 'missed_in_a_row' => 0]);
                $this->reckon($one, $office)->save();
                $this->onTheTrail('workforce.schedule.turned_on', $one, $office, $by);
            }

            return $problems;
        });
    }

    /** @return list<string> */
    public function endByHand(WorkforceSchedule $schedule, WorkforceOffice $office, User $by, int $seen): array
    {
        return $this->act($schedule, $office, $by, $seen, function (WorkforceSchedule $one) use ($office, $by): array {
            if ($one->state === WorkforceSchedule::ENDED) {
                return ['it_has_ended'];
            }

            if ($one->version_id !== null) {
                return ['the_terms_say_that_it_does'];
            }

            $this->end($one, 'ended_by_a_person');
            $this->onTheTrail('workforce.schedule.ended', $one, $office, $by);

            return [];
        });
    }

    public function end(WorkforceSchedule $one, string $why, string $state = WorkforceSchedule::ENDED): void
    {
        $one->fill(['state' => $state, 'state_why' => $why, 'state_at' => now(), 'next_at' => null, 'waits_why' => null, 'lock_version' => $one->lock_version + 1])->save();
    }

    /** What it is called where nobody gave it a name. @return array{en: string, ar: string} */
    public function called(?string $skill, ?string $method = null): array
    {
        return ($method === null ? null : Methods::all()[$method] ?? null)?->names ?? ($skill === null ? null : $this->skills->get($skill)?->definition()->names)
            ?? ['en' => (string) __('workforce_ops.usual_work', [], 'en'), 'ar' => (string) __('workforce_ops.usual_work', [], 'ar')];
    }

    private function reckon(WorkforceSchedule $one, WorkforceOffice $office): WorkforceSchedule
    {
        $cadence = $this->hours->cadence($one, $office);

        return $one->fill(['zone' => $cadence->zone, 'waits_why' => null] + ($one->state === WorkforceSchedule::ON ? ['next_at' => $cadence->after(now())] : []));
    }

    /** @return list<string> */
    private function whyNotBy(WorkforceOffice $office, User $by): array
    {
        return OfficesInReach::holdsFor($by, Permissions::WORKFORCE_SCHEDULE, $office) ? [] : ['not_permitted'];
    }

    /** What is wrong with it as it stands. Its rights are asked again at each of its times. @return list<string> */
    private function whyNot(WorkforceSchedule $one, WorkforceOffice $office): array
    {
        $isADay = match ($one->every) {
            'day', 'workday' => $one->on_day === null,
            'week' => $one->on_day >= 1 && $one->on_day <= 7,
            default => $one->on_day >= 1 && $one->on_day <= 28,
        };
        $problems = $isADay ? [] : ['say_on_which_day'];

        if ($one->does === WorkforceSchedule::DAY_END) {
            return $one->every === 'day' || $one->every === 'workday' ? $problems : [...$problems, 'a_day_ends_every_day'];
        }

        $who = WorkforceDeployment::query()->with('version')->find($one->deployment_id);
        $terms = $who?->version === null ? null : Terms::read($who->version->terms);

        if ($terms === null || $who->state === WorkforceDeployment::RETIRED) {
            return [...$problems, 'employee_not_there'];
        }

        $needs = $one->method_key !== null ? (Methods::all()[$one->method_key] ?? null)?->needs() : array_filter([$one->skill_key]);

        return [...$problems, ...array_keys(array_filter([
            'level_too_low' => $terms->level < 2,
            'work_not_known' => $needs === null || ($needs === [] && $one->method_key === null && trim((string) ($one->input['question'] ?? '')) === '' && $one->version_id === null),
            'not_among_its_skills' => $needs !== null && array_diff($needs, array_keys($terms->skills)) !== [],
            'not_yours_to_give' => $one->on_behalf_of !== null && (($for = OfficesInReach::person($one->on_behalf_of, (int) $office->id)) === null || ! OfficesInReach::holdsFor($for, Permissions::WORKFORCE_ASSIGN, $office)),
        ]))];
    }

    /** @param  Closure(WorkforceSchedule): list<string>  $act  @return list<string> */
    private function act(WorkforceSchedule $schedule, WorkforceOffice $office, User $by, int $seen, Closure $act): array
    {
        $problems = $this->whyNotBy($office, $by);

        return $problems !== [] ? $problems : DB::transaction(static function () use ($schedule, $seen, $act): array {
            $now = WorkforceSchedule::query()->whereKey($schedule->id)->lockForUpdate()->firstOrFail();

            if ($now->lock_version !== $seen) {
                return [self::CHANGED];
            }

            $problems = $act($now);

            if ($problems === []) {
                $now->lock_version === $seen && $now->fill(['lock_version' => $seen + 1])->save();
                $schedule->setRawAttributes($now->getAttributes(), true);
            }

            return $problems;
        });
    }

    /** @param  array<string, mixed>  $before */
    private function onTheTrail(string $act, WorkforceSchedule $one, WorkforceOffice $office, User $by, array $before = []): void
    {
        $this->trail->write($act, $office, $one, $by, ['every' => ['before' => $before['every'] ?? null, 'after' => $one->every], 'at' => ['before' => $before['at'] ?? null, 'after' => $one->at], 'employee' => $one->deployment_id]);
    }
}
