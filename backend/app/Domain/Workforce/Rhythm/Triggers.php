<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Rhythm;

use App\Domain\Workforce\Contracts\Triggers as Contract;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Plans\Team;
use App\Domain\Workforce\Staff\Terms;
use App\Domain\Workforce\Work\Methods;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceHeard;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A change becomes work, and never one piece for each record. What an office hears is kept once. What is like it is
 * joined for a while, and then it is one piece of work for each kind of work it is a reason for, with whoever has the
 * least to do; the others who are set to hear of it read the same result. While that work has not begun, what is new
 * joins it; once it has begun, what is new waits for its end and is looked at after it.
 *
 * What is critical waits for nothing but the rights of whoever acts: work that has not begun becomes urgent with it, and
 * beside work that has begun it is a piece of work of its own. The Chief of Staff makes a plan of it, for several to do. What waited until it was old is no reason for any.
 */
final readonly class Triggers implements Contract
{
    /** There are more changes of a kind in a day than work is made of. */
    public const ENOUGH = 'enough_for_today';

    private const OLD = 'it_was_no_news_any_more';

    private const NOBODY = 'nobody_is_set_to_hear_of_it';

    private const NOT_BEGUN = [Stage::Requested, Stage::Draft, Stage::Planned, Stage::Queued, Stage::Waiting, Stage::RetryScheduled];

    public function __construct(private OfficeContext $offices, private WorkforceSwitch $switch, private OfficeHours $hours, private Waking $waking, private BeginsAProject $projects) {}

    public function heard(Heard $change): int
    {
        $office = $change->office;

        // Told late, it is no news: what is so by now is read when somebody looks.
        if (! TriggerCatalogue::takes($change) || $change->at < now()->subDays((int) config('premier.workforce.heard.old_after_days')) || ! $this->switch->worksFor($office)) {
            return 0;
        }

        return $this->offices->upkeep(function () use ($change, $office): int {
            if ($this->listening($office, $change->trigger)->isEmpty()) {
                return 0;
            }

            $isNew = WorkforceHeard::query()->insertOrIgnore([
                'office_id' => $office->id, 'trigger' => $change->trigger, 'version' => TriggerCatalogue::version($change->trigger), 'key' => hash('sha256', $change->key), 'subject_type' => $change->subjectType, 'subject_id' => $change->subjectId,
                'facts' => json_encode((object) array_diff_key($change->facts, ['critical' => 1]), JSON_THROW_ON_ERROR), 'is_critical' => ($change->facts['critical'] ?? false) === true, 'happened_at' => $change->at->format('Y-m-d H:i:sP'), 'heard_at' => now(),
                'state' => WorkforceHeard::WAITING, 'created_at' => now(), 'updated_at' => now(),
            ]) === 1;

            return $isNew && ($change->facts['critical'] ?? false) === true ? $this->settle($office, $change->trigger) : 0;
        }, $office);
    }

    /** What was heard and has settled, in all offices. @return int how many pieces of work came of it */
    public function goOver(): int
    {
        if (! $this->switch->isOn()) {
            return 0;
        }

        $given = 0;
        $waits = $this->offices->upkeep(static fn (): array => WorkforceHeard::query()->where('state', WorkforceHeard::WAITING)->groupBy('office_id', 'trigger')->orderByRaw('min(heard_at)')->get(['office_id', 'trigger'])->all());

        foreach ($waits as $one) {
            try {
                $office = $this->offices->upkeep(static fn (): WorkforceOffice => WorkforceOffice::query()->with('members')->findOrFail($one->office_id));
                $given += $this->offices->upkeep(fn (): int => $this->settle($office, $one->trigger), $office);
            } catch (\Throwable $broken) {
                report($broken);
            }
        }

        return $given;
    }

    /** Whether anybody at work in this office is set to hear of it. */
    public function isHeardIn(WorkforceOffice $office, string $trigger): bool
    {
        return $this->listening($office, $trigger)->isNotEmpty();
    }

    /** @return Collection<int, WorkforceDeployment> those at work whose terms name it, by number */
    private function listening(WorkforceOffice $office, string $trigger): Collection
    {
        return WorkforceDeployment::query()->where('office_id', $office->id)->whereIn('state', [WorkforceDeployment::ACTIVE, WorkforceDeployment::LIMITED])->where('level', '>=', 2)
            ->whereHas('version', static fn (Builder $version): Builder => $version->withoutGlobalScopes()->whereJsonContains('terms->triggers', $trigger))->with(['version', 'responsible'])->orderBy('id')->get()->keyBy('id');
    }

    private function settle(WorkforceOffice $office, string $trigger): int
    {
        return DB::transaction(function () use ($office, $trigger): int {
            // One at a time in an office: of two looks at once the second finds nothing left.
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['workforce.heard.'.$office->id]);
            $all = WorkforceHeard::query()->where(['office_id' => $office->id, 'trigger' => $trigger, 'state' => WorkforceHeard::WAITING])->orderBy('id')->lockForUpdate()->get();
            [$old, $news] = $all->partition(static fn (WorkforceHeard $one): bool => $one->heard_at->lessThan(now()->subDays((int) config('premier.workforce.heard.old_after_days'))));
            $isCritical = $news->contains('is_critical', true);
            $hasSettled = $isCritical || $news->contains(static fn (WorkforceHeard $one): bool => $one->heard_at->lessThanOrEqualTo(now()->subMinutes((int) config('premier.workforce.heard.settle_minutes'))));

            if (($old->isEmpty() && ! $hasSettled) || ! $this->switch->worksFor($office) || (! $isCritical && $this->hours->isQuietNow($office))) {
                return 0;
            }

            return $this->giveFor($office, $trigger, $old, $hasSettled ? $news : new Collection, $isCritical);
        });
    }

    /**
     * @param  Collection<int, WorkforceHeard>  $old  what waited so long that it is no news any more
     * @param  Collection<int, WorkforceHeard>  $all  what is news and has settled
     */
    private function giveFor(WorkforceOffice $office, string $trigger, Collection $old, Collection $all, bool $isCritical): int
    {
        $first = (int) ($all->first() ?? $old->first())->id;
        $listening = $this->listening($office, $trigger);
        /** @var array<string, list<WorkforceDeployment>> $by who could do each kind of work */
        $by = [];
        $whyNot = $listening->isEmpty() ? self::NOBODY : 'has_no_way_to_do_it';
        $project = null;

        foreach ($listening as $who) {
            if ($isCritical && TriggerCatalogue::isPlannedFor($trigger) && Team::isChief($who)) {
                // More than one kind of work belongs to it, so it is planned. A second Chief of Staff plans no second time.
                $answer = $project ?? $this->projectFor($office, $who, $trigger, $first, $all);
                is_string($answer) ? $whyNot = $answer : $project = $answer;

                continue;
            }

            $work = TriggerCatalogue::workFor($trigger, array_keys(Terms::read($who->version->terms)->skills));
            $why = $work === null ? 'has_no_way_to_do_it' : $this->waking->whyNot($office, $who, $who->responsible_user_id, Waking::HEARD, $first, null, $work->key);

            if ($why === null) {
                $by[$work->key][] = $who;
            } else {
                $whyNot = $why;
            }
        }

        if ($by === [] && $project !== null) {
            $this->put($old, WorkforceHeard::NOTHING, self::OLD, [], []);

            return $this->put($all, $project[1] ? WorkforceHeard::GIVEN : WorkforceHeard::JOINED, null, [], [$project[2]], [$project[0]]) + (int) $project[1];
        }

        if ($by === []) {
            // What passes is waited for, as long as it is still news.
            return $this->put(Waking::passes($whyNot) ? $old : $old->concat($all), WorkforceHeard::NOTHING, $whyNot, [], []);
        }

        $this->put($old, WorkforceHeard::NOTHING, self::OLD, [], []);

        if ($all->isEmpty()) {
            return 0;
        }

        if (! $isCritical && $this->givenToday($office, $trigger) >= (int) config('premier.workforce.heard.a_day')) {
            return $this->put($all, WorkforceHeard::NOTHING, self::ENOUGH, [], []);
        }

        $orders = [];
        $serves = $project === null ? [] : [$project[2]];
        $given = (int) ($project[1] ?? false);
        $isJoined = $given === 0;

        foreach ($by as $key => $some) {
            $who = $this->leastBusy($some);
            $about = 'heard:'.$trigger.':'.$key;
            $open = WorkforceOrder::query()->whateverItNeeds()->where('office_id', $office->id)->where(static fn (Builder $some): Builder => $some->where('about', $about)->orWhere('about', 'like', addcslashes($about, '_%').':%'))
                ->whereNotIn('stage', Stage::settled())->orderByDesc('id')->get(['id', 'about', 'stage']);
            $notBegun = $open->first(static fn (WorkforceOrder $one): bool => in_array($one->stage, self::NOT_BEGUN, true));

            if ($notBegun === null && $open->isNotEmpty() && ! $isCritical) {
                // It is at work on what was known before. This is looked at when that is over.
                return 0;
            }

            // What has begun knows nothing of it, so what is critical stands beside that under a name of its own.
            $about = $notBegun?->about ?? ($open->isEmpty() ? $about : $about.':'.$first);

            $answer = $this->orderFor($office, $who, $trigger, $all, (string) $key, $about, $isCritical);

            if (is_string($answer)) {
                $whyNot = $answer;

                continue;
            }

            [$order, $isNew] = $answer;
            $orders[] = $order;
            $serves = [...$serves, ...array_map(static fn (WorkforceDeployment $one): int => (int) $one->id, $some)];
            $given += (int) $isNew;
            $isJoined = $isJoined && ! $isNew;
        }

        $isNothing = $orders === [] && $project === null;
        $this->put($all, $isNothing ? WorkforceHeard::NOTHING : ($isJoined ? WorkforceHeard::JOINED : WorkforceHeard::GIVEN), $isNothing ? $whyNot : null, $orders, array_values(array_unique($serves)), $project === null ? [] : [$project[0]]);

        return $given;
    }

    /**
     * The words say that something was raised and not what: whoever may read that finds it behind the way back.
     *
     * @param  Collection<int, WorkforceHeard>  $all
     * @return array{0: int, 1: bool, 2: int}|string the project, whether it is a new one and who plans it, or why there is none
     */
    private function projectFor(WorkforceOffice $office, WorkforceDeployment $who, string $trigger, int $first, Collection $all): array|string
    {
        if (($why = $this->waking->whyNot($office, $who, $who->responsible_user_id, Waking::HEARD, $first, null)) !== null) {
            return $why;
        }

        if (($open = $this->projects->notBegun($office)) !== null) {
            return [(int) $open->id, false, (int) $who->id];
        }

        $id = (int) ($all->firstWhere('is_critical', true) ?? $all->first())->id;
        $in = Terms::read($who->version->terms)->language === 'en' ? 'en' : 'ar';
        [$project, $problems, $isNew] = $this->projects->ask($office, $who, (int) $who->responsible_user_id, (string) __('workforce_ops.plans.'.$trigger.'.request', [], $in), Waking::HEARD, $id, 'heard:'.$id, [
            'title' => (string) __('workforce_ops.plans.'.$trigger.'.title', [], $in), 'priority' => 'urgent', 'beside' => true,
        ]);

        return $project === null ? ($problems[0] ?? 'it_could_not_be_given') : [(int) $project->id, $isNew, (int) $who->id];
    }

    /**
     * @param  Collection<int, WorkforceHeard>  $all
     * @return array{0: int, 1: bool}|string the order and whether it is a new one, or why there is none
     */
    private function orderFor(WorkforceOffice $office, WorkforceDeployment $who, string $trigger, Collection $all, string $method, string $about, bool $isCritical): array|string
    {
        $work = Methods::all()[$method];
        $names = TriggerCatalogue::names($trigger);
        $title = $purpose = [];

        foreach (['en', 'ar'] as $locale) {
            $title[$locale] = $work->names[$locale].' ('.$names[$locale].')';
            $purpose[$locale] = (string) __('workforce_ops.purpose_of_what_was_heard', ['what' => $names[$locale], 'times' => $all->count(), 'last' => $all->max('happened_at')->toDateString()], $locale);
        }

        $answer = $this->waking->give($office, $who, (int) $who->responsible_user_id, Waking::HEARD, (int) $all->first()->id, $title, $purpose, $work->purpose, [
            'input' => ['method' => $method], 'priority' => $isCritical ? 'urgent' : 'normal', 'about' => $about, 'evidence' => hash('sha256', $all->pluck('key')->sort()->implode('|')),
            'sources' => $all->filter(static fn (WorkforceHeard $one): bool => $one->subject_type !== null && $one->subject_id !== null)->unique(static fn (WorkforceHeard $one): string => $one->subject_type.$one->subject_id)->take(20)
                ->map(static fn (WorkforceHeard $one): array => ['type' => $one->subject_type, 'id' => $one->subject_id])->values()->all(),
        ]);

        return $answer->order === null ? ($answer->problems[0] ?? 'it_could_not_be_given') : [(int) $answer->order->id, $answer->created];
    }

    /** @param  list<WorkforceDeployment>  $some */
    private function leastBusy(array $some): WorkforceDeployment
    {
        $open = WorkforceOrder::query()->whateverItNeeds()->whereIn('deployment_id', array_map(static fn (WorkforceDeployment $one): int => (int) $one->id, $some))->whereNotIn('stage', Stage::settled())
            ->groupBy('deployment_id')->selectRaw('deployment_id, count(*) as n')->toBase()->pluck('n', 'deployment_id');
        usort($some, static fn (WorkforceDeployment $one, WorkforceDeployment $other): int => [$open[$one->id] ?? 0, $one->id] <=> [$open[$other->id] ?? 0, $other->id]);

        return $some[0];
    }

    private function givenToday(WorkforceOffice $office, string $trigger): int
    {
        return WorkforceOrder::query()->whateverItNeeds()->where('office_id', $office->id)->where('about', 'like', 'heard:'.addcslashes($trigger, '_%').':%')->where('created_at', '>=', now()->subDay()->utc())->count();
    }

    /**
     * @param  Collection<int, WorkforceHeard>  $all
     * @param  list<int>  $orders
     * @param  list<int>  $serves
     * @param  list<int>  $projects
     */
    private function put(Collection $all, string $state, ?string $why, array $orders, array $serves, array $projects = []): int
    {
        WorkforceHeard::query()->whereKey($all->pluck('id')->all())->update(['state' => $state, 'why' => $why, 'settled_at' => now(), 'orders' => json_encode($orders), 'serves' => json_encode($serves), 'projects' => json_encode($projects), 'updated_at' => now()]);

        return 0;
    }
}
