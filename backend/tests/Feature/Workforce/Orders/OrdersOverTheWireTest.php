<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Orders;

use App\Domain\Access\Permissions as P;
use App\Domain\Legal\Work\Assignee;
use App\Domain\Workforce\Orders\Stage;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkInAnOffice;
use Tests\TestCase;

/** The addresses of the work: what each says, who may ask, and that no office reaches into another. */
final class OrdersOverTheWireTest extends TestCase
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
    public function work_is_given_read_and_carried_through_over_the_wire(): void
    {
        $body = ['title' => 'Look at the margin', 'purpose' => 'To know what is earned', 'to' => 'd'.$this->layla->id, 'expects' => ['result' => 'One page', 'form' => 'report'], 'input' => ['question' => 'What was earned?'], 'due_on' => now()->addMonth()->toDateString(), 'key' => 'click-1'];
        $told = $this->ask('POST', '', $body)->assertCreated()->assertJsonPath('meta.stood_there', false);
        $id = (int) $told->json('data.id');
        $this->ask('POST', '', $body)->assertOk()->assertJsonPath('meta.stood_there', true)->assertJsonPath('data.id', $id);

        $one = $this->ask('GET', "/{$id}")->assertOk()->json('data');
        $this->assertSame(['d'.$this->layla->id, 'ai', 'Layla', 'محللة مالية'], [$one['who']['id'], $one['who']['being'], $one['who']['name'], $one['who']['title_ar']]);
        $this->assertSame(['queued', 'open', 'What was earned?', 'u'.$this->insider->id, 'human', 'u'.$this->owner->id], [$one['stage'], $one['task_state'], $one['input']['question'], $one['asked_by']['id'], $one['asked_by']['being'], $one['responsible']['id']]);
        $this->assertSame(['redirect', 'reassign', 'pause', 'attach', 'cancel', 'add_part', 'needs'], $one['may']);
        $this->assertSame([1, 'order.given', null], [count($one['aims']), $one['trail'][0]['type'], $one['run']]);

        $paused = $this->ask('POST', "/{$id}/pause", ['seen' => $one['seen'], 'why' => 'Not today'])->assertOk()->json('data');
        $this->assertSame(['paused', 'paused_by_a_person', 'Not today', 'decision'], [$paused['stage'], $paused['why']['key'], $paused['note'], $paused['waits_for']['what']]);
        $this->ask('POST', "/{$id}/cancel", ['seen' => $one['seen'], 'why' => 'Not needed'])->assertConflict()->assertJsonPath('problems.0', 'changed_meanwhile')->assertJsonPath('details.0.ar', 'تغيّر هذا العمل بعد أن فتحته. راجعه مرة أخرى.');
        $this->ask('POST', "/{$id}/go-on", ['seen' => $paused['seen']])->assertOk()->assertJsonPath('data.stage', 'queued');
        $this->ask('POST', "/{$id}/start", ['seen' => 3])->assertForbidden()->assertJsonPath('problems.0', 'not_yours_to_do');
        $this->ask('POST', "/{$id}/reopen", ['seen' => 3, 'why' => 'Else'])->assertUnprocessable()->assertJsonPath('problems.0', 'this_cannot_happen_now');
        $this->ask('POST', "/{$id}/redirect", ['seen' => 3, 'why' => 'Else', 'purpose' => 'To know the cost'])->assertOk()->assertJsonPath('data.plan_version', 2);
        $this->ask('POST', "/{$id}/reassign", ['seen' => 4, 'to' => 'u'.$this->insider->id, 'done' => 'Nothing yet'])->assertOk()->assertJsonPath('data.who.being', 'human')->assertJsonPath('data.may.3', 'start');
        $this->ask('POST', "/{$id}/start", ['seen' => 5])->assertOk()->assertJsonPath('data.stage', 'running');
        $this->ask('POST', "/{$id}/finish", ['seen' => 6, 'done' => 'Written'])->assertOk()->assertJsonPath('data.stage', 'closed')->assertJsonPath('data.may', ['reopen']);
    }

    #[Test]
    public function what_is_sent_is_held_to_its_shape(): void
    {
        $good = ['title' => 'A', 'purpose' => 'B', 'expects' => ['result' => 'C'], 'to' => 'u'.$this->insider->id];

        foreach ([['purpose' => null], ['title' => null], ['expects' => []], ['to' => 'x1'], ['to' => 5], ['kind' => 'scheduled'], ['kind' => 'approval'], ['input' => ['password' => 'x']], ['expects' => ['result' => 'C', 'more' => 1]], ['due_on' => '1/2/2027'], ['after' => ['x']], ['key' => 'a b'], ['risk' => 'none'], ['sources' => [['type' => 'x']]]] as $wrong) {
            $this->ask('POST', '', $wrong + $good)->assertUnprocessable()->assertJsonStructure(['errors']);
        }

        $this->ask('POST', '', ['to' => 'd999999'] + $good)->assertUnprocessable()->assertJsonPath('problems.0', 'this_person_cannot_have_it');
        $this->ask('POST', '', ['input' => ['companies' => [(int) $this->theirs->id]]] + $good)->assertUnprocessable()->assertJsonPath('problems.0', 'too_many_companies');
        $order = $this->given($this->insider);
        // Without the version that was looked at nothing is changed, and what is not there is so before its body is read.
        $this->ask('POST', "/{$order->id}/pause", ['why' => 'x'])->assertUnprocessable();
        $this->ask('GET', '?stage=none')->assertUnprocessable();
        $this->ask('GET', '/999999')->assertNotFound();
        $this->ask('POST', '/999999/pause', ['why' => 'x', 'seen' => 1])->assertNotFound();
        $this->assertSame(1, DB::table('workforce_orders')->count());
    }

    #[Test]
    public function the_list_is_narrowed_by_everything_the_page_offers(): void
    {
        $this->travelTo('2026-10-12 09:00:00');
        $mine = $this->given($this->insider, ['title' => 'Call the bank', 'priority' => 'urgent', 'dueOn' => '2026-10-12']);
        $hers = $this->given($this->layla, ['title' => 'Look at the margin', 'risk' => 'moderate', 'reviewer' => Assignee::person($this->owner), 'dueOn' => '2026-12-01']);
        $plan = $this->given(null, ['title' => 'راجع العقد', 'begins' => false]);
        $done = $this->given($this->insider, ['title' => 'Old']);
        $this->board()->close($done, $this->as($this->insider), 'Done');
        $this->travelTo('2026-10-14 09:00:00');
        $of = fn (string $query): array => array_column($this->ask('GET', '?'.$query)->assertOk()->json('data'), 'id');
        [$mine, $hers, $plan, $done] = array_map(static fn (WorkforceOrder $one): int => (int) $one->id, [$mine, $hers, $plan, $done]);

        $this->assertSame([$mine, $hers, $done, $plan], $of(''));
        foreach ([
            'stage=open' => [$mine, $hers, $plan], 'stage=done' => [$done], 'stage=planned' => [$plan], 'who=me' => [$mine, $done], 'who=d'.$this->layla->id => [$hers], 'who=nobody' => [$plan], 'who=u'.$this->insider->id => [$mine, $done],
            'risk=moderate' => [$hers], 'overdue=1' => [$mine], 'words=margin' => [$hers], 'words='.urlencode('العقد') => [$plan], 'words='.urlencode('%') => [], 'from=2026-10-13' => [], 'to=2026-10-12&stage=done' => [$done],
            'sort=priority&stage=open' => [$mine, $hers, $plan], 'sort=newest' => [$done, $plan, $hers, $mine], 'role=analyst' => [], 'department=1' => [], 'project=1' => [], 'per_page=1&page=2' => [$hers],
        ] as $query => $found) {
            $this->assertSame($found, $of($query), $query);
        }

        $line = collect($this->ask('GET', '')->json('data'))->firstWhere('id', $mine);
        $this->assertSame([true, 'urgent', '2026-10-12', null], [$line['is_overdue'], $line['priority'], $line['due'], $line['steps_known']]);
        $this->ask('GET', '')->assertJsonPath('meta.may', ['give'])->assertJsonPath('meta.total', 4);
    }

    #[Test]
    public function no_office_reaches_into_another_by_a_number_a_need_a_parent_a_search_or_a_view(): void
    {
        $theirLayla = $this->employ($this->theirsOffice);
        $theirs = $this->given($theirLayla, ['title' => 'Secret margin'], $this->stranger, $this->theirsOffice);
        $mine = $this->given($this->insider);
        $n = (int) $theirs->id;
        $good = ['title' => 'A', 'purpose' => 'B', 'expects' => ['result' => 'C'], 'to' => 'u'.$this->insider->id];

        $this->ask('GET', "/{$n}")->assertNotFound();
        foreach (['answer' => ['answer' => 'x'], 'redirect' => ['why' => 'x'], 'reassign' => ['to' => 'u1', 'done' => 'x'], 'pause' => ['why' => 'x'], 'go-on' => [], 'start' => [], 'finish' => ['done' => 'x'], 'cancel' => ['why' => 'x'], 'reopen' => ['why' => 'x'], 'close' => [], 'needs' => ['order' => (int) $mine->id]] as $act => $said) {
            $this->ask('POST', "/{$n}/{$act}", $said + ['seen' => 1])->assertNotFound();
            // Nor through their own office, which is not open to them.
            $this->ask('POST', "/{$n}/{$act}", $said + ['seen' => 1], in: $this->theirsOffice)->assertNotFound();
        }

        $this->ask('POST', "/{$mine->id}/needs", ['order' => $n, 'seen' => 1])->assertUnprocessable()->assertJsonPath('problems.0', 'order_not_found');
        $this->ask('POST', '', ['parent' => $n] + $good)->assertUnprocessable()->assertJsonPath('problems.0', 'order_not_found');
        $this->ask('POST', '', ['after' => [$n]] + $good)->assertUnprocessable()->assertJsonPath('problems.0', 'what_it_needs_is_not_there');
        $this->ask('POST', '', ['to' => 'd'.$theirLayla->id] + $good)->assertUnprocessable()->assertJsonPath('problems.0', 'this_person_cannot_have_it');
        $this->ask('POST', '', ['to' => 'u'.$this->stranger->id] + $good)->assertUnprocessable()->assertJsonPath('problems.0', 'this_person_cannot_have_it');
        $this->ask('POST', '', ['reviewer' => 'd'.$theirLayla->id] + $good)->assertUnprocessable();
        $this->ask('GET', '?who=d'.$theirLayla->id)->assertOk()->assertJsonPath('meta.total', 0);
        $this->ask('GET', '?parent='.$n)->assertOk()->assertJsonPath('meta.total', 0);
        $this->assertStringNotContainsString('Secret', $this->office('GET', '/search?q=secret')->assertOk()->content());
        $this->office('GET', '/search?q='.$n.'0')->assertOk()->assertJsonPath('data.groups', []);

        $view = (int) $this->office('POST', '/views', ['name' => 'Theirs', 'page' => 'workforce', 'view' => []], $this->stranger, $this->theirsOffice)->assertCreated()->json('data.id');
        $this->office('GET', '/views')->assertOk()->assertExactJson(['data' => []]);
        $this->office('DELETE', "/views/{$view}")->assertNotFound();
        $this->callAs($this->insider, 'GET', '/api/v1/workforce/mine/orders')->assertOk()->assertJsonPath('data.groups.2.total', 1)->assertJsonMissing(['id' => $n]);
    }

    #[Test]
    public function every_act_asks_for_its_right(): void
    {
        $books = array_map(static fn ($book): int => (int) $book, DB::table('user_company_access')->where('user_id', $this->insider->id)->pluck('company_id')->all());
        $reads = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::WORKFORCE_VIEW], $books), $this->ours);
        $order = $this->given($this->layla);
        $good = ['title' => 'A', 'purpose' => 'B', 'expects' => ['result' => 'C'], 'to' => 'u'.$this->insider->id];

        $this->ask('GET', "/{$order->id}", [], $reads)->assertOk()->assertJsonPath('data.may', []);
        $this->ask('GET', '', [], $reads)->assertOk()->assertJsonPath('meta.may', []);
        $this->ask('POST', '', $good, $reads)->assertForbidden();
        foreach (['reassign' => ['to' => 'u'.$this->insider->id, 'done' => 'x'], 'needs' => ['order' => 1], 'redirect' => ['why' => 'x'], 'pause' => ['why' => 'x'], 'go-on' => [], 'cancel' => ['why' => 'x'], 'reopen' => ['why' => 'x'], 'close' => [], 'finish' => ['done' => 'x'], 'start' => [], 'answer' => ['answer' => 'x']] as $act => $said) {
            $this->ask('POST', "/{$order->id}/{$act}", $said + ['seen' => 1], $reads)->assertForbidden();
        }

        // Whoever has it carries it through without the right to give work to others.
        $theirs = $this->given($reads, ['title' => 'Call the bank']);
        $this->ask('GET', "/{$theirs->id}", [], $reads)->assertJsonPath('data.may', ['pause', 'start', 'finish', 'accept', 'decline', 'ask_back', 'attach', 'done_outside']);
        $this->ask('POST', "/{$theirs->id}/start", ['seen' => 1], $reads)->assertOk();
        $this->ask('POST', "/{$theirs->id}/finish", ['seen' => 2, 'done' => 'Called'], $reads)->assertOk()->assertJsonPath('data.stage', 'closed');

        foreach ([$this->stranger, $this->adviser] as $outside) {
            $this->assertContains($this->ask('GET', '', [], $outside)->status(), [403, 404]);
        }
    }

    #[Test]
    public function work_about_a_record_kept_from_its_reader_says_that_and_not_its_words(): void
    {
        $task = $this->legalTask(['title' => 'Settle with the partner']);
        $order = $this->given($this->layla, ['task' => $task, 'title' => '', 'purpose' => 'To end it'], $this->owner);
        $this->assertSame([P::LEGAL_VIEW], $this->now($order)->needs);
        $books = array_map(static fn ($book): int => (int) $book, DB::table('user_company_access')->where('user_id', $this->insider->id)->pluck('company_id')->all());
        $noLaw = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::WORKFORCE_VIEW, P::WORKFORCE_ASSIGN], $books), $this->ours);
        $this->ask('GET', "/{$order->id}", [], $noLaw)->assertNotFound();
        $this->ask('GET', '', [], $noLaw)->assertJsonPath('meta.total', 0);
        $this->office('GET', '/tasks', [], $noLaw)->assertOk()->assertJsonPath('meta.total', 0);
        $this->assertStringNotContainsString('Settle', $this->office('GET', '/search?q=settle', [], $noLaw)->content());
        $this->ask('GET', "/{$order->id}", [], $this->insider)->assertOk()->assertJsonPath('data.title', 'Settle with the partner')->assertJsonPath('data.links.0.kind', 'task');
    }

    #[Test]
    public function the_tasks_of_every_center_stand_here_as_they_stand_there(): void
    {
        $law = $this->legalTask(['assigned_to' => $this->insider->id, 'assigned_by' => $this->owner->id, 'assigned_at' => now()]);
        $given = $this->given($this->layla);
        $this->legalTask(['legal_entity_id' => $this->twoBooks->id, 'title' => 'Of another company']);
        $rows = collect($this->office('GET', '/tasks')->assertOk()->json('data'))->keyBy('id');
        $this->assertEqualsCanonicalizing([(int) $law->id, (int) $given->task_id], $rows->keys()->all());
        $this->assertSame(['law', 'open', 'person', $this->insider->name, null], [$rows[$law->id]['from'], $rows[$law->id]['state'], $rows[$law->id]['holder']['kind'], $rows[$law->id]['holder']['name'], $rows[$law->id]['order_id']]);
        $this->assertSame(['workforce', 'employee', 'Layla', (int) $given->id], [$rows[$given->task_id]['from'], $rows[$given->task_id]['holder']['kind'], $rows[$given->task_id]['holder']['name'], $rows[$given->task_id]['order_id']]);
        $this->office('GET', '/tasks?given=no')->assertJsonPath('meta.total', 1);
        $this->office('GET', '/tasks?from=workforce')->assertJsonPath('meta.total', 1);
        $this->office('GET', '/tasks?state=settled')->assertJsonPath('meta.total', 0);
    }

    #[Test]
    public function one_field_finds_employees_people_departments_and_work_in_either_language(): void
    {
        $this->given($this->layla, ['title' => 'مراجعة الأسعار']);
        $groups = fn (string $words, string $more = ''): array => collect($this->office('GET', '/search?q='.urlencode($words).$more)->assertOk()->json('data.groups'))->keyBy('type')->all();
        $this->assertSame(['employees'], array_keys($groups('ليلي')));
        $this->assertSame(['Layla', '/workforce/employees/'.$this->layla->id.'?office='.$this->oursOffice->id], [$groups('layla')['employees']['results'][0]['title'], $groups('layla')['employees']['results'][0]['to']]);
        $this->assertSame(['orders'], array_keys($groups('الاسعار')));
        $this->given($this->insider, ['title' => 'الأسعار مرة ثانية']);
        $this->assertSame([2, 1], [$groups('الاسعار', '&per_group=1')['orders']['total'], count($groups('الاسعار', '&per_group=1')['orders']['results'])]);
        $this->office('GET', '/search?q=x')->assertUnprocessable();
        $this->office('GET', '/search')->assertUnprocessable();
    }

    #[Test]
    public function a_view_is_kept_for_one_person_in_one_office(): void
    {
        $keep = fn (array $as = [], ?User $by = null, ?WorkforceOffice $in = null): TestResponse => $this->office('POST', '/views', $as + ['name' => 'This quarter', 'page' => 'workforce', 'view' => ['days' => 'quarter', 'role' => 'analyst']], $by, $in);
        $kept = $keep()->assertCreated()->assertJsonPath('data.view.days', 'quarter')->json('data');
        $keep()->assertUnprocessable()->assertJsonPath('problems.0', 'view_name_taken');
        $keep(by: $this->owner)->assertCreated();
        $keep(in: $this->twoBooksOffice)->assertCreated();
        foreach ([['page' => 'workforce.nowhere'], ['page' => 'legal'], ['name' => ''], ['view' => ['office' => '3']], ['view' => ['a b' => 'x']], ['view' => ['days' => ['x']]]] as $wrong) {
            $keep($wrong + ['name' => 'Another'])->assertUnprocessable()->assertJsonStructure(['errors']);
        }
        $this->office('GET', '/views')->assertOk()->assertExactJson(['data' => [$kept]]);
        $this->office('DELETE', '/views/'.$kept['id'], [], $this->owner)->assertNotFound();
        $this->office('DELETE', '/views/'.$kept['id'])->assertNoContent();
        $this->office('GET', '/views')->assertExactJson(['data' => []]);
    }

    #[Test]
    public function what_waits_for_somebody_is_gathered_over_their_offices(): void
    {
        $asked = $this->take($this->given($this->layla, ['responsible' => (int) $this->insider->id]));
        $this->board()->move($asked, Stage::NeedsAnswer, $this->as($this->layla, $asked), 'which_brand', ['note' => 'Which brand?']);
        $this->given($this->insider, ['title' => 'Call the bank'], in: $this->twoBooksOffice);
        $this->given($this->insider, ['title' => 'Call the landlord']);
        $groups = collect($this->callAs($this->insider, 'GET', '/api/v1/workforce/mine/orders')->assertOk()->json('data.groups'))->keyBy('what');
        $this->assertSame([1, 0, 2, 0], [$groups['asks_you']['total'], $groups['to_review']['total'], $groups['yours']['total'], $groups['stands_still']['total']]);
        $this->assertSame((int) $this->twoBooksOffice->id, $groups['yours']['orders'][0]['office_id']);
        $this->callAs($this->stranger, 'GET', '/api/v1/workforce/mine/orders')->assertOk()->assertJsonPath('data.groups.0.total', 0);
        $this->ask('GET', "/{$asked->id}")->assertJsonPath('data.waits_for', ['what' => 'answer', 'asked' => 'Which brand?', 'at' => null]);
    }

    #[Test]
    public function five_thousand_pieces_of_work_are_read_in_a_few_questions(): void
    {
        $task = DB::table('tasks')->find($this->given($this->layla)->task_id);
        $order = DB::table('workforce_orders')->where('task_id', $task->id)->first();
        DB::statement("insert into tasks (kind, title, state, origin, created_by, workforce_office_id, assigned_deployment_id, assigned_by, assigned_at, scope_kind, legal_entity_id, created_at, updated_at)
            select kind, 'Piece ' || n, state, origin, created_by, workforce_office_id, assigned_deployment_id, assigned_by, assigned_at, scope_kind, legal_entity_id, created_at, updated_at from tasks, generate_series(1, 5000) n where id = ?", [$task->id]);
        DB::statement("insert into workforce_orders (office_id, task_id, kind, asked_by_user_id, on_behalf_of, responsible_user_id, deployment_id, version_id, purpose, stage, stage_at, found_by, created_at, updated_at)
            select o.office_id, t.id, o.kind, o.asked_by_user_id, o.on_behalf_of, o.responsible_user_id, o.deployment_id, o.version_id, o.purpose, 'queued', now(), lower(t.title), now(), now() from tasks t, workforce_orders o where o.id = ? and t.title like 'Piece %'", [$order->id]);
        DB::statement('analyze workforce_orders');
        $asked = [];
        DB::listen(static function (QueryExecuted $one) use (&$asked): void {
            $asked[] = $one->time;
        });

        foreach (['?per_page=100', '?per_page=100&words=piece&sort=priority&page=20', '?who=d'.$this->layla->id.'&overdue=1'] as $query) {
            $asked = [];
            $this->ask('GET', $query)->assertOk();
            $this->assertLessThan(700, array_sum($asked), $query);
        }

        // Words are held against every kind of record a reader may open, so a search asks more, and none of it by the row.
        $of = function (int $rows, string $more = '', int $all = 5001) use (&$asked): int {
            $asked = [];
            $this->ask('GET', '?per_page='.$rows.$more)->assertOk()->assertJsonPath('meta.total', $all)->assertJsonCount($rows, 'data');

            return count($asked);
        };
        $this->assertSame($few = $of(5), $of(100));
        $this->assertLessThan(70, $few);
        $this->assertSame($of(5, '&words=piece', 5000), $of(100, '&words=piece', 5000));
    }

    private function ask(string $how, string $path, array $said = [], ?User $by = null, ?WorkforceOffice $in = null): TestResponse
    {
        return $this->office($how, '/orders'.$path, $said, $by, $in);
    }

    private function office(string $how, string $path, array $said = [], ?User $by = null, ?WorkforceOffice $in = null): TestResponse
    {
        return $this->callAs($by ?? $this->insider, $how, '/api/v1/workforce/offices/'.($in ?? $this->oursOffice)->id.$path, $said);
    }
}
