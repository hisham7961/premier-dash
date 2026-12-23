<?php

declare(strict_types=1);

namespace Tests\Feature\Legal\Modules;

use App\Domain\Legal\JurisdictionRegistry;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleInputs;
use App\Models\ComplianceRequirement;
use App\Models\Jurisdiction;
use App\Models\LegalRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorksWithComplianceModules;
use Tests\TestCase;

/** The digital half: whose regulation reaches the business, stores and platforms, policies and transfers. */
final class DigitalRegistersTest extends TestCase
{
    use RefreshDatabase;
    use WorksWithComplianceModules;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-15 09:00:00');
    }

    private function module(string $key): TestResponse
    {
        return $this->actingAs($this->reader())->getJson($this->url('compliance-modules/'.$key))->assertOk();
    }

    /** @return list<string> */
    private function countriesOf(string $module): array
    {
        return array_column(array_column($this->module($module)->json('data.coverage'), 'jurisdiction'), 'name');
    }

    // ── The European regulation ─────────────────────────────────────────────────────────────

    #[Test]
    public function nobody_has_determined_it_until_somebody_does_wherever_the_address_is(): void
    {
        self::assertSame('undetermined', $this->module('privacy')->json('data.on_file.regime.state'));

        // Neither does an address inside Europe answer the question by itself.
        $inside = $this->entityIn($this->country('DE', 'Germany', 'Europe/Berlin'), 'Inside Fixture GmbH');
        $this->grant($this->reader(), $inside);
        $regime = $this->actingAs($this->reader())->getJson($this->url('compliance-modules/privacy', $inside))->assertOk()->json('data.on_file.regime');
        self::assertSame(['undetermined', null, null], [$regime['state'], $regime['basis'], $regime['determined_by']]);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $regime['label_ar']);
    }

    #[Test]
    public function a_determination_needs_its_ground_its_evidence_and_who_made_it(): void
    {
        $whole = ['basis' => 'offers_to_eu', 'reasoning' => 'The shop ships to France: see the delivery terms of May 2026.', 'determined_by' => 'Fixture Counsel', 'starts_on' => '2026-06-01'];

        foreach (['basis', 'reasoning', 'determined_by', 'starts_on'] as $without) {
            $refused = $this->recording('regime_determination', 'GDPR', array_diff_key($whole, [$without => 1]))->assertUnprocessable();
            self::assertSame(['required:fields.'.$without], $refused->json('problems'));
        }

        $this->recording('regime_determination', 'GDPR', ['basis' => 'probably'] + $whole)->assertUnprocessable();
        self::assertSame('undetermined', $this->module('privacy')->json('data.on_file.regime.state'));

        $this->record('regime_determination', 'GDPR', $whole);
        $regime = $this->module('privacy')->json('data.on_file.regime');
        self::assertSame(['applies', 'Fixture Counsel', '2026-06-01'], [$regime['state'], $regime['determined_by'], $regime['determined_on']]);
        self::assertFalse($regime['rules_available'], 'the page must say that there is nowhere to look the rules up');
    }

    #[Test]
    public function once_it_applies_the_blocs_privacy_rules_reach_the_business_and_its_other_laws_do_not(): void
    {
        $bloc = Jurisdiction::query()->create([
            'code' => 'EU', 'level' => JurisdictionRegistry::BLOC, 'country_code' => 'BE', 'name' => 'European Union', 'name_ar' => 'الاتحاد الأوروبي',
            'timezone' => 'Europe/Brussels', 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
        $this->rule('privacy.representative', country: $bloc);
        $this->rule('labour.notice', country: $bloc);
        $duties = fn (): array => ComplianceRequirement::query()->withoutLegalEntityScope()->whereNull('retired_at')->pluck('module_key')->all();
        $derive = fn () => $this->actingAs($this->manager())->postJson($this->url('compliance-requirements/derivation'))->assertOk();

        $derive();
        self::assertSame([], $duties());
        self::assertSame(['United Arab Emirates'], $this->countriesOf('privacy'));

        $first = $this->record('regime_determination', 'GDPR', ['basis' => 'monitors_eu', 'reasoning' => 'Analytics on visitors.', 'determined_by' => 'Fixture Counsel', 'starts_on' => '2026-06-01']);
        $derive();
        self::assertSame(['privacy'], $duties());
        self::assertSame(['United Arab Emirates', 'European Union'], $this->countriesOf('privacy'));
        self::assertSame(['United Arab Emirates'], $this->countriesOf('e_commerce'));
        self::assertTrue($this->module('privacy')->json('data.on_file.regime.rules_available'));

        // A later look that comes out the other way ends the duty and keeps both answers on file.
        $this->actingAs($this->manager())->postJson($this->url("compliance-records/{$first}/versions"), [
            'fields' => ['basis' => 'not_applicable', 'reasoning' => 'Analytics removed.', 'starts_on' => '2026-06-14'],
        ])->assertCreated();
        $derive();
        self::assertSame([], $duties());
        self::assertSame('does_not_apply', $this->module('privacy')->json('data.on_file.regime.state'));
        $this->getJson($this->url("compliance-records/{$first}"))->assertOk()->assertJsonPath('data.fields.0.value', 'monitors_eu');
    }

    // ── What a seller owes, market by market ────────────────────────────────────────────────

    #[Test]
    public function what_a_seller_owes_is_told_market_by_market_and_a_market_without_a_rule_is_not_known(): void
    {
        $germany = $this->country('DE', 'Germany', 'Europe/Berlin');
        $oman = $this->country('OM', 'Oman', 'Asia/Muscat');
        $this->country('FR', 'France', 'Europe/Paris');

        $this->rule('consumer.withdrawal');
        $this->rule('consumer.price_display');
        $this->rule('consumer.withdrawal', country: $germany);
        $this->rule('labour.notice', country: $germany);
        $this->rule('consumer.withdrawal', country: $oman);

        // Japan has never been set up here, and nobody has checked that the business sells in Oman.
        foreach (['DE', 'FR', 'JP'] as $market) {
            $this->fact(LegalFactKey::MARKET, ['country' => $market]);
        }
        $this->fact(LegalFactKey::MARKET, ['country' => 'OM'], LegalFactKey::ASSERTED);

        $this->actingAs($this->manager())->postJson($this->url('compliance-requirements/derivation'))->assertOk();
        $asked = ComplianceRequirement::query()->withoutLegalEntityScope()->with('jurisdiction')->get();
        self::assertEqualsCanonicalizing(['United Arab Emirates', 'United Arab Emirates', 'Germany'], $asked->pluck('jurisdiction.name')->all());
        self::assertSame(['e_commerce'], $asked->pluck('module_key')->unique()->values()->all(), 'selling in a country put its other laws on the seller');

        $here = $asked->firstWhere('jurisdiction_id', $this->country()->id);
        $this->postJson($this->url("compliance-requirements/{$here->id}/assessments"), ['outcome' => 'not_met', 'note' => 'Not on the page.', 'assessed_on' => '2026-06-14'])->assertCreated();

        $markets = collect($this->module('e_commerce')->json('data.coverage'))->keyBy('jurisdiction.name');
        self::assertSame([
            'United Arab Emirates' => 'covered', 'Germany' => 'covered',
            'France' => 'no_approved_rule_version', 'Japan' => 'no_approved_rule_version', 'Oman' => 'market_not_verified',
        ], $markets->map(static fn (array $line): string => $line['state'])->all());

        $owed = $markets['United Arab Emirates']['by_source'];
        self::assertSame(['statute', 2, 1, 1], [$owed[0]['source_class'], $owed[0]['total'], $owed[0]['by_status']['not_met'], $owed[0]['by_status']['unknown']]);
        self::assertSame([], $markets['France']['by_source']);

        // Elsewhere a market changes nothing.
        self::assertSame(['United Arab Emirates'], $this->countriesOf('cybersecurity'));
    }

    #[Test]
    public function a_rule_two_markets_share_is_named_once_and_a_long_list_ends_in_a_count(): void
    {
        $germany = $this->country('DE', 'Germany', 'Europe/Berlin');
        $this->fact(LegalFactKey::MARKET, ['country' => 'DE']);

        foreach (['Refunds', 'Prices', 'Renewals', 'Warranty', 'Identity'] as $i => $title) {
            foreach ([$this->country(), $germany] as $country) {
                $version = $this->rule('consumer.fixture_'.$i, country: $country);
                LegalRule::query()->whereKey($version->legal_rule_id)->update(['title' => $title, 'title_ar' => 'قاعدة '.($i + 1)]);
            }

            $applies = $this->module('e_commerce')->json('data.applicability');
            $read = str_replace(["\u{2068}", "\u{2069}"], '', [$applies['basis'], $applies['basis_ar']]);

            match ($i) {
                0 => self::assertSame(['An approved rule applies: “Refunds”.', 'تنطبق قاعدة معتمدة: «قاعدة 1».'], $read),
                3 => self::assertSame('An approved rule applies: “Refunds”, “Prices”, “Renewals”, “Warranty”.', $read[0]),
                4 => self::assertSame(['An approved rule applies: “Refunds”, “Prices”, “Renewals”, and 2 more.', 'تنطبق قاعدة معتمدة: «قاعدة 1»، «قاعدة 2»، «قاعدة 3»، و2 غيرها.'], $read),
                default => null,
            };
        }
    }

    #[Test]
    public function a_service_offered_abroad_owes_what_its_class_owes_in_that_market(): void
    {
        $germany = $this->country('DE', 'Germany', 'Europe/Berlin');
        $this->rule(
            'digital_service.contact_point',
            ['compare' => ['input' => 'service_classification', 'op' => '=', 'value' => 'hosting']],
            ['service_classification' => ['type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_SUPPLIED]],
            $germany,
        );
        self::assertSame(['United Arab Emirates'], $this->countriesOf('digital_services'));

        $service = $this->record('digital_service', 'Fixture hosting', [
            'service_type' => 'hosting', 'classification' => 'hosting', 'classification_basis' => 'It stores what others upload.',
        ], ['jurisdiction_id' => $germany->id]);
        $this->actingAs($this->manager())->postJson($this->url('compliance-requirements/derivation'))->assertOk();

        $owed = ComplianceRequirement::query()->withoutLegalEntityScope()->sole();
        self::assertSame([$service, (int) $germany->id, 'applies'], [(int) $owed->compliance_record_id, (int) $owed->jurisdiction_id, $owed->applicability]);
        self::assertSame(['United Arab Emirates', 'Germany'], $this->countriesOf('digital_services'));
    }

    // ── Transfers and policies ──────────────────────────────────────────────────────────────

    #[Test]
    public function the_day_a_transfer_loses_its_footing_is_on_the_due_list(): void
    {
        $id = $this->record('data_transfer', 'Support desk', [
            'destination' => 'IN', 'data_categories' => ['contact'], 'mechanism' => 'standard_clauses', 'mechanism_reference' => 'Clauses v2', 'ends_on' => '2026-07-15',
        ]);
        $due = collect($this->actingAs($this->reader())->getJson($this->url('compliance-due-items').'?module=privacy')->json('data'))->firstWhere('subject_id', $id);
        self::assertSame(['2026-07-15', 30, 'Valid until'], [$due['due_on'], $due['days_left'], $due['event']]);

        $this->travelTo('2026-07-16 09:00:00');
        self::assertContains('expired', array_column($this->actingAs($this->manager())->getJson($this->url('compliance-records?kind=data_transfer'))->json('data'), 'standing'));
    }

    #[Test]
    public function the_arabic_text_and_the_english_one_are_two_versions_of_their_own(): void
    {
        $policy = static fn (string $locale, string $version): array => [
            'policy_type' => 'privacy', 'locale' => $locale, 'version_label' => $version, 'location' => "https://shop.example.test/{$locale}/privacy", 'approved_by' => 'A Director', 'starts_on' => '2026-01-01',
        ];
        $arabic = $this->record('published_policy', 'Privacy policy', $policy('ar', '3'));
        $this->record('published_policy', 'Privacy policy', $policy('en', '2'));
        $this->actingAs($this->manager())->postJson($this->url("compliance-records/{$arabic}/versions"), ['fields' => ['version_label' => '4', 'starts_on' => '2026-06-01']])->assertCreated();

        $in = fn (string $locale): array => array_column($this->actingAs($this->reader())->getJson($this->url("compliance-records?kind=published_policy&filter[locale]={$locale}"))->assertOk()->json('data'), 'reference');
        self::assertSame(['4'], $in('ar'));
        self::assertSame(['2'], $in('en'));

        // Only the register's own closed lists can be asked by, and only with one of their answers.
        $this->getJson($this->url('compliance-records?kind=published_policy&filter[locale]=fr'))->assertUnprocessable();
        $this->getJson($this->url('compliance-records?kind=published_policy&filter[approved_by]=A%20Director'))->assertUnprocessable();
        $this->getJson($this->url('compliance-records?filter[locale]=ar'))->assertUnprocessable();
    }

    // ── Stores and platforms ────────────────────────────────────────────────────────────────

    #[Test]
    public function each_app_of_an_account_has_its_own_requirements_from_the_stores_own_documents(): void
    {
        $account = $this->record('platform_account', 'Developer account', ['platform' => 'apple', 'account_type' => 'organisation', 'agreement_version' => '2026-05', 'ends_on' => '2027-01-31']);
        $apps = [];

        foreach (['Shop' => ['privacy label', '2026-07-01'], 'Courier' => ['age rating', '2026-08-01']] as $name => [$duty, $due]) {
            $apps[$name] = $this->record('platform_app', $name, ['bundle_id' => 'test.example.'.strtolower($name), 'live_state' => 'live'], ['parent_record_id' => $account]);
            $this->actingAs($this->manager())->postJson($this->url('compliance-requirements'), [
                'module_key' => 'platform_rules', 'source_class' => 'platform_rule', 'title' => 'Keep the '.$duty.' true', 'compliance_record_id' => $apps[$name],
                'platform' => 'apple', 'document_reference' => 'guidelines/'.str_replace(' ', '-', $duty), 'document_version' => '2026-05', 'document_retrieved_on' => '2026-06-01', 'due_on' => $due,
            ])->assertCreated();
        }

        foreach (['Shop' => ['Keep the privacy label true', '2026-07-01'], 'Courier' => ['Keep the age rating true', '2026-08-01']] as $name => [$title, $due]) {
            $owed = $this->actingAs($this->reader())->getJson($this->url('compliance-records/'.$apps[$name]))->assertOk()->json('data.requirements');
            self::assertSame([[$title, 'unknown', $due, 'platform_rule']], array_map(static fn (array $row): array => [$row['title'], $row['status'], $row['due_on'], $row['source_class']], $owed));
            self::assertNotSame('', $owed[0]['source']['document_reference']);
            self::assertSame('2026-06-01', $owed[0]['source']['document_retrieved_on']);
        }

        self::assertEqualsCanonicalizing(['Shop', 'Courier'], array_column($this->getJson($this->url('compliance-records/'.$account))->json('data.under_it'), 'label'));
        // Joining the programme again is a date of the account and not of either app.
        self::assertContains('2027-01-31', array_column($this->getJson($this->url('compliance-due-items').'?within_days=365&module=platform_rules')->json('data'), 'due_on'));
    }

    #[Test]
    public function what_a_platform_lets_an_app_read_says_what_it_obliges_and_when_to_look_again(): void
    {
        $account = $this->record('platform_account', 'Business account', ['platform' => 'meta', 'account_type' => 'organisation', 'agreement_version' => '2026-04']);
        $app = $this->record('platform_app', 'Shop sign-in', ['bundle_id' => '1029', 'live_state' => 'live'], ['parent_record_id' => $account]);
        $this->record('platform_permission', 'Sign-in email', [
            'scope' => 'email', 'obligation' => 'Say in the privacy policy that the address is used to sign in.', 'document' => 'developer-policies/data-use', 'retrieved_on' => '2026-06-02', 'review_on' => '2026-12-01',
        ], ['parent_record_id' => $app]);

        $under = $this->actingAs($this->reader())->getJson($this->url('compliance-records/'.$app))->assertOk()->json('data.under_it');
        $held = collect($under[0]['fields'])->pluck('value', 'key');
        self::assertSame(['email', '2026-12-01', '2026-06-02', 'developer-policies/data-use'], [$held['scope'], $held['review_on'], $held['retrieved_on'], $held['document']]);
        self::assertStringContainsString('privacy policy', $held['obligation']);

        // Whoever reads an entry can add what belongs under it without asking for the whole module.
        $shown = $this->getJson($this->url('compliance-records/'.$app))->json();
        self::assertSame(['platform_permission'], array_column($shown['data']['registers_under'], 'key'));
        self::assertContains('obligation', array_column($shown['data']['registers_under'][0]['fields'], 'key'));
        self::assertNotSame('', $shown['data']['module_label_ar']);
        self::assertNotSame([], $shown['meta']['words']['source_classes']);

        // One nobody has read the document for is short of it, and says so.
        $bare = $this->record('platform_permission', 'Catalogue', ['scope' => 'catalog_management'], ['parent_record_id' => $app]);
        self::assertEqualsCanonicalizing(['obligation', 'document', 'retrieved_on', 'review_on'], $this->getJson($this->url('compliance-records/'.$bare))->json('data.missing'));
    }
}
