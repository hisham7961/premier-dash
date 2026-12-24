<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Discovery\CompanyLawResearch;
use App\Domain\Legal\Discovery\Discoveries;
use App\Domain\Legal\Discovery\LawAllowances;
use App\Domain\Legal\Discovery\LawLimits;
use App\Domain\Legal\Discovery\TellsOfTheLaw;
use App\Domain\Legal\Monitoring\SourceChanges;
use App\Domain\Legal\Packs\Research\PlaceResearch;
use App\Domain\Legal\SourceRegistry;
use App\Domain\Research\Allowance;
use App\Jobs\CheckLegalSource;
use App\Models\AiBudget;
use App\Models\Jurisdiction;
use App\Models\LegalDiscovery;
use App\Models\LegalEvidenceRequest;
use App\Models\LegalHostRule;
use App\Models\LegalObservedSource;
use App\Models\LegalResearchErrand;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\LegalSourceChange;
use App\Models\LegalSourceCheck;
use App\Models\LegalSourceSearch;
use App\Models\LegalSourceText;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\Support\KeepsLegalDocuments;
use Tests\Support\RecordsALegalEntity;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * Texts of the law that nobody entered: found on the sites of public bodies, read, watched, and only observed.
 *
 * The web, the place and every text in it are invented.
 */
final class LawFoundByItselfTest extends TestCase
{
    use InventedWeb;
    use KeepsLegalDocuments;
    use RecordsALegalEntity;
    use RefreshDatabase;
    use SignsInAfresh;

    private const SITE = 'law.example.test';

    private ?User $reviewer = null;

    private ?Jurisdiction $place = null;

    #[Test]
    public function the_site_of_a_public_body_is_walked_and_what_speaks_of_the_law_is_kept_as_observed(): void
    {
        $this->aSite();
        $walk = $this->walk();

        self::assertSame(LegalDiscovery::DONE, $walk->state);
        $kept = LegalObservedSource::query()->with('source')->get()->keyBy(static fn (LegalObservedSource $one): string => (string) parse_url($one->source->url, PHP_URL_PATH));
        self::assertEqualsCanonicalizing(['/acts/value-added-tax', '/acts/labour-law'], $kept->keys()->all(), 'the canteen and the other site are no law');

        $tax = $kept['/acts/value-added-tax'];
        self::assertSame(LegalSource::OBSERVED, $tax->source->review_state);
        self::assertSame('value_added_tax', $tax->topic);
        self::assertSame('listed_site', $tax->publisher_known_by);
        self::assertFalse($tax->source->fetch_allowed);
        self::assertNull($tax->source->created_by, 'nobody entered it');

        // Three days that are never taken for one another.
        self::assertSame('2026-02-03', $tax->published_on?->toDateString());
        self::assertSame('2026-07-01', $tax->effective_on?->toDateString());
        self::assertStringContainsString('comes into force on 1 July 2026', (string) $tax->effective_quote);
        self::assertTrue($tax->read_at?->isToday());
        self::assertSame(0, DB::table('ai_spend')->count(), 'it cost nothing');
    }

    #[Test]
    public function a_second_walk_knows_what_it_found_before(): void
    {
        $this->aSite();
        $this->walk();
        $again = $this->walk();

        self::assertSame(2, LegalObservedSource::query()->count());
        self::assertSame(['known'], $again->finds()->pluck('state')->unique()->values()->all());
    }

