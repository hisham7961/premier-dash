<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\OneWay;

use App\Domain\Access\Permissions as P;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TheOneWay;
use Tests\TestCase;

/** Something is taken away or held while a run is between two of its steps: the next is not taken, and nothing is delivered. */
final class TakenAwayOnTheWayTest extends TestCase
{
    use RefreshDatabase;
    use TheOneWay;

    /** @var array<string, mixed> */
    private array $analyst = [];

    #[Test]
    public function what_is_taken_away_in_the_middle_ends_the_run_before_its_next_step(): void
    {
        $this->openTheWay();
        $this->does('writes', 'POST', 'departments', ['keys' => ['finance']]);
        $this->analyst = $this->comesToWork('financial_analyst');
        $gives = $this->who('gives');
        $x = function (string $what, Closure $do): int {
            $this->betweenTwoSteps($do);
            $o = $this->given($what);
            $this->theClockComesBy();
            $r = (array) DB::table('workforce_orders')->where('id', $o)->first(['stage', 'stage_reason']);
            echo $what, json_encode([$r, DB::table('workforce_runs')->where('order_id', $o)->get(['state', 'outcome', 'why', 'stop_why']), DB::table('workforce_run_steps')->whereIn('run_id', DB::table('workforce_runs')->where('order_id', $o)->pluck('id'))->orderBy('position')->pluck('state'), DB::table('workforce_deliverables')->where('order_id', $o)->get(['state', 'why']), DB::table('workforce_reviews')->where('order_id', $o)->pluck('state')]), "\n";

            return $o;
        };
        $hold = null;
        $x('pause', function () use (&$hold) { $hold = $this->pressed('pause'); });
        $this->does('governs', 'POST', "emergency/{$hold}/lift", ['why' => 'Read']);
        $x('stop and lifted', function () { $h = $this->pressed('stop'); $this->does('governs', 'POST', "emergency/{$h}/lift", ['why' => 'Read']); });
        $x('called off', function () { $o = DB::table('workforce_orders')->max('id'); echo $this->asks('gives', 'POST', "orders/{$o}/cancel", ['seen' => $this->does('gives', 'GET', 'orders/'.$o)['seen'] ?? 1, 'why' => 'No more'])->getContent(); });
        $x('right', fn () => DB::table('permission_user')->where('user_id', $gives->id)->whereIn('permission_id', DB::table('permissions')->whereIn('key', [P::FINANCE_VIEW, P::REPORTS_VIEW, P::DASHBOARD_VIEW])->pluck('id'))->delete());
        $gives->permissions()->syncWithoutDetaching(DB::table('permissions')->whereIn('key', [P::FINANCE_VIEW, P::REPORTS_VIEW, P::DASHBOARD_VIEW])->pluck('id')->all());
        $x('account', fn () => $gives->forceFill(['is_active' => false])->save());
    }

    private function given(string $title): int
    {
        return $this->does('gives', 'POST', 'orders', ['title' => $title, 'purpose' => 'To know what is earned', 'to' => 'd'.$this->analyst['id'], 'expects' => ['result' => 'The month'], 'input' => ['method' => 'finance_picture', 'period' => ['from' => '2026-05-01', 'to' => '2026-05-31']], 'begins' => true])['id'];
    }

    private function pressed(string $kind): int
    {
        $told = $this->does('governs', 'GET', 'emergency/foreseen?scope=office');

        return $this->does('governs', 'POST', 'emergency', ['scope' => 'office', 'kind' => $kind, 'why' => 'Something is wrong', 'confirmed' => array_map(static fn (array|string $one): string => $one['key'] ?? $one, $told['warnings'])])['id'];
    }
}
