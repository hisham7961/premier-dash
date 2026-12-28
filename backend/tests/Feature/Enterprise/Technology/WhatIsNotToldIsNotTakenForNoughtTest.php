<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Technology;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Contracts\AiCost;
use App\Domain\Enterprise\Contracts\Promised;
use App\Domain\Enterprise\Contracts\SaysWhatWasPromised;
use App\Domain\Enterprise\Contracts\TellsWhatAiCost;
use App\Domain\Enterprise\Technology\Views\ServicesView;
use App\Domain\Fabric\Contracts\Span;
use App\Domain\Fabric\Identity\Decision;
use App\Domain\Fabric\Identity\Things;
use App\Domain\Intelligence\Told\ReadAsFarAsItTells;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Models\Approval;
use App\Models\ConnectSource;
use App\Models\FabricEntity;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\TechnologyWorld;
use Tests\TestCase;

/** What nobody tells is written as not told: no loss, no nought and nothing undone is made of it. */
final class WhatIsNotToldIsNotTakenForNoughtTest extends TestCase
{
    use AsksForFigures;
    use RefreshDatabase;
    use TechnologyWorld;

    private const array USD = ['currency' => 'USD'];

    private const array APRIL = ['currency' => 'USD', 'start' => '2026-04-01', 'end' => '2026-04-30'];