    /** The one test this piece stands on. */
    #[Test]
    public function an_observed_text_reaches_no_draft_no_rule_and_no_answer_without_its_standing(): void
    {
        $this->aSite();
        $this->walk();
        $source = $this->found('/acts/value-added-tax');
        $registry = app(SourceRegistry::class);

        // It gives nothing to whoever drafts rules, and there is no way to make it do so by itself.
        self::assertTrue(PlaceResearch::textsOf($this->place())->isEmpty());
        self::assertSame(['the_source_is_only_observed'], $registry->recordVersion($source, ['version_label' => 'v1', 'evidence_reference' => 'the page'], $this->reviewer())[1]);
        self::assertSame(['the_source_is_only_observed'], $registry->review($source, $this->reviewer(), LegalSource::ACCEPTED)[1]);
        self::assertNotSame([], $registry->allowFetch($source, $this->reviewer(), true)[1]);
        self::assertSame(0, LegalSourceVersion::query()->count() + LegalRuleVersion::query()->count());

        // Wherever it is told of, its standing is told with it.
        $this->actingAs($this->reviewer());
        $this->getJson('/api/v1/legal/observed-sources')->assertOk()->assertJsonPath('data.0.review_state.code', 'observed')->assertJsonPath('data.0.standing.code', 'observed');
        $this->getJson("/api/v1/legal/observed-sources/{$source->id}")->assertOk()->assertJsonPath('data.standing.code', 'observed');
        $this->getJson('/api/v1/legal/sources')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/legal/sources/{$source->id}")->assertOk()->assertJsonPath('data.review_state', 'observed');
    }

    /** The database says it too, whoever writes to it. */
    #[Test]
    public function an_observed_source_cannot_be_allowed_or_called_official_in_the_database(): void
    {
        $this->aSite();
        $this->walk();
        $this->expectExceptionMessage('legal_sources_observed_is_nobodys_word');

        $this->found('/acts/labour-law')->forceFill(['trust_tier' => 'official'])->save();
    }

    #[Test]
    public function a_text_that_changes_is_noticed_and_told_with_how_its_source_stands(): void
    {
        $told = [];
        $this->app->instance(TellsOfTheLaw::class, new class($told) implements TellsOfTheLaw
        {
            public function __construct(private array &$told) {}

            public function reads(LegalSourceChange $change, array $companies): void
            {
                $this->told[] = [$change->source?->review_state, $companies];
            }
        });
        $this->aSite();
        $this->walk();
        $source = $this->found('/acts/value-added-tax');
        $this->aSite(rate: 'seven');
        $this->travel(4)->days();
        CheckLegalSource::dispatchSync((int) $source->id);

        $change = LegalSourceChange::query()->sole();
        self::assertSame([(int) $source->id, 1], [(int) $change->legal_source_id, $change->comparison['changed']]);
        self::assertStringContainsString('seven', (string) $change->comparison['passages'][0]['after']);
        self::assertSame('observed', $told[0][0]);

        // The words stand once, with the page that was read.
        self::assertNull(LegalSourceText::query()->latest('id')->first()?->body);
        self::assertStringContainsString('seven', (string) LegalSourceText::query()->latest('id')->first()?->words());

        // Reading a change of it is one thing and accepting it as law another.
        self::assertSame(['the_source_is_only_observed'], app(SourceChanges::class)->accept($change, $this->reviewer())[1]);
    }

    #[Test]
    public function what_the_site_does_not_want_read_is_not_got_round(): void
    {
        $this->aSite([
            self::SITE.'/robots.txt' => ['body' => "User-agent: *\nDisallow: /acts/labour-law\nSitemap: https://".self::SITE.'/sitemap.xml'],
            self::SITE.'/acts/value-added-tax' => ['status' => 200, 'body' => '<html><body><form action="/login"><input type="password" name="p"></form>Sign in to read the value added tax act</body></html>'],
        ]);
        $walk = $this->walk();

        self::assertSame(0, LegalSource::query()->count());
        self::assertEqualsCanonicalizing(['robots_file_forbids_it', 'blocked_by_the_site'], $walk->finds()->pluck('why')->all());
        self::assertSame([], array_filter($this->asked(), static fn (string $line): bool => str_contains($line, 'labour-law')), 'nobody asked for it');
    }

