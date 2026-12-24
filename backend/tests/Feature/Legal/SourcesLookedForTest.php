<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Legal\Discovery\CompanyLawResearch;
use App\Domain\Legal\Fetch\Search\KeptPages;
use App\Domain\Legal\Fetch\Search\PagesFound;
use App\Domain\Legal\Fetch\Search\SourceFinds;
use App\Domain\Legal\Fetch\Search\SourceSearches;
use App\Domain\Legal\Monitoring\Watch\PaidResearch;
use App\Domain\Legal\Officer\OfficerTurn;
use App\Domain\Legal\Officer\Steps\LawCoverage;
use App\Domain\Legal\Packs\Research\PlaceResearch;
use App\Domain\Research\Limits\ResearchModule;
use App\Domain\Research\Limits\ResearchPauses;
use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Spend\BudgetDesk;
use App\Jobs\CheckLegalSource;
use App\Jobs\LookForLegalSources;
use App\Jobs\ResearchPlaceRules;
use App\Models\AiBudget;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiRoutingProfile;
use App\Models\AiRoutingStep;
use App\Models\AiSpend;
use App\Models\AuditLog;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalEntityRegistration;
use App\Models\LegalOfficerRun;
use App\Models\LegalOfficerStep;
use App\Models\LegalRuleResearchRun;
use App\Models\LegalSource;
use App\Models\LegalSourceFind;
use App\Models\LegalSourceSearch;
use App\Models\ResearchBudget;
use App\Models\ResearchPause;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LegalRuleHarness;
use Tests\Support\WatchesALegalSource;
use Tests\TestCase;

/**
 * The web can be searched for where the law of a place is published. A place, a subject and a language go
 * out, what the search returned is kept, and nothing of it is opened or believed until a person has made
 * something of it. The legal officer begins one by itself only where somebody pays and nobody has looked.
 *
 * The bodies and the addresses are invented.
 */
final class SourcesLookedForTest extends TestCase
{
    use LegalRuleHarness;
    use RefreshDatabase;
    use WatchesALegalSource;

    private const GAZETTE = 'https://gazette.example.gov/laws?id=7';

    private const LAW = 'https://tax.example.gov/law/sales';

    private const SAID_OF_THE_GAZETTE = 'SOURCE | The invented gazette | الجريدة المخترعة | official_gazette | '.self::GAZETTE;

    private Jurisdiction $place;

    private User $asker;

    private User $payer;

    private AiModel $model;

