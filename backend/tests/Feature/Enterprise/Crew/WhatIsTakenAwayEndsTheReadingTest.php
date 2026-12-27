<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Crew;

use App\Domain\Access\Permissions as P;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\TellsByFile;
use Tests\Support\TheOneWay;
use Tests\TestCase;

/**
 * Work over the connectivity center that was given, and then a right, a company, the center or the whole office is taken
 * away while it waits or between two of its steps. Whatever was allowed when it was given, it reads nothing more.
 */
final class WhatIsTakenAwayEndsTheReadingTest extends TestCase
{
    use EnterpriseWorld;
    use RefreshDatabase;
    use TellsByFile;
    use TheOneWay;

    /** What it had begun with, and nothing after it. */
    private const array READ_NOTHING = ['recall' => 'done', 'skill' => 'refused', 'result' => 'waiting', 'check' => 'waiting'];

    /** @var array<string, mixed> */
    private array $analyst;

    #[Test]
    public function what_is_taken_away_while_it_waits_or_between_two_steps_is_not_read_any_more(): void
    {
        $this->openTheWay();
        $this->turnTheEnterprise(true);
        $this->turnTheEnterprise(true, $this->ours);
        $this->tellByFile($this->ours, 'payment_account', 'payouts', [['key' => 'P-1', 'state' => 'paid', 'reference' => 'PAYOUT-0001', 'currency' => 'KWD', 'amount' => '873.250', 'gross' => '900.000', 'fees' => '26.750', 'made_on' => '2026-05-10', 'expected_on' => '2026-05-12']]);
        $this->analyst = $this->isAtWorkAlready('cash_flow_analyst');

        // Nothing is taken away, and it reads.
        $whole = $this->given('Whole');
        $this->theClockComesBy();
        self::assertSame('in_review', $this->stands($whole));
        self::assertSame(['recall' => 'done', 'skill' => 'done', 'result' => 'done', 'check' => 'done'], $this->steps($whole));
        self::assertStringContainsString('873.250', $this->told($whole));

        $gives = $this->who('gives');
        $right = ['user_id' => $gives->id, 'permission_id' => DB::table('permissions')->where('key', P::ENTERPRISE_VIEW_TREASURY)->value('id')];
        $isTaken = static fn () => DB::table('permission_user')->where($right)->delete();
        $isBack = static fn () => DB::table('permission_user')->insert($right);

        // A right of whoever gave the work, between two steps and while it waits its turn.
        $this->assertReadNothing($this->doneWhile('A right on the way', $isTaken), 'not_permitted');
        $isBack();
        $waits = $this->given('A right in the queue');
        $isTaken();
        $this->theClockComesBy();
        $this->assertReadNothing($waits, 'not_permitted');
        $isBack();

        // The center for one company, and for all of them.
        $this->assertReadNothing($this->doneWhile('The company', fn () => $this->turnTheEnterprise(false, $this->ours)), 'something_is_missing');
        $this->turnTheEnterprise(true, $this->ours);
        $this->assertReadNothing($this->doneWhile('The center', fn () => $this->turnTheEnterprise(false)), 'something_is_missing');
        $this->turnTheEnterprise(true);

        // The office is told to rest. Whoever lets it go on is written down, and what is allowed is asked again then.
        $hold = null;
        $one = $this->given('Rests, and goes on');
        $this->betweenTwoSteps(function () use (&$hold): void {
            $hold = $this->pressed('pause');
        });
        $this->theClockComesBy();
        self::assertSame(['waiting', ['recall' => 'done', 'skill' => 'waiting', 'result' => 'waiting', 'check' => 'waiting']], [$this->stands($one), $this->steps($one)]);
        $isTaken();
        $this->does('governs', 'POST', "emergency/{$hold}/lift", ['why' => 'It was nothing']);
        $this->theClockComesBy();
        $this->assertReadNothing($one, 'not_permitted');
        $isBack();
        $kept = DB::table('workforce_holds')->where('id', $hold)->first(['asked_by', 'lifted_by', 'lifted_why']);
        self::assertSame([(int) $this->who('governs')->id, (int) $this->who('governs')->id, 'It was nothing'], [(int) $kept->asked_by, (int) $kept->lifted_by, $kept->lifted_why]);

        $stopped = $this->doneWhile('Stopped', fn () => $this->pressed('stop'));
        self::assertSame(['waiting', 'waiting'], [$this->stands($stopped), $this->steps($stopped)['skill']]);
        self::assertStringNotContainsString('873.250', $this->told($stopped));
    }

    private function assertReadNothing(int $order, string $why): void
    {
        self::assertSame(['stage' => 'blocked', 'stage_reason' => $why], (array) DB::table('workforce_orders')->where('id', $order)->first(['stage', 'stage_reason']));
        self::assertSame(self::READ_NOTHING, $this->steps($order));
        self::assertStringNotContainsString('873.250', $this->told($order));
        self::assertSame(0, DB::table('workforce_deliverables')->where('order_id', $order)->count());
    }

    /** All that is kept of what it read and made. */
    private function told(int $order): string
    {
        return json_encode([DB::table('workforce_run_steps')->whereIn('run_id', $this->runs($order))->pluck('result'), DB::table('workforce_deliverables')->where('order_id', $order)->pluck('content')], JSON_THROW_ON_ERROR);
    }

    private function doneWhile(string $title, Closure $happens): int
    {
        $order = $this->given($title);
        $this->betweenTwoSteps($happens);
        $this->theClockComesBy();

        return $order;
    }

    private function pressed(string $kind): int
    {
        $told = $this->does('governs', 'GET', 'emergency/foreseen?scope=office');

        return $this->does('governs', 'POST', 'emergency', ['scope' => 'office', 'kind' => $kind, 'why' => 'Something is wrong', 'confirmed' => array_map(static fn (array|string $one): string => $one['key'] ?? $one, $told['warnings'] ?? [])])['id'];
    }

    /** @return array<string, string> how each of its steps stands */
    private function steps(int $order): array
    {
        return DB::table('workforce_run_steps')->whereIn('run_id', $this->runs($order))->orderBy('position')->pluck('state', 'kind')->all();
    }

    private function given(string $title): int
    {
        return $this->does('gives', 'POST', 'orders', ['title' => $title, 'purpose' => 'To know what came in', 'to' => 'd'.$this->analyst['id'], 'expects' => ['result' => 'What did not agree'], 'input' => ['method' => 'settlement_review', 'period' => ['from' => '2026-05-01', 'to' => '2026-05-31']], 'begins' => true])['id'];
    }

    /** @return list<int> */
    private function runs(int $order): array
    {
        return DB::table('workforce_runs')->where('order_id', $order)->pluck('id')->all();
    }
}
