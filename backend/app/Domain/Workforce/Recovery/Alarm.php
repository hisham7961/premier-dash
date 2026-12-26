<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Recovery;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Gateway\Breaker;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Workforce\Costs\OfficeLedger;
use App\Domain\Workforce\Offices\OfficeNotice;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Rhythm\OfficeHours;
use App\Domain\Workforce\Rhythm\Triggers;
use App\Models\Approval;
use App\Models\ApprovalEvent;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceHeard;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRun;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What goes wrong more often than it may, from the records of the last day: work that fails, work that goes round and
 * round, money far over the usual, rights asked for again and again, work that nobody takes up, a model that does not
 * answer, an employee whose results are sent back, and a yes that is used a second time. It tells, and changes nothing by itself: a level is never
 * taken down or a pause set by a count.
 */
final readonly class Alarm
{
    public const FAILURES = 'failures';

    public const LOOPS = 'loops';

    public const COST = 'cost';

    public const REFUSED = 'refused';

    public const WAITS = 'waits';

    public const MODELS = 'models';

    public const QUALITY = 'quality';

    public const REPLAYED = 'replayed';

    /** So many of those who tried are named in the sentence. */
    private const NAMED = 5;

    public function __construct(private OfficeNotice $notice, private OfficeLedger $ledger, private OfficeHours $hours) {}

    /** @return list<array{key: string, count: int, of: int|null, words: array{en: string, ar: string}}> what is so at this moment */
    public function of(WorkforceOffice $office): array
    {
        $since = now()->subDay()->utc();
        $orders = static fn () => WorkforceOrder::query()->whateverItNeeds()->where('office_id', $office->id);
        $found = [];
        $add = static function (string $key, int $count, ?int $of = null, array $with = []) use (&$found): void {
            $say = static fn (string $locale): string => (string) __('workforce_ops.alarm.'.$key, ['count' => $count] + array_map(static fn (mixed $one): string => is_array($one) ? (string) $one[$locale] : (string) $one, $with), $locale);
            $found[] = ['key' => $key, 'count' => $count, 'of' => $of, 'words' => ['en' => $say('en'), 'ar' => $say('ar')]];
        };

        if (($failed = $orders()->where('stage', Stage::Failed->value)->where('stage_at', '>=', $since)->count()) >= self::said('failures')) {
            $add(self::FAILURES, $failed);
        }

        // Taken up again and again after its worker was gone, or more changes of one kind than work is made of.
        $loops = WorkforceRun::query()->where('office_id', $office->id)->where('state', '<>', WorkforceRun::ENDED)->where('taken_up', '>=', 3)->count()
            + (int) WorkforceHeard::query()->where(['office_id' => $office->id, 'why' => Triggers::ENOUGH])->where('settled_at', '>=', $since)->distinct()->count('trigger');

        if ($loops > 0) {
            $add(self::LOOPS, $loops);
        }

        if (($times = $this->timesTheUsualCost($office)) !== null && $times->isGreaterThanOrEqualTo(self::said('cost_times'))) {
            $add(self::COST, $times->toScale(0, RoundingMode::Down)->toInt());
        }

        $refused = DB::table('workforce_skill_uses')->where('office_id', $office->id)->where('state', 'refused')->where('used_at', '>=', $since)->whereNotNull('deployment_id')->whereIn('why', ['not_among_its_skills', 'level_too_low', 'only_when_asked', 'beyond_its_terms', 'does_not_begin_this_itself', 'never_done_here', 'not_permitted'])->count();

        if ($refused >= self::said('refusals')) {
            $add(self::REFUSED, $refused);
        }

        // Not taken up, or taken up by somebody who is gone, and nobody came after them.
        $longAgo = now()->subMinutes(self::said('waits_minutes'))->utc();
        $waits = WorkforceRun::query()->where('office_id', $office->id)->where('state', WorkforceRun::QUEUED)->where('queued_at', '<=', $longAgo)->where(static fn ($rows) => $rows->whereNull('not_before')->orWhere('not_before', '<=', now()->utc()))->count()
            + WorkforceRun::query()->where('office_id', $office->id)->whereIn('state', [WorkforceRun::RUNNING, WorkforceRun::STOPPING])->where('lease_until', '<=', $longAgo)->count();

        if ($waits > 0) {
            $add(self::WAITS, $waits);
        }

        if (Breaker::opensIn() !== null) {
            $add(self::MODELS, Breaker::threshold());
        }

        if (($tries = self::replayed($office)) !== []) {
            $said = static fn (string $in): string => implode(__('workforce_ops.alarm.replayed_and', [], $in), array_map(static fn (object $one): string => (string) __('workforce_ops.alarm.replayed_by', ['name' => $one->name ?? __('workforce_ops.alarm.replayed_by_nobody', [], $in), 'request' => $one->approval_id, 'version' => $one->version ?? 1, 'count' => $one->n], $in), array_slice($tries, 0, self::NAMED)));
            $add(self::REPLAYED, array_sum(array_column($tries, 'n')), with: ['tries' => ['en' => $said('en'), 'ar' => $said('ar')]]);
        }

        foreach (self::sentBack($office) as $id => $times) {
            $who = WorkforceDeployment::query()->with('employee')->find($id);
            $who === null || $add(self::QUALITY, $times, $id, ['name' => ['en' => (string) $who->employee?->name_en, 'ar' => (string) $who->employee?->name_ar]]);
        }

        return $found;
    }

    /**
     * How many times the usual it has cost is a figure of money. Whoever may not read those is told that it is unusual.
     *
     * @param  list<array{key: string, count: int, of: int|null, words: array{en: string, ar: string}}>  $found  of {@see self::of()}
     * @return list<array{key: string, count: int|null, of: int|null, words: array{en: string, ar: string}}>
     */
    public function toldTo(User $reader, WorkforceOffice $office, array $found): array
    {
        $sees = OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_VIEW_COSTS, $office) || OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_MANAGE_BUDGETS, $office);

        return array_map(static fn (array $is): array => $sees || $is['key'] !== self::COST ? $is : ['count' => null, 'words' => ['en' => (string) __('workforce_ops.alarm.cost_without_figures', [], 'en'), 'ar' => (string) __('workforce_ops.alarm.cost_without_figures', [], 'ar')]] + $is, $found);
    }

    /** @return int how many notices were made of it; of the same cause one a day */
    public function look(WorkforceOffice $office): int
    {
        $found = $this->of($office);

        if ($found === []) {
            return 0;
        }

        $day = CarbonImmutable::now($this->hours->of($office)['zone'])->toDateString();
        $told = 0;

        foreach (OfficeNotice::whoHolds($office, [Permissions::WORKFORCE_STOP]) as $one) {
            foreach ($this->toldTo($one, $office, $found) as $is) {
                $title = ['en' => (string) __('workforce_ops.notices.alarm_'.$is['key'], [], 'en'), 'ar' => (string) __('workforce_ops.notices.alarm_'.$is['key'], [], 'ar')];
                $told += (int) $this->notice->tell($office, $one, NotificationTypes::WORKFORCE_TROUBLE, "workforce_trouble:{$office->id}:{$is['key']}:".($is['of'] ?? 0).":{$day}:{$one->id}", $title, $is['words'],
                    $is['of'] === null ? '/workforce/health' : '/workforce/employees/'.$is['of'], $is['of'] === null ? [] : ['deployment_id' => $is['of']], 'warning');
            }
        }

        return $told;
    }

    /**
     * An approval that had its yes and was sent again: it was used, or what it was given for has changed since. The gate
     * refused each and wrote it down.
     *
     * @return list<object{approval_id: int, version: string|null, name: string|null, n: int}> who, how often and for which version, the most first
     */
    private static function replayed(WorkforceOffice $office): array
    {
        return array_values(DB::table('approval_events as tried')->join('approvals', 'approvals.id', '=', 'tried.approval_id')->leftJoin('users', 'users.id', '=', 'tried.actor_id')
            ->whereIn('approvals.operation', ApprovalOperation::OF_THE_WORKFORCE)
            ->where(static fn ($either) => $either->where('approvals.workforce_office_id', $office->id)->orWhere(static fn ($of) => $of->whereNull('approvals.workforce_office_id')->whereIn('approvals.legal_entity_id', $office->companyIds())))
            ->where('tried.action', ApprovalEvent::REFUSED)->where('tried.occurred_at', '>=', now()->subDay()->utc())
            // To use it is noted without a state, and to say yes to it with that of a yes.
            ->where(static fn ($to) => $to->whereNull('tried.to_status')->orWhere('tried.to_status', Approval::APPROVED))
            ->whereExists(static fn ($yes) => $yes->selectRaw('1')->from('approval_events as yes')->whereColumn('yes.approval_id', 'tried.approval_id')->where('yes.action', ApprovalEvent::APPROVED)->whereColumn('yes.id', '<', 'tried.id'))
            ->groupBy('tried.approval_id', 'approvals.subject_version', 'tried.actor_id', 'users.name')->orderByDesc('n')->orderBy('tried.approval_id')
            ->selectRaw('tried.approval_id, approvals.subject_version as version, users.name, count(*)::int as n')->get()->all());
    }

    /** @return array<int, int> how often results of an employee were sent back or refused in a week, by its number */
    public static function sentBack(WorkforceOffice $office): array
    {
        return WorkforceDeliverable::query()->withoutGlobalScopes()->where('office_id', $office->id)->whereIn('state', [WorkforceDeliverable::SENT_BACK, WorkforceDeliverable::REFUSED])->where('created_at', '>=', now()->subDays(7)->utc())->whereNotNull('deployment_id')
            ->toBase()->groupBy('deployment_id')->havingRaw('count(distinct order_id) >= ?', [self::said('quality')])->orderBy('deployment_id')->selectRaw('deployment_id, count(distinct order_id) as n')->pluck('n', 'deployment_id')->map(static fn (mixed $one): int => (int) $one)->all();
    }

    /** Today against a usual day of the two weeks before, or null where there is no usual day to hold it against. */
    private function timesTheUsualCost(WorkforceOffice $office): ?BigDecimal
    {
        $today = CarbonImmutable::now($this->hours->of($office)['zone'])->startOfDay();
        $before = $this->ledger->sum($this->ledger->rows($office, between: [$today->subDays(14), $today]));
        $now = $this->ledger->sum($this->ledger->rows($office, between: [$today, $today->addDay()]));
        // From so few calls nothing is usual.
        $of = BigDecimal::of((string) $before['total']);

        return $before['calls'] < 20 || ! $of->isPositive() ? null : BigDecimal::of((string) $now['total'])->multipliedBy(14)->dividedBy($of, 1, RoundingMode::HalfUp);
    }

    private static function said(string $what): int
    {
        return (int) config('premier.workforce.recovery.alarm')[$what];
    }
}
