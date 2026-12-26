<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\OneWay;

use App\Domain\Access\Permissions as P;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TheOneWay;
use Tests\TestCase;

/**
 * Something is taken away, held or called off while a run is between two of its steps, by somebody elsewhere in the
 * house: the next step is not taken, and nothing is delivered. One specialist works for both companies all the while,
 * and what is taken away in one changes nothing in the other.
 */
final class TakenAwayOnTheWayTest extends TestCase
{
    use RefreshDatabase;
    use TheOneWay;

    /** The first step was done, and no other was begun. */
    private const array NO_FURTHER = ['done', 'waiting', 'waiting', 'waiting', 'waiting'];

    /** @var array<string, array<string, mixed>> the same specialist, as either office has it */
    private array $analyst = [];

    #[Test]
    public function what_is_taken_away_in_the_middle_ends_the_run_before_its_next_step(): void
    {
        $this->openTheWay();
        $gives = $this->oneSpecialistForBoth();

        $rests = $this->whatIsHeldGoesOnWhereItWas();
        $this->whatAStopMetIsLookedAtByAPerson();
        $this->whatIsCalledOffDeliversNothing();
        $this->aResultThatIsWithdrawnTakesItsReviewWithIt($rests);

        // A rule of one company, in the middle of the work of both.
        $rule = null;
        [$here, $there] = $this->bothAtOnce('A rule', function () use (&$rule): void {
            $rule = $this->does('governs', 'POST', 'governance/policies', ['act' => 'read_figures', 'rule' => 'forbid', 'because' => 'Not while the books are read again'])['id'];
        });
        $this->assertEndedBeforeItsNextStep($here, 'blocked');
        self::assertSame('in_review', $this->in('theirs', fn (): string => $this->stands($there)));
        $this->does('governs', 'POST', "governance/policies/{$rule}/end", ['why' => 'They were read']);

        // The right of a person over the figures, who gives work in both: the work of both ends, each before its next step.
        $rights = DB::table('permission_user')->where('user_id', $gives->id)->whereIn('permission_id', DB::table('permissions')->whereIn('key', [P::FINANCE_VIEW, P::REPORTS_VIEW, P::DASHBOARD_VIEW])->pluck('id'))->get()->map(static fn (object $one): array => (array) $one)->all();
        $right = $this->doneWhile('A right', static fn () => DB::table('permission_user')->where('user_id', $gives->id)->whereIn('permission_id', array_column($rights, 'permission_id'))->delete());
        $this->assertEndedBeforeItsNextStep($right, 'blocked', 'not_permitted');
        DB::table('permission_user')->insert($rights);

        // One company of a person of two: gone here at once, and as it was there.
        [$here, $there] = $this->bothAtOnce('A company', fn () => $gives->companies()->detach($this->books['ours']->id));
        $this->assertEndedBeforeItsNextStep($here, 'blocked', asks: 'governs');
        self::assertSame('in_review', $this->in('theirs', fn (): string => $this->stands($there)));
        $this->asks('gives', 'GET', 'now')->assertNotFound();
        $gives->companies()->attach($this->books['ours']->id);

        $account = $this->doneWhile('An account', static fn () => $gives->forceFill(['is_active' => false])->save());
        $this->assertEndedBeforeItsNextStep($account, 'blocked', asks: 'governs');
        self::assertSame(0, DB::table('workforce_deliverables')->whereIn('order_id', [$right, $here, $account])->count());
    }

    /** Written by somebody of both companies, tried and approved in each, given work by one person of both. */
    private function oneSpecialistForBoth(): User
    {
        $both = [$this->books['ours']->id, $this->books['theirs']->id];

        foreach (['writes', 'gives'] as $does) {
            $one = $this->userWith([...self::reads(), ...self::DOES[$does][1]], $both);
            [$this->people['ours'][$does], $this->people['theirs'][$does]] = [$one, $one];
        }

        $shared = [];

        foreach (['ours', 'theirs'] as $company) {
            $this->analyst[$company] = $this->in($company, function () use (&$shared): array {
                $this->does('writes', 'POST', 'departments', ['keys' => ['finance']]);
                $one = $this->comesToWork('financial_analyst', as: $shared === [] ? ['kind' => 'shared'] : $shared);
                $shared = ['role' => null, 'shared_employee_id' => (int) DB::table('workforce_deployments')->where('id', $one['id'])->value('employee_id')];

                return $one;
            });
        }

        self::assertSame(1, DB::table('workforce_deployments')->whereIn('id', array_column($this->analyst, 'id'))->distinct()->count('employee_id'), 'one specialist, in two offices');

        return $this->who('gives');
    }

    private function whatIsHeldGoesOnWhereItWas(): int
    {
        $hold = null;
        [$order, $there] = $this->bothAtOnce('Held', function () use (&$hold): void {
            $hold = $this->pressed('pause');
        });
        self::assertSame(['waiting', self::NO_FURTHER], [$this->stands($order), $this->steps($order)]);
        self::assertSame('in_review', $this->in('theirs', fn (): string => $this->stands($there)), 'the same specialist goes on in the other office');
        $first = DB::table('workforce_run_steps')->whereIn('run_id', $this->runs($order))->orderBy('position')->value('ended_at');
        $this->theyAgree('held in the middle');

        $this->does('governs', 'POST', "emergency/{$hold}/lift", ['why' => 'It was nothing']);
        $this->theClockComesBy();
        self::assertSame('in_review', $this->stands($order));
        self::assertCount(1, $this->runs($order));
        self::assertSame($first, DB::table('workforce_run_steps')->whereIn('run_id', $this->runs($order))->orderBy('position')->value('ended_at'), 'what was done is not done again');

        return $order;
    }

