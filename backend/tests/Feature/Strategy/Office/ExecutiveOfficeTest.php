<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Office;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Chat\SubjectRefused;
use App\Domain\Ai\Chat\Subjects;
use App\Domain\Dashboards\WidgetKind;
use App\Domain\Strategy\Center\Inbox;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\Proposal;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Contracts\TheBoard;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Office\BriefSettings;
use App\Domain\Strategy\Office\OfficePages;
use App\Domain\Strategy\Office\Tower;
use App\Domain\Strategy\Office\WhereItBelongs;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Jobs\Strategy\WriteABrief;
use App\Models\AiConversation;
use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\ReportExport;
use App\Models\StrategyProfileVersion;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BreaksWhenAsked;
use Tests\Support\OfficeWorld;
use Tests\Support\SpeaksAsTold;
use Tests\TestCase;

/** The tower, the archive, the meeting and what comes out of a brief, as somebody asks for them. */
final class ExecutiveOfficeTest extends TestCase
{
    use OfficeWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->guardFrom(permissions: [...self::READS_ALL, P::STRATEGY_USE_AI, P::STRATEGY_EXPORT, P::REPORTS_VIEW, P::REPORTS_EXPORT, P::AI_USE, P::STRATEGY_VIEW_PORTFOLIO, P::REPORTS_VIEW_COMBINED]);
        $this->speaking([SpeaksAsTold::class], static fn (): BriefPart => self::section(
            self::fact('A rival opened next door', Severity::HIGH, link: '/strategy/competitors/3'), self::fact('Payroll rose', Severity::CRITICAL, [P::FINANCE_VIEW_PAYROLL_EXPENSES]),
        ));
    }

    #[Test]
    public function the_tower_answers_four_questions_and_says_which_part_could_not_be_asked(): void
    {
        $this->app->when(Tower::class)->needs('$parts')->give(fn (): array => [...$this->app->tagged(TellsTheTower::class), new BreaksWhenAsked]);
        $this->app->when(Inbox::class)->needs('$parts')->give(fn (): array => [...$this->app->tagged(SaysWhatWaits::class), new BreaksWhenAsked]);
        $this->briefOf('2026-07-04');

        $told = $this->callAs($this->insider, 'GET', $this->officeAt('/tower'))->assertOk()
            ->assertJsonPath('data.questions.*.key', WhereItBelongs::QUESTIONS)->assertJsonPath('data.parts_failed', 1)->assertJsonPath('data.waiting.parts_that_could_not_say', 1);
        $cards = array_column(array_merge(...array_column($told->json('data.questions'), 'cards')), null, 'key');
        $this->assertSame(['strategy_office.came_to.told', '1'], [$cards['office.brief']['said']['key'], preg_replace('/\D/', '', $cards['office.brief']['said']['text'])], 'Only the point that is open to them is counted.');
    }

    #[Test]
    public function what_is_kept_of_the_tower_goes_with_any_right_version_day_or_change(): void
    {
        $asked = 0;
        $counting = new class($asked) implements TellsTheTower
        {
            public function __construct(private int &$asked) {}

            public function cards(TowerAsk $ask): array
            {
                $this->asked++;

                return [];
            }
        };
        $this->app->when(Tower::class)->needs('$parts')->give(static fn (): array => [$counting]);
        $look = fn (string $more = '') => $this->callAs(User::query()->findOrFail($this->insider->id), 'GET', $this->officeAt('/tower'.$more))->assertOk();

        $acts = fn (string $act) => AuditLog::query()->create(['action' => $act, 'legal_entity_id' => $this->ours->id, 'created_at' => now()]);

        $look();
        $look();
        $this->assertSame(1, $asked);
        $acts('workforce.order.given');
        $look();
        $this->assertSame(1, $asked, 'An employee of its AI office is at work, which changes nothing it tells.');
        $look('?again=1');
        $this->assertSame(2, $asked);
        $this->insider->permissionOverrides()->detach(Permission::query()->where('key', P::FINANCE_VIEW_PROFIT)->value('id'));
        $look();
        $this->assertSame(3, $asked, 'A right was taken away.');
        $this->unattended($this->ours, fn () => StrategyProfileVersion::make($this->ours, [], $this->owner));
        $look();
        $this->assertSame(4, $asked, 'The profile has another version.');
        $this->briefOf('2026-07-04');
        $look();
        $this->assertSame(5, $asked, 'A brief was written.');
        Tower::forget((int) $this->ours->id);
        $look();
        $this->assertSame(6, $asked, 'Something was found.');
        $acts('strategy.fixture');
        $look();
        $this->assertSame(7, $asked, 'Somebody did something in the company.');
    }

    #[Test]
    public function the_towers_of_several_companies_stand_beside_each_other_and_nothing_is_added_up(): void
    {
        $told = $this->callAs($this->insider, 'GET', "/api/v1/strategy/group/office/tower?entities={$this->ours->id},{$this->twoBooks->id}")->assertOk();
        $this->assertEqualsCanonicalizing([(int) $this->ours->id, (int) $this->twoBooks->id], $told->json('data.companies.*.company.id'));
        $this->assertSame(['told', 'told'], $told->json('data.companies.*.state'));
        $this->callAs($this->insider, 'GET', "/api/v1/strategy/group/office/tower?entities={$this->ours->id},{$this->theirs->id}")->assertNotFound();
    }

    #[Test]
    public function every_way_out_of_a_tower_opens_the_company_it_is_about(): void
    {
        $told = $this->callAs($this->insider, 'GET', "/api/v1/strategy/group/office/tower?entities={$this->ours->id},{$this->twoBooks->id}")->assertOk()
            ->assertJsonPath('data.questions.*.key', WhereItBelongs::QUESTIONS);

        foreach ($told->json('data.companies') as $one) {
            $links = array_filter(array_column($one['cards'], 'link'), static fn (?string $link): bool => str_starts_with((string) $link, '/strategy'));
            $this->assertNotSame([], $links);
            $this->assertSame([], array_filter($links, static fn (string $link): bool => preg_match("~[?&]entity={$one['company']['id']}(?:[&#]|$)~", $link) !== 1), 'One of them would open whichever company was looked at last.');
        }

        $this->assertSame('/strategy/plans?state=open&entity=3#goals', OfficePages::naming('/strategy/plans?state=open#goals', 3));
        $this->assertSame(['/finance', '/strategy/incidents?entity=4', null], [OfficePages::naming('/finance', 3), OfficePages::naming('/strategy/incidents?entity=4', 3), OfficePages::naming(null, 3)]);
    }

    #[Test]
    public function the_panel_of_a_dashboard_tells_what_presses_at_the_companies_behind_its_books_and_at_no_other(): void
    {
        $this->app->when(Tower::class)->needs('$parts')->give(static fn (): array => [new class implements TellsTheTower
        {
            public function cards(TowerAsk $ask): array
            {
                $card = static fn (string $key, string $state): TowerCard => new TowerCard($key, Said::of('strategy_office.asks.typed', ['question' => $key]), $state, Said::of('strategy_office.tower.no_brief'), link: '/strategy/incidents');

                return [$card('a', TowerCard::GOOD), $card('b', TowerCard::WATCH), $card('c', TowerCard::UNKNOWN), $card('d', TowerCard::ACT)];
            }
        }]);
        $at = '/api/v1/strategy/center/pressing';

        $told = $this->callAs($this->insider, 'GET', $at.'?companies[]='.$this->books['ours']->id)->assertOk()->assertJsonPath('data.companies.*.company.id', [(int) $this->ours->id]);
        $this->assertSame([['d', 'b'], 2, 1], [$told->json('data.companies.0.cards.*.key'), $told->json('data.companies.0.count'), $told->json('data.companies.0.not_known')]);
        $this->assertSame("/strategy/incidents?entity={$this->ours->id}", $told->json('data.companies.0.cards.0.link'));

        $this->assertNotContains((int) $this->theirs->id, $this->callAs($this->insider, 'GET', $at)->assertOk()->json('data.companies.*.company.id'));
        $this->callAs($this->letInto($this->userWith([P::SALES_VIEW], [$this->books['ours']->id])), 'GET', $at)->assertForbidden();

        $id = $this->actingAs($this->owner)->postJson('/api/v1/dashboards', ['name' => 'Mine', 'widgets' => [['id' => 'w1', 'kind' => WidgetKind::STRATEGY_TOWER, 'width' => 2, 'height' => 1]]])->assertCreated()->json('data.id');
        $this->actingAs($this->owner)->getJson("/api/v1/dashboards/{$id}/render")->assertOk()->assertJsonPath('data.widgets.0.source', 'strategy.control-tower');
    }

    #[Test]
    public function a_brief_somebody_asks_for_is_written_behind_the_request_and_once(): void
    {
        Queue::fake();
        $asked = $this->callAs($this->insider, 'POST', $this->officeAt('/briefs'), ['kind' => 'monthly'])->assertStatus(202)->assertJsonPath('data.slot', '2026-06-01_2026-06-30');
        $this->callAs($this->insider, 'POST', $this->officeAt('/briefs'), ['kind' => 'monthly'])->assertStatus(202);
        Queue::assertPushedOn('strategy', WriteABrief::class);
        $ask = $this->officeAt('/briefs?kind=monthly&slot='.$asked->json('data.slot'));
        $this->callAs($this->insider, 'GET', $ask)->assertOk()->assertJsonPath('meta.asked', 'waiting')->assertJsonPath('meta.total', 0);

        foreach (Queue::pushed(WriteABrief::class) as $job) {
            $this->app->call([$job, 'handle']);
        }

        $this->callAs($this->insider, 'GET', $ask)->assertOk()->assertJsonPath('meta.asked', 'written')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.because', 'person');
        $this->callAs($this->insider, 'POST', $this->officeAt('/briefs'), ['kind' => 'daily', 'on' => '2026-07-06'])->assertUnprocessable()->assertJsonPath('problems', ['the_days_are_not_over']);
        $this->callAs($this->insider, 'POST', $this->officeAt('/briefs'), ['kind' => 'event'])->assertUnprocessable();
    }

    #[Test]
    public function settings_say_what_was_set_and_turn_down_who_may_not_see_it(): void
    {
        $this->callAs($this->insider, 'GET', $this->officeAt('/settings'))->assertOk()->assertJsonPath('data.rhythms.daily.is_on', false)->assertJsonPath('data.channels.0.key', 'in_app')
            ->assertJsonPath('data.channels.3.available', false);
        $this->callAs($this->insider, 'PUT', $this->officeAt('/settings'), ['rhythms' => ['daily' => ['is_on' => true, 'weekdays' => [0, 1]]], 'puts_first' => ['rivals'], 'language' => 'ar'])->assertOk()
            ->assertJsonPath('data.rhythms.daily.weekdays', [0, 1])->assertJsonPath('data.rhythms.weekly.is_on', false)->assertJsonPath('data.puts_first', ['rivals']);
        $this->callAs($this->insider, 'PUT', $this->officeAt('/settings'), ['rhythms' => ['daily' => ['weekdays' => [3]]]])->assertOk()->assertJsonPath('data.rhythms.daily.weekdays', [3])->assertJsonPath('data.rhythms.daily.is_on', true);

        // What can be put first has a name, and everything a part of the center speaks under is among it.
        $this->callAs($this->insider, 'GET', $this->officeAt('/settings'))->assertJsonPath('data.sections.0.name.text_ar', 'أداء الشركة')->assertJsonPath('data.sections.*.key', BriefSettings::SECTIONS);
        $spoken = [];
        foreach ($this->app->tagged(SpeaksInABrief::class) as $part) {
            preg_match_all("~BriefPart::(?:of|nothingChanged)\\((?:'([a-z]+)'|self::SECTION)~", (string) file_get_contents((string) (new \ReflectionClass($part))->getFileName()), $found);
            $spoken = [...$spoken, ...array_map(static fn (string $one): string => $one === '' ? constant($part::class.'::SECTION') : $one, $found[1])];
        }
        $this->assertEqualsCanonicalizing(BriefSettings::SECTIONS, array_values(array_diff(array_unique($spoken), ['group'])));

        $stranger = $this->userWith([P::STRATEGY_VIEW], [$this->books['theirs']->id]);
        $this->callAs($this->insider, 'PUT', $this->officeAt('/settings'), ['stand_in_id' => $stranger->id, 'answer_within_hours' => 4])->assertUnprocessable()->assertJsonPath('problems', ['nobody_who_may_see_it']);
        $this->callAs($this->insider, 'PUT', $this->officeAt('/settings'), ['paused_until' => '2026-07-04'])->assertUnprocessable()->assertJsonPath('problems', ['the_day_has_gone']);
        $this->assertNotContains((int) $stranger->id, $this->callAs($this->insider, 'GET', $this->officeAt('/people'))->assertOk()->json('data.*.id'));
    }

    #[Test]
    public function a_pause_that_is_over_is_none_and_the_rest_is_kept_beside_it(): void
    {
        $this->travelTo('2026-07-05 08:00:00 Asia/Kuwait');
        $keep = fn (array $what) => $this->callAs($this->insider, 'PUT', $this->officeAt('/settings'), $what);
        $keep(['paused_until' => '2026-07-06'])->assertOk()->assertJsonPath('data.paused_until', '2026-07-06');

        // Its last day is still one of the pause: 23:30 in Kuwait, and half an hour later it is over.
        $this->travelTo('2026-07-06 20:30:00 UTC');
        $this->callAs($this->insider, 'GET', $this->officeAt('/settings'))->assertOk()->assertJsonPath('data.paused_until', '2026-07-06');
        $this->travelTo('2026-07-06 21:00:00 UTC');
        $this->callAs($this->insider, 'GET', $this->officeAt('/settings'))->assertOk()->assertJsonPath('data.paused_until', null);

        // A form that was open before then sends the day back that it was given.
        $keep(['paused_until' => '2026-07-06', 'language' => 'ar'])->assertOk()->assertJsonPath('data.language', 'ar')->assertJsonPath('data.paused_until', null);
        $keep(['paused_until' => '2026-07-05', 'language' => 'en'])->assertUnprocessable()->assertJsonPath('problems', ['the_day_has_gone']);
    }

    #[Test]
    public function the_meeting_answers_out_of_the_brief_and_is_nobody_elses(): void
    {
        $this->callAs($this->insider, 'POST', $this->officeAt('/meetings'))->assertUnprocessable()->assertJsonPath('problems', ['no_brief_yet']);
        $brief = $this->briefOf('2026-07-04');

        $meeting = $this->callAs($this->insider, 'POST', $this->officeAt('/meetings'), ['language' => 'ar'])->assertCreated()
            ->assertJsonPath('data.answers.*.key', ['why', 'today', 'competitors', 'opportunities', 'plans', 'missing'])->assertJsonPath('data.voice', ['may_speak' => false, 'hears' => false, 'speaks' => false])
            ->assertJsonPath('data.asks.context', ['kind' => 'strategy_company', 'id' => (string) $this->ours->id]);
        $answers = array_column($meeting->json('data.answers'), null, 'key');
        $this->assertSame('A rival opened next door', $answers['competitors']['facts'][0]['said']['text']);
        $this->assertSame('strategy_office.questions.opportunities.not_known', $answers['opportunities']['said']['key'], 'Something in it is closed to them, so nobody says there is nothing.');
        $this->assertStringNotContainsString('Payroll', $meeting->getContent());
        $this->callAs($this->insider, 'POST', $this->officeAt('/meetings'))->assertOk()->assertJsonPath('data.id', $id = $meeting->json('data.id'));

        $this->callAs($this->owner, 'GET', $this->officeAt("/meetings/{$id}"))->assertNotFound();
        $this->callAs($this->owner, 'GET', $this->officeAt('/meetings'))->assertOk()->assertJsonPath('data', []);
        $this->callAs($this->insider, 'POST', $this->officeAt("/meetings/{$id}/end"))->assertOk();
        $this->assertSame((int) $brief->id, $meeting->json('data.brief_id'));
    }

    #[Test]
    public function it_is_held_in_a_conversation_of_ones_own_about_this_company_alone(): void
    {
        $this->briefOf('2026-07-04');
        $id = $this->callAs($this->insider, 'POST', $this->officeAt('/meetings'))->json('data.id');
        $talk = function (User $whose, ?array $about): int {
            $one = AiConversation::query()->create(['user_id' => $whose->id, 'title' => 'Morning', 'company_ids' => [$this->books['ours']->id], 'legal_entity_ids' => [$this->ours->id]]);
            $one->messages()->create(['role' => 'user', 'content' => 'Why?', 'asked_about' => $about, 'company_ids' => [$this->books['ours']->id]]);

            return (int) $one->id;
        };
        $mine = ['kind' => 'strategy_company', 'id' => (string) $this->ours->id];
        $put = fn (int $which) => $this->callAs($this->insider, 'PUT', $this->officeAt("/meetings/{$id}/conversation"), ['conversation_id' => $which]);

        $put($talk($this->owner, $mine))->assertUnprocessable()->assertJsonPath('problems', ['no_such_conversation']);
        $put($talk($this->insider, ['kind' => 'strategy_company', 'id' => (string) $this->twoBooks->id]))->assertUnprocessable();
        $put($talk($this->insider, null))->assertUnprocessable();
        $put($right = $talk($this->insider, $mine))->assertOk()->assertJsonPath('data.conversation_id', $right);
    }

    #[Test]
    public function the_assistant_is_asked_about_a_company_only_by_who_may_enter_it_in_the_center(): void
    {
        $about = fn (User $who, int $id): ?AskedAbout => $this->readingAs($who, static function () use ($who, $id): ?AskedAbout {
            try {
                return app(Subjects::class)->resolve(['kind' => AskedAbout::STRATEGY_COMPANY, 'id' => (string) $id], $who, app(CompanyContext::class));
            } catch (SubjectRefused) {
                return null;
            }
        });
        $this->assertSame((int) $this->ours->id, $about($this->insider, (int) $this->ours->id)?->legalEntityId);

        foreach ([[$this->insider, $this->theirs], [$this->letInto($this->userWith([P::STRATEGY_VIEW, P::AI_USE], [$this->books['ours']->id])), $this->ours]] as [$who, $company]) {
            $this->assertNull($about($who, (int) $company->id));
        }

        $this->turnFor($this->ours, false);
        $this->assertNull($about($this->insider, (int) $this->ours->id));
    }

    #[Test]
    public function a_report_beside_the_meeting_is_one_of_ones_own(): void
    {
        $brief = $this->briefOf('2026-07-04');
        $id = $this->callAs($this->insider, 'POST', $this->officeAt('/meetings'))->json('data.id');
        $file = $this->callAs($this->insider, 'POST', $this->officeAt("/briefs/{$brief->id}/report"), ['format' => 'csv'])->assertCreated()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.some_are_withheld', true);
        $this->callAs($this->insider, 'POST', $this->officeAt("/meetings/{$id}/reports"), ['export_id' => $file->json('data.id')])->assertOk()->assertJsonPath('data.reports.0.name', 'Brief of the strategic center');

        $foreign = ReportExport::query()->findOrFail($file->json('data.id'))->replicate(['download_token']);
        $foreign->forceFill(['user_id' => $this->owner->id, 'download_token' => 'invented'])->save();
        $this->callAs($this->insider, 'POST', $this->officeAt("/meetings/{$id}/reports"), ['export_id' => $foreign->id])->assertUnprocessable()->assertJsonPath('problems', ['no_such_report']);

        $body = $this->callAs($this->insider, 'GET', (string) parse_url($file->json('data.download_url'), PHP_URL_PATH))->assertOk()->streamedContent();
        $this->assertStringContainsString('A rival opened next door', $body);
        $this->assertStringNotContainsString('Payroll', $body);
        $this->turnFor($this->ours, false);
        $this->callAs($this->insider, 'GET', (string) parse_url($file->json('data.download_url'), PHP_URL_PATH))->assertForbidden();
    }

    #[Test]
    public function a_brief_becomes_work_once_and_a_question_for_the_board_where_there_is_one(): void
    {
        $brief = $this->briefOf('2026-07-04');
        $work = ['title' => 'Look at the shop next door', 'for' => $this->insider->id, 'target_on' => '2026-07-08'];
        $first = $this->callAs($this->insider, 'POST', $this->officeAt("/briefs/{$brief->id}/tasks"), $work)->assertCreated();
        $this->callAs($this->insider, 'POST', $this->officeAt("/briefs/{$brief->id}/tasks"), $work)->assertOk()->assertJsonPath('data', ['task_id' => $first->json('data.task_id'), 'was_there' => true]);
        $this->callAs($this->insider, 'POST', $this->officeAt("/briefs/{$brief->id}/tasks"), ['title' => 'Something else'])->assertCreated();
        $this->assertSame(2, Task::query()->withoutGlobalScopes()->count());

        $key = $this->readBy($this->insider, $brief)->facts()[0]['key'];
        $hidden = array_values(array_diff(array_column($brief->sections[0]['facts'], 'key'), [$key]))[0];
        $ask = fn (array $what) => $this->callAs($this->insider, 'POST', $this->officeAt("/briefs/{$brief->id}/decisions"), ['kind' => 'pricing', ...$what]);

        if (! $this->app->bound(TheBoard::class)) {
            $ask(['fact' => $key])->assertUnprocessable()->assertJsonPath('problems', ['nobody_takes_decisions']);
        }

        $asked = [];
        $this->app->instance(TheBoard::class, new class($asked) implements TheBoard
        {
            /** @param  list<Proposal>  $asked */
            public function __construct(private array &$asked) {}

            public function propose(Knowledge $who, Proposal $proposal, ?User $by = null): int
            {
                $this->asked[] = $proposal;

                return 5;
            }

            public function takeBack(int $decision, ?User $by = null): void {}
        });
        $ask(['fact' => $key])->assertCreated()->assertJsonPath('data.decision_id', 5);
        $this->assertSame(["office.brief:{$brief->id}:{$key}", 'high'], [$asked[0]->origin, $asked[0]->severity]);
        $ask(['fact' => $hidden])->assertUnprocessable()->assertJsonPath('problems', ['no_such_fact']);
        $this->callAs($this->insider, 'POST', $this->officeAt("/briefs/{$brief->id}/words"))->assertStatus(503)->assertJsonPath('problems', ['no_words_now']);
    }

    #[Test]
    public function the_search_of_the_product_finds_a_brief_of_the_companies_in_view_alone(): void
    {
        $ours = $this->briefOf('2026-07-04');
        $this->briefOf('2026-07-04', company: $this->theirs);

        $found = $this->callAs($this->insider, 'GET', "/api/v1/search?q=daily+brief&companies={$this->books['ours']->id}")->assertOk();
        $group = array_values(array_filter($found->json('data.groups'), static fn (array $one): bool => $one['type'] === 'strategy.brief'))[0];
        $this->assertSame([(int) $ours->id], array_column($group['results'], 'id'));
        $this->assertSame(["/strategy/briefings/{$ours->id}?entity={$this->ours->id}", 'Rosalie Trading'], [$group['results'][0]['to'], $group['results'][0]['subtitle']]);

        $this->turnTheCenter(false);
        $this->assertNotContains('strategy.brief', $this->callAs($this->insider, 'GET', '/api/v1/search?q=daily+brief')->assertOk()->json('data.groups.*.type'));
    }

    #[Test]
    public function every_page_of_the_center_belongs_to_one_of_the_questions(): void
    {
        preg_match_all('#`/strategy/([a-z-]+)#', (string) file_get_contents(base_path('../docs/v5/NAVIGATION_AND_PARITY.md')), $pages);
        $this->assertSame([], array_values(array_diff(array_unique($pages[1]), WhereItBelongs::known())));
        $this->assertSame(['inside', 'performance'], [WhereItBelongs::question('/finance'), WhereItBelongs::matter('/finance')]);
    }
}