    private ConnectSource $teller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-20T10:00:00Z');
        $this->openTheEnterprise([self::VIEW, P::ENTERPRISE_PLAN_BUDGETS, P::TARGETS_VIEW]);
        $this->everythingIsReadSince('2026-01-01');
        $this->teller = $this->teller($this->ownBooks);
    }

    /**
     * @param  array<string, mixed>  $as
     * @return array<string, mixed>
     */
    private static function fact(string $key, string $day, array $as): array
    {
        return $as + ['key' => $key, 'seen_at' => $day.'T12:00:00Z', 'on_day' => $day, 'project_key' => 'Lantern'];
    }

    /**
     * @param  array<string, mixed>  $as
     * @return array<string, mixed>
     */
    private static function cost(string $key, string $day, string $amount, array $as = []): array
    {
        return self::fact($key, $day, $as + ['service' => 'Invented hosting', 'category' => 'compute', 'kind' => 'usage', 'amount' => $amount, 'currency' => 'USD']);
    }

    /**
     * @param  array<string, mixed>  $as
     * @return array<string, mixed>
     */
    private static function work(string $key, string $kind, array $as): array
    {
        return $as + ['key' => $key, 'kind' => $kind, 'seen_at' => '2026-05-10T00:00:00Z', 'project_key' => 'Lantern', 'made_at' => '2026-05-04T09:00:00Z'];
    }

    /** @return array<string, mixed> */
    private static function item(string $code, string $needs, string ...$by): array
    {
        return ['code' => $code, 'title' => 'Item '.$code, 'weight' => 1, 'needs' => $needs, 'shown_by' => $by];
    }

    private function second(): User
    {
        $user = $this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, self::VIEW, P::ENTERPRISE_PLAN_BUDGETS, P::LEGAL_VIEW], []);
        DB::table('user_legal_entity_access')->insert(['user_id' => $user->id, 'legal_entity_id' => $this->ownBooks->id, 'granted_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);

        return $user;
    }

    /**
     * What one person asks for and a second one approves.
     *
     * @param  array<string, mixed>  $said
     */
    private function holds(string $what, array $said, User $second): int
    {
        $asked = $this->actingAs($this->insider)->postJson("/api/v1/enterprise/companies/{$this->ownBooks->id}/{$what}", $said)->assertCreated()->json('data');
        $this->actingAs($second)->postJson("/api/v1/legal/approvals/{$asked['approval_id']}/approval", ['note' => 'Read and compared.', 'seen_digest' => (string) Approval::query()->withoutGlobalScopes()->findOrFail($asked['approval_id'])->payload_digest])->assertOk();

        return $asked['id'];
    }

    /** @param  list<array<string, mixed>>  $items */
    private function planned(array $items, int $project, User $second): int
    {
        return $this->holds('project-plans', ['project' => $project, 'name' => 'Second generation', 'why' => 'What was agreed with the owner', 'items' => $items], $second);
    }

    /** @return list<list<string>> */
    private function progress(string ...$columns): array
    {
        return array_values(self::rows($this->look('work', $this->ownBooks), 'progress', 'project', 'plan', ...$columns));
    }

    /** @param  array<string, mixed>  $with */
    private function tile(string $view, string $tile, array $with = self::USD): string
    {
        return self::tiles($this->look($view, $this->ownBooks, $with))[$tile];
    }

    private function goneSince(string $key, string $moment): void
    {
        $this->tells($this->teller, 'subscriptions', [['key' => $key, 'seen_at' => $moment, 'is_gone' => true, 'state' => 'active', 'started_at' => '2026-03-01T00:00:00Z', 'price' => '30', 'currency' => 'USD', 'every' => 'month', 'every_count' => 1]]);
    }

    private function promises(Promised ...$all): void
    {
        $this->app->when(ServicesView::class)->needs('$promised')->give(static fn (): array => [new readonly class(array_values($all)) implements SaysWhatWasPromised
        {
            /** @param  list<Promised>  $all */
            public function __construct(private array $all) {}

            public function of(int $company): array
            {
                return $this->all;
            }
        }]);
    }

    /** Two at 30. One is taken off the list of its source on 8 May: April stays as it was, and May says that one is not told of. */
    #[Test]
    public function a_subscription_that_is_no_longer_listed_stays_in_the_months_it_was_told_of(): void
    {
        $this->subscribes($this->teller, 'a', 'c1', '30');
        $this->subscribes($this->teller, 'b', 'c2', '30');
        $this->goneSince('a', '2026-05-08T00:00:00Z');

        $this->assertSame(['60 USD', '2'], [$this->tile('recurring', 'monthly', self::APRIL), $this->tile('recurring', 'subscribers', self::APRIL)]);
        $may = $this->look('recurring', $this->ownBooks, self::USD);
        $this->assertSame(['from' => '60 USD', 'new' => '0 USD', 'more' => '0 USD', 'less' => '0 USD', 'lost' => '0 USD', 'unclear' => '-30 USD', 'to' => '30 USD'], self::steps($may, 'movement'));
        $this->assertSame(['Subscriptions at Quiet Studio of which nobody tells whether they run: 1.'], self::sentences($may, 'look_at'));
    }

    /** One of two is off the list, so nobody to one of two left: 0 to 50 of a hundred. Of the second its source does not know the state: up to both. */
    #[Test]
    public function a_subscription_nobody_knows_the_state_of_is_neither_lost_nor_kept(): void
    {
        $this->subscribes($this->teller, 'a', 'c1', '30');
        $this->subscribes($this->teller, 'b', 'c2', '30');
        $this->goneSince('a', '2026-05-08T00:00:00Z');
        $only = static fn (array $told): array => array_values(array_intersect_key(self::tiles($told), array_flip(['at_first', 'lost', 'churn', 'kept'])));

        $this->assertSame(['2', '0..1', '0..50', '50..100'], $only($this->look('staying', $this->ownBooks, self::USD)));
        $this->subscribes($this->teller, 'b', 'c2', '30', ['state' => 'unknown'], '2026-05-09T00:00:00Z');
        $told = $this->look('staying', $this->ownBooks, self::USD);
        $this->assertSame(['2', '0..2', '0..100', '0..100'], $only($told));
        $this->assertSame(['100', '100', '0..100'], array_map(self::cell(...), array_values(array_filter($told['blocks']['cohorts']['rows'][0]['values']))));
        $this->assertContains('Subscriptions of which nobody tells any more whether they run: 2. They are neither lost nor kept.', self::sentences($told, 'look_at'));

        // One that said it ended is lost, whatever is told of the other.
        $this->subscribes($this->teller, 'b', 'c2', '30', ['state' => 'ended', 'ended_at' => '2026-05-10T00:00:00Z'], '2026-05-10T00:00:00Z');
        $this->assertSame(['2', '1..2', '50..100', '0..50'], $only($this->look('staying', $this->ownBooks, self::USD)));
    }

    /** Two at 30 in Lantern. One goes to Harbour, by the same subscription or by an end here and a beginning there. */
    #[Test]
    public function who_goes_to_another_project_of_the_company_is_not_lost(): void
    {
        $this->subscribes($this->teller, 'a', 'c1', '30', ['project_key' => 'Lantern']);
        $this->subscribes($this->teller, 'b', 'c2', '30', ['project_key' => 'Lantern']);
        $this->subscribes($this->teller, 'h', 'c3', '30', ['project_key' => 'Harbour']);
        $lantern = self::USD + ['project' => $this->projectsOf($this->ownBooks)['Lantern']];
        $this->subscribes($this->teller, 'a', 'c1', '30', ['project_key' => 'Harbour'], '2026-05-08T00:00:00Z');

        $this->assertSame(['0', '0', '100'], [$this->tile('staying', 'lost', $lantern), $this->tile('staying', 'churn', $lantern), $this->tile('staying', 'kept', $lantern)]);
        $this->assertSame(['from' => '60 USD', 'new' => '0 USD', 'more' => '0 USD', 'less' => '0 USD', 'lost' => '0 USD', 'moved_out' => '-30 USD', 'to' => '30 USD'], self::steps($this->look('recurring', $this->ownBooks, $lantern), 'movement'));

        $this->subscribes($this->teller, 'b', 'c2', '30', ['project_key' => 'Lantern', 'state' => 'ended', 'ended_at' => '2026-05-09T00:00:00Z'], '2026-05-09T00:00:00Z');
        $this->subscribes($this->teller, 'b2', 'c2', '45', ['project_key' => 'Harbour', 'started_at' => '2026-05-09T00:00:00Z'], '2026-05-09T00:00:00Z');
        $this->assertSame(['0', '0'], [$this->tile('staying', 'lost', $lantern), $this->tile('staying', 'churn', $lantern)]);
    }

    /** 30 a month until 8 May, and a new subscription of the same person at 50 from then on: 20 more, nobody new and nobody lost. */
    #[Test]
    public function who_takes_another_plan_by_a_new_subscription_is_neither_lost_nor_new(): void
    {
        $this->subscribes($this->teller, 'a', 'c1', '30');
        $this->subscribes($this->teller, 'a', 'c1', '30', ['state' => 'ended', 'ended_at' => '2026-05-08T00:00:00Z'], '2026-05-08T00:00:00Z');
        $this->subscribes($this->teller, 'b', 'c1', '50', ['started_at' => '2026-05-08T00:00:00Z'], '2026-05-08T00:00:00Z');

        $this->assertSame(['from' => '30 USD', 'new' => '0 USD', 'more' => '20 USD', 'less' => '0 USD', 'lost' => '0 USD', 'to' => '50 USD'], self::steps($this->look('recurring', $this->ownBooks, self::USD), 'movement'));
        $this->assertSame(['0', '100'], [$this->tile('staying', 'churn'), $this->tile('staying', 'kept')]);
    }

    /** Change 12 is open in one repository and merged in the other. Run 5 failed for the tests and passed for the words. */
    #[Test]
    public function a_number_that_stands_for_several_things_shows_an_item_only_where_they_agree(): void
    {
        $this->tells($this->teller, 'work_items', [self::work('c12', 'change', ['number' => '12', 'state' => 'open']), self::work('r5a', 'run', ['number' => '5', 'title' => 'tests', 'state' => 'failed'])]);
        $lantern = $this->projectsOf($this->ownBooks)['Lantern'];
        $other = $this->teller($this->ownBooks, 'other-repository');
        $merged = ['number' => '12', 'state' => 'merged', 'merged_at' => '2026-05-05T09:00:00Z'];
        $this->tells($other, 'work_items', [self::work('x12', 'change', $merged)]);
        $this->projectsOf($this->ownBooks);
        $links = DB::table('fabric_entity_links')->where('legal_entity_id', $this->ownBooks->id)->where('kind', 'project');
        (clone $links)->where('state', 'proposed')->delete();
        (clone $links)->where('origin', 'source:'.$other->id)->update(['fabric_entity_id' => $lantern]);
        $second = $this->second();

        $this->planned([self::item('one', 'merged', 'change:12')], $lantern, $second);
        $this->assertSame([['Lantern', '-', '1', '-']], $this->progress('is_committed', 'is_merged'));
        $this->tells($this->teller, 'work_items', [self::work('r5b', 'run', ['number' => '5', 'title' => 'words', 'state' => 'passed', 'made_at' => '2026-05-04T09:01:00Z'])]);
        $this->planned([self::item('one', 'tested', 'run:5')], $lantern, $second);
        $this->assertSame([['Lantern', '-', '-']], $this->progress('is_tested'));

        // Once both say the same, it is told.
        $this->tells($this->teller, 'work_items', [self::work('c12', 'change', $merged + ['seen_at' => '2026-05-11T00:00:00Z'])]);
        $this->planned([self::item('one', 'merged', 'change:12')], $lantern, $second);
        $this->assertSame([['Lantern', '100', '1', '1']], $this->progress('is_committed', 'is_merged'));
    }

    #[Test]
    public function what_a_person_saw_of_an_item_stays_with_its_words_and_its_step(): void
    {
        $this->tells($this->teller, 'work_items', [self::work('c12', 'change', ['number' => '12', 'state' => 'open'])]);
        [$lantern, $second] = [$this->projectsOf($this->ownBooks)['Lantern'], $this->second()];
        $welcome = ['title' => 'A page of welcome'] + self::item('A1', 'seen');
        $id = $this->planned([$welcome], $lantern, $second);
        $base = "/api/v1/enterprise/companies/{$this->ownBooks->id}/project-plans/";
        $item = $this->actingAs($this->insider)->getJson($base.$id)->json('data.items.0.id');
        $this->actingAs($this->insider)->postJson($base."{$id}/items/{$item}/seen", ['how' => 'Opened it with a customer'])->assertOk();

        $this->planned([$welcome, self::item('A2', 'seen')], $lantern, $second);
        $this->assertSame([['Lantern', '50']], $this->progress());
        $new = $this->planned([['title' => 'Paying by card'] + self::item('A1', 'seen')], $lantern, $second);
        $this->assertSame([['Lantern', '0']], $this->progress());
        $this->assertNull($this->actingAs($this->insider)->getJson($base.$new)->json('data.items.0.seen'));
    }

    /** The reading begins on 1 May. Change 3 is older: of two items one is open, so none to one is done. */
    #[Test]
    public function a_change_that_was_never_read_is_not_told_as_undone(): void
    {
        $this->everythingIsReadSince('2026-05-01');
        $this->tells($this->teller, 'work_items', [self::work('c12', 'change', ['number' => '12', 'state' => 'open'])]);
        $lantern = $this->projectsOf($this->ownBooks)['Lantern'];
        $this->planned([self::item('old', 'merged', 'change:3'), self::item('new', 'merged', 'change:12')], $lantern, $this->second());

        $this->assertSame([['Lantern', '0..50', '1..2', '0..1', '-']], $this->progress('is_committed', 'is_merged', 'is_tested'));
        $this->assertSame([['old', 'Not told'], ['new', 'Open']], array_values(self::rows($this->look('work', $this->ownBooks, ['project' => $lantern]), 'items', 'code', 'is_done')));
    }

    /** Change 1 was merged before the reading began and change 2 after it. No release is told, and nothing is known of one that is only named. */
    #[Test]
    public function a_release_is_told_as_missing_only_from_the_day_on_that_was_read(): void
    {
        $this->everythingIsReadSince('2026-05-01');
        $merged = static fn (string $n, string $at): array => self::work('c'.$n, 'change', ['number' => $n, 'state' => 'merged', 'made_at' => $at, 'merged_at' => $at]);
        $this->tells($this->teller, 'work_items', [$merged('1', '2026-04-20T09:00:00Z'), $merged('2', '2026-05-04T09:00:00Z')]);
        $lantern = $this->projectsOf($this->ownBooks)['Lantern'];
        $this->planned([self::item('early', 'released', 'change:1'), self::item('late', 'released', 'change:2'), self::item('named', 'released', 'release:v9.9')], $lantern, $this->second());
        $look = fn (): array => array_column(self::rows($this->look('work', $this->ownBooks, ['project' => $lantern]), 'items', 'code', 'is_done'), 1, 0);

        $this->assertSame(['early' => 'Not told', 'late' => 'Open', 'named' => 'Not told'], $look());
        $this->tells($this->teller, 'work_items', [self::work('r9', 'release', ['number' => '9', 'version' => 'v9.9', 'state' => 'published', 'made_at' => '2026-05-10T09:00:00Z'])]);
        $this->assertNotContains('Open', $look());
        $this->assertNotContains('Not told', $look());
    }

    /** Down for an hour inside of the maintenance and for an hour outside of it. */
    #[Test]
    public function an_outage_that_two_alarms_told_of_is_left_out_once(): void
    {
        $this->tells($this->teller, 'service_checks', [self::fact('s', '2026-05-04', ['service_key' => 'api', 'name' => 'Invented api', 'watched_seconds' => 86_400, 'up_seconds' => 79_200, 'down_seconds' => 7_200])]);
        $at = static fn (string $hour): CarbonImmutable => CarbonImmutable::parse("2026-05-04T{$hour}:00:00Z");
        $out = static fn (string $key, string $from, string $to): array => ['key' => $key, 'seen_at' => '2026-05-04T20:00:00Z', 'service_key' => 'api', 'project_key' => 'Lantern', 'kind' => 'outage', 'severity' => 'high', 'state' => 'closed', 'opened_at' => $at($from)->toIso8601ZuluString(), 'closed_at' => $at($to)->toIso8601ZuluString()];
        // The maintenance itself was announced in two parts that overlap: one hour altogether.
        $this->promises(new Promised((int) $this->teller->id, 'api', '99.9', 'Invented terms', excused: [new Span($at('07'), $at('08')), new Span($at('07')->addMinutes(30), $at('08'))]));
        $look = fn (): array => array_values(self::rows($this->look('services', $this->ownBooks, ['start' => '2026-05-04', 'end' => '2026-05-04']), 'promises', 'down', 'excused', 'kept_state'));

        $this->tells($this->teller, 'incidents', [$out('1', '07', '08'), $out('3', '12', '13')]);
        $this->assertSame([['60', '60', 'Broken']], $look());
        $this->tells($this->teller, 'incidents', [$out('2', '07', '08')]);
        $this->assertSame([['60', '60', 'Broken']], $look());
    }

    /** Ten hours down on 4 May. What was promised from 10 May on is kept; what was promised all along is not; what begins in June is not measured yet. */
    #[Test]
    public function only_the_days_on_which_a_promise_holds_count_for_it(): void
    {
        $this->tells($this->teller, 'service_checks', array_map(static fn (int $n): array => self::fact("s{$n}", sprintf('2026-05-%02d', $n), ['service_key' => 'api', 'name' => 'Invented api', 'watched_seconds' => 86_400, 'up_seconds' => $n === 4 ? 50_400 : 86_400, 'down_seconds' => $n === 4 ? 36_000 : 0]), range(1, 15)));
        $source = (int) $this->teller->id;
        $this->promises(new Promised($source, 'api', '99.9', 'From the tenth', from: '2026-05-10'), new Promised($source, 'api', '99.9', 'All along'), new Promised($source, 'api', '99.9', 'Later', from: '2026-06-01'));

        // A thousandth of 6 days is 8.64 minutes, and of 15 days 21.6.
        $this->assertSame([['From the tenth', '8', '0', 'Kept'], ['All along', '21', '600', 'Broken']], array_values(self::rows($this->look('services', $this->ownBooks), 'promises', 'where', 'allowed', 'down', 'kept_state')));
    }

    /** Ten uses a day, told from 16 April to 3 May and never after: the three days that both spans know are alike. */
    #[Test]
    public function use_is_compared_over_the_days_that_were_told_in_both_spans(): void
    {
        $use = static fn (string $day): array => self::fact('f-'.$day, $day, ['measure' => 'feature:reports', 'value' => '10']);
        $this->tells($this->teller, 'usage_days', [...array_map(static fn (int $n): array => $use("2026-04-{$n}"), range(16, 30)), ...array_map(static fn (int $n): array => $use("2026-05-0{$n}"), [1, 2, 3])]);
        $told = $this->look('product', $this->ownBooks);

        $this->assertSame([['30', '150', '~0']], array_values(self::rows($told, 'features', 'used', 'before', 'moved')));
        $this->assertSame('Compared over 3 of 15 days: those of which it was told now and before.', $told['blocks']['features']['rows'][0]['cells']['moved']['basis']);

        // A day of which it told, and the feature was not used, is a day without use: 30 of 40.
        $this->tells($this->teller, 'usage_days', [self::fact('calls', '2026-05-04', ['measure' => 'calls', 'value' => '7'])]);
        $this->assertSame([['~-25']], array_values(self::rows($this->look('product', $this->ownBooks), 'features', 'moved')));
    }

    /** The ledger holds 6 for April; the bill was read from the 20th on and says 2. */
    #[Test]
    public function a_bill_that_was_read_in_part_is_not_told_as_lower_than_the_ledger(): void
    {
        $source = $this->giveSource($this->accountOf($this->ownBooks, 'openai', ['name' => 'Invented account of models']), $this->ownBooks, 'system', 'invented-models');
        $this->tells($source, 'cost_lines', [self::cost('m', '2026-04-25', '2', ['project_key' => null, 'service' => 'invented-large-1', 'category' => 'ai'])]);
        $this->app->bind(TellsWhatAiCost::class, static fn (): TellsWhatAiCost => new class implements TellsWhatAiCost
        {
            public function isOpenTo(User $reader): bool
            {
                return true;
            }

            public function of(LegalEntity $company, DateRange $days): array
            {
                return [new AiCost('2026-04-01', 'openai', 'invented-large-1', 'answers', 10, 100, 200, '6.00', 'USD', 0)];
            }
        });
        $look = fn (): array => array_values(self::rows($this->look('models', $this->ownBooks, self::APRIL), 'against_bills', 'ledger', 'bill', 'agrees'));

        $this->assertSame([['6 USD', '2 USD', 'Bill is lower']], $look());
        $this->everythingIsReadSince('2026-04-20');
        $this->assertSame([['6 USD', '~2 USD', 'Bill read in part']], $look());
    }

    /** 40 in the days before and 90 now. Where the reading began in between, the days before are not told as 40. */
    #[Test]
    public function what_was_spent_before_is_told_only_where_those_days_were_read(): void
    {
        $this->tells($this->teller, 'cost_lines', [self::cost('a', '2026-05-02', '90'), self::cost('b', '2026-04-28', '40')]);
        $look = fn (): array => array_values(self::rows($this->look('clouds', $this->ownBooks, self::USD + ['against' => 'previous']), 'by_service', 'before'));

        $this->assertSame([['40 USD']], $look());
        $this->everythingIsReadSince('2026-04-25');
        $this->assertSame([['-']], $look());
    }

    /** The bill of May came with two of its days. On 2 July the one of June has not come. */
    #[Test]
    public function a_month_whose_bill_has_not_come_has_no_cost_and_the_month_of_a_bill_has_all_of_it(): void
    {
        $this->app->bind(SaysHowFarItIsRead::class, ReadAsFarAsItTells::class);
        $this->tells($this->teller, 'cost_lines', [self::cost('a', '2026-05-02', '90'), self::cost('b', '2026-05-03', '10')]);
        $this->subscribes($this->teller, 's-1', 'person-1', '300', ['project_key' => 'Lantern', 'currency' => 'USD']);
        $this->projectsOf($this->ownBooks);
        $this->travelTo('2026-07-02T10:00:00Z');
        $june = self::USD + ['start' => '2026-06-01', 'end' => '2026-06-30'];

        $this->assertSame('100 USD', self::tiles($this->look('clouds', $this->ownBooks, self::USD))['cost']);
        $this->assertSame('-', self::tiles($this->look('clouds', $this->ownBooks, $june))['cost'] ?? '-');
        $this->assertSame('-', self::tiles($this->look('plans', $this->ownBooks, $june))['cost_of_one']);
    }

    /** One plan with six free seats of ten at 50: 30, or 60 where the two sources tell of two plans. One charge of 70 stands at both. */
    #[Test]
    public function what_two_sources_tell_under_one_name_is_told_as_one_thing_or_two(): void
    {
        $other = $this->teller($this->ownBooks, 'told-by-another');

        foreach ([$this->teller, $other] as $one) {
            $this->tells($one, 'resources', [self::fact('r-1', '2026-05-19', ['kind' => 'seat_plan', 'name' => 'Desk Tool', 'state' => 'on', 'seats' => 10, 'seats_used' => 4, 'price_month' => '50', 'currency' => 'USD'])]);
            $this->tells($one, 'cost_lines', [self::cost('a', '2026-05-10', '70')]);
        }

        $told = $this->look('clouds', $this->ownBooks, self::USD);
        $this->assertSame('30..80 USD', self::tiles($told)['could_save'].' USD', 'The second is worth 50 only if it is given up as a double.');
        [$said] = array_values(array_filter(self::sentences($told, 'look_at'), static fn (string $one): bool => str_contains($one, 'counted twice')));
        $this->assertStringContainsString('70', $said);
        $this->assertStringContainsString('told-by-one', $said);
        $this->assertStringContainsString('told-by-another', $said);
    }

    /** Two servers at 100 each do nothing, and share a name: 200 is all there is to save. */
    #[Test]
    public function what_seems_idle_for_two_reasons_is_worth_its_rent_once(): void
    {
        $this->tells($this->teller, 'resources', array_map(static fn (string $n): array => self::fact($n, '2026-05-19', ['kind' => 'server', 'name' => 'Invented web', 'state' => 'on', 'price_month' => '100', 'currency' => 'USD']), ['srv-1', 'srv-2']));
        $this->tells($this->teller, 'usage_days', array_merge(...array_map(static fn (int $n): array => array_map(static fn (string $of): array => self::fact("{$of}-{$n}", sprintf('2026-05-%02d', $n), ['measure' => 'cpu', 'value' => '1', 'resource_key' => $of]), ['srv-1', 'srv-2']), range(1, 20))));
        $this->tells($this->teller, 'cost_lines', [self::cost('a', '2026-05-02', '90')]);
        $told = $this->look('clouds', $this->ownBooks, self::USD);

        $this->assertSame('~200 USD', self::tiles($told)['could_save']);
        $this->assertCount(3, self::rows($told, 'idle', 'name'));
    }

    /** One source counts errors and another tells of security as well: only the second one can say that there is no warning. */
    #[Test]
    public function that_nothing_of_a_kind_is_open_is_told_only_by_a_source_that_would_tell_of_it(): void
    {
        $its = fn (string $provider): ConnectSource => $this->giveSource($this->accountOf($this->ownBooks, $provider, ['name' => 'Invented '.$provider]), $this->ownBooks, 'system', $provider);
        $incident = static fn (string $key, string $kind): array => ['key' => $key, 'seen_at' => '2026-05-14T00:00:00Z', 'project_key' => 'Lantern', 'kind' => $kind, 'severity' => 'high', 'state' => 'closed', 'opened_at' => '2026-05-11T10:00:00Z', 'closed_at' => '2026-05-11T11:00:00Z'];
        $this->tells($this->teller, 'service_checks', [self::fact('s', '2026-05-04', ['service_key' => 'api', 'name' => 'Invented api', 'watched_seconds' => 86_400, 'up_seconds' => 86_400, 'down_seconds' => 0])]);
        $this->assertSame(['-', '-'], [$this->tile('services', 'open', []), $this->tile('risks', 'critical', [])]);

        $this->tells($its('sentry'), 'incidents', [$incident('e', 'errors')]);
        $this->assertSame(['0', '-'], [$this->tile('services', 'open', []), $this->tile('risks', 'critical', [])]);
        $this->tells($its('own_platform'), 'incidents', [$incident('o', 'outage')]);
        $this->assertSame(['0', '0'], [$this->tile('services', 'open', []), $this->tile('risks', 'critical', [])]);
    }

    /** 100 of 1,000 requests failed at one service. Of 9,000 at another one nobody says whether they failed. */
    #[Test]
    public function a_share_of_errors_is_of_the_requests_of_which_errors_are_told(): void
    {
        $watch = static fn (string $key, array $as): array => self::fact($key, '2026-05-04', $as + ['service_key' => $key, 'name' => $key, 'watched_seconds' => 86_400, 'up_seconds' => 86_400, 'down_seconds' => 0]);
        $this->tells($this->teller, 'service_checks', [$watch('api', ['calls' => 1000, 'errors' => 100]), $watch('shop', ['calls' => 9000])]);
        $told = $this->look('services', $this->ownBooks);

        $this->assertSame('~10', self::tiles($told)['errors']);
        $this->assertSame([['api', '10'], ['shop', '-']], array_values(self::rows($told, 'services', 'name', 'errors')));
        $interfaces = self::tiles($this->look('interfaces', $this->ownBooks));
        $this->assertSame(['10000', '100', '~10'], [$interfaces['calls'], $interfaces['failed'], $interfaces['failed_share']]);
    }

    /** One pays 30 and of the other no price is told. 20 grows with both of them, 50 comes anyway: 30 less 10 is 20 of one, and three of them carry 50. */
    #[Test]
    public function an_average_is_of_those_whose_price_is_told(): void
    {
        $this->subscribes($this->teller, 'a', 'c1', '30', ['project_key' => 'Lantern']);
        $this->subscribes($this->teller, 'b', 'c2', '30', ['project_key' => 'Lantern', 'price' => null, 'currency' => null]);
        $this->tells($this->teller, 'cost_lines', [self::cost('g', '2026-04-06', '20'), self::cost('f', '2026-04-06', '50', ['kind' => 'fixed'])]);
        $this->projectsOf($this->ownBooks);

        $this->assertSame(['~30 USD', '2', '~30 USD'], [$this->tile('recurring', 'monthly'), $this->tile('recurring', 'subscribers'), $this->tile('recurring', 'per_subscriber')]);
        $plans = self::tiles($this->look('plans', $this->ownBooks, self::USD));
        $this->assertSame(['~30 USD', '10 USD', '~20 USD', '~3'], [$plans['price'], $plans['cost_of_one'], $plans['left_of_one'], $plans['break_even']]);
    }

    /** 20 with 30 off comes to nothing and takes nothing from the 100 of somebody else. A price that is told no more leaves the worth of its cohort open. */
    #[Test]
    public function a_reduction_takes_no_more_than_the_price_and_a_price_that_is_gone_is_no_nought(): void
    {
        $this->subscribes($this->teller, 'a', 'c1', '20', ['reduction' => '30']);
        $this->subscribes($this->teller, 'b', 'c2', '100');
        $this->assertSame('100 USD', $this->tile('recurring', 'monthly'));
        $this->assertSame('100.00', $this->said('subscriber_revenue_monthly', $this->ownBooks, in: 'USD'));

        $this->subscribes($this->teller, 'b', 'c2', '100', ['price' => null, 'currency' => null], '2026-05-08T00:00:00Z');
        $worth = $this->look('staying', $this->ownBooks, self::USD)['blocks']['cohorts_worth']['rows'][0]['values'];
        $this->assertSame(['100', '100', '-'], array_map(self::cell(...), array_values(array_filter($worth))));
    }

    /** 60 on the 6th and 30 on the 30th, by subscribers from the 30th on: the 60 stay with nobody. */
    #[Test]
    public function shared_costs_are_divided_by_the_way_that_held_on_their_day(): void
    {
        $this->subscribes($this->teller, 'a', 'c1', '30', ['project_key' => 'Lantern']);
        $shared = ['project_key' => null, 'service' => 'Invented network', 'category' => 'network'];
        $this->tells($this->teller, 'cost_lines', [self::cost('n', '2026-04-06', '60', $shared), self::cost('m', '2026-04-30', '30', $shared)]);
        $this->projectsOf($this->ownBooks);
        $this->holds('cost-rules', ['kind' => 'driver', 'divided_by' => 'subscribers', 'from_day' => '2026-04-30', 'why' => 'So the team keeps them'], $this->second());

        $this->assertSame([['Lantern', '30 USD'], ['Left with nobody', '60 USD']], array_values(self::rows($this->look('plans', $this->ownBooks, self::USD), 'shared', 'project', 'amount')));
    }

    /** Harbour is found to be Lantern. Its label, its plan and its share of what is divided go with it. */
    #[Test]
    public function what_was_agreed_for_a_project_holds_for_the_one_it_was_joined_into(): void
    {
        $this->subscribes($this->teller, 'a', 'c1', '30', ['project_key' => 'Lantern']);
        $this->subscribes($this->teller, 'b', 'c2', '30', ['project_key' => 'Harbour']);
        $this->subscribes($this->teller, 'c', 'c3', '30', ['project_key' => 'Orchard']);
        [$its, $second] = [$this->projectsOf($this->ownBooks), $this->second()];
        $network = ['project_key' => null, 'service' => 'Invented network', 'category' => 'network'];
        $this->tells($this->teller, 'cost_lines', [self::cost('n', '2026-04-06', '60', ['project_key' => null, 'tags' => ['team' => 'light']]), self::cost('s', '2026-04-06', '100', $network)]);
        $this->holds('cost-rules', ['kind' => 'label', 'project' => $its['Harbour'], 'label' => "team\nlight", 'from_day' => '2026-04-01', 'why' => 'So the team keeps them'], $second);
        $this->holds('cost-rules', ['kind' => 'driver', 'divided_by' => 'named', 'service' => 'Invented network', 'shares' => [['project' => $its['Lantern'], 'weight' => '20'], ['project' => $its['Harbour'], 'weight' => '30'], ['project' => $its['Orchard'], 'weight' => '50']], 'from_day' => '2026-04-01', 'why' => 'So the team keeps them'], $second);
        $this->planned([self::item('one', 'seen')], $its['Harbour'], $second);
        $labelled = fn (): array => array_values(array_filter(self::rows($this->look('clouds', $this->ownBooks, self::APRIL), 'whose', 'project', 'cost'), static fn (array $one): bool => $one[1] === '60 USD'));
        $bears = fn (): array => array_column(self::rows($this->look('plans', $this->ownBooks, self::USD), 'shared', 'project', 'amount'), 1, 0);
        $this->assertSame([['Harbour', '60 USD']], $labelled());
        $this->assertEquals(['Lantern' => '20 USD', 'Harbour' => '30 USD', 'Orchard' => '50 USD'], $bears());

        $this->unattended($this->ownBooks, function () use ($its): void {
            [$stays, $goes] = array_map(static fn (string $one): FabricEntity => FabricEntity::query()->findOrFail($its[$one]), ['Lantern', 'Harbour']);
            $this->app->make(Things::class)->join($stays, $goes, $goes->lock_version, new Decision($this->insider, 'One and the same', $stays->lock_version));
        });

        $this->assertSame([['Lantern', '60 USD']], $labelled());
        $this->assertEquals(['Lantern' => '50 USD', 'Orchard' => '50 USD'], $bears());
        $this->assertSame([['Lantern', '0']], $this->progress());
        $told = json_encode($this->actingAs($this->insider)->getJson("/api/v1/enterprise/companies/{$this->ownBooks->id}/cost-rules")->assertOk()->json(), JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString('Harbour', $told);

        // The next plan takes the place of the one that was written for the other name.
        $this->planned([self::item('two', 'seen'), self::item('three', 'seen')], $its['Lantern'], $second);
        $this->assertSame([['Lantern', '0']], $this->progress());
        $this->assertSame(1, DB::table('enterprise_project_plans')->where('state', 'holds')->count());
    }

    /** Two projects with a plan each become one: neither plan is chosen, until people approve one for both. */
    #[Test]
    public function two_plans_of_projects_that_were_joined_are_told_as_two(): void
    {
        $this->subscribes($this->teller, 'a', 'c1', '30', ['project_key' => 'Lantern']);
        $this->subscribes($this->teller, 'b', 'c2', '30', ['project_key' => 'Harbour']);
        [$its, $second] = [$this->projectsOf($this->ownBooks), $this->second()];
        $this->planned([self::item('one', 'seen')], $its['Lantern'], $second);
        $this->planned([self::item('one', 'seen')], $its['Harbour'], $second);
        $this->unattended($this->ownBooks, function () use ($its): void {
            [$stays, $goes] = array_map(static fn (string $one): FabricEntity => FabricEntity::query()->findOrFail($its[$one]), ['Lantern', 'Harbour']);
            $this->app->make(Things::class)->join($stays, $goes, $goes->lock_version, new Decision($this->insider, 'One and the same', $stays->lock_version));
        });

        $this->assertSame([['Lantern', '-']], $this->progress());
        $this->assertStringContainsString('End all but one, or have one approved for both.', json_encode($this->look('work', $this->ownBooks), JSON_THROW_ON_ERROR));
        $this->planned([self::item('both', 'seen')], $its['Lantern'], $second);
        $this->assertSame([['Lantern', '0']], $this->progress());
    }
}