    private AiBudget $limit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 09:00:00');
        $this->allowTheNetwork();
        Queue::fake([LookForLegalSources::class, ResearchPlaceRules::class, CheckLegalSource::class]);
        $this->entity();
        $this->place = $this->jurisdiction();
        $this->asker = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS, Permissions::AI_USE], []);
        $this->payer = $this->watcher();
        $this->withAModelThatSearches();
        PaidResearch::turn(true, (int) $this->payer->id);
        $this->theModelAnswers([self::GAZETTE], [self::SAID_OF_THE_GAZETTE]);
    }

    /** Its provider searches the web, at a price on record, and there is a limit on what may be spent. */
    private function withAModelThatSearches(): void
    {
        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4000');
        AiSettings::put(AiSettings::KEY, 'sk-premier-test-key-1234', true);
        AiSettings::put(AiSettings::ENABLED, true);
        $provider = AiProvider::query()->create([
            'key' => 'fixture', 'name' => 'Fixture', 'name_ar' => 'اختباري', 'kind' => 'openai',
            'max_classification' => Classification::INTERNAL, 'is_enabled' => true,
        ]);
        $this->model = AiModel::query()->create([
            'ai_provider_id' => $provider->id, 'gateway_name' => 'fixture-model', 'name' => 'Fixture model', 'name_ar' => 'نموذج اختباري',
            'generation_ok' => true, 'generation_at' => now(), 'is_enabled' => true, 'supports_tools' => true,
            'cost_input_per_million' => '3.0000', 'cost_output_per_million' => '15.0000',
            'supports_web_search' => true, 'cost_per_web_search' => '0.01',
        ]);
        $profile = AiRoutingProfile::query()->create([
            'key' => 'chat', 'name' => 'Chat', 'name_ar' => 'محادثة', 'purpose' => 'chat',
            'max_classification' => Classification::CONFIDENTIAL, 'is_enabled' => true,
        ]);
        AiRoutingStep::query()->create(['ai_routing_profile_id' => $profile->id, 'ai_model_id' => $this->model->id, 'position' => 1]);
        $this->limit = AiBudget::query()->create(['scope' => AiBudget::GLOBAL, 'period' => AiBudget::MONTHLY, 'limit_usd' => '5', 'is_enabled' => true]);
    }

    /**
     * @param  list<string>  $returned  the addresses its provider says the search returned
     * @param  list<string>  $wrote  the lines the model wrote
     */
    private function theModelAnswers(array $returned, array $wrote): void
    {
        Http::swap(new Factory);
        // An address that turned up and was opened would fail here.
        Http::preventStrayRequests();
        Http::fake(['127.0.0.1:4000/*' => Http::response([
            'id' => 'call-1', 'model' => 'fixture-model',
            'choices' => [['finish_reason' => 'stop', 'message' => [
                'content' => implode("\n", $wrote),
                'annotations' => array_map(static fn (string $address): array => ['type' => 'url_citation', 'url_citation' => ['url' => $address, 'title' => 'A page']], $returned),
            ]]],
            'usage' => ['prompt_tokens' => 900, 'completion_tokens' => 200, 'total_tokens' => 1100],
        ], 200, ['x-litellm-response-cost' => '0.0500'])]);
    }

    private function address(): string
    {
        return "/api/v1/legal/jurisdictions/{$this->place->id}/source-searches";
    }

    /** What somebody asked for, once the work behind it is done. */
    private function searched(?string $language = null): LegalSourceSearch
    {
        $id = $this->actingAs($this->asker)->postJson($this->address(), ['topic' => 'value_added_tax', 'language' => $language])
            ->assertStatus(202)->json('data.id');
        (new LookForLegalSources((int) $id))->handle(app(SourceSearches::class));

        return LegalSourceSearch::query()->with('finds')->findOrFail($id);
    }

    private function registeredFor(string ...$kinds): void
    {
        foreach ($kinds as $kind) {
            LegalEntityRegistration::query()->withoutLegalEntityScope()->create([
                'legal_entity_id' => $this->entity()->id, 'jurisdiction_id' => $this->place->id,
                'kind' => $kind, 'number' => 'SYNTH-'.$kind, 'status' => 'active',
            ]);
        }
    }

    /** The step of the legal officer that sees to the law, on the authority of this person. */
    private function officersTurn(User $by): void
    {
        static $slot = 0;
        $entity = $this->entity();

        app(LegalEntityContext::class)->runOnly((int) $entity->id, static function () use ($entity, $by, &$slot): void {
            $run = LegalOfficerRun::query()->create([
                'legal_entity_id' => $entity->id, 'slot' => 'asked:'.++$slot, 'cause' => LegalOfficerRun::ASKED, 'state' => LegalOfficerRun::RUNNING,
                'profile' => 'fixture', 'operations' => ['research_the_law'], 'seen_at' => now(), 'granted_by' => $by->id, 'started_at' => now(),
            ]);
            $step = LegalOfficerStep::query()->create([
                'legal_officer_run_id' => $run->id, 'legal_entity_id' => $entity->id, 'step' => 'law_coverage', 'position' => 1,
                'operation' => 'research_the_law', 'autonomy' => 'autonomous', 'state' => 'running', 'started_at' => now(),
            ]);
            app(LawCoverage::class)->take(new OfficerTurn($run, $step, $by, $entity, CarbonImmutable::today(), [], null));
        });
    }

    #[Test]
    public function a_search_is_told_a_place_a_subject_and_a_language_and_nothing_else(): void
    {
        $this->registeredFor('vat');
        $this->searched(language: 'ar');

        Http::assertSentCount(1);
        Http::assertSent(function (Request $request): bool {
            self::assertCount(2, $request['messages']);
            self::assertSame(['words' => 'Tax on sales, United Arab Emirates', 'language' => 'ar', 'country' => 'AE', 'kind' => 'official'], json_decode((string) $request['messages'][1]['content'], true));
            // Not even where it is asked from.
            self::assertSame(['search_context_size' => 'medium'], $request['web_search_options']);
            self::assertEqualsCanonicalizing(['model', 'messages', 'stream', 'max_tokens', 'web_search_options'], array_keys($request->data()));

            foreach ([$this->entity()->name, 'SYNTH-vat', $this->asker->name, $this->asker->email] as $ours) {
                self::assertStringNotContainsString((string) $ours, $request->body());
            }

            return true;
        });
    }

    #[Test]
    public function only_a_page_the_search_returned_is_kept_and_nobody_opens_it(): void
    {
        $this->theModelAnswers([self::GAZETTE, self::LAW], [
            self::SAID_OF_THE_GAZETTE,
            'BODY | The invented tax office | مكتب الضرائب المخترع | tax | https://tax.example.gov',
            // Both out of its memory, where they look like the others.
            'SOURCE | The invented ministry | الوزارة المخترعة | ministry | https://ministry.example.gov/law',
            'BODY | The invented court | المحكمة المخترعة | court | https://court.example.gov',
        ]);

        $search = $this->searched();

        self::assertSame(LegalSourceSearch::DONE, $search->state);
        self::assertSame([
            [LegalSourceFind::SOURCE, self::GAZETTE, 'The invented gazette'],
            [LegalSourceFind::SOURCE, self::LAW, null],
            [LegalSourceFind::AUTHORITY, self::LAW, 'The invented tax office'],
        ], $search->finds->map(static fn (LegalSourceFind $find): array => [$find->what, $find->address, $find->name])->all());
        self::assertSame([LegalSourceFind::PROPOSED], $search->finds->pluck('state')->unique()->values()->all());
        self::assertSame([KeptPages::ONLY_IN_ITS_WORDS => 2], $search->left_out);

        Http::assertSentCount(1);
        Queue::assertNotPushed(CheckLegalSource::class);
        self::assertSame([0, 0], [LegalSource::query()->count(), LegalAuthority::query()->count()]);
    }

    #[Test]
    public function pages_a_model_names_without_having_searched_are_not_kept(): void
    {
        $this->theModelAnswers([], [self::SAID_OF_THE_GAZETTE]);
        $search = $this->searched();

        self::assertSame([LegalSourceSearch::STOPPED, PagesFound::DID_NOT_SEARCH], [$search->state, $search->why]);
        self::assertCount(0, $search->finds);

        // One that searched and found no page of a public body has answered.
        $this->theModelAnswers([], ['NOTHING']);
        self::assertSame(LegalSourceSearch::DONE, $this->searched()->state);
    }

    #[Test]
    public function a_source_made_of_a_find_is_as_unreviewed_as_any_other_and_is_made_once(): void
    {
        $find = $this->searched()->finds->sole();
        $form = [
            'country_code' => 'AE', 'jurisdiction_id' => $this->place->id, 'kind' => 'official_gazette', 'name' => 'The invented gazette',
            'url' => $find->address, 'original_language' => 'ar', 'trust_tier' => 'official', 'found' => $find->id,
        ];

        // It was not found for that place, and nobody found that one at all.
        $this->postJson('/api/v1/legal/sources', ['jurisdiction_id' => $this->subJurisdiction()->id] + $form)
            ->assertStatus(422)->assertJsonPath('problems', [SourceFinds::NOT_THIS_ONE]);
        $this->postJson('/api/v1/legal/sources', ['found' => $find->id + 1] + $form)->assertNotFound();
        self::assertSame(0, LegalSource::query()->count());

        $this->postJson('/api/v1/legal/sources', $form)->assertCreated();
        $this->postJson('/api/v1/legal/sources', $form)->assertStatus(422)->assertJsonPath('problems', [SourceFinds::TAKEN_UP_ALREADY]);

        $source = LegalSource::query()->sole();
        self::assertSame([LegalSource::PROPOSED, false, (int) $find->id], [$source->review_state, (bool) $source->fetch_allowed, (int) $source->legal_source_find_id]);
        self::assertSame(LegalSourceFind::TAKEN_UP, $find->refresh()->state);
        Queue::assertNotPushed(CheckLegalSource::class);
    }

    #[Test]
    public function a_search_takes_a_model_that_searches_its_price_leave_to_spend_and_a_limit(): void
    {
        $payer = (int) $this->payer->id;
        $without = [
            PagesFound::NO_MODEL => [static fn () => AiSettings::put(AiSettings::ENABLED, false), static fn () => AiSettings::put(AiSettings::ENABLED, true)],
            PagesFound::NO_SEARCHER => [fn () => $this->model->update(['supports_web_search' => false]), fn () => $this->model->update(['supports_web_search' => true])],
            PagesFound::NO_PRICE => [fn () => $this->model->update(['cost_per_web_search' => null]), fn () => $this->model->update(['cost_per_web_search' => '0.01'])],
            SourceSearches::PAID_RESEARCH_IS_OFF => [static fn () => PaidResearch::turn(false, $payer), static fn () => PaidResearch::turn(true, $payer)],
            SourceSearches::NO_SPENDING_LIMIT => [fn () => $this->limit->update(['is_enabled' => false]), fn () => $this->limit->update(['is_enabled' => true])],
        ];

        foreach ($without as $problem => [$take, $giveBack]) {
            $take();
            $this->actingAs($this->asker)->postJson($this->address(), ['topic' => 'value_added_tax'])
                ->assertStatus(422)->assertJsonPath('problems', [$problem]);
            $giveBack();
        }

        self::assertSame(0, LegalSourceSearch::query()->count());
        Queue::assertNotPushed(LookForLegalSources::class);
        Http::assertNothingSent();
    }

    #[Test]
    public function a_search_the_limit_does_not_reach_is_not_made_and_one_that_was_is_charged_to_whoever_asked(): void
    {
        $this->limit->update(['limit_usd' => '0.01']);
        $search = $this->searched();
        self::assertSame([LegalSourceSearch::STOPPED, PagesFound::AT_THE_LIMIT], [$search->state, $search->why]);
        Http::assertNothingSent();

        $this->limit->update(['limit_usd' => '5']);
        $this->searched();
        $spend = AiSpend::query()->where('state', AiSpend::SETTLED)->sole();
        self::assertSame(['0.050000', (int) $this->asker->id], [(string) $spend->actual_cost, (int) $spend->user_id]);
    }

    #[Test]
    public function a_search_is_paid_for_only_under_a_limit_and_while_research_goes_on_also_when_its_turn_comes(): void
    {
        $pauses = app(ResearchPauses::class);
        $ends = [
            PagesFound::NO_SPENDING_LIMIT => [fn () => $this->limit->update(['is_enabled' => false]), fn () => $this->limit->update(['is_enabled' => true])],
            PagesFound::RESEARCH_STANDS_STILL => [fn () => $pauses->everywhereIs(ResearchPause::RESEARCH, $this->payer, 'A look at it'), fn () => $pauses->everywhereIs(null, $this->payer)],
        ];

        foreach ($ends as $why => [$take, $giveBack]) {
            $this->actingAs($this->asker)->postJson($this->address(), ['topic' => 'value_added_tax'])->assertSuccessful();
            $take();
            $search = LegalSourceSearch::query()->latest('id')->firstOrFail();
            app(SourceSearches::class)->carryOut((int) $search->id);
            self::assertSame([LegalSourceSearch::STOPPED, $why], [$search->refresh()->state, $search->why]);
            self::assertTrue(Lang::has('legal_source_search.why.'.$why, 'ar') && Lang::has('legal_source_search.problems.'.$why, 'ar'));
            $this->actingAs($this->asker)->postJson($this->address(), ['topic' => 'value_added_tax'])->assertStatus(422)->assertJsonPath('problems', [$why]);
            $giveBack();
        }

        self::assertSame(0, AiSpend::query()->count());
        Http::assertNothingSent();
    }

    #[Test]
    public function asking_takes_both_permissions_and_they_are_looked_at_again_when_the_work_begins(): void
    {
        foreach ([[Permissions::LEGAL_VIEW, Permissions::AI_USE], [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS]] as $not) {
            $this->actingAs($this->userWith($not, []))->postJson($this->address(), ['topic' => 'value_added_tax'])->assertForbidden();
        }

        $id = $this->actingAs($this->asker)->postJson($this->address(), ['topic' => 'value_added_tax'])->assertStatus(202)->json('data.id');
        $this->asker->forceFill(['is_active' => false])->save();
        (new LookForLegalSources((int) $id))->handle(app(SourceSearches::class));

        self::assertSame([LegalSourceSearch::STOPPED, SourceSearches::NOT_ALLOWED], array_values(LegalSourceSearch::query()->findOrFail($id)->only(['state', 'why'])));
        Http::assertNothingSent();
    }

    #[Test]
    public function the_officer_looks_once_for_a_subject_of_the_file_at_the_cost_of_whoever_turned_it_on(): void
    {
        $this->registeredFor('vat', 'corporate_tax', 'payroll');

        // Off is how it is shipped.
        PaidResearch::turn(false, (int) $this->payer->id);
        $this->officersTurn($this->asker);
        // And somebody who could not ask for it themselves cannot have it done for them.
        PaidResearch::turn(true, (int) $this->payer->id);
        $this->officersTurn($this->userWith([Permissions::LEGAL_VIEW], []));
        self::assertSame(0, LegalSourceSearch::query()->count());

        // The officer works for one company, which pays for no search until its owner approved a budget for the law.
        $this->officersTurn($this->asker);
        self::assertSame(0, LegalSourceSearch::query()->count());
        $this->aBudgetForTheLaw();

        $this->officersTurn($this->asker);
        self::assertSame(LawCoverage::BEGUN_AT_ONCE, LegalSourceSearch::query()->count());

        // The rest comes with the next one, and nothing after that.
        $this->officersTurn($this->asker);
        $this->officersTurn($this->asker);
        $searches = LegalSourceSearch::query()->get();
        self::assertEqualsCanonicalizing(['value_added_tax', 'corporate_tax', 'payroll_and_social'], $searches->pluck('topic')->all());
        self::assertSame([(int) $this->payer->id], $searches->pluck('asked_by')->map(intval(...))->unique()->values()->all());
        self::assertTrue($searches->every(static fn (LegalSourceSearch $search): bool => $search->begun_by_officer));
    }

    /** And the search itself is made on that budget, and not on the one of whoever answers for it. */
    #[Test]
    public function a_search_for_a_company_is_charged_to_its_budget_for_the_law(): void
    {
        $this->registeredFor('vat');
        $this->aBudgetForTheLaw();
        $this->officersTurn($this->asker);
        $search = LegalSourceSearch::query()->sole();
        app(SourceSearches::class)->carryOut((int) $search->id, (int) $this->entity()->id);

        self::assertSame([LegalSourceSearch::DONE, null], [$search->refresh()->state, $search->cost_usd], $search->why.': what a company spent is not on the shared row');
        self::assertSame([(int) $this->entity()->id, ResearchModule::LAW], [(int) AiSpend::query()->sole()->legal_entity_id, AiSpend::query()->sole()->module]);
    }

    #[Test]
    public function a_company_that_took_back_its_leave_to_pay_is_charged_nothing_for_what_still_waited(): void
    {
        $this->registeredFor('vat');
        $this->aBudgetForTheLaw();
        $this->officersTurn($this->asker);
        $search = LegalSourceSearch::query()->sole();
        app(CompanyLawResearch::class)->change($this->entity(), ['may_pay' => false], $this->payer);
        app(SourceSearches::class)->carryOut((int) $search->id, (int) $this->entity()->id);

        self::assertSame([LegalSourceSearch::STOPPED, 'the_company_does_not_want_it', 0], [$search->refresh()->state, $search->why, AiSpend::query()->count()]);
        self::assertNotSame('legal_source_search.why.'.$search->why, __('legal_source_search.why.'.$search->why));
    }

    #[Test]
    public function the_one_language_a_company_named_is_the_one_that_is_searched_in_for_it(): void
    {
        $this->registeredFor('vat');
        $this->aBudgetForTheLaw();
        app(CompanyLawResearch::class)->change($this->entity(), ['languages' => ['ar']], $this->payer);
        $this->officersTurn($this->asker);

        self::assertSame('ar', LegalSourceSearch::query()->sole()->language);
        $entry = AuditLog::query()->where('action', SourceSearches::ASKED)->sole();
        self::assertSame((int) $this->entity()->id, (int) $entry->context['legal_entity_id'], 'it stands on the trail of the company');
    }

    private function aBudgetForTheLaw(): void
    {
        $owner = $this->userWith(array_keys(Permissions::catalogue()), [], true);
        $company = $this->entity();
        app(StrategySwitch::class)->turn(null, true, $owner);
        app(StrategySwitch::class)->turn($company, true, $owner);
        // The owner is the one on the page: a request of the strategy center is not there for whoever keeps the law.
        app(CompanyContext::class)->resolve($owner);
        app(LegalEntityContext::class)->resolve($owner);
        [, $problems] = app(LegalEntityContext::class)->runOnly((int) $company->id, static fn (): array => app(BudgetDesk::class)->ask(app(CompanyKnowledge::class)->of($company), [
            'module' => ResearchModule::LAW, 'currency' => 'USD', 'month_money' => '10', 'paid_sources' => [RunAllowance::PAID_SEARCH, 'fixture'], 'limits' => [],
            'when_used_up' => ResearchBudget::GO_ON_FREE, 'because' => 'To look for the law',
        ], $owner, atOnce: true));
        $this->resolveForCurator();
        self::assertSame([], $problems);
    }

    #[Test]
    public function the_officer_has_a_text_on_file_read_once_and_does_not_look_for_another(): void
    {
        $this->registeredFor('vat');
        $this->textInForce($this->watchedSource(['jurisdiction_id' => $this->place->id]), 'An invented tax of 5 per cent is charged on every sale made in this place.');

        $this->officersTurn($this->asker);
        $run = LegalRuleResearchRun::query()->sole();
        self::assertSame(['value_added_tax', (int) $this->payer->id, true], [$run->topic, (int) $run->asked_by, $run->begun_by_officer]);

        $this->theModelAnswers([], ['{"rules": []}']);
        (new ResearchPlaceRules((int) $run->id))->handle(app(PlaceResearch::class));
        $this->officersTurn($this->asker);

        self::assertSame([1, 0], [LegalRuleResearchRun::query()->count(), LegalSourceSearch::query()->count()]);
        Http::assertSentCount(1);
    }
}