    /** Laws are published as papers more often than as pages. */
    #[Test]
    public function a_paper_is_read_and_one_that_is_only_pictures_waits_for_a_person(): void
    {
        $paper = static fn (string $bytes): array => ['headers' => ['Content-Type' => 'application/pdf'], 'body' => $bytes];
        $this->aSite([
            self::SITE.'/sitemap.xml' => ['headers' => ['Content-Type' => 'application/xml'], 'body' => '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://'.self::SITE.'/customs-law.pdf</loc></url><url><loc>https://'.self::SITE.'/tax-decree-scanned.pdf</loc></url></urlset>'],
            self::SITE.'/customs-law.pdf' => $paper($this->pdf(['Article 1. A duty of three parts is paid on every invented good that enters.'])),
            self::SITE.'/tax-decree-scanned.pdf' => $paper($this->scannedPdf()),
        ]);
        $this->walk();

        $read = $this->found('/customs-law.pdf');
        self::assertSame(['legal_pdf', LegalSource::OBSERVED], [$read->kind, $read->review_state]);
        self::assertStringContainsString('A duty of three parts', (string) LegalSourceText::query()->where('legal_source_id', $read->id)->sole()->words());

        $pictures = $this->found('/tax-decree-scanned.pdf');
        self::assertSame('a_picture_of_a_text', LegalObservedSource::query()->where('legal_source_id', $pictures->id)->value('last_reason'));
        self::assertSame(['a_picture_of_a_text'], LegalEvidenceRequest::query()->pluck('why')->all(), 'a person is asked for that one alone');
    }

    #[Test]
    public function a_site_nobody_says_is_a_public_bodys_is_not_read_and_a_refused_one_neither(): void
    {
        $this->aSite();
        LegalHostRule::query()->update(['standing' => LegalHostRule::REFUSED]);

        self::assertSame(['no_official_site'], app(Discoveries::class)->ask($this->place(), null, $this->reviewer())[1]);
        self::assertSame([], $this->asked());
    }

    #[Test]
    public function the_operators_list_narrows_it_and_empty_narrows_nothing(): void
    {
        $this->aSite();
        config(['premier.legal.fetch.allowed_hosts' => ['elsewhere.example.test']]);
        self::assertSame(['no_official_site'], app(Discoveries::class)->ask($this->place(), null, $this->reviewer())[1]);

        config(['premier.legal.fetch.allowed_hosts' => []]);
        self::assertSame(LegalDiscovery::DONE, $this->walk()->state);
    }

    #[Test]
    public function the_day_of_the_installation_ends_the_walk_and_nothing_is_ever_paid(): void
    {
        $this->aSite();
        LawLimits::set(true, ['pages_a_day' => 2], (int) $this->reviewer()->id);
        $walk = $this->walk();

        self::assertSame([LegalDiscovery::STOPPED, 'limit_reached'], [$walk->state, $walk->why]);
        self::assertLessThanOrEqual(2, (int) DB::table('legal_research_usage')->where('unit', 'pages')->value('used'));

        $nobodys = app(LawAllowances::class)->ofNobody();
        AiBudget::query()->create(['scope' => AiBudget::GLOBAL, 'period' => AiBudget::MONTHLY, 'limit_usd' => '5', 'is_enabled' => true]);
        self::assertFalse($nobodys->take(Allowance::MONEY, 1), 'not even where the installation has a ceiling');
        self::assertFalse($nobodys->reaches('model'));
    }

    #[Test]
    public function taking_one_up_makes_it_a_proposal_that_still_has_to_be_reviewed(): void
    {
        $this->aSite();
        $this->walk();
        $source = $this->found('/acts/value-added-tax');
        $this->actingAs($this->reviewer());

        $this->postJson("/api/v1/legal/observed-sources/{$source->id}/take-up", ['name' => 'Act on added value'])->assertUnprocessable();
        $this->postJson("/api/v1/legal/observed-sources/{$source->id}/take-up", [
            'name' => 'Act on added value', 'kind' => 'other_official', 'trust_tier' => 'official', 'original_language' => 'en',
        ])->assertOk()->assertJsonPath('data.review_state.code', 'proposed')->assertJsonPath('data.standing', null);

        $source->refresh();
        self::assertSame([LegalSource::PROPOSED, false, (int) $this->reviewer()->id], [$source->review_state, $source->fetch_allowed, (int) $source->created_by]);
        self::assertTrue(PlaceResearch::textsOf($this->place())->isEmpty(), 'nothing is drafted from a proposal');

        // Once taken up it is no longer anybody's to set aside here.
        $this->postJson("/api/v1/legal/observed-sources/{$source->id}/set-aside", ['why' => 'late'])->assertConflict();
        $this->assertDatabaseHas('audit_logs', ['action' => 'legal.observed_source.taken_up', 'user_id' => $this->reviewer()->id]);
    }

