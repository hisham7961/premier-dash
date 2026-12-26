<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Work;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Gates;
use App\Domain\Workforce\Contracts\Runner;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Contracts\SkillDesk;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Orders\Stage;
use App\Domain\Workforce\Quality\Checked;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Work\RunCarrier;
use App\Domain\Workforce\Work\RunTurns;
use App\Models\WorkforceOrder;
use Closure;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedSkills;
use Tests\Support\WorkersOfTheirOwn;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** Several workers on connections of their own, for one piece of work that was told of several times. */
final class WorkersAtOnceTest extends TestCase
{
    use WorkersOfTheirOwn;
    use WorkforceWorld;

    #[Test]
    public function one_of_them_does_it_and_it_is_done_once(): void
    {
        $this->openTheOffices();
        $order = $this->order($this->oursOffice, $this->employ($this->oursOffice, ['skills' => [['key' => 'sales', 'version' => 1]]]), ['stage' => 'queued', 'skill_key' => 'sales', 'expects' => ['result' => 'What was earned']]);

        $said = $this->atOnce(self::class, array_fill(0, 5, [(string) $order->id]));

        $this->assertSame([1], array_values(array_unique(array_column($said, 'run'))), 'Told of five times, it is one run.');
        $this->assertSame(1, array_sum(array_column($said, 'did')));
        $this->assertSame([1, 1], [DB::table('workforce_runs')->count(), DB::table('workforce_deliverables')->count()]);
        $this->assertSame([1], DB::table('workforce_run_steps')->distinct()->pluck('tries')->all());
        $this->assertSame(Stage::Completed, $this->stageOf($order), (string) $order->stage_reason);
        // One event for the beginning and one for the end, whoever told it.
        $this->assertSame([1, 1, 1], array_map(static fn (string $type): int => DB::table('workforce_events')->where('order_id', $order->id)->where('type', $type)->count(), ['run.began', 'run.ended', 'deliverable.made']));
    }

    /** @return array{run: int, did: int} */
    public static function work(string ...$with): array
    {
        return self::does((int) $with[0], static fn (): SkillResult => self::found(), 200_000);
    }

    /**
     * What one worker does in a process of its own: it begins the work, and carries for so long whichever run is given it.
     *
     * @param  Closure(ActingFor): SkillResult  $came  what comes of the skill, for whom it is used
     * @return array{run: int, did: int}
     */
    public static function does(int $order, Closure $came, int $takes): array
    {
        config(['queue.default' => 'null']);
        $skills = new InventedSkills(['sales' => []], ['sales' => static function (ActingFor $acting) use ($came, $takes): SkillResult {
            usleep($takes);

            return $came($acting);
        }]);
        app()->instance(SkillCatalogue::class, $skills);
        app()->instance(SkillDesk::class, $skills);
        app()->instance(Gates::class, new class implements Gates
        {
            public function before(ActingFor $acting, WorkforceOrder $order): Checked
            {
                return new Checked(true, [], 'none');
            }

            public function after(int $deliverable): Checked
            {
                return new Checked(true, [], 'none');
            }
        });
        $run = app(OfficeContext::class)->upkeep(static function () use ($order): ?int {
            $order = WorkforceOrder::query()->with(['deployment.version', 'behalf', 'office'])->findOrFail($order);

            return app(Runner::class)->begin($order, ActingFor::employee($order->deployment, $order->behalf, $order->office, [], $order))->run;
        });
        $mine = app(RunTurns::class)->claim();
        $mine === null || app(RunCarrier::class)->carry($mine['run'], $mine['lease']);

        // The number of the run in its order, which is one however often it was told of.
        return ['run' => $run === null ? 0 : (int) DB::table('workforce_runs')->where('id', $run)->value('number'), 'did' => (int) ($mine !== null)];
    }
}