    private function whatAStopMetIsLookedAtByAPerson(): void
    {
        // Lifted before the run ever heard of it, and still what came of it is not handed over as if nothing had been.
        $order = $this->doneWhile('Stopped', fn () => $this->does('governs', 'POST', 'emergency/'.$this->pressed('stop').'/lift', ['why' => 'By mistake']));
        self::assertSame(['in_review', 'it_came_after_a_stop'], array_values((array) DB::table('workforce_orders')->where('id', $order)->first(['stage', 'stage_reason'])));
        $this->looksAt($order);
        self::assertSame('completed', $this->stands($order));
    }

    private function whatIsCalledOffDeliversNothing(): void
    {
        $order = $this->doneWhile('Called off', function (): void {
            $order = (int) DB::table('workforce_orders')->where('office_id', $this->here()->id)->max('id');
            $this->does('gives', 'POST', "orders/{$order}/cancel", ['seen' => $this->does('gives', 'GET', 'orders/'.$order)['seen'], 'why' => 'No more']);
            self::assertSame('stopping', $this->stands($order), 'asked for is not yet done');
        });
        $this->assertEndedBeforeItsNextStep($order, 'cancelled');
        $this->theyAgree('called off');
    }

    private function aResultThatIsWithdrawnTakesItsReviewWithIt(int $order): void
    {
        self::assertCount(1, $this->does('looks', 'GET', "quality/reviews?state=waiting&order={$order}"));
        $this->does('gives', 'POST', "orders/{$order}/cancel", ['seen' => $this->does('gives', 'GET', 'orders/'.$order)['seen'], 'why' => 'Nobody needs it']);
        self::assertSame([], $this->does('looks', 'GET', "quality/reviews?state=waiting&order={$order}"));
        self::assertSame(0, DB::table('workforce_reviews')->where('order_id', $order)->where('state', 'waiting')->count());
        $this->theyAgree('withdrawn');
    }

    private function assertEndedBeforeItsNextStep(int $order, string $stage, ?string $why = null, string $asks = 'gives'): void
    {
        $of = (array) DB::table('workforce_orders')->where('id', $order)->first(['stage', 'stage_reason']);
        self::assertSame($stage, $of['stage'], (string) json_encode($of));
        $why === null || self::assertSame($why, $of['stage_reason']);
        self::assertSame($stage, $this->does($asks, 'GET', 'orders/'.$order)['stage']);
        self::assertSame(['done'], array_values(array_intersect($this->steps($order), ['done', 'running'])), 'only the first step was done');
        self::assertSame(0, DB::table('workforce_deliverables')->where('order_id', $order)->whereNotIn('state', ['kept_back', 'withheld', 'withdrawn'])->count());
        self::assertSame(0, DB::table('workforce_reviews')->where('order_id', $order)->where('state', 'waiting')->count());
    }

    /** Work for the specialist in this office, in the middle of which something happens. */
    private function doneWhile(string $title, Closure $happens): int
    {
        $order = $this->given($title);
        $this->betweenTwoSteps($happens);
        $this->theClockComesBy();

        return $order;
    }

    /** @return array{0: int, 1: int} the same work in both offices; it happens here, while the first step of ours is just behind */
    private function bothAtOnce(string $title, Closure $happens): array
    {
        $here = $this->given($title);
        $there = $this->in('theirs', fn (): int => $this->given($title));
        $this->betweenTwoSteps($happens, $here);
        $this->theClockComesBy();

        return [$here, $there];
    }

    private function given(string $title): int
    {
        return $this->does('gives', 'POST', 'orders', ['title' => $title, 'purpose' => 'To know what is earned', 'to' => 'd'.$this->analyst[$this->at]['id'], 'expects' => ['result' => 'The month'], 'input' => ['method' => 'finance_picture', 'period' => ['from' => '2026-05-01', 'to' => '2026-05-31']], 'begins' => true])['id'];
    }

    private function pressed(string $kind): int
    {
        $told = $this->does('governs', 'GET', 'emergency/foreseen?scope=office');

        return $this->does('governs', 'POST', 'emergency', ['scope' => 'office', 'kind' => $kind, 'why' => 'Something is wrong', 'confirmed' => array_map(static fn (array|string $one): string => $one['key'] ?? $one, $told['warnings'])])['id'];
    }

    /** @return list<int> */
    private function runs(int $order): array
    {
        return DB::table('workforce_runs')->where('order_id', $order)->pluck('id')->all();
    }

    /** @return list<string> */
    private function steps(int $order): array
    {
        return DB::table('workforce_run_steps')->whereIn('run_id', $this->runs($order))->orderBy('position')->pluck('state')->all();
    }
}
