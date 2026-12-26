<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\OneWay;

use App\Domain\Access\Permissions as P;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TheOneWay;
use Tests\TestCase;

/** Work that was laid by, or whose people went, goes on where it stood: nothing is made twice, and nothing stands for ever. */
final class GoesOnWithWhoeverIsThereTest extends TestCase
{
    use RefreshDatabase;
    use TheOneWay;

    private int $analyst;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWay();
        $this->analyst = $this->isAtWorkAlready('financial_analyst')['id'];
    }

    #[Test]
    public function work_laid_by_with_its_result_made_is_not_done_a_second_time(): void
    {
        $order = $this->given('The month');
        $this->theClockComesBy();
        $this->act($order, 'pause', ['why' => 'Later']);
        $this->act($order, 'go-on');
        $this->theClockComesBy();
        self::assertSame(['in_review', ['in_review'], ['waiting']], $this->stands($order), 'it goes back to whoever looks at it');

        $this->act($order, 'pause', ['why' => 'Later']);
        $this->looksAt($order);
        self::assertSame(['paused', ['passed'], ['given']], $this->stands($order), 'it is laid by for as long as they say');
        $this->act($order, 'go-on');
        $this->theClockComesBy();
        self::assertSame(['completed', ['passed'], ['given']], $this->stands($order));
        self::assertSame(1, DB::table('workforce_runs')->where('order_id', $order)->count());
    }

    #[Test]
    public function work_laid_by_takes_the_yes_and_the_no_it_waits_for(): void
    {
        $this->does('governs', 'POST', 'governance/policies', ['act' => 'read_figures', 'rule' => 'approve', 'because' => 'Read first']);

        foreach (['approve' => ['paused', 'in_review'], 'refuse' => ['blocked', 'needs_approval']] as $say => [$then, $atLast]) {
            $order = $this->given('The month, '.$say);
            $this->theClockComesBy();
            $this->act($order, 'pause', ['why' => 'Later']);
            [$one] = $this->does('governs', 'GET', 'approvals?status=pending&for=me');
            $this->does('governs', 'POST', "approvals/{$one['id']}/{$say}", ['digest' => DB::table('approvals')->where('id', $one['id'])->value('payload_digest'), 'note' => 'So']);
            self::assertSame($then, $this->stands($order)[0], $say);
            self::assertSame([], $this->does('governs', 'GET', 'approvals?status=pending&for=me'), 'nobody is asked for what they answered');

            $this->act($order, 'go-on');
            $this->theClockComesBy();
            self::assertSame($atLast, $this->stands($order)[0], $say);
            $say === 'approve' && $this->act($order, 'cancel', ['why' => 'So']);
        }
    }

    #[Test]
    public function work_of_somebody_who_is_gone_goes_on_with_whoever_takes_it_over(): void
    {
        $person = $this->does('writes', 'POST', 'people', ['user_id' => $this->who('gives')->id, 'title_en' => 'Colleague', 'title_ar' => 'زميل'])['id'] ?? DB::table('workforce_people')->value('id');
        [$looked, $waits, $handedOn] = [$this->given('Looked at'), $this->given('Waits'), $this->given('Handed on')];
        $this->theClockComesBy();
        $other = $this->isAtWorkAlready('financial_analyst')['id'];
        $this->isGone('gives');
        $this->placedAnew();
        $this->theClockComesBy();
        self::assertSame(['blocked', 'blocked', 'blocked'], array_map(fn (int $one): string => $this->stands($one)[0], [$looked, $waits, $handedOn]));
        $this->looksAt($looked);

        // Taken over one by one, also from somebody no page of a colleague was ever made for.
        $this->act($handedOn, 'reassign', ['to' => 'd'.$other, 'done' => 'A look'], $this->owner);
        self::assertSame($this->owner->id, DB::table('workforce_orders')->where('id', $handedOn)->value('on_behalf_of'));

        $this->does($this->owner, 'POST', "people/{$person}/hand-over", ['to' => 'u'.$this->who('decides')->id, 'answers' => $this->who('decides')->id, 'reviews' => 'u'.$this->who('looks')->id, 'done' => 'A look']);
        self::assertSame(['completed', ['passed'], ['given']], $this->stands($looked));
        self::assertSame(['in_review', ['in_review'], ['waiting']], $this->stands($waits));
        $this->theClockComesBy();
        self::assertSame('in_review', $this->stands($handedOn)[0]);
    }

    #[Test]
    public function a_project_whose_asker_is_gone_goes_on_with_whoever_plans_it_anew(): void
    {
        $this->isAtWorkAlready('chief_of_staff');
        $made = $this->does('gives', 'POST', 'projects', $what = ['request' => 'Monthly review of finance', 'known' => ['without' => ['cash', 'owed']]]);
        $at = 'projects/'.$made['id'];
        $this->isGone('gives');
        $this->placedAnew();
        $accepts = fn () => $this->asks('decides', 'POST', $at.'/accept', ['number' => ($read = $this->does('decides', 'GET', $at))['proposed']['number'] ?? 1, 'seen' => $read['seen']]);
        self::assertContains('the_asker_is_not_there_any_more', $accepts()->assertUnprocessable()->json('problems'));

        $this->does('decides', 'POST', $at.'/plans', $what + ['because' => 'She left', 'seen' => $this->does('decides', 'GET', $at)['seen']]);
        self::assertSame($this->who('decides')->id, DB::table('workforce_projects')->value('asked_by'));
        self::assertNull($accepts()->json('problems'));
        self::assertSame('running', DB::table('workforce_projects')->value('state'));
    }

    #[Test]
    public function a_meeting_whose_people_are_gone_is_brought_to_its_end_by_whoever_governs(): void
    {
        $with = ['aim' => 'To agree', 'kind' => 'work', 'people' => [$this->who('decides')->id], 'employees' => [['id' => $this->analyst, 'asked_for' => 'May']]];
        $called = $this->does('gives', 'POST', 'meetings', ['subject' => 'June', 'starts_at' => '2026-06-09T09:00:00Z'] + $with)['id'];
        $open = $this->does('gives', 'POST', 'meetings', ['subject' => 'May'] + $with)['id'];

        foreach (['gives', 'decides'] as $one) {
            $this->does($one, 'POST', "meetings/{$open}/join");
        }

        $this->does('gives', 'POST', "meetings/{$open}/items", ['kind' => 'decision', 'words' => 'Rent is looked at in June']);
        $this->does('gives', 'POST', "meetings/{$open}/items", ['kind' => 'action', 'words' => 'Bring May once more', 'to' => 'd'.$this->analyst, 'due_on' => '2026-06-10']);
        $points = DB::table('workforce_meeting_items')->pluck('id', 'kind');

        $this->isGone('gives');
        $this->isGone('decides');
        $this->does($this->owner, 'POST', "meetings/{$called}/call-off", ['why' => 'Nobody is left', 'seen' => $this->does($this->owner, 'GET', 'meetings/'.$called)['seen']]);
        $this->does($this->owner, 'POST', "meetings/{$open}/end", ['seen' => $this->does($this->owner, 'GET', 'meetings/'.$open)['seen']]);
        $this->does($this->owner, 'POST', "meetings/{$open}/items/{$points['action']}/take-back");
        $this->does($this->owner, 'POST', "meetings/{$open}/items/{$points['decision']}/decide", ['yes' => true, 'note' => 'So', 'seen' => DB::table('workforce_meeting_items')->where('id', $points['decision'])->value('lock_version')]);
        self::assertSame(['called_off', 'ended'], DB::table('workforce_meetings')->orderBy('id')->pluck('state')->all());
        self::assertEquals(['decision' => 'approved', 'action' => 'withdrawn'], DB::table('workforce_meeting_items')->pluck('state', 'kind')->all());
    }

    #[Test]
    public function a_right_asked_for_until_a_day_that_is_over_waits_for_nobody(): void
    {
        $this->does('governs', 'POST', "governance/employees/{$this->analyst}/grants", ['permissions' => [P::SALES_VIEW_CUSTOMERS], 'purpose' => 'The month', 'because' => 'Once', 'days' => 2]);
        $this->theClockComesBy();
        self::assertSame(['pending', 'asked'], [DB::table('approvals')->value('status'), DB::table('workforce_grants')->value('state')]);
        $this->travel(4)->days();
        $this->theClockComesBy();
        self::assertSame(['superseded', 'withdrawn', 'grant_ran_out'], [DB::table('approvals')->value('status'), DB::table('workforce_grants')->value('state'), DB::table('workforce_grants')->value('ended_because')]);
        self::assertSame([], $this->does($this->owner, 'GET', 'approvals?status=pending'));
    }

    private function given(string $title): int
    {
        return $this->does('gives', 'POST', 'orders', [
            'title' => $title, 'purpose' => 'To know what is earned', 'to' => 'd'.$this->analyst, 'expects' => ['result' => 'The month'],
            'input' => ['method' => 'finance_picture', 'period' => ['from' => '2026-05-01', 'to' => '2026-05-31']], 'begins' => true,
        ])['id'];
    }

    /** @param  array<string, mixed>  $with */
    private function act(int $order, string $act, array $with = [], string|User $by = 'gives'): void
    {
        $this->does($by, 'POST', "orders/{$order}/{$act}", $with + ['seen' => $this->does($by, 'GET', 'orders/'.$order)['seen']]);
    }

    /** @return array{0: string, 1: list<string>, 2: list<string>} the work, its results and the looks at them */
    private function stands(int $order): array
    {
        return [
            (string) DB::table('workforce_orders')->where('id', $order)->value('stage'), DB::table('workforce_deliverables')->where('order_id', $order)->orderBy('id')->pluck('state')->all(),
            DB::table('workforce_reviews')->where('order_id', $order)->orderBy('id')->pluck('state')->all(),
        ];
    }

    private function isGone(string $does): void
    {
        $this->nothingIsRemembered();
        $answer = $this->callAs($this->owner, 'PATCH', '/api/v1/admin/users/'.$this->who($does)->id, ['is_active' => false]);
        self::assertLessThan(300, $answer->status(), (string) $answer->getContent());
        $this->people['ours'][$does] = User::query()->withoutGlobalScopes()->findOrFail($this->who($does)->id);
    }

    /** Somebody else answers for the employees from now on. */
    private function placedAnew(): void
    {
        foreach (DB::table('workforce_deployments')->get() as $one) {
            $this->does($this->owner, 'PUT', "deployments/{$one->id}/place", ['responsible_user_id' => $this->who('governs')->id, 'manager_user_id' => $this->who('governs')->id, 'reviewer_user_id' => $this->who('looks')->id, 'reason' => 'She left', 'lock_version' => $one->lock_version]);
        }
    }
}
