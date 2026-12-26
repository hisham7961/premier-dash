<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\OneWay;

use App\Domain\Access\Permissions as P;
use App\Models\LegalDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\TheOneWay;
use Tests\TestCase;

/**
 * Something waits for the word of a person, and somebody else changes meanwhile what the word would be about. Nothing
 * waits any more for a word that nobody could give, and a word counts for what it was given to and for nothing beside it.
 */
final class ChangedWhileItWaitsTest extends TestCase
{
    use RefreshDatabase;
    use TheOneWay;

    /** @var array<string, mixed> */
    private array $analyst;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheWay();
        $this->analyst = $this->isAtWorkAlready('financial_analyst');
    }

    #[Test]
    public function work_that_waits_for_a_yes_and_gets_another_aim_is_asked_for_as_it_is_now(): void
    {
        $this->does('governs', 'POST', 'governance/policies', ['act' => 'read_figures', 'rule' => 'approve', 'because' => 'Read first']);
        $order = $this->given('The month');
        $this->theClockComesBy();
        [$before] = $this->waitsForAYes($order);

        $this->act($order, 'redirect', ['purpose' => 'To know what was lost', 'why' => 'It was the wrong question']);
        self::assertSame('needs_approval', $this->stands($order));
        [$now] = $this->waitsForAYes($order);
        self::assertNotSame($before, $now);
        self::assertSame('superseded', DB::table('approvals')->where('id', $before)->value('status'));

        // Another day alone is another plan as well.
        $this->act($order, 'redirect', ['due_on' => '2026-06-20', 'why' => 'Later']);
        [$last] = $this->waitsForAYes($order);

        // Whoever read the one before says yes to nothing, and a yes to this one lets the work go on.
        $this->asks('governs', 'POST', "approvals/{$before}/approve", ['digest' => DB::table('approvals')->where('id', $before)->value('payload_digest')])->assertConflict();
        $this->does('governs', 'POST', "approvals/{$last}/approve", ['digest' => $this->does('governs', 'GET', "approvals/{$last}")['digest']]);
        $this->theClockComesBy();
        self::assertSame('in_review', $this->stands($order));
    }

    #[Test]
    public function what_was_made_for_the_aim_before_waits_for_nobodys_look(): void
    {
        $order = $this->given('The month');
        $this->theClockComesBy();
        $first = $this->looks($order)[0];

        $this->act($order, 'redirect', ['purpose' => 'To know what was lost', 'why' => 'It was the wrong question']);
        self::assertSame([], $this->looks($order), 'nobody is asked for a word that could not count');
        self::assertSame(['kept_back', 'the_aim_is_another_by_now'], array_values((array) DB::table('workforce_deliverables')->where('order_id', $order)->first(['state', 'why'])));

        $this->theClockComesBy();
        self::assertCount(1, $this->looks($order));
        self::assertNotSame($first, $this->looks($order)[0]);
        $this->looksAt($order);
        self::assertSame('completed', $this->stands($order));
        self::assertSame(['withdrawn', 'given'], DB::table('workforce_reviews')->where('order_id', $order)->orderBy('id')->pluck('state')->all());
    }

    #[Test]
    public function a_word_on_what_one_made_says_nothing_of_what_the_next_one_made(): void
    {
        $other = $this->isAtWorkAlready('financial_analyst');

        foreach (['refused' => 'refused', 'returned' => 'sent_back', 'accepted' => 'passed'] as $verdict => $becomes) {
            $order = $this->given('The month, '.$verdict);
            $this->theClockComesBy();
            [$first] = $this->looks($order);
            $this->act($order, 'reassign', ['to' => 'd'.$other['id'], 'done' => 'A first look', 'open' => 'The rest']);
            $this->theClockComesBy();
            self::assertSame('in_review', $this->stands($order));
            $made = DB::table('workforce_deliverables')->where('order_id', $order)->orderBy('id')->pluck('digest', 'id');
            self::assertCount(2, $made);

            $this->does('looks', 'POST', "quality/reviews/{$first}/give", ['verdict' => $verdict, 'digest' => $made->first(), 'seen' => 1,
                'findings' => $verdict === 'accepted' ? [] : [['issue' => 'wrong_figure', 'severity' => 'material', 'said' => 'Not this one']]]);
            self::assertSame(['in_review', [$becomes, 'in_review']], [$this->stands($order), DB::table('workforce_deliverables')->where('order_id', $order)->orderBy('id')->pluck('state')->all()], $verdict);

            [$second] = $this->looks($order);
            $this->does('looks', 'POST', "quality/reviews/{$second}/give", ['verdict' => 'accepted', 'digest' => $made->last(), 'seen' => 1, 'findings' => []]);
            self::assertSame('completed', $this->stands($order));
        }
    }

    #[Test]
    public function with_somebody_who_is_retired_goes_the_yes_their_new_terms_waited_for(): void
    {
        $at = 'deployments/'.$this->analyst['id'];
        $terms = json_decode((string) DB::table('workforce_deployment_versions')->where('id', $this->analyst['in_force']['id'])->value('terms'), true);
        $version = $this->does('writes', 'POST', $at.'/versions', ['lock_version' => $this->does('writes', 'GET', $at)['lock_version'], 'terms' => ['instructions' => 'Say it shorter'] + $terms])['id'];

        foreach (['testing', 'in_review'] as $to) {
            $this->does('writes', 'POST', "versions/{$version}/moves", ['to' => $to, 'lock_version' => $this->does('writes', 'GET', $at)['lock_version']]);
            $to === 'testing' && $this->isTried($this->analyst['id'], $version);
        }

        self::assertCount(1, $this->does('governs', 'GET', 'approvals?status=pending&for=me'));
        $this->does('governs', 'POST', $at.'/moves', ['to' => 'retired', 'reason' => 'Nobody needs it', 'lock_version' => $this->does('governs', 'GET', $at)['lock_version']]);
        self::assertSame([], $this->does('governs', 'GET', 'approvals?status=pending&for=me'));
        self::assertSame(['superseded'], DB::table('approvals')->pluck('status')->all());
    }

    #[Test]
    public function an_hour_set_for_somebody_who_is_let_go_ends_with_the_next_look_of_the_clock(): void
    {
        $at = 'deployments/'.$this->analyst['id'];
        $set = $this->does('gives', 'POST', 'schedules', ['deployment' => $this->analyst['id'], 'name' => 'The month each morning', 'every' => 'day', 'at' => '08:00', 'method' => 'finance_picture', 'purpose' => 'To know what is earned']);
        self::assertSame('on', $set['state']);
        $this->does('governs', 'POST', $at.'/moves', ['to' => 'retired', 'reason' => 'Nobody needs it', 'lock_version' => $this->does('governs', 'GET', $at)['lock_version']]);
        $this->artisan('premier:workforce-turns')->assertSuccessful();
        self::assertSame([['ended', 'the_employee_has_left', null]], DB::table('workforce_schedules')->get()->map(static fn (object $one): array => [$one->state, $one->state_why, $one->next_at])->all());
        self::assertSame(0, DB::table('workforce_orders')->count());
    }

    #[Test]
    public function what_was_lent_to_somebody_does_not_come_back_with_them(): void
    {
        $at = 'deployments/'.$this->analyst['id'];
        $lends = fn (string $right): int => $this->does('governs', 'POST', 'governance/employees/'.$this->analyst['id'].'/grants', ['permissions' => [$right], 'purpose' => 'The month', 'because' => 'Once', 'days' => 20])['id'];
        $lends(P::SALES_VIEW_ORDER_DETAIL);
        $asked = DB::table('approvals')->where('status', 'pending')->sole();
        $this->does($this->owner, 'POST', "approvals/{$asked->id}/approve", ['digest' => $asked->payload_digest]);
        $lends(P::SALES_VIEW_CUSTOMERS);
        $states = static fn (): array => [DB::table('workforce_grants')->orderBy('id')->pluck('state')->all(), DB::table('approvals')->orderBy('id')->pluck('status')->all()];
        self::assertSame([['in_force', 'asked'], ['approved', 'pending']], $states());

        foreach (['retired', 'draft'] as $to) {
            $this->does('governs', 'POST', $at.'/moves', ['to' => $to, 'reason' => 'Not now', 'lock_version' => $this->does('governs', 'GET', $at)['lock_version']]);
            self::assertSame([['taken_back', 'withdrawn'], ['approved', 'superseded']], $states(), $to);
        }

        self::assertSame(1, DB::table('audit_logs')->where('action', 'workforce.grant.taken_back')->count());
    }

    #[Test]
    public function money_whose_yes_ends_between_two_steps_is_not_spent_at_the_next(): void
    {
        $this->aModelSays(['Sales of the month stand at what the books say.']);
        $budget = $this->does('pays', 'POST', 'costs/budgets', ['scope' => 'office', 'currency' => 'USD', 'month_money' => '100.00', 'paid_sources' => ['scripted'], 'limits' => (object) [], 'when_near' => 'go_on', 'because' => 'Needed']);
        $this->does($this->owner, 'POST', "costs/budgets/{$budget['id']}/approve", ['digest' => $budget['approval']['digest']]);
        $this->analyst = $this->isAtWorkAlready('financial_analyst', ['model' => ['policy' => 'balanced', 'allowed' => []]]);
        $words = static fn (int $order): array => [DB::table('ai_spend')->where('workforce_order_id', $order)->count(), DB::table('workforce_run_steps')->where('key', 'words')->orderByDesc('id')->value('state')];

        $before = $this->given('The month', ['words' => true]);
        $this->theClockComesBy();
        self::assertSame([1, 'done'], $words($before));

        $order = $this->given('The month again', ['words' => true]);
        $this->betweenTwoSteps(fn () => $this->does('pays', 'POST', "costs/budgets/{$budget['id']}/end", ['why' => 'No more']), $order);
        $this->theClockComesBy();
        self::assertSame([0, 'skipped'], $words($order));
        self::assertSame('in_review', $this->stands($order), 'what is free is there all the same');
    }

    #[Test]
    public function a_plan_about_a_paper_says_the_same_of_one_that_is_closed_and_of_none(): void
    {
        $theirs = DB::table('legal_entity_companies')->where('company_id', $this->books['theirs']->id)->value('legal_entity_id') ?? $this->entityOf($this->books['theirs'], 'Example Trading')->id;
        $closed = LegalDocument::query()->withoutLegalEntityScope()->create(['legal_entity_id' => $theirs, 'classification' => 'contract', 'title' => 'Zebra', 'title_ar' => 'Zebra']);
        DB::table('legal_documents')->where('id', $closed->id)->update(['id' => 888888]);
        $told = fn (int $id): string => str_replace((string) $id, 'N', (string) json_encode($this->does('gives', 'POST', 'ask', ['request' => 'Review contract '.$id, 'document' => $id])));

        self::assertStringNotContainsString('Zebra', $told(888888));
        self::assertSame($told(999999), $told(888888));
    }

    #[Test]
    public function whoever_governs_one_company_decides_about_no_skill_of_all_of_them(): void
    {
        $skills = '/api/v1/workforce/center/skills';
        $governs = $this->in('theirs', fn () => $this->who('governs'));
        $called = function (string $how, string $where, array $with = []) use ($governs, $skills) {
            $this->nothingIsRemembered();

            return $this->callAs($governs, $how, $skills.$where, $with);
        };
        $one = $called('GET', '/profitability')->assertOk()->assertJsonPath('data.may', [])->json('data');
        $called('POST', '/profitability/off', ['reason' => 'Not here'])->assertForbidden()->assertJsonPath('problems', ['it_is_used_in_every_office']);
        $called('POST', '/reviews', ['skills' => [array_intersect_key($one, ['key' => 1, 'version' => 1, 'seen' => 1])], 'note' => 'Read'])->assertForbidden();
        self::assertSame(0, DB::table('workforce_skills')->whereNotNull('off_because')->count(), 'the other company works with it as before');

        // Whoever governs in every office there is does, and so does who may stop every office.
        foreach ([$this->twoBooksOffice, $this->ownBooksOffice, $this->plannedOffice, $this->groupOffice] as $office) {
            $this->putOffice($office, 'off');
        }

        $all = $this->userWith([...self::reads(), P::WORKFORCE_GOVERN], [$this->books['ours']->id, $this->books['theirs']->id]);
        $administers = $this->userWith([...self::reads(), P::WORKFORCE_GOVERN, P::WORKFORCE_ADMINISTER], [$this->books['theirs']->id]);

        foreach ([$all, $administers] as $may) {
            $this->nothingIsRemembered();
            $this->callAs($may, 'POST', $skills.'/profitability/off', ['reason' => 'It counts twice'])->assertOk()->assertJsonPath('data.may', ['review', 'turn_off']);
        }
    }

    /** @param  array<string, mixed>  $expects */
    private function given(string $title, array $expects = []): int
    {
        return $this->does('gives', 'POST', 'orders', ['title' => $title, 'purpose' => 'To know what is earned', 'to' => 'd'.$this->analyst['id'], 'expects' => ['result' => 'The month'] + $expects, 'input' => ['method' => 'finance_picture', 'period' => ['from' => '2026-05-01', 'to' => '2026-05-31']], 'begins' => true])['id'];
    }

    /** @param  array<string, mixed>  $with */
    private function act(int $order, string $act, array $with): void
    {
        $this->does('gives', 'POST', "orders/{$order}/{$act}", $with + ['seen' => $this->does('gives', 'GET', 'orders/'.$order)['seen']]);
    }

    /** @return list<int> the one request that waits for this work, as whoever may answer it is shown */
    private function waitsForAYes(int $order): array
    {
        $waits = array_column($this->does('governs', 'GET', 'approvals?status=pending&for=me'), 'id');
        self::assertSame($waits, DB::table('approvals')->where('subject_id', $order)->where('status', 'pending')->where('subject_version', DB::table('workforce_orders')->where('id', $order)->value('plan_version'))->pluck('id')->all());
        self::assertCount(1, $waits);

        return $waits;
    }

    /** @return list<int> */
    private function looks(int $order): array
    {
        return array_column($this->does('looks', 'GET', "quality/reviews?state=waiting&order={$order}"), 'id');
    }
}
