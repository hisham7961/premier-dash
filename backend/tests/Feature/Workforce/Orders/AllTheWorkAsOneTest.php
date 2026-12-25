<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Orders;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Orders\Stage;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkInAnOffice;
use Tests\TestCase;

/** What was given in an office and what the law and the strategy of its company ask for are one list and one board. */
final class AllTheWorkAsOneTest extends TestCase
{
    use RefreshDatabase;
    use WorkInAnOffice;

    private WorkforceDeployment $layla;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWork();
        $this->layla = $this->employ($this->oursOffice);
    }

    #[Test]
    public function each_piece_stands_once_in_the_part_its_order_says_or_without_one_its_own_state(): void
    {
        $going = $this->take($this->given($this->layla, ['title' => 'Read the June books']));
        $asking = $this->take($this->given($this->layla, ['title' => 'Look at the brands']));
        $this->assertSame([], $this->board()->move($asking, Stage::NeedsAnswer, $this->as($this->layla, $asking), 'which_brand', ['note' => 'Which brand?']));
        $this->given($this->layla, ['title' => 'Count the stock']);
        $this->legalTask(['title' => 'Renew the licence']);
        // Blocked on its own page, and taken over here: the order says that it goes on.
        $taken = $this->legalTask(['title' => 'File the return', 'state' => Task::OPEN]);
        $this->take($this->given($this->layla, ['task' => $taken, 'title' => ''], $this->owner));

        $board = $this->reads('/tasks/board', $this->owner)->json('data.parts');
        $this->assertSame(['now' => 2, 'held_up' => 1, 'next' => 2, 'done' => 0], array_column($board, 'total', 'part'));
        $titles = array_map(static fn (array $part): array => array_column($part['rows'], 'title'), array_column($board, null, 'part'));
        $this->assertEqualsCanonicalizing(['Read the June books', 'File the return'], $titles['now']);
        $this->assertSame(['Look at the brands'], $titles['held_up']);
        $this->assertEqualsCanonicalizing(['Count the stock', 'Renew the licence'], $titles['next']);

        foreach (['now' => 2, 'held_up' => 1, 'next' => 2, 'done' => 0, 'open' => 5, 'all' => 5] as $part => $many) {
            $this->assertSame($many, $this->reads('/tasks?part='.$part, $this->owner)->json('meta.total'), $part);
        }

        $row = collect($this->reads('/tasks?part=now', $this->owner)->json('data'))->firstWhere('title', 'File the return');
        $this->assertSame(['law', 'running', 'd'.$this->layla->id], [$row['from'], $row['order']['stage'], $row['who']['id']]);
        $older = collect($this->reads('/tasks?part=next', $this->owner)->json('data'))->firstWhere('title', 'Renew the licence');
        $this->assertSame([null, null, Task::OPEN], [$older['order'], $older['who'], $older['state']]);
        $this->assertSame($going->id, collect($this->reads('/tasks?words=june', $this->owner)->json('data'))->sole()['order_id']);
    }

    #[Test]
    public function it_is_narrowed_by_who_has_it_where_it_comes_from_and_what_it_is_called(): void
    {
        $this->given($this->layla, ['title' => 'مراجعة الأسعار']);
        $this->given($this->insider, ['title' => 'Call the bank']);
        $this->legalTask(['title' => 'Renew the licence', 'assigned_to' => $this->insider->id, 'assigned_by' => $this->owner->id, 'assigned_at' => now()]);
        $this->legalTask(['title' => 'Read the letter']);
        $found = fn (string $query): array => collect($this->reads('/tasks?part=all&'.$query, $this->owner)->json('data'))->pluck('title')->sort()->values()->all();

        $this->assertSame(['Call the bank', 'Renew the licence'], $found('who=u'.$this->insider->id));
        $this->assertSame(['مراجعة الأسعار'], $found('who=d'.$this->layla->id));
        $this->assertSame(['Read the letter'], $found('who=nobody'));
        $this->assertSame(['Read the letter', 'Renew the licence'], $found('from=law'));
        $this->assertSame(['مراجعة الأسعار'], $found('words='.urlencode('الاسعار')));
        $this->assertSame(['Renew the licence'], $found('words=licence'));
        $this->reads('/tasks?part=nowhere', $this->owner, 422);
    }

    #[Test]
    public function what_waits_for_the_reader_stands_first_and_nothing_of_it_twice(): void
    {
        $asked = $this->take($this->given($this->layla, ['title' => 'Look at the brands', 'responsible' => (int) $this->insider->id]));
        $this->board()->move($asked, Stage::NeedsAnswer, $this->as($this->layla, $asked), 'which_brand', ['note' => 'Which brand?']);
        $this->given($this->insider, ['title' => 'Call the bank']);
        $this->given($this->insider, ['title' => 'Call the other bank'], in: $this->twoBooksOffice);
        $yours = fn (User $who): array => array_map(static fn (array $one): array => array_column($one['rows'], 'title'), array_column($this->reads('/tasks/board', $who)->json('data.yours'), null, 'what'));

        $this->assertSame(['asks_you' => ['Look at the brands'], 'to_approve' => [], 'to_review' => [], 'yours' => ['Call the bank'], 'stands_still' => []], $yours($this->insider));
        $this->assertSame(['asks_you', 'to_approve', 'to_review', 'yours', 'stands_still'], array_keys($yours($this->owner)));
        $this->assertSame([], $yours($this->owner)['yours']);
    }

    #[Test]
    public function what_the_law_asks_for_is_not_told_to_whoever_may_not_read_the_law_nor_anything_to_a_stranger(): void
    {
        $this->legalTask(['title' => 'Renew the licence']);
        $this->given($this->layla, ['title' => 'Read the June books']);
        $reader = $this->userWith([P::STRATEGY_VIEW, P::WORKFORCE_VIEW], [$this->books['ours']->id]);

        $this->assertSame(['Read the June books'], array_column($this->reads('/tasks?part=all', $reader)->json('data'), 'title'));
        $this->assertStringNotContainsString('licence', (string) $this->reads('/tasks/board', $reader)->getContent());

        foreach (['/tasks', '/tasks/board', '/whom'] as $path) {
            $this->reads($path, $this->stranger, 404);
        }
    }

    #[Test]
    public function whoever_cannot_have_work_now_stands_there_with_the_reason(): void
    {
        $resting = $this->employ($this->oursOffice, state: WorkforceDeployment::SUSPENDED);
        $elsewhere = $this->employ($this->twoBooksOffice);
        $people = collect($this->reads('/whom', $this->insider)->json('data'))->keyBy('id');

        $this->assertNull($people['d'.$this->layla->id]['held']);
        $this->assertSame('the_employee_is_not_at_work', $people['d'.$resting->id]['held']['key']);
        $this->assertFalse($people->has('d'.$elsewhere->id));
        $this->assertTrue($people['u'.$this->insider->id]['is_you']);
        $this->assertFalse($people->has('u'.$this->stranger->id));
    }

    #[Test]
    public function work_that_waits_for_a_yes_leads_to_where_it_is_given(): void
    {
        $order = $this->take($this->given($this->layla));
        $this->reads('/orders/'.$order->id, $this->insider)->assertJsonPath('data.decided_at', null);
        $this->assertSame([], $this->board()->move($order, Stage::NeedsApproval, $this->as($this->layla, $order), 'needs_a_yes', ['acts' => ['draft']]));
        $asked = $this->approval($order, ['status' => 'pending', 'decided_by' => null, 'decided_at' => null]);

        $this->reads('/orders/'.$order->id, $this->insider)->assertJsonPath('data.decided_at', ['what' => 'approval', 'to' => '/workforce/approvals/'.$asked]);
    }

    private function reads(string $path, User $who, int $status = 200, ?WorkforceOffice $in = null): TestResponse
    {
        return $this->callAs($who, 'GET', '/api/v1/workforce/offices/'.($in ?? $this->oursOffice)->id.$path)->assertStatus($status);
    }
}
