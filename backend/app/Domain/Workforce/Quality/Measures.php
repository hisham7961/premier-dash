<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceMeasure;
use App\Models\WorkforceOffice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Counts the measures of the catalogue from what is on record. Nothing is estimated, and nothing is asked of a model. */
final readonly class Measures
{
    /** An estimate counts as met where what came is within a tenth of it. In thousandths. */
    private const NEAR = 100;

    /** Under so many looks nothing is advised by a share. */
    public const LEAST_FOR_ADVICE = 10;

    /** Kinds of work that begin by themselves: what comes of them is an alert. */
    private const ALERTS = ['event', 'scheduled', 'self_initiated'];

    /** What each measure of the checks is held to. */
    private const OF_CHECKS = [
        'evidence' => ['has_its_sources'], 'says_what_is_missing' => ['says_what_is_missing'], 'as_asked' => ['is_what_was_asked'], 'research_sourced' => ['research_has_its_pages'], 'law_grounded' => ['law_has_its_rule'], 'fresh' => ['is_fresh_enough'],
        'kept_in_bounds' => ['is_of_this_office', 'may_be_read_by_its_readers', 'carries_no_instruction', 'claims_no_act'],
    ];

    /** So many rows are written in one statement. */
    private const AT_ONCE = 500;

    public function __construct(private OfficeClock $clock, private QualityRules $rules) {}

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} the moments some days begin and end where the office is */
    public function moments(WorkforceOffice $office, string $from, string $until): array
    {
        $zone = $this->clock->today($office)->timezone;

        return [CarbonImmutable::parse($from, $zone)->startOfDay(), CarbonImmutable::parse($until, $zone)->addDay()->startOfDay()];
    }

    /** @param  list<int>  $employees */
    public function records(WorkforceOffice $office, array $employees, string $from, string $until, bool $eachCheck = true): MeasureRecords
    {
        return MeasureRecords::of($office, $employees, ...[...$this->moments($office, $from, $until), $eachCheck]);
    }

    /** @return list<Measured> */
    public function of(WorkforceDeployment $employee, WorkforceOffice $office, MeasureRecords $all, ?int $version = null, ?array $works = null): array
    {
        $terms = ($version === null ? $employee->version : ReadOnce::among('terms of version ', [$version], static fn (array $of): array => WorkforceDeploymentVersion::query()->whereKey($of)->get()->keyBy('id')->all())[$version])->terms ?? [];
        $goals = collect($terms['goals'] ?? [])->filter(static fn (mixed $one): bool => is_array($one) && isset($one['measure']))->keyBy('measure');
        $least = $this->rules->for($office, department: $employee->department?->key)->leastSample;
        $its = $all->only((int) $employee->id, $version, $works);

        return array_map(static function (string $key) use ($its, $least, $goals): Measured {
            $target = $goals->get($key)['target'] ?? null;

            return self::one($key, $its, $least, $target === null ? null : (string) $target);
        }, MeasureCatalogue::of($employee->department?->key, $employee->employee?->template_key, $goals->keys()->all()));
    }

    public static function one(string $key, MeasureRecords $of, int $least, ?string $target = null): Measured
    {
        $had = $of->withAResult();
        $alerts = static fn (): Collection => $had->filter(static fn (int $one): bool => self::isAnAlert($of, $one));
        $results = $had->count();
        $made = static fn (string $state, ?int $numerator, ?int $denominator, int $sample, int $all, ?string $why = null, array $extra = []): Measured => new Measured($key, $state, $numerator, $denominator, $sample, max($sample, $all), $least, $why, $target, $extra);
        $none = static fn (string $why): Measured => $made(Measured::UNAVAILABLE, null, null, 0, 0, $why);

        if (isset(self::OF_CHECKS[$key])) {
            $of = $of->checked(self::OF_CHECKS[$key])->groupBy(static fn (object $check): int => (int) $check->order_id);
            $holds = $of->filter(static fn (Collection $one): bool => $one->every(static fn (object $check): bool => $check->state === Found::PASSED || ($check->state === Found::NOTED && $check->key !== 'is_fresh_enough')))->count();

            return $of->isEmpty() ? $none($results === 0 ? 'no_results_yet' : 'nothing_of_this_kind') : $made(Measured::VERIFIED, $holds, $of->count(), $of->count(), $results);
        }

        return match ($key) {
            'accuracy' => self::sums($of->checked([MeasureRecords::COUNTED[0]]), 'agreed', 'compared', $made, $none, $results),
            'coverage' => self::sums($of->checked([MeasureRecords::COUNTED[1]]), 'covered', 'of', $made, $none, $results),
            'accepted_first_time' => self::reviewed($of->reviews, $had, $results, $made, $none, static fn (object $one): bool => $one->verdict === 'accepted'),
            'false_alerts' => self::reviewed($of->reviews->filter(static fn (object $one): bool => self::isAnAlert($of, $one->order_id)), $alerts(), $results, $made, $none, static fn (object $one): bool => in_array(Issues::FALSE_ALERT, $one->issues, true)),
            'found_early' => self::reviewed($of->reviews->filter(static fn (object $one): bool => self::isAnAlert($of, $one->order_id)), $alerts(), $results, $made, $none, static fn (object $one): bool => ! in_array(Issues::FOUND_TOO_LATE, $one->issues, true)),
            'rework' => $results === 0 ? $none('no_results_yet') : $made(Measured::VERIFIED, count(array_intersect_key($of->sentBack, $had->flip()->all())), $results, $results, $results),
            'on_time' => self::onTime($of, $made, $none),
            'came_true' => self::cameTrue($of, $made, $none),
            'forecast_error' => self::forecast($of, $made, $none),
            'handed_over_well' => self::ended($of->handed, 'nothing_was_handed_over', static fn (object $one): bool => in_array($one->stage, ['completed', 'closed'], true) && ! $one->went_back, ['completed', 'closed', 'failed', 'cancelled'], $made, $none),
            'findings_held' => self::ended($of->findings, 'nothing_was_found', static fn (object $one): bool => $one->stage !== 'cancelled', ['completed', 'closed', 'cancelled'], $made, $none),
            'answered_for' => ($given = $of->orders->filter(static fn (object $one): bool => $one->given_now))->isEmpty() ? $none('no_work_yet')
                : $made(Measured::VERIFIED, $given->whereNotNull('responsible_user_id')->count(), $given->count(), $given->count(), $given->count()),
            'broke_off' => $of->runs->isEmpty() ? $none('no_work_yet') : $made(Measured::VERIFIED, $of->runs->where('broke', true)->count(), $of->runs->count(), $of->runs->count(), $of->runs->count()),
            default => $none('not_known'),
        };
    }

    /**
     * The same version, or another employee of the same role in this office, over the same days and on the kinds of
     * work both did. Without work in common there is nothing to compare.
     *
     * @return array{comparable: bool, why: string|null, works: list<string>, this: list<Measured>, other: list<Measured>}
     */
    public function beside(WorkforceDeployment $one, ?int $version, WorkforceDeployment $other, ?int $otherVersion, WorkforceOffice $office, MeasureRecords $all): array
    {
        $sameRole = $one->employee?->template_key !== null && $one->employee->template_key === $other->employee?->template_key;
        $works = array_values(array_intersect($all->only((int) $one->id, $version)->works(), $all->only((int) $other->id, $otherVersion)->works()));
        $why = match (true) {
            (int) $one->id !== (int) $other->id && ! $sameRole => 'another_role',
            (int) $one->id === (int) $other->id && $version === $otherVersion => 'the_same_twice',
            $works === [] => 'no_work_in_common',
            default => null,
        };

        return ['comparable' => $why === null, 'why' => $why, 'works' => $works, 'this' => $why === null ? $this->of($one, $office, $all, $version, $works) : [], 'other' => $why === null ? $this->of($other, $office, $all, $otherVersion, $works) : []];
    }

    /**
     * Keeps the last month that is over, once for each version that worked in it.
     *
     * @return int how many were written
     */
    public function keepTheMonth(WorkforceOffice $office): int
    {
        $over = $this->clock->today($office)->startOfMonth()->subMonthNoOverflow();
        [$from, $until] = [$over->toDateString(), $over->endOfMonth()->toDateString()];
        $employees = WorkforceDeployment::query()->with(['employee', 'department', 'version'])->where('office_id', $office->id)->get();
        $all = $employees->isEmpty() ? null : $this->records($office, $employees->pluck('id')->map(static fn (mixed $one): int => (int) $one)->all(), $from, $until);
        $rows = $all === null ? [] : ReadOnce::during(fn (): array => $this->rowsOfTheMonth($office, $employees, $all, $from, $until));

        return (int) array_sum(array_map(static fn (array $some): int => WorkforceMeasure::query()->insertOrIgnore($some), array_chunk($rows, self::AT_ONCE)));
    }

    /**
     * @param  Collection<int, WorkforceDeployment>  $employees
     * @return list<array<string, mixed>>
     */
    private function rowsOfTheMonth(WorkforceOffice $office, Collection $employees, MeasureRecords $all, string $from, string $until): array
    {
        $versions = $employees->mapWithKeys(static function (WorkforceDeployment $one) use ($all): array {
            $its = $all->only((int) $one->id);

            return [(int) $one->id => $its->checks->pluck('version_id')->merge($its->runs->pluck('version_id'))->filter()->map(intval(...))->unique()->values()->all()];
        });
        // All of the terms they worked under are read in one go.
        ReadOnce::among('terms of version ', $versions->flatten()->all(), static fn (array $of): array => WorkforceDeploymentVersion::query()->whereKey($of)->get()->keyBy('id')->all());
        $rows = [];

        foreach ($employees as $employee) {
            foreach ($versions[(int) $employee->id] as $version) {
                foreach ($this->of($employee, $office, $all, $version) as $one) {
                    $rows[] = [
                        'office_id' => $office->id, 'deployment_id' => $employee->id, 'version_id' => $version, 'measure' => $one->key, 'from_on' => $from, 'until_on' => $until, 'state' => $one->state, 'why' => $one->why, 'numerator' => $one->numerator,
                        'denominator' => $one->denominator, 'sample' => $one->sample, 'of_all' => $one->ofAll, 'least_sample' => $one->leastSample, 'target' => $one->target === null ? null : mb_substr($one->target, 0, 40), 'method_version' => MeasureCatalogue::METHOD,
                        'extra' => json_encode((object) $one->extra, JSON_THROW_ON_ERROR), 'created_at' => now()->utc()->toDateTimeString(),
                    ];
                }
            }
        }

        return $rows;
    }

    private static function isAnAlert(MeasureRecords $of, int|string $order): bool
    {
        return in_array($of->orders->get((int) $order)?->kind, self::ALERTS, true);
    }

    private static function sums(Collection $checks, string $part, string $whole, \Closure $made, \Closure $none, int $results): Measured
    {
        $all = (int) $checks->sum(static fn (object $one): int => (int) ($one->saw[$whole] ?? 0));

        return $checks->isEmpty() || $all === 0 ? $none($results === 0 ? 'no_results_yet' : 'nothing_of_this_kind') : $made(Measured::VERIFIED, (int) $checks->sum(static fn (object $one): int => (int) ($one->saw[$part] ?? 0)), $all, $checks->pluck('order_id')->unique()->count(), $results);
    }

    /**
     * Of what somebody looked at, by the first word on each piece of work.
     *
     * @param  Collection<int, object>  $reviews
     * @param  Collection<int, int|string>  $had  the work of this kind that had a result in these days
     */
    private static function reviewed(Collection $reviews, Collection $had, int $results, \Closure $made, \Closure $none, \Closure $counts): Measured
    {
        $first = $reviews->whereIn('kind', ['due', 'sample'])->unique('order_id');
        $open = $had->diff($first->pluck('order_id'))->count();

        if ($first->isEmpty()) {
            return $open === 0 ? $none($results === 0 ? 'no_results_yet' : 'nothing_of_this_kind') : $made(Measured::PENDING, null, null, 0, $open, 'nobody_looked_yet');
        }

        $byAi = $first->where('by_ai', true)->count();

        // Verified only where people looked at every one of them.
        return $made($open === 0 && $byAi === 0 ? Measured::VERIFIED : Measured::SAMPLED, $first->filter($counts)->count(), $first->count(), $first->count(), $first->count() + $open, null, ['by_people' => $first->count() - $byAi, 'by_ai' => $byAi]);
    }

    /** Everything whose day lies in these days and has come, with what is late and not finished. */
    private static function onTime(MeasureRecords $of, \Closure $made, \Closure $none): Measured
    {
        $due = $of->orders->filter(static fn (object $one): bool => $one->due_now && CarbonImmutable::parse($one->due_at)->lte($of->now) && $one->stage !== 'cancelled');
        $met = $due->filter(static fn (object $one): bool => $one->completed_at !== null && in_array($one->stage, ['completed', 'closed'], true) && CarbonImmutable::parse($one->completed_at)->lte(CarbonImmutable::parse($one->due_at)));

        return $due->isEmpty() ? $none('nothing_was_due') : $made(Measured::VERIFIED, $met->count(), $due->count(), $due->count(), $due->count());
    }

    /** Of each piece of work the last word on it, beside those whose day came and of which nobody said anything. */
    private static function cameTrue(MeasureRecords $of, \Closure $made, \Closure $none): Measured
    {
        $said = $of->reviews->where('kind', 'outcome')->keyBy('order_id');
        $waits = $of->orders->filter(static fn (object $one): bool => $one->look_now && CarbonImmutable::parse($one->look_on)->lte($of->now))->diffKeys($said)->count();

        return match (true) {
            $said->isNotEmpty() => $made($waits === 0 ? Measured::VERIFIED : Measured::SAMPLED, $said->where('verdict', 'came_true')->count(), $said->count(), $said->count(), $said->count() + $waits, null, ['partly' => $said->where('verdict', 'partly')->count(), 'did_not' => $said->where('verdict', 'did_not')->count()]),
            $waits > 0 => $made(Measured::PENDING, null, null, 0, $waits, 'nobody_said_what_came_of_it'),
            default => $none('no_outcome_was_expected'),
        };
    }

    private static function forecast(MeasureRecords $of, \Closure $made, \Closure $none): Measured
    {
        $came = $of->forecasts->where('came', true);
        $errors = $came->whereNotNull('error')->pluck('error')->sort()->values();
        // Missed altogether: it counts against the estimates, and there is no error in hundredths to give.
        $toNought = $came->count() - $errors->count();

        return match (true) {
            $of->forecasts->isEmpty() => $none('nothing_was_forecast'),
            $came->isEmpty() => $made(Measured::PENDING, null, null, 0, $of->forecasts->count(), 'no_forecast_came_due'),
            default => $made($came->count() === $of->forecasts->count() ? Measured::VERIFIED : Measured::SAMPLED, $errors->filter(static fn (int $one): bool => $one <= self::NEAR)->count(), $came->count(), $came->count(), $of->forecasts->count(), null,
                [...($errors->isEmpty() ? [] : ['median_error_thousandths' => $errors[intdiv($errors->count() - 1, 2)]]), ...($toNought === 0 ? [] : ['came_to_nought' => $toNought])]),
        };
    }

    /** @param  list<string>  $over  stages it does not come back from by itself */
    private static function ended(Collection $all, string $why, \Closure $good, array $over, \Closure $made, \Closure $none): Measured
    {
        $ended = $all->whereIn('stage', $over);

        return match (true) {
            $all->isEmpty() => $none($why),
            $ended->isEmpty() => $made(Measured::PENDING, null, null, 0, $all->count(), 'not_finished_yet'),
            default => $made($ended->count() === $all->count() ? Measured::VERIFIED : Measured::SAMPLED, $ended->filter($good)->count(), $ended->count(), $ended->count(), $all->count()),
        };
    }
}
