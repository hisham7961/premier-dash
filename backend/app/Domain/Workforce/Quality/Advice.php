<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Orders\Stage;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceReview;
use Illuminate\Support\Collection;

/**
 * What could be changed about the staff of an office, with the counts it rests on: train, specialise, join, move work,
 * hold, retire. It changes nothing and proposes nothing about people. Whoever may do it takes it to the Studio, where
 * it goes the way every change goes, and everything that was done before stays on record.
 */
final readonly class Advice
{
    /** Counted over so many days. */
    public const DAYS = 90;

    /** The same fault so often is no accident. */
    private const REPEATED = 3;

    /** Under so many pieces of work in all those days, somebody has little to do. */
    private const LITTLE = 5;

    /** Under this share of what was looked at, training is worth its time. */
    private const TRAIN_UNDER = '70.0';

    public function __construct(private Measures $measures, private OfficeClock $clock) {}

    /** @return list<array{kind: string, deployment: int, with: int|null, because: list<array{key: string, count: int|null, of: int|null, share: string|null, issue: string|null, work: string|null}>, leads_to: string}> */
    public function for(WorkforceOffice $office): array
    {
        $today = $this->clock->today($office);
        $staff = WorkforceDeployment::query()->with(['employee', 'department', 'version'])->where('office_id', $office->id)->whereIn('state', [WorkforceDeployment::ACTIVE, WorkforceDeployment::LIMITED])->orderBy('id')->get();

        if ($staff->isEmpty()) {
            return [];
        }

        $all = $this->measures->records($office, $staff->pluck('id')->map(static fn (mixed $one): int => (int) $one)->all(), $today->subDays(self::DAYS)->toDateString(), $today->toDateString(), eachCheck: false)->openToTheReader();
        $open = WorkforceOrder::query()->whateverItNeeds()->where('office_id', $office->id)->whereNotIn('stage', [Stage::Completed, Stage::Closed, Stage::Cancelled])->toBase()->selectRaw('deployment_id, count(*) as n')->groupBy('deployment_id')->pluck('n', 'deployment_id');
        $heavy = WorkforceReview::query()->whateverItNeeds()->whereIn('worker_id', $staff->modelKeys())->where('state', WorkforceReview::GIVEN)->where('severity', Severity::Critical->value)->where('given_at', '>=', now()->subDays(self::DAYS))
            ->toBase()->selectRaw('worker_id, count(distinct order_id) as n')->groupBy('worker_id')->pluck('n', 'worker_id');
        $given = $all->orders->filter(static fn (object $order): bool => (bool) $order->given_now)->countBy(static fn (object $order): int => (int) $order->deployment_id);
        $twins = $staff->groupBy(static fn (WorkforceDeployment $one): string => $one->employee?->template_key.' '.$one->department_id);
        $found = [];

        foreach ($staff as $one) {
            array_push($found, ...$this->aboutQuality($one, $all->only((int) $one->id), (int) ($heavy[$one->id] ?? 0)), ...$this->aboutWork($one, $given, $one->employee?->template_key === null ? collect() : $twins[$one->employee->template_key.' '.$one->department_id], $open));
        }

        return $found;
    }

    /**
     * The same role in several offices, each with little to do: one employee could work in all of them, with the terms
     * and the memory of each office for itself. Asked with every office named open to the reader.
     *
     * @param  list<int>  $offices  those whose staff the reader may change
     * @return list<array{role: string, orders: int, by_office: array<int, int>, staff: list<WorkforceDeployment>}>
     */
    public function sharing(array $offices): array
    {
        $staff = WorkforceDeployment::query()->with(['employee', 'department', 'office'])->whereIn('office_id', $offices)->whereIn('state', [WorkforceDeployment::ACTIVE, WorkforceDeployment::LIMITED])->where('created_at', '<', now()->subDays(self::DAYS))->orderBy('office_id')->orderBy('id')->get()
            ->filter(static fn (WorkforceDeployment $one): bool => $one->employee?->template_key !== null && $one->employee->kind !== WorkforceEmployee::SHARED);
        $given = WorkforceOrder::query()->whateverItNeeds()->whereIn('deployment_id', $staff->modelKeys())->where('created_at', '>=', now()->subDays(self::DAYS))->toBase()->selectRaw('deployment_id, count(*) as n')->groupBy('deployment_id')->pluck('n', 'deployment_id');

        return $staff->filter(static fn (WorkforceDeployment $one): bool => (int) ($given[$one->id] ?? 0) < self::LITTLE)->groupBy(static fn (WorkforceDeployment $one): string => $one->employee->template_key)
            ->filter(static fn (Collection $of): bool => $of->pluck('office_id')->unique()->count() >= 2)
            ->map(static fn (Collection $of, string $role): array => ['role' => $role, 'orders' => (int) $of->sum(static fn (WorkforceDeployment $one): int => (int) ($given[$one->id] ?? 0)),
                'by_office' => $of->groupBy('office_id')->map(static fn (Collection $its): int => (int) $its->sum(static fn (WorkforceDeployment $one): int => (int) ($given[$one->id] ?? 0)))->all(), 'staff' => $of->values()->all()])->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function aboutQuality(WorkforceDeployment $one, MeasureRecords $its, int $heavy): array
    {
        $out = [];
        $faults = $its->reviews->unique('order_id')->flatMap(static fn (object $review): array => array_unique($review->issues))->countBy()->sortDesc();

        // Again and again the same heavy fault: nothing about the checks is loosened, the employee rests.
        if ($heavy >= self::REPEATED) {
            $out[] = self::said('hold', $one, [self::because('critical_findings', $heavy, $its->reviews->unique('order_id')->count())], 'suspend');
        }

        foreach ($faults->filter(static fn (int $n): bool => $n >= self::REPEATED)->take(3) as $issue => $n) {
            $out[] = self::said('train', $one, [self::because('same_finding', $n, $its->reviews->unique('order_id')->count(), issue: (string) $issue)], 'academy');
        }

        $accepted = Measures::one('accepted_first_time', $its, Measures::LEAST_FOR_ADVICE);

        if ($out === [] && $accepted->share() !== null && bccomp($accepted->share(), self::TRAIN_UNDER, 1) < 0) {
            $out[] = self::said('train', $one, [self::because('accepted_first_time', $accepted->numerator, $accepted->denominator, $accepted->share())], 'academy');
        }

        // Good at one kind of work and not at another: the two are told apart by the same measure.
        $by = collect($its->works())->mapWithKeys(static fn (string $work): array => [$work => Measures::one('accepted_first_time', $its->only((int) $one->id, null, [$work]), Measures::LEAST_FOR_ADVICE)])->filter(static fn (Measured $of): bool => $of->share() !== null);
        $best = $by->sort(static fn (Measured $one, Measured $other): int => bccomp($other->share(), $one->share(), 1));

        if ($best->count() >= 2 && bccomp($best->first()->share(), '90.0', 1) >= 0 && bccomp($best->last()->share(), self::TRAIN_UNDER, 1) < 0) {
            $out[] = self::said('specialise', $one, [
                self::because('good_at', $best->first()->numerator, $best->first()->denominator, $best->first()->share(), work: (string) $best->keys()->first()),
                self::because('not_good_at', $best->last()->numerator, $best->last()->denominator, $best->last()->share(), work: (string) $best->keys()->last()),
            ], 'version');
        }

        return $out;
    }

    /**
     * @param  Collection<int, int>  $given  pieces of work given in these days, by employee
     * @param  Collection<int, WorkforceDeployment>  $same  those of its role in its department, itself among them
     * @param  Collection<int, int>  $open
     * @return list<array<string, mixed>>
     */
    private function aboutWork(WorkforceDeployment $one, Collection $given, Collection $same, Collection $open): array
    {
        $had = (int) ($given[$one->id] ?? 0);
        $isOld = $one->created_at !== null && $one->created_at->lt(now()->subDays(self::DAYS));
        $out = [];

        if ($isOld && $had === 0 && (int) ($open[$one->id] ?? 0) === 0) {
            return [self::said('retire', $one, [self::because('no_work_in_days', self::DAYS, null)], 'retire')];
        }

        foreach ($same->filter(static fn (WorkforceDeployment $other): bool => $other->id > $one->id) as $other) {
            $theirs = (int) ($given[$other->id] ?? 0);
            [$mine, $its2] = [(int) ($open[$one->id] ?? 0), (int) ($open[$other->id] ?? 0)];

            if ($isOld && $had < self::LITTLE && $theirs < self::LITTLE && $mine + $its2 < self::LITTLE) {
                $out[] = self::said('join', $one, [self::because('same_role_little_work', $had + $theirs, null)], 'version', $other);
            } elseif (abs($mine - $its2) >= 2 * self::LITTLE && min($mine, $its2) < self::LITTLE) {
                [$busy, $free] = $mine > $its2 ? [$one, $other] : [$other, $one];
                $out[] = self::said('move_work', $busy, [self::because('open_work', max($mine, $its2), null), self::because('open_work_there', min($mine, $its2), null)], 'orders', $free);
            }
        }

        return $out;
    }

    private static function said(string $kind, WorkforceDeployment $one, array $because, string $leadsTo, ?WorkforceDeployment $with = null): array
    {
        return ['kind' => $kind, 'deployment' => (int) $one->id, 'with' => $with === null ? null : (int) $with->id, 'because' => $because, 'leads_to' => $leadsTo];
    }

    /** @return array{key: string, count: int|null, of: int|null, share: string|null, issue: string|null, work: string|null} */
    private static function because(string $key, ?int $count, ?int $of, ?string $share = null, ?string $issue = null, ?string $work = null): array
    {
        return ['key' => $key, 'count' => $count, 'of' => $of, 'share' => $share, 'issue' => $issue, 'work' => $work];
    }
}