    #[Test]
    public function one_that_is_set_aside_is_not_found_again_and_can_be_put_back(): void
    {
        $this->aSite();
        $this->walk();
        $source = $this->found('/acts/labour-law');
        $this->actingAs($this->reviewer());

        $this->postJson("/api/v1/legal/observed-sources/{$source->id}/set-aside", ['why' => 'Not for us'])->assertOk()->assertJsonPath('data.set_aside.why', 'Not for us');
        $this->walk();
        self::assertSame(LegalSource::REJECTED, $source->refresh()->review_state);
        $this->postJson("/api/v1/legal/observed-sources/{$source->id}/put-back")->assertOk()->assertJsonPath('data.review_state.code', 'observed');
    }

    /** Entering an address by hand that was found already is taking it up, and not a second source. */
    #[Test]
    public function an_address_that_was_found_and_is_entered_is_one_source(): void
    {
        $this->aSite();
        $this->walk();
        $source = $this->found('/acts/labour-law');
        [$entered] = app(SourceRegistry::class)->register(['country_code' => 'ZZ', 'jurisdiction_id' => $this->place()->id, 'kind' => 'ministry', 'name' => 'Labour', 'url' => $source->url, 'original_language' => 'en', 'trust_tier' => 'official'], $this->reviewer());

        self::assertSame((int) $source->id, (int) $entered?->id);
        self::assertSame(LegalSource::PROPOSED, $entered?->review_state);
    }

    #[Test]
    public function a_company_asks_on_its_own_account_and_no_other_company_reads_that_it_did(): void
    {
        $this->aSite();
        [$mine, $theirs] = [$this->entityOf(null, ['name' => 'Mine']), $this->entityOf(null, ['name' => 'Theirs'])];
        [$walk, $problems] = app(Discoveries::class)->ask($this->place(), 'value_added_tax', $this->reviewer(), $mine);
        self::assertSame([], $problems);
        $walk->refresh();

        // The shared row does not name the company or who asked for it, and holds nothing of what it used.
        self::assertSame(['company', null, 0], [$walk->cause, $walk->asked_by, $walk->pages]);
        self::assertSame(0, (int) DB::table('legal_research_usage')->where('unit', 'pages')->value('used'), 'it is not on the account of the installation');
        self::assertGreaterThan(0, DB::table('research_usage')->where('legal_entity_id', $mine->id)->where('module', 'law')->count());

        $reader = $this->granted(['legal.view'], $theirs);
        $this->actingAs($reader)->getJson("/api/v1/legal/entities/{$mine->id}/law-research")->assertNotFound();
        self::assertSame(1, LegalResearchErrand::query()->withoutLegalEntityScope()->count());
    }

    #[Test]
    public function a_search_of_the_web_for_a_company_is_not_said_to_walk_through_sites(): void
    {
        $company = $this->entityOf(null, ['name' => 'Mine']);
        $search = LegalSourceSearch::query()->create(['jurisdiction_id' => $this->place()->id, 'topic' => 'employment', 'state' => 'running', 'asked_by' => $this->reviewer()->id, 'asked_at' => now()]);
        LegalResearchErrand::query()->create(['legal_entity_id' => $company->id, 'legal_source_search_id' => $search->id, 'asked_by' => $this->reviewer()->id, 'by_officer' => true, 'asked_at' => now()]);

        $this->actingAs($this->granted(['legal.view'], $company))->getJson("/api/v1/legal/entities/{$company->id}/law-research")->assertOk()
            ->assertJsonPath('data.asked_for.0.kind', 'search')->assertJsonPath('data.asked_for.0.state.en', 'Searching');
    }

    #[Test]
    public function what_a_company_leaves_out_is_not_looked_for_on_its_account(): void
    {
        $this->aSite();
        $company = $this->entityOf(null, ['name' => 'Mine']);
        app(CompanyLawResearch::class)->change($company, ['topics' => ['employment']], $this->reviewer());

        self::assertSame(['the_company_does_not_want_it'], app(Discoveries::class)->ask($this->place(), 'value_added_tax', $this->reviewer(), $company)[1]);
        self::assertSame([], app(Discoveries::class)->ask($this->place(), 'employment', $this->reviewer(), $company)[1]);
    }

