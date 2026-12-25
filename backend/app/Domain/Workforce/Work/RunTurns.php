<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\Stage;
use App\Jobs\Workforce\CarryARun;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRun;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Whose turn it is, for whatever begins a run: the board, a yes, a second try, a schedule or something that was heard.
 * The lane is shared by all offices. The one with the fewest runs under way comes first, then critical work, though of
 * one office never twice in a row while others wait, then whoever waited longest, and no office takes the whole of it.
 * Inside an office it goes by what is critical, by what is due within a day, by priority, by day and by age, and an
 * employee works on no more at once than its terms say.
 */
final readonly class RunTurns
{
    /** Of an office that rests nothing begins, and nothing of what waits on the board. What was told to end is brought to its end there too. */
    private const WAITING = <<<'SQL'
        FROM workforce_runs r
        JOIN workforce_orders o ON o.id = r.order_id
        JOIN workforce_deployments d ON d.id = r.deployment_id
        JOIN workforce_offices f ON f.id = r.office_id
        LEFT JOIN LATERAL (
            SELECT count(*) AS under_way FROM workforce_runs b WHERE b.office_id = r.office_id AND b.state IN ('running', 'stopping') AND b.lease_until > :now1
        ) a ON true
        LEFT JOIN LATERAL (SELECT max(b.heard_at) AS last_served FROM workforce_runs b WHERE b.office_id = r.office_id) s ON true
        WHERE (
            (:on AND f.state = 'on' AND ((r.state = 'queued' AND o.stage <> 'waiting' AND (r.not_before IS NULL OR r.not_before <= :now2)) OR (r.state = 'running' AND r.lease_until <= :now3)))
            OR (r.state = 'stopping' AND r.lease_until <= :now4)
        )
        AND a.under_way < :of_an_office
        AND (SELECT count(*) FROM workforce_runs e WHERE e.deployment_id = r.deployment_id AND e.state IN ('running', 'stopping') AND e.lease_until > :now5) < greatest(1, d.at_once)
        SQL;

    public function __construct(private OfficeContext $offices, private WorkforceSwitch $switch, private RunBook $book, private OrderBoard $board, private RoomOnTheMachine $room) {}

    /** @return array{run: int, lease: string}|null the next one, now held by whoever asked; null where nobody's turn has come */
    public function claim(): ?array
    {
        return DB::transaction(function (): ?array {
            DB::select("SELECT pg_advisory_xact_lock(hashtextextended('workforce.turns', 0))");

            if ($this->underWay() >= $this->room->places()) {
                return null;
            }

            $next = DB::selectOne('SELECT r.id, r.state '.self::WAITING." ORDER BY (r.state = 'stopping') DESC, a.under_way, (o.priority::text = 'urgent' AND s.last_served IS DISTINCT FROM (SELECT max(b.heard_at) FROM workforce_runs b)) DESC, s.last_served NULLS FIRST,
                (o.priority::text = 'urgent') DESC, (o.due_at IS NOT NULL AND o.due_at <= :soon) DESC, array_position(ARRAY['urgent', 'high', 'normal', 'low'], o.priority::text), o.due_at NULLS LAST, r.queued_at, r.id LIMIT 1 FOR UPDATE OF r SKIP LOCKED", $this->asked() + ['soon' => now()->addDay()->utc()->toIso8601String()], false);

            if ($next === null) {
                return null;
            }

            $lease = (string) Str::uuid();
            $now = now()->utc()->toIso8601String();
            DB::update("UPDATE workforce_runs SET state = CASE WHEN state = 'stopping' THEN state ELSE 'running' END, taken_up = taken_up + ?, lease = ?, lease_until = ?, heard_at = ?, not_before = NULL, updated_at = ? WHERE id = ?", [
                $next->state === WorkforceRun::QUEUED ? 0 : 1, $lease, now()->addSeconds((int) config('premier.workforce.runs.lease_seconds'))->utc()->toIso8601String(), $now, $now, $next->id,
            ]);

            return ['run' => (int) $next->id, 'lease' => $lease];
        });
    }

    /** How many could be begun now, no more than there are places. */
    public function waiting(): int
    {
        $free = max(0, $this->room->places() - $this->underWay());

        return $free === 0 ? 0 : min($free, (int) DB::selectOne('SELECT count(*) AS n '.self::WAITING, $this->asked(), false)->n);
    }

    /**
     * The look of every minute: what is due once more is queued, what stands in the queue without a run gets one, and
     * for whatever could begin somebody is called.
     *
     * @return int how many were called
     */
    public function goOver(): int
    {
        if ($this->switch->isOn()) {
            foreach ($this->offices->upkeep(static fn (): array => WorkforceOffice::query()->where('state', '<>', WorkforceOffice::OFF)->orderBy('id')->get()->all()) as $office) {
                try {
                    $this->offices->upkeep(function () use ($office): void {
                        $this->takeUpWhatIsWithNobody($office);
                        $office->state === WorkforceOffice::ON && $this->inOrder($office);
                    }, $office);
                } catch (\Throwable $broken) {
                    report($broken);
                }
            }
        }

        return $this->call();
    }

    /** Asks for one worker for each run that may begin now. */
    public function call(): int
    {
        $called = $this->waiting();

        for ($i = 0; $i < $called; $i++) {
            CarryARun::dispatch();
        }

        return $called;
    }

    /** Told as being worked on, and nobody is: it goes back to the queue, or to where it waits, and what was to end ends. */
    private function takeUpWhatIsWithNobody(WorkforceOffice $office): void
    {
        foreach ($this->withoutARun($office, [Stage::Running, Stage::Stopping]) as $id) {
            DB::transaction(function () use ($office, $id): void {
                OrderBoard::holdTheWorkOf((int) $office->id);
                $order = WorkforceOrder::query()->find($id);

                match ($order === null || WorkforceRun::query()->where('order_id', $id)->where('state', '<>', WorkforceRun::ENDED)->exists() ? null : $order->stage) {
                    Stage::Running => $this->board->move($order, Stage::Queued, Actor::platform()),
                    Stage::Stopping => $this->board->stopped($order),
                    default => null,
                };
            });
        }
    }

    /**
     * @param  list<Stage>  $stages
     * @return Collection<int, int> work of employees that nobody carries
     */
    private function withoutARun(WorkforceOffice $office, array $stages): Collection
    {
        return WorkforceOrder::query()->where('office_id', $office->id)->whereIn('stage', array_column($stages, 'value'))->whereNotNull('deployment_id')->whereNotNull('on_behalf_of')
            ->whereNotExists(static fn ($run) => $run->selectRaw('1')->from('workforce_runs')->whereColumn('workforce_runs.order_id', 'workforce_orders.id')->where('workforce_runs.state', '<>', WorkforceRun::ENDED))->orderBy('id')->pluck('id');
    }

    private function inOrder(WorkforceOffice $office): void
    {
        foreach (WorkforceOrder::query()->where('office_id', $office->id)->where('stage', Stage::RetryScheduled->value)->where('retry_at', '<=', now())->orderBy('id')->get() as $order) {
            $this->board->move($order, Stage::Queued, Actor::platform());
        }

        foreach ($this->withoutARun($office, [Stage::Queued]) as $id) {
            DB::transaction(function () use ($office, $id): void {
                OrderBoard::holdTheWorkOf((int) $office->id);
                $order = WorkforceOrder::query()->find($id);
                $order?->stage === Stage::Queued && $order->deployment_id !== null && $this->book->open($order);
            });
        }
    }

    private function underWay(): int
    {
        return (int) DB::selectOne("SELECT count(*) AS n FROM workforce_runs WHERE state IN ('running', 'stopping') AND lease_until > ?", [now()->utc()->toIso8601String()], false)->n;
    }

    /** @return array<string, mixed> */
    private function asked(): array
    {
        $now = now()->utc()->toIso8601String();

        return ['now1' => $now, 'now2' => $now, 'now3' => $now, 'now4' => $now, 'now5' => $now, 'on' => $this->switch->isOn(), 'of_an_office' => (int) config('premier.workforce.runs.of_an_office')];
    }
}
