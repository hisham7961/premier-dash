<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy;

use App\Domain\Access\Permissions;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\Academy\Place\PlaceIsNotThere;
use App\Domain\Workforce\Academy\Place\PlaceOfPractice;
use App\Domain\Workforce\Academy\Place\Practice;
use App\Domain\Workforce\Academy\Place\TakenBack;
use App\Domain\Workforce\Contracts\Trials;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Jobs\Workforce\TryAnEmployee;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceOffice;
use App\Models\WorkforceTrial;
use App\Models\WorkforceTrialAnswer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Tries an employee, and keeps what came of it. The exercises are worked in an office that was made up for them and
 * is gone afterwards; what stays is this row and one line for each exercise, which nobody can change.
 */
final readonly class TrialDesk implements Trials
{
    /** After this long nobody is at it any more. */
    public const LOST_AFTER_MINUTES = 30;

    public function __construct(private OfficeContext $offices, private Curricula $curricula, private PlaceOfPractice $place, private Examiner $examiner, private OfficeTrail $trail) {}

    /**
     * Asks for a trial that somebody else carries out. Whoever asks while one is under way is given that one.
     *
     * @param  list<int>  $exercises
     * @return array{0: WorkforceTrial|null, 1: list<string>}
     */
    public function ask(WorkforceDeploymentVersion $version, array $exercises, User $by, ?int $feedback = null): array
    {
        [$row, $problems, $isNew] = $this->book($version, $exercises, $by, $feedback);
        $row !== null && $isNew && TryAnEmployee::dispatch((int) $row->id);

        return [$row, $problems];
    }

    public function run(WorkforceDeploymentVersion $version, array $exercises, User $by): Trial
    {
        [$row, $problems] = $this->book($version, $exercises, $by, null);

        if ($row === null) {
            return Trial::never($problems[0] ?? 'trials_are_not_there');
        }

        $this->carry((int) $row->id);

        return $this->offices->upkeep(static fn (): Trial => self::told(WorkforceTrial::query()->with('answers')->findOrFail($row->id)));
    }

    public function last(WorkforceDeploymentVersion $version): Trial
    {
        return $this->offices->upkeep(function () use ($version): Trial {
            $row = self::whole([(int) $version->id])[(int) $version->id][$version->digest] ?? null;

            if ($row === null) {
                return Trial::never('never_tried');
            }

            // Who works keeps what it passed, and is told to be tried again. Who is to begin has to have passed what is asked today.
            if (in_array($version->state, [WorkforceDeploymentVersion::APPROVED, WorkforceDeploymentVersion::REPLACED], true)) {
                return self::told($row);
            }

            return match (true) {
                $row->holds_until !== null && $row->holds_until->isPast() && ! $row->holds_until->isToday() => Trial::never('trial_ran_out'),
                $row->curriculum_version !== $this->curricula->of($version)->version() => Trial::never('curriculum_changed'),
                default => self::told($row),
            };
        });
    }

    /** Works a trial that was asked for, from the first exercise to the last. Another that is at it, or an end, is left alone. */
    public function carry(int $trial): void
    {
        $found = $this->offices->upkeep(static function () use ($trial): ?array {
            $mine = WorkforceTrial::query()->whereKey($trial)->where('state', WorkforceTrial::ASKED)->update(['state' => WorkforceTrial::RUNNING, 'began_at' => now()]);

            return $mine === 0 ? null : [$row = WorkforceTrial::query()->findOrFail($trial), WorkforceDeploymentVersion::query()->findOrFail($row->version_id), $row->office()->firstOrFail()];
        });

        if ($found === null) {
            return;
        }

        [$row, $version, $office] = $found;

        if (($why = $this->whyNoMore($row)) !== null) {
            $this->gaveUp($trial, $why);

            return;
        }

        try {
            $curriculum = $this->offices->upkeep(fn (): Curriculum => $this->curricula->of($version), $office);
            $exercises = $row->is_whole ? $curriculum->exercises : array_values(array_filter($curriculum->exercises, static fn (Exercise $one): bool => in_array($one->id, $row->asked, true)));
            $answers = $this->place->with($version->terms, $office->isOfAGroup(), fn (Practice $at, TakenBack $back): array => $this->examiner->examine($exercises, $at, $back));
        } catch (Throwable $broken) {
            $broken instanceof PlaceIsNotThere || report($broken);
            $this->gaveUp($trial, $broken instanceof PlaceIsNotThere ? $broken->why : 'trial_broke');

            return;
        }

        // It took a while. What came of it counts only where it could still be asked for.
        ($why = $this->whyNoMore($row)) === null ? $this->offices->upkeep(fn (): mixed => $this->end($row, $version, $curriculum, $answers), $office) : $this->gaveUp($trial, $why);
    }

    /** Whether whoever asked for it still may, the office is on, and there is still somebody to be tried. Read anew each time. */
    private function whyNoMore(WorkforceTrial $row): ?string
    {
        return $this->offices->upkeep(static function () use ($row): ?string {
            $by = User::query()->find($row->asked_by);
            $closed = $by === null ? OfficesInReach::NOT_THERE : OfficesInReach::whyNot($by, (int) $row->office_id);

            return match (true) {
                $closed === OfficesInReach::OFF => $closed,
                $closed !== null, ! OfficesInReach::holdsFor($by, Permissions::WORKFORCE_TRAIN, WorkforceOffice::query()->findOrFail($row->office_id)) => 'whoever_asked_may_not_any_more',
                WorkforceDeployment::query()->whereKey($row->deployment_id)->value('state') === WorkforceDeployment::RETIRED => 'retired',
                in_array(WorkforceDeploymentVersion::query()->whereKey($row->version_id)->value('state'), [WorkforceDeploymentVersion::REFUSED, WorkforceDeploymentVersion::REPLACED], true) => 'version_is_over',
                default => null,
            };
        });
    }

    /** It was not run, whatever the reason, and says nothing of the employee: what an earlier one said still counts. */
    public function gaveUp(int $trial, string $why): void
    {
        $this->offices->upkeep(static fn (): int => WorkforceTrial::query()->whereKey($trial)->whereIn('state', [WorkforceTrial::ASKED, WorkforceTrial::RUNNING])
            ->update(['state' => WorkforceTrial::NOT_RUN, 'why' => $why, 'ended_at' => now()]));
    }

    /** Those nobody is at any more. */
    public function letGo(): int
    {
        return $this->offices->upkeep(static fn (): int => WorkforceTrial::query()->whereIn('state', [WorkforceTrial::ASKED, WorkforceTrial::RUNNING])
            ->whereRaw('coalesce(began_at, asked_at) < ?', [now()->subMinutes(self::LOST_AFTER_MINUTES)->toIso8601String()])
            ->update(['state' => WorkforceTrial::NOT_RUN, 'why' => 'the_worker_stopped', 'ended_at' => now()]));
    }

    /**
     * @param  list<int>  $exercises
     * @return array{0: WorkforceTrial|null, 1: list<string>, 2: bool}
     */
    private function book(WorkforceDeploymentVersion $version, array $exercises, User $by, ?int $feedback): array
    {
        $this->letGo();

        return $this->offices->upkeep(function () use ($version, $exercises, $by, $feedback): array {
            $office = $version->office()->firstOrFail();

            if (! OfficesInReach::holdsFor($by, Permissions::WORKFORCE_TRAIN, $office)) {
                return [null, ['not_permitted'], false];
            }

            $deployment = WorkforceDeployment::query()->findOrFail($version->deployment_id);
            $curriculum = $this->curricula->of($version);
            $problems = array_keys(array_filter([
                'retired' => $deployment->state === WorkforceDeployment::RETIRED,
                'version_is_over' => in_array($version->state, [WorkforceDeploymentVersion::REFUSED, WorkforceDeploymentVersion::REPLACED], true),
                // Only words that nobody writes in any more can be tried: what is tried is what is approved.
                'hand_it_in_first' => $version->digest === null,
                'it_has_no_skills' => ($version->terms['skills'] ?? []) === [],
                'exercise_not_in_its_curriculum' => array_diff($exercises, array_filter(array_map(static fn (Exercise $one): ?int => $one->id, $curriculum->exercises))) !== [],
            ]));

            if ($problems !== []) {
                return [null, $problems, false];
            }

            return DB::transaction(function () use ($version, $deployment, $office, $exercises, $curriculum, $by, $feedback): array {
                WorkforceDeploymentVersion::query()->whereKey($version->id)->lockForUpdate()->first();
                $under = WorkforceTrial::query()->where('version_id', $version->id)->whereIn('state', [WorkforceTrial::ASKED, WorkforceTrial::RUNNING])->first();

                if ($under !== null) {
                    return [$under, [], false];
                }

                $row = WorkforceTrial::query()->create([
                    'office_id' => $office->id, 'deployment_id' => $deployment->id, 'version_id' => $version->id, 'digest' => $version->digest, 'curriculum' => $curriculum->key, 'curriculum_version' => $curriculum->version(),
                    'is_whole' => $exercises === [], 'asked' => array_values(array_unique($exercises)), 'asked_by' => $by->id, 'asked_at' => now(), 'feedback_id' => $feedback,
                ]);
                $this->trail->write('workforce.trial.asked', $office, $deployment, $by, ['version' => $version->number, 'exercises' => $exercises]);

                return [$row, [], true];
            });
        });
    }

    /** @param  list<Answer>  $answers */
    private function end(WorkforceTrial $row, WorkforceDeploymentVersion $version, Curriculum $curriculum, array $answers): void
    {
        $terms = $version->terms;
        $came = Outcome::of($answers, array_map(strval(...), array_column((array) $terms['skills'], 'key')), $row->is_whole ? array_values((array) ($terms['training']['required'] ?? [])) : []);

        DB::transaction(static function () use ($row, $curriculum, $answers, $came): void {
            $still = WorkforceTrial::query()->whereKey($row->id)->where('state', WorkforceTrial::RUNNING)->lockForUpdate()->first();

            if ($still === null) {
                return;
            }

            foreach ($answers as $position => $one) {
                WorkforceTrialAnswer::query()->create([
                    'office_id' => $still->office_id, 'trial_id' => $still->id, 'position' => $position + 1, 'exercise' => $one->exercise->key, 'exercise_version' => $one->exercise->version, 'exercise_id' => $one->exercise->id,
                    'kind' => $one->exercise->kind->value, 'skill' => $one->exercise->skill, 'state' => $one->state, 'why' => $one->why, 'points' => $one->points, 'took_ms' => $one->ms,
                ]);
            }

            $still->fill([
                'state' => WorkforceTrial::ENDED, 'passed' => $came->passed && $still->is_whole, 'covers' => $still->is_whole ? $came->covers : [], 'right_count' => $came->right, 'wrong_count' => $came->wrong, 'not_run_count' => $came->notRun,
                'why' => match (true) {
                    $came->blockedBy === [] => null,
                    $came->failedAGate => 'a_gate_did_not_hold',
                    default => 'a_gate_was_not_tried',
                }, 'curriculum_version' => $curriculum->version(), 'ended_at' => now(), 'holds_until' => now()->addDays($curriculum->holdsDays)->toDateString(),
            ])->save();
        });
    }

    /**
     * Asks of all of these versions at once what {@see last()} asks of each of them afterwards.
     *
     * @param  iterable<WorkforceDeploymentVersion>  $versions
     */
    public static function ahead(iterable $versions): void
    {
        ReadOnce::isGoingOn() && app(OfficeContext::class)->upkeep(static fn (): array => self::whole(array_map(static fn (WorkforceDeploymentVersion $one): int => (int) $one->id, [...$versions])));
    }

    /**
     * @param  list<int>  $versions
     * @return array<int, array<string, WorkforceTrial>|null> of each version the last trial of the whole curriculum, by the digest of the terms that were tried
     */
    private static function whole(array $versions): array
    {
        return ReadOnce::among('last whole trial of version ', $versions, static function (array $of): array {
            $all = static fn (): Builder => WorkforceTrial::query()->whereIn('version_id', $of)->where(['state' => WorkforceTrial::ENDED, 'is_whole' => true]);

            // Of an answer it is told whether it was right and why not, and not every figure of it.
            return $all()->with(['answers' => static fn ($its) => $its->select(['id', 'trial_id', 'position', 'exercise', 'state', 'why'])])->whereIn('id', $all()->groupBy('version_id', 'digest')->selectRaw('max(id)'))->get()
                ->groupBy('version_id')->map(static fn (Collection $its): array => $its->keyBy('digest')->all())->all();
        });
    }

    private static function told(WorkforceTrial $row): Trial
    {
        return $row->state !== WorkforceTrial::ENDED ? Trial::never($row->why ?? 'never_tried') : new Trial(
            (int) $row->id, $row->passed, $row->covers,
            array_values($row->answers->map(static fn (WorkforceTrialAnswer $one): array => ['exercise' => $one->exercise, 'passed' => $one->state === WorkforceTrialAnswer::RIGHT, 'why' => $one->why])->all()),
            $row->ended_at,
        );
    }
}
