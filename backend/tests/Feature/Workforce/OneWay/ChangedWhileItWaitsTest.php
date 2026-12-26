<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\OneWay;

use App\Domain\Access\Permissions as P;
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

    private function given(string $title): int
    {
        return $this->does('gives', 'POST', 'orders', ['title' => $title, 'purpose' => 'To know what is earned', 'to' => 'd'.$this->analyst['id'], 'expects' => ['result' => 'The month'], 'input' => ['method' => 'finance_picture', 'period' => ['from' => '2026-05-01', 'to' => '2026-05-31']], 'begins' => true])['id'];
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
