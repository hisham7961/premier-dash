<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Domain\Workforce\Skills\Figure;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceReview;
use ArrayObject;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What happened to the work of some employees of one office over some days, read once from the records of the checks,
 * the reviews, the results and the runs. It holds numbers of orders and codes, and no figure, name or sentence.
 */
final readonly class MeasureRecords
{
    /** The aims whose records say how many of how many; of the others it is enough whether they held. @var list<string> */
    public const COUNTED = ['agrees_with_the_engine', 'says_what_is_missing'];

    /**
     * @param  Collection<int, object>  $checks  the first going through the gate of each aim: order_id, deployment_id, version_id, key, state, saw
     * @param  Collection<int, object>  $reviews  given: order_id, worker_id, worker_version_id, verdict, issues, by_ai, kind. Of the looks at results only the first of each work, whenever it was
     * @param  Collection<int, object>  $orders  by number: id, deployment_id, version_id, kind, work, stage, responsible, given_now, and due_now and look_now where that day lies in these days
     * @param  array<int, true>  $sentBack  orders something of which went back
     * @param  Collection<int, object>  $runs  ended: deployment_id, version_id, outcome, broke, seconds, model
     * @param  Collection<int, object>  $findings  found by a reviewing employee: reviewer, version, stage of the work it became
     * @param  Collection<int, object>  $handed  work given by an employee: by, version, id, stage, went_back
     * @param  Collection<int, object>  $forecasts  given: deployment_id, version_id, order_id, came, and the error in thousandths, null where it came to nought and was not said to
     * @param  ArrayObject<string, Collection<int, Collection<int, object>>>  $ofEach  the same, divided by employee when the first of them is asked for
     * @param  ArrayObject<string, Collection<int, int>>  $counted  the orders there were results of, found once for all the measures
     * @param  array<int, int>  $leftOut  by employee: pieces of work that are not counted here, since whoever reads may not open them
     */
    private function __construct(
        public Collection $checks,
        public Collection $reviews,
        public Collection $orders,
        public array $sentBack,
        public Collection $runs,
        public Collection $findings,
        public Collection $handed,
        public Collection $forecasts,
        public CarbonImmutable $now,
        public array $leftOut = [],
        private ArrayObject $ofEach = new ArrayObject,
        private ArrayObject $counted = new ArrayObject,
    ) {}

    /**
     * @param  list<int>  $employees
     * @param  bool  $eachCheck  false where nothing is asked but how often a result was accepted: which work had a result is known then, and no check by its aim, no run, nothing sent back, found or handed over and no forecast is read
     */
    public static function of(WorkforceOffice $office, array $employees, CarbonImmutable $from, CarbonImmutable $until, bool $eachCheck = true): self
    {
        [$first, $last] = [$from->toDateString(), $until->subDay()->toDateString()];
        [$office, $from, $until] = [(int) $office->id, $from->utc()->toDateTimeString(), $until->utc()->toDateTimeString()];
        // What was looked at in the month is told by its first look, in whichever month that was: only the work of this month is gone through for it, not every check there is.
        $worked = DB::table('workforce_checks')->select('order_id')->distinct()->where('office_id', $office)->where('moment', 'after')->whereIn('deployment_id', $employees)->where('created_at', '>=', $from)->where('created_at', '<', $until);
        // Only what is needed of them is carried through the sorting: what a check saw is long.
        $saw = $eachCheck ? "case when key in ('".implode("', '", self::COUNTED)."') then saw end as saw" : 'null as saw';
        $firsts = DB::table('workforce_checks')->selectRaw("distinct on (order_id, plan_version, key) order_id, plan_version, key, id, office_id, deployment_id, version_id, state, created_at, {$saw}")->where('moment', 'after')->whereRaw("order_id = any(array({$worked->toSql()}))", $worked->getBindings())
            ->orderBy('order_id')->orderBy('plan_version')->orderBy('key')->orderBy('id');
        $checks = DB::query()->fromSub($firsts, 'c')->where('c.office_id', $office)->whereIn('c.deployment_id', $employees)->where('c.created_at', '>=', $from)->where('c.created_at', '<', $until)
            ->when(! $eachCheck, static fn ($which) => $which->distinct())
            ->get(! $eachCheck ? ['c.order_id', 'c.deployment_id', 'c.version_id', DB::raw("'any' as key"), DB::raw("'not_told' as state"), 'c.saw'] : ['c.order_id', 'c.deployment_id', 'c.version_id', 'c.key', 'c.state', 'c.saw'])
            ->each(static fn (object $one) => $one->saw = $one->saw === null ? [] : json_decode($one->saw, true));
        $looks = [WorkforceReview::DUE, WorkforceReview::SAMPLE];
        $reviews = DB::table('workforce_reviews as v')->where('office_id', $office)->where('state', 'given')->whereIn('worker_id', $employees)->where('given_at', '>=', $from)->where('given_at', '<', $until)->where('verdict', '<>', 'cannot_say')
            // What came back and was accepted later was not accepted the first time, in whichever month that was.
            ->where(static fn ($any) => $any->whereNotIn('kind', $looks)->orWhereNotExists(static fn ($earlier) => $earlier->selectRaw('1')->from('workforce_reviews as e')->whereColumn('e.order_id', 'v.order_id')->whereIn('e.kind', $looks)
                ->where('e.state', 'given')->where('e.verdict', '<>', 'cannot_say')->whereRaw('(e.given_at, e.id) < (v.given_at, v.id)')))
            ->orderBy('given_at')->orderBy('id')->get(['order_id', 'worker_id', 'worker_version_id', 'verdict', 'findings', 'reviewer_deployment_id', 'kind'])
            ->map(static fn (object $one): object => (object) ['order_id' => (int) $one->order_id, 'deployment_id' => (int) $one->worker_id, 'version_id' => (int) $one->worker_version_id, 'verdict' => $one->verdict,
                'issues' => array_column(json_decode($one->findings, true), 'issue'), 'by_ai' => $one->reviewer_deployment_id !== null, 'kind' => $one->kind]);
        $orders = DB::table('workforce_orders as o')->leftJoin('tasks as t', 't.id', '=', 'o.task_id')->where('o.office_id', $office)->whereIn('o.deployment_id', $employees)
            ->where(static fn ($any) => $any->whereIntegerInRaw('o.id', array_keys($checks->pluck('order_id', 'order_id')->all() + $reviews->pluck('order_id', 'order_id')->all()))
                ->orWhere(static fn ($due) => $due->where('o.due_at', '>=', $from)->where('o.due_at', '<', $until))
                ->orWhereBetween('o.look_on', [$first, $last])
                ->orWhere(static fn ($given) => $given->where('o.created_at', '>=', $from)->where('o.created_at', '<', $until)))
            ->get(['o.id', 'o.deployment_id', 'o.version_id', 'o.kind', 'o.stage', 'o.due_at', 'o.look_on', 'o.responsible_user_id', 't.completed_at', DB::raw("coalesce(o.skill_key, o.input->>'method', 'none') as work"), DB::raw("(o.created_at >= '{$from}' and o.created_at < '{$until}') as given_now"),
                DB::raw("coalesce(o.due_at >= '{$from}' and o.due_at < '{$until}', false) as due_now"), DB::raw("coalesce(o.look_on between '{$first}' and '{$last}', false) as look_now")])->keyBy('id');

        if (! $eachCheck) {
            return new self($checks, $reviews, $orders, [], new Collection, new Collection, new Collection, new Collection, CarbonImmutable::now());
        }

        $sentBack = DB::table('workforce_deliverables')->where('office_id', $office)->whereIntegerInRaw('order_id', $orders->keys())->whereIn('state', ['sent_back', 'refused'])->distinct()->pluck('order_id')->mapWithKeys(static fn (int $id): array => [$id => true])->all();
        $runs = DB::table('workforce_runs as r')->where('r.office_id', $office)->whereIn('r.deployment_id', $employees)->where('r.state', 'ended')->where('r.ended_at', '>=', $from)->where('r.ended_at', '<', $until)
            ->leftJoin('workforce_deliverables as d', 'd.run_id', '=', 'r.id')
            ->get(['r.order_id', 'r.deployment_id', 'r.version_id', 'r.outcome', 'd.model', 'r.seconds', DB::raw("(r.outcome = 'failed' or (r.outcome = 'retry' and r.why <> 'it_did_not_pass')) as broke")]);
        $findings = collect(DB::select("select v.reviewer_deployment_id as deployment_id, v.reviewer_version_id as version_id, o.id as order_id, o.stage from workforce_reviews v
            cross join lateral jsonb_array_elements(v.findings) f join workforce_orders o on o.id = (f->>'order')::bigint
            where v.office_id = ? and v.state = 'given' and v.given_at >= ? and v.given_at < ? and v.reviewer_deployment_id = any(?::bigint[])", [$office, $from, $until, '{'.implode(',', $employees).'}']));
        $handed = DB::table('workforce_orders as o')->join('workforce_orders as p', 'p.id', '=', 'o.parent_id')->where('o.office_id', $office)->whereIn('o.asked_by_deployment_id', $employees)->where('o.created_at', '>=', $from)->where('o.created_at', '<', $until)
            ->get(['o.id as order_id', 'o.asked_by_deployment_id as deployment_id', 'p.version_id', 'o.stage', DB::raw("exists (select 1 from workforce_deliverables d where d.order_id = o.id and d.state in ('sent_back', 'refused')) as went_back")]);

        return new self($checks, $reviews, $orders, $sentBack, $runs, $findings, $handed, self::forecasts($office, $employees, $from, $until), CarbonImmutable::now());
    }

    /**
     * The same of one employee, one version, and some kinds of work only.
     *
     * @param  list<string>|null  $works
     */
    public function only(int $deployment, ?int $version = null, ?array $works = null): self
    {
        // Of one employee as a whole everything is theirs.
        $isTheirs = $version === null && $works === null ? null : fn (object $one): bool => ($version === null || (int) $one->version_id === $version)
            && ($works === null || in_array($this->orders->get((int) $one->order_id)?->work, $works, true));
        $orders = $this->ofOne('orders', $deployment)->filter(static fn (object $one): bool => ($version === null || (int) $one->version_id === $version) && ($works === null || in_array($one->work, $works, true)));

        return new self($this->ofOne('checks', $deployment)->filter($isTheirs), $this->ofOne('reviews', $deployment)->filter($isTheirs), $orders, array_intersect_key($this->sentBack, $orders->all()), $this->ofOne('runs', $deployment)->filter($isTheirs),
            $works === null ? $this->ofOne('findings', $deployment)->filter($isTheirs) : collect(), $works === null ? $this->ofOne('handed', $deployment)->filter($isTheirs) : collect(), $this->ofOne('forecasts', $deployment)->filter($isTheirs), $this->now, array_intersect_key($this->leftOut, [$deployment => true]));
    }

    /**
     * What is held of one employee. All of it is divided once: looking through everything for each employee in turn
     * takes as many times longer as there are employees.
     *
     * @return Collection<int, object>
     */
    private function ofOne(string $what, int $deployment): Collection
    {
        $this->ofEach[$what] ??= $this->{$what}->groupBy(static fn (object $one): int => (int) $one->deployment_id, true);

        return $this->ofEach[$what]->get($deployment) ?? new Collection;
    }

    /**
     * The same without the work whoever reads may not open, and with how much that is. An order counts as closed to
     * them where it is itself, or where one of its results is.
     */
    public function openToTheReader(): self
    {
        $of = [];

        foreach ([$this->orders->map(static fn (object $one): object => (object) ['order_id' => $one->id, 'deployment_id' => $one->deployment_id]), $this->checks, $this->reviews, $this->runs, $this->findings, $this->handed, $this->forecasts] as $records) {
            foreach ($records as $one) {
                $of[(int) $one->order_id] ??= (int) $one->deployment_id;
            }
        }

        $all = array_keys($of);
        $made = static fn (): Builder => WorkforceDeliverable::query()->whereIntegerInRaw('order_id', $all);
        // Numbers alone: asked of the models themselves, each of the ten thousand would be made one first.
        $open = WorkforceOrder::query()->whereKey($all)->toBase()->pluck('id')->map(intval(...))->all();
        $shut = array_fill_keys([
            ...array_diff($all, $open),
            ...$made()->whateverItNeeds()->whereNotIn('id', $made()->select('id'))->toBase()->distinct()->pluck('order_id')->map(intval(...))->all(),
        ], true);

        if ($shut === []) {
            return $this;
        }

        $isOpen = static fn (object $one): bool => ! isset($shut[(int) $one->order_id]);

        return new self($this->checks->filter($isOpen), $this->reviews->filter($isOpen), $this->orders->filter(static fn (object $one): bool => ! isset($shut[(int) $one->id])), array_diff_key($this->sentBack, $shut),
            $this->runs->filter($isOpen), $this->findings->filter($isOpen), $this->handed->filter($isOpen), $this->forecasts->filter($isOpen), $this->now, array_count_values(array_intersect_key($of, $shut)));
    }

    /**
     * The checks of these aims that applied, whoever asks for another aim of the same work finds them laid out.
     *
     * @param  list<string>  $keys
     * @return Collection<int, object>
     */
    public function checked(array $keys): Collection
    {
        if (! isset($this->counted['checked'])) {
            $by = [];

            foreach ($this->checks as $one) {
                $one->state === Found::NOT_APPLICABLE || $by[$one->key][] = $one;
            }

            $this->counted['checked'] = new Collection($by);
        }

        return new Collection(array_merge(...array_map(fn (string $key): array => $this->counted['checked']->get($key, []), $keys)));
    }

    /** @return Collection<int, int> the orders there were results of, each once */
    public function withAResult(): Collection
    {
        return $this->counted['results'] ??= new Collection(array_keys($this->checks->mapWithKeys(static fn (object $one): array => [(int) $one->order_id => true])->all()));
    }

    /** @return list<string> the kinds of work there were results of */
    public function works(): array
    {
        return $this->withAResult()->map(fn (int $id): ?string => $this->orders->get($id)?->work)->filter()->unique()->sort()->values()->all();
    }

    /**
     * Figures that were given as an estimate for a day, and that a later result of the office gives as measured.
     *
     * @param  list<int>  $employees
     * @return Collection<int, object>
     */
    private static function forecasts(int $office, array $employees, string $from, string $until): Collection
    {
        $came = collect();
        $found = DB::select("select d.order_id, d.deployment_id, d.version_id, f->>'value' as said, (
                select g->>'value' from workforce_deliverables m cross join lateral jsonb_array_elements(m.content->'figures') g
                where m.office_id = d.office_id and m.state = 'passed' and m.id > d.id and m.created_at < ? and g->>'key' = f->>'key' and g->>'basis' is not distinct from f->>'basis' and g->>'currency' is not distinct from f->>'currency'
                    and g->>'as_of' = f->>'as_of' and coalesce((g->>'estimated')::boolean, false) = false and g->>'value' is not null
                    and m.content->'asked'->'period' is not distinct from d.content->'asked'->'period' and m.content->'asked'->'companies' is not distinct from d.content->'asked'->'companies'
                order by m.id limit 1) as came
            from workforce_deliverables d cross join lateral jsonb_array_elements(d.content->'figures') f
            where d.office_id = ? and d.state = 'passed' and d.deployment_id = any(?::bigint[]) and d.created_at >= ? and d.created_at < ? and coalesce((f->>'estimated')::boolean, false) and f->>'value' is not null", [$until, $office, '{'.implode(',', $employees).'}', $from, $until]);

        foreach ($found as $one) {
            $error = null;

            // Nothing is so many hundredths of nought: said to be nought it was right, and anything else was missed.
            if ($one->came !== null && BigDecimal::of($one->came)->isZero()) {
                $error = BigDecimal::of($one->said)->isZero() ? 0 : null;
            } elseif ($one->came !== null) {
                $error = BigDecimal::of($one->said)->minus($one->came)->abs()->multipliedBy(1000)->dividedBy(BigDecimal::of($one->came)->abs(), 0, RoundingMode::HalfUp)->toInt();
            }

            $came->push((object) ['order_id' => (int) $one->order_id, 'deployment_id' => (int) $one->deployment_id, 'version_id' => (int) $one->version_id, 'came' => $one->came !== null, 'error' => $error]);
        }

        return $came;
    }
}