    #[Test]
    public function while_a_limit_holds_a_look_is_put_off_and_not_written_down_as_a_failure(): void
    {
        $this->aSite();
        $this->walk();
        $source = $this->found('/acts/labour-law');
        $before = LegalSourceCheck::query()->count();
        LawLimits::set(true, ['pages_a_day' => 1], (int) $this->reviewer()->id);
        $this->travel(4)->days();
        DB::table('legal_research_usage')->insert(['day' => now('UTC')->toDateString(), 'unit' => 'pages', 'used' => 1]);
        CheckLegalSource::dispatchSync((int) $source->id);

        self::assertSame($before, LegalSourceCheck::query()->count());
        self::assertSame(0, $source->refresh()->consecutive_failures);
    }

    #[Test]
    public function the_places_whose_turn_has_come_are_walked_unless_somebody_turned_that_off(): void
    {
        $this->aSite();
        $this->artisan('premier:look-for-law')->assertSuccessful();
        self::assertSame('schedule', LegalDiscovery::query()->sole()->cause);
        self::assertSame([], app(Discoveries::class)->due(), 'not again before its days are over');

        $this->travel(30)->days();
        self::assertCount(1, app(Discoveries::class)->due());
        LawLimits::set(false, [], (int) $this->reviewer()->id);
        self::assertSame([], app(Discoveries::class)->due());
    }

    #[Test]
    public function the_pages_answer_whoever_may_read_and_change_for_whoever_may(): void
    {
        $this->aSite();
        $this->walk();
        $reader = $this->userWith(['legal.view']);
        $place = $this->place();
        $this->actingAs($reader);

        $this->getJson('/api/v1/legal/law-research')->assertOk()->assertJsonPath('data.sites.0.host', self::SITE)->assertJsonPath('data.observed', 2)->assertJsonPath('meta.may_change', false);
        $this->getJson("/api/v1/legal/jurisdictions/{$place->id}/discoveries")->assertOk()->assertJsonPath('data.0.observed', 2)->assertJsonPath('meta.sites.0.host', self::SITE);
        $this->getJson("/api/v1/legal/jurisdictions/{$place->id}/discoveries/".LegalDiscovery::query()->value('id'))->assertOk()->assertJsonCount(2, 'data.finds')->assertJsonPath('data.finds.0.source.review_state.code', 'observed');
        $this->postJson("/api/v1/legal/jurisdictions/{$place->id}/discoveries")->assertForbidden();
        $this->putJson('/api/v1/legal/law-research', ['is_unattended' => false, 'limits' => []])->assertForbidden();
        $this->postJson('/api/v1/legal/law-research/sites', ['host' => 'other.example.test', 'standing' => 'refused'])->assertForbidden();

        $this->callAs($this->reviewer(), 'POST', "/api/v1/legal/jurisdictions/{$place->id}/discoveries", ['topic' => 'employment'])->assertAccepted();
        $this->callAs($this->reviewer(), 'PUT', '/api/v1/legal/law-research', ['is_unattended' => false, 'limits' => ['pages_a_day' => 50]])->assertOk()->assertJsonPath('data.is_unattended', false)->assertJsonPath('data.limits.0.is', 50);
        $this->callAs($this->reviewer(), 'POST', '/api/v1/legal/law-research/sites', ['host' => 'other.example.test', 'standing' => 'official'])->assertUnprocessable()->assertJsonPath('problems.0', 'site_needs_a_place');
        $this->callAs($this->reviewer(), 'POST', '/api/v1/legal/law-research/sites', ['host' => self::SITE, 'standing' => 'refused'])->assertConflict();
    }

