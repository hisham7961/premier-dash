<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Tower;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Dashboards\DashboardTemplates;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Enterprise\Tower\TheTowerTold;
use App\Domain\Enterprise\Views\Views;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Office\Tower;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\Approval;
use App\Models\ReportExport;
use App\Models\ReportSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\TowerOfTheWorld;
use Tests\TestCase;

final class TheOlderPagesKnowOfItTest extends TestCase
{
    use RefreshDatabase;
    use TowerOfTheWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheTower();
    }

    public function test_the_tower_that_was_there_gets_a_card_for_the_money_and_one_for_the_sources(): void
    {
        $this->shortPayout();
        $cards = $this->cards($this->insider);
        self::assertSame(1, $cards['enterprise.money']['count']);
        self::assertContains($cards['enterprise.money']['state'], [TowerCard::WATCH, TowerCard::ACT]);
        self::assertStringStartsWith('/enterprise?view=tower.alerts', $cards['enterprise.money']['link']);

        // Whoever may not read it is told that, and no number.
        $blind = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW], []), $this->ownBooks);
        self::assertSame(TowerCard::UNKNOWN, $this->cards($blind)['enterprise.money']['state']);

        app(EnterpriseSwitch::class)->turn($this->ownBooks, false, $this->owner, 'Invented');
        self::assertSame([], array_filter(array_keys($this->cards($this->insider)), static fn (string $one): bool => str_starts_with($one, 'enterprise.')));
    }

    public function test_the_brief_says_how_much_and_what_came_of_it_with_the_loss(): void
    {
        // The database has a clock of its own, which a test does not turn.
        $this->shortPayout()->forceFill(['opened_at' => '2026-05-14 10:00:00'])->saveQuietly();
        $id = $this->begin('Campaign tool', 'marketing', '120')['id'];
        $this->carriedOut($id, '120');
        $this->measured($id, '20', cost: '50');
        $this->verified($id, '20', cost: '50')->assertOk()->assertJsonPath('data.outcome', 'lost');
        DB::table('enterprise_values')->update(['written_at' => '2026-05-15 10:00:00']);
        $said = $this->facts($this->brief());
        self::assertSame(1, $said['enterprise_tower.brief.cases_new']->said->with['n'] ?? null);
        self::assertSame(1, $said['enterprise_tower.brief.improvements_lost']->said->with['n'] ?? null);
        self::assertContains(P::ENTERPRISE_VIEW_TREASURY, $said['enterprise_tower.brief.cases_new']->needs, 'Only whoever may read the money is told of it.');

        $this->turnTheEnterprise(false, $this->ownBooks);
        self::assertNull($this->brief(), 'Off, the brief has no such part.');
    }

    public function test_a_search_finds_an_improvement_and_a_payout_by_its_number_for_whoever_may_open_them(): void
    {
        $this->shortPayout();
        $this->begin('Help desk seats', worth: '90');
        self::assertSame(['Less of Help desk seats'], $this->finds('help desk', $this->insider)['enterprise.improvements'] ?? null);
        self::assertContains('po-1', $this->finds('po-1', $this->insider)['enterprise.cases'] ?? []);
        $blind = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW], []), $this->ownBooks);
        self::assertArrayNotHasKey('enterprise.cases', $this->finds('po-1', $blind));
        self::assertArrayNotHasKey('enterprise.improvements', $this->finds('help desk', $blind));
        self::assertArrayNotHasKey('enterprise.cases', $this->finds('po-1', $this->stranger));
    }

    public function test_a_request_waits_in_the_inbox_once_and_leads_to_where_it_is_answered(): void
    {
        $id = $this->begin('Help desk seats', worth: '90')['id'];
        $this->on($id, 'look', ['person' => $this->other->id, 'what' => 'Who used it last month?', 'until' => '2026-05-20'])->assertOk();
        $this->on($id, 'found', ['found' => 'Six of ten seats were not used'])->assertOk();
        $this->on($id, 'recommend', ['options' => [['name' => 'End six', 'says' => 'Keep four'], ['name' => 'End all', 'says' => 'Do without']], 'recommended' => 0, 'worth' => $this->worth('80')])->assertOk();
        $this->on($id, 'ask', ['where' => 'approvals'])->assertOk();
        $request = Approval::query()->withoutGlobalScopes()->sole();
        $inbox = $this->actingAs($this->other)->getJson('/api/v1/strategy/companies/'.$this->ownBooks->id.'/inbox')->assertOk()->json('data');
        self::assertCount(1, array_filter($inbox['entries'] ?? $inbox, static fn (array $one): bool => ($one['kind'] ?? null) === 'enterprise.approval'), json_encode($inbox));

        // On the page of today it waits for whoever may answer, and for nobody else.
        $rows = $this->page('today', $this->ownBooks, by: $this->other)['blocks']['waits']['rows'];
        self::assertSame("/legal/approvals?request={$request->id}&entity={$this->ownBooks->id}", $rows[0]['link']);
        self::assertArrayNotHasKey('waits', $this->page('today', $this->ownBooks)['blocks'], 'Whoever asked does not answer.');
        self::assertSame('Another decides', self::rows($this->page('decisions', $this->ownBooks), 'waits', 'yours')[array_key_first(self::rows($this->page('decisions', $this->ownBooks), 'waits', 'yours'))][0]);
    }

    public function test_the_report_is_a_file_of_every_page_and_is_planned_by_what_plans_reports(): void
    {
        $person = $this->colleague([...self::SEES_THE_TOWER, P::REPORTS_EXPORT, P::REPORTS_VIEW]);
        $this->found($this->ownBooks, 'critical', ['titled' => ['en' => 'The invented fall', 'ar' => 'الهبوط']]);
        $this->shortPayout();
        $asked = fn (string $format): TestResponse => $this->actingAs($person)->postJson('/api/v1/enterprise/views/tower.report/file?companies='.$this->ownBooks->id, ['format' => $format, 'locale' => 'en', 'start' => '2026-05-01', 'end' => '2026-05-15']);
        $made = $asked('csv')->assertCreated()->json('data');
        $file = (string) $this->actingAs($person)->get('/api/v1/exports/download/'.ReportExport::query()->findOrFail($made['id'])->download_token)->streamedContent();

        foreach (['The invented fall', 'First of all', 'How far decisions are', 'Where the risks are'] as $part) {
            self::assertStringContainsString($part, $file);
        }

        foreach (['daily', 'weekly', 'monthly'] as $n => $cadence) {
            $this->actingAs($person)->postJson('/api/v1/reports/schedules', ['name' => 'Report '.$n, 'format' => 'csv', 'cadence' => $cadence, 'hour' => 6, 'weekday' => 1, 'day_of_month' => 1, 'report' => 'enterprise_view', 'view' => 'tower.report', 'companies' => [$this->ownBooks->id], 'question' => ['range' => 'yesterday']])->assertCreated();
        }

        $id = ReportSchedule::query()->where('cadence', 'daily')->value('id');
        $this->travelTo('2026-05-17 09:00:00');
        $this->artisan('premier:deliver-scheduled-reports', ['--id' => $id])->assertSuccessful();
        self::assertSame('delivered', ReportSchedule::query()->findOrFail($id)->last_status, (string) json_encode(ReportSchedule::query()->findOrFail($id)->last_reason));
    }

    public function test_a_dashboard_can_begin_with_the_day_of_its_business(): void
    {
        $views = app(Views::class)->all();

        foreach ([DashboardTemplates::TOWER_GOODS, DashboardTemplates::TOWER_SOFTWARE, DashboardTemplates::TOWER_SERVICES] as $key) {
            self::assertNotSame([], DashboardTemplates::catalogue()[$key]['activities']);

            foreach (DashboardTemplates::widgets($key) as $one) {
                self::assertArrayHasKey($one['view'], $views, $key);
            }
        }

        $templates = fn (User $who): array => array_column($this->actingAs($who)->getJson('/api/v1/dashboards')->assertOk()->json('meta.templates') ?? [], 'key');
        $sees = $this->colleague([P::DASHBOARD_VIEW, P::REPORTS_VIEW]);
        self::assertContains('tower_goods', $templates($sees));
    }

    /** @return array<string, array<string, mixed>> */
    private function cards(User $reader): array
    {
        $this->app->forgetScopedInstances();
        $told = $this->inCompany($this->ownBooks, $reader, fn (): array => app(Tower::class)->of(app(CompanyKnowledge::class)->of($this->ownBooks), $reader, 30, true));

        return array_column(json_decode(json_encode($told['cards']), true), null, 'key');
    }

    private function brief(): ?BriefPart
    {
        return $this->unattended($this->ownBooks, fn (): ?BriefPart => app(TheTowerTold::class)->part(new BriefAsk(app(CompanyKnowledge::class)->of($this->ownBooks), DateRange::of('2026-05-01', '2026-05-31'))));
    }

    /** @return array<string, BriefFact> */
    private function facts(?BriefPart $part): array
    {
        $by = [];

        foreach ($part->facts ?? [] as $one) {
            $by[$one->said->key] = $one;
        }

        return $by;
    }

    /** @return array<string, list<string>> */
    private function finds(string $words, User $who): array
    {
        $this->app->forgetScopedInstances();
        $told = $this->actingAs($who)->getJson('/api/v1/search?'.http_build_query(['q' => $words]))->assertOk()->json('data');

        return array_map(static fn (array $one): array => array_column($one['results'], 'title'), array_column($told['groups'], null, 'type'));
    }
}