    /** What a page needs to lead from a source to the walk that found it, and to offer only what will be taken. */
    #[Test]
    public function a_found_source_says_which_walk_came_upon_it_and_what_it_can_be_taken_up_as(): void
    {
        $this->aSite();
        $walk = $this->walk();
        $source = $this->found('/acts/value-added-tax');
        $entered = LegalSource::query()->create(['country_code' => 'ZZ', 'jurisdiction_id' => $this->place()->id, 'kind' => 'ministry', 'name' => 'Entered by hand', 'original_language' => 'en', 'trust_tier' => 'official', 'review_state' => 'proposed']);
        $this->actingAs($this->userWith(['legal.view']));

        $answer = $this->getJson("/api/v1/legal/observed-sources/{$source->id}")->assertOk()
            ->assertJsonPath('data.walks.0.id', (int) $walk->id)->assertJsonPath('meta.may_decide', false);
        self::assertSame(['official', 'semi_official'], array_column($answer->json('meta.trust_tiers'), 'code'));
        self::assertNotContains('expert_rule', array_column($answer->json('meta.kinds'), 'code'));

        $this->getJson("/api/v1/legal/sources/{$source->id}")->assertOk()->assertJsonPath('data.found_by_itself', true);
        $this->getJson("/api/v1/legal/sources/{$entered->id}")->assertOk()->assertJsonPath('data.found_by_itself', false);
        $this->getJson('/api/v1/legal/observed-sources?jurisdiction_id='.$this->place()->id)->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('meta.subjects.0.code', 'corporate_tax');
    }

    // ── What the invented place publishes ─────────────────────────────────────────────

    /** @param  array<string, array<string, mixed>>  $also */
    private function aSite(array $also = [], string $rate = 'five'): void
    {
        $page = static fn (string $title, string $words): array => ['headers' => ['Content-Type' => 'text/html; charset=utf-8'], 'body' => '<html lang="en"><head><title>'.$title.'</title><meta property="article:published_time" content="2026-02-03"></head><body><main><h1>'.$title.'</h1>'.$words.'</main></body></html>'];
        $this->web([
            self::SITE.'/robots.txt' => ['headers' => ['Content-Type' => 'text/plain'], 'body' => "User-agent: *\nAllow: /\nSitemap: https://".self::SITE.'/sitemap.xml'],
            self::SITE.'/' => ['headers' => ['Content-Type' => 'text/html'], 'body' => '<html lang="en"><body><main><h1>Office of laws</h1><p>What the office publishes, for everybody to read.</p><a href="/acts/labour-law">Labour law</a> <a href="/canteen">Our canteen</a> <a href="https://shop.example.test/vat-books">Books on value added tax</a></main></body></html>'],
            self::SITE.'/sitemap.xml' => ['headers' => ['Content-Type' => 'application/xml'], 'body' => '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://'.self::SITE.'/acts/value-added-tax</loc><lastmod>2026-02-03</lastmod></url></urlset>'],
            self::SITE.'/acts/value-added-tax' => $page('Value added tax act', "<p>Article 1. The rate is {$rate} parts of a hundred on every sale made in this invented place.</p><p>Article 2. This act comes into force on 1 July 2026.</p>"),
            self::SITE.'/acts/labour-law' => $page('Labour law', '<p>Article 1. Whoever works in this invented place is paid every month for the work of that month.</p>'),
            ...$also,
        ]);

        LegalHostRule::query()->firstOrCreate(['host' => self::SITE], ['standing' => LegalHostRule::OFFICIAL, 'jurisdiction_id' => $this->place()->id, 'set_by' => $this->reviewer()->id]);
    }

    private function walk(): LegalDiscovery
    {
        [$walk, $problems] = app(Discoveries::class)->ask($this->place(), null, $this->reviewer());
        self::assertSame([], $problems);

        return $walk->refresh();
    }

    private function found(string $path): LegalSource
    {
        return LegalSource::query()->where('url', 'https://'.self::SITE.$path)->sole();
    }

    private function place(): Jurisdiction
    {
        return $this->place ??= Jurisdiction::query()->create(['code' => 'ZZ', 'country_code' => 'ZZ', 'level' => 'country', 'name' => 'Inventia', 'name_ar' => 'إنفنتيا']);
    }

    private function reviewer(): User
    {
        return $this->reviewer ??= $this->userWithEverything();
    }
}
