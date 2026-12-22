<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Business\Profiles\BusinessProfile;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\Industries\ActivityCoverage;
use App\Domain\Legal\Industries\ActivityRequirements;
use App\Domain\Legal\Industries\BusinessScope;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\LegalRuleRegistry;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\AuditLog;
use App\Models\CompanyBusinessActivity;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityFact;
use App\Models\LegalObligation;
use App\Models\LegalObligationException;
use App\Models\LegalRule;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LegalRuleHarness;
use Tests\TestCase;

/**
 * What a business does, where it deals, and what each of them brings with it.
 */
final class IndustryApiTest extends TestCase
{
    use LegalRuleHarness;
    use RefreshDatabase;

    private ?User $manager = null;

    #[Test]
    public function every_activity_the_owner_named_is_offered_from_the_one_list(): void
    {
        $this->seedPermissions();
        $this->seedCompanies();

        $offered = array_column(
            $this->actingAs($this->userWithEverything(), 'sanctum')->getJson('/api/v1/admin/companies')->assertOk()->json('meta.activities'),
            'key',
        );

        self::assertSame([], array_diff([
            'cosmetics', 'food_supplements', 'import_export', 'hosting', 'mobile_apps', 'logistics', 'digital_services',
            'saas', 'software', 'ecommerce', 'trading', 'retail', 'wholesale', 'services',
        ], $offered));
        self::assertSame(
            ActivityRegistry::keys(),
            array_column($this->ask('GET', 'activities')->json('meta.activities'), 'code'),
            'and the legal page offers the same list',
        );
    }

    #[Test]
    public function a_licence_and_a_practice_are_kept_apart_and_each_is_read_only_while_it_holds(): void
    {
        $this->fact(LegalFactKey::LICENSED_ACTIVITY, ['label' => 'General trading', 'code' => 'trading'], '2026-01-01', LegalFactKey::VERIFIED);
        $this->fact(LegalFactKey::ACTUAL_ACTIVITY, ['label' => 'Sells cosmetics', 'code' => 'cosmetics'], '2026-07-01', LegalFactKey::VERIFIED);

        $on = fn (string $date): array => collect($this->ask('GET', 'activities?as_of='.$date)->assertOk()->json('data.activities'))
            ->map(static fn (array $row): array => [$row['code'], $row['standing'], count($row['licensed']), count($row['actual'])])
            ->all();

        self::assertSame([], $on('2025-12-31'));
        self::assertSame([['trading', BusinessScope::LICENSED_ONLY, 1, 0]], $on('2026-06-30'));
        self::assertSame([
            ['cosmetics', BusinessScope::NO_LICENCE_ON_RECORD, 0, 1],
            ['trading', BusinessScope::LICENSED_ONLY, 1, 0],
        ], $on('2026-07-01'));

        $this->fact(LegalFactKey::LICENSED_ACTIVITY, ['label' => 'Trade in cosmetics', 'code' => 'cosmetics'], '2026-09-01', LegalFactKey::VERIFIED);
        self::assertSame(['cosmetics', BusinessScope::LICENSED_AND_CARRIED_ON, 1, 1], $on('2026-10-01')[0]);

        // Two clocks: true in law from one day, learned by this platform on another.
        $fact = $this->ask('GET', 'activities?as_of=2026-10-01')->json('data.activities.1.licensed.0');
        self::assertSame('2026-01-01', $fact['effective_from']);
        self::assertGreaterThan('2026-01-02', $fact['recorded_at']);
    }

    #[Test]
    public function every_requirement_names_the_activity_that_brings_it_and_the_rule_that_says_so(): void
    {
        [, $cosmetics] = $this->activeFilingRules([
            $this->filing('everybody', ['always' => true]),
            $this->filing('cosmetics', ['any_in' => ['input' => 'activities', 'values' => ['cosmetics', 'food_supplements']]]),
            $this->filing('hosting', ['any_in' => ['input' => 'activities', 'values' => ['hosting']]]),
        ]);

        foreach (['cosmetics', 'food_supplements', 'logistics'] as $code) {
            $this->does($code);
        }

        $this->scan();
        $body = $this->ask('GET', 'activities')->assertOk();
        $requirements = collect($body->json('data.requirements'))->keyBy('title');

        self::assertSame([
            'cosmetics' => [ActivityRequirements::BROUGHT, ['cosmetics', 'food_supplements'], 'yes'],
            'everybody' => [ActivityRequirements::REGARDLESS, [], 'yes'],
            'hosting' => [ActivityRequirements::ELSEWHERE, [], 'unknown'],
        ], $requirements->map(static fn (array $row): array => [$row['group'], $row['activities'], $row['applicability']])->sortKeys()->all());

        $rule = $requirements['cosmetics']['rules'][0];
        self::assertSame([(int) $cosmetics->id, '2026.01', ['cosmetics', 'food_supplements'], true], [
            $rule['rule_version_id'], $rule['version_label'], $rule['asks_for'], $rule['in_force'],
        ]);

        // One return, listed under both of the activities it was asked for, and counted once.
        $activities = collect($body->json('data.activities'))->keyBy('code');
        self::assertSame($activities['cosmetics']['requirement_ids'], $activities['food_supplements']['requirement_ids']);
        self::assertSame(['yes' => 1, 'unknown' => 0, 'exempt' => 0, 'no' => 0], $activities['cosmetics']['counts']);
        self::assertSame(['yes' => 2, 'unknown' => 1, 'exempt' => 0, 'no' => 0], $body->json('data.counts'));

        // And the activity nothing was approved for is there, with nothing under it and the reason.
        self::assertSame([], $activities['logistics']['requirement_ids']);
        self::assertSame(ActivityCoverage::NOT_RESEARCHED, $activities['logistics']['coverage'][0]['reason']);
        self::assertContains('customs_and_trade', $activities['logistics']['topics']);
    }

    #[Test]
    public function two_rules_that_ask_for_one_return_are_one_requirement_and_an_exemption_says_who_let_it_go(): void
    {
        $exemption = $this->exemptedReturn();
        $this->scan();

        $one = $this->ask('GET', 'activities')->json('data.requirements');
        self::assertCount(1, $one);
        self::assertSame('exempt', $one[0]['applicability']);
        self::assertSame(
            [(int) $exemption->id, 'Cosmetics importers', true, 'cosmetics', null],
            array_values(array_intersect_key($one[0]['exemptions'][0], array_flip(['rule_version_id', 'scope', 'is_full', 'activity', 'ended_on']))),
        );

        // The importer stops importing. The exemption is still shown, with the day it stopped.
        LegalEntityFact::query()->withoutLegalEntityScope()->ofKind(LegalFactKey::ACTUAL_ACTIVITY)->update(['effective_to' => '2026-12-01']);
        $this->scan();

        $after = $this->ask('GET', 'activities')->json('data.requirements.0');
        self::assertSame('yes', $after['applicability']);
        self::assertSame(
            ['2026-12-20', LegalObligationException::CANNOT_BE_CONFIRMED],
            [$after['exemptions'][0]['ended_on'], $after['exemptions'][0]['ended_because']],
        );
    }

    #[Test]
    public function a_general_rule_and_a_sector_rule_for_one_return_are_shown_together(): void
    {
        $this->activeFilingRules([
            ['expression' => ['always' => true], 'ruleOverrides' => ['key' => 'vat.general', 'obligation_identity' => 'vat.return', 'title' => 'General return']],
            [
                'expression' => ['any_in' => ['input' => 'activities', 'values' => ['cosmetics']]],
                'ruleOverrides' => ['key' => 'vat.cosmetics', 'obligation_identity' => 'vat.return', 'title' => 'Cosmetics return'],
            ],
        ]);
        $this->does('cosmetics');

        // What a scan recorded before somebody said the two are one return.
        LegalObligation::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity()->id, 'jurisdiction_id' => $this->jurisdiction()->id,
            'topic' => 'value_added_tax', 'obligation_key' => 'value_added_tax:vat.cosmetics', 'period_key' => '2026-Q4', 'trigger_key' => '',
            'period_start' => '2026-10-01', 'period_end' => '2026-12-31', 'recurrence' => 'periodic',
            'legal_rule_id' => LegalRule::query()->where('key', 'vat.cosmetics')->value('id'),
            'applicability' => 'yes', 'compliance_status' => LegalObligation::PENDING, 'lifecycle_state' => LegalObligation::DRAFT,
            'origin' => LegalObligation::DERIVED, 'determined_at' => now(),
        ]);
        $this->scan();

        $rows = $this->ask('GET', 'activities')->json('data.requirements');

        self::assertCount(1, $rows);
        self::assertSame(['General return', 'Cosmetics return'], array_column($rows[0]['rules'], 'title'));
        self::assertSame(['cosmetics'], $rows[0]['activities']);
    }

    #[Test]
    public function an_activity_nobody_confirmed_is_listed_and_brings_nothing(): void
    {
        $this->activeFilingRules([$this->filing('cosmetics', ['any_in' => ['input' => 'activities', 'values' => ['cosmetics']]])]);
        $claimed = $this->fact(LegalFactKey::ACTUAL_ACTIVITY, ['label' => 'Cosmetics', 'code' => 'cosmetics'], provenance: LegalFactKey::ASSERTED);
        $this->scan();

        $body = $this->ask('GET', 'activities');
        self::assertSame(BusinessScope::NOT_CONFIRMED, $body->json('data.activities.0.standing'));
        self::assertSame([], $body->json('data.activities.0.requirement_ids'));
        self::assertSame(
            [ActivityRequirements::ELSEWHERE, 'unknown'],
            [$body->json('data.requirements.0.group'), $body->json('data.requirements.0.applicability')],
        );

        $this->ask('POST', "activities/{$claimed->id}/confirmation", ['checked_against' => 'Licence SYN-1, read on site'])->assertOk();
        $this->scan();

        $after = $this->ask('GET', 'activities');
        self::assertSame(['yes', ['cosmetics']], [$after->json('data.requirements.0.applicability'), $after->json('data.requirements.0.activities')]);
    }

    #[Test]
    public function a_market_brings_its_duty_to_this_entity_and_opens_nobody_there(): void
    {
        [$connection, $here, $there] = $this->seedCompanies();
        $abroad = Jurisdiction::query()->create([
            'code' => 'SA', 'level' => 'country', 'country_code' => 'SA', 'name' => 'Saudi Arabia', 'name_ar' => 'السعودية',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN, 'created_by' => $this->curator()->id,
        ]);
        $neighbour = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Somebody Else Trading', 'country_code' => 'SA', 'jurisdiction_id' => $abroad->id,
        ]);
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $neighbour->id, 'company_id' => $there->id, 'odoo_connection_id' => $connection->id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->curator()->id, 'verified_at' => now(),
        ]);

        $this->activeFilingRules([$this->filing('foreign_seller', ['all' => [
            ['any_in' => ['input' => 'markets', 'values' => ['SA']]],
            ['any_in' => ['input' => 'activities', 'values' => ['cosmetics']]],
        ]])], ['jurisdiction_id' => $abroad->id, 'code' => 'SA.vat']);

        $this->does('cosmetics');
        $this->ask('POST', 'activities', [
            'kind' => LegalFactKey::MARKET, 'country' => 'sa', 'effective_from' => '2026-03-01', 'checked_against' => 'Sales contract SYN-9',
        ])->assertCreated();
        $this->scan();

        $body = $this->ask('GET', 'activities');
        self::assertSame(['SA', '2026-03-01', null, true], [
            $body->json('data.markets.0.value.country'), $body->json('data.markets.0.effective_from'),
            $body->json('data.markets.0.effective_to'), $body->json('data.markets.0.is_confirmed'),
        ]);
        self::assertSame((int) $abroad->id, $body->json('data.markets.0.jurisdiction_id'));
        self::assertSame([(int) $abroad->id, ['market'], ['cosmetics'], 'yes'], [
            $body->json('data.requirements.0.jurisdiction_id'), $body->json('data.requirements.0.reached_through'),
            $body->json('data.requirements.0.activities'), $body->json('data.requirements.0.applicability'),
        ]);
        self::assertSame(
            ['AE' => [], 'SA' => ['market']],
            collect($body->json('data.jurisdictions'))->pluck('reached_through', 'code')->sortKeys()->all(),
        );

        // The same fact, with its dates, in the entity's own list.
        $listed = collect($this->asked('GET', "entities/{$this->entity()->id}")->json('data.facts'))->firstWhere('fact_key', LegalFactKey::MARKET);
        self::assertSame(['2026-03-01', null], [$listed['effective_from'], $listed['effective_to']]);

        // And none of it is a way in: neither the entity there nor its company is this reader's.
        self::assertSame([(int) $this->entity()->id], array_column($this->asked('GET', 'entities')->json('data'), 'id'));
        $this->asked('GET', "entities/{$neighbour->id}")->assertNotFound();
        $this->asked('GET', "entities/{$neighbour->id}/activities")->assertNotFound();
        self::assertSame([(int) $this->entity()->id], array_unique(array_column($this->asked('GET', 'obligations')->json('data'), 'legal_entity_id')));
    }

    #[Test]
    public function a_country_this_platform_holds_nothing_about_is_named_with_no_place_of_its_own(): void
    {
        $this->seedCompanies();
        $this->ask('POST', 'activities', [
            'kind' => LegalFactKey::SUPPLIER_COUNTRY, 'country' => 'VN', 'effective_from' => '2026-03-01', 'checked_against' => 'Supply contract SYN-4',
        ])->assertCreated();

        $body = $this->ask('GET', 'activities')->assertOk();
        self::assertSame(['VN', null], [$body->json('data.markets.0.value.country'), $body->json('data.markets.0.jurisdiction_id')]);
        self::assertSame(['AE'], array_column($body->json('data.jurisdictions'), 'code'));
    }

    #[Test]
    public function an_activity_with_no_approved_rule_in_a_country_is_covered_by_none_and_says_why(): void
    {
        $this->activeFilingRules([
            $this->filing('everybody', ['always' => true]),
            $this->filing('cosmetics', ['any_in' => ['input' => 'activities', 'values' => ['cosmetics']]]),
        ]);

        // Recorded and approved by nobody, and one in a pack that exists to test the engine.
        foreach ([['licensing', 'hosting', false], ['customs_and_trade', 'logistics', true]] as [$topic, $code, $forTesting]) {
            [$pack] = app(CountryPackRegistry::class)->createPack([
                'jurisdiction_id' => $this->jurisdiction()->id, 'topic' => $topic, 'code' => 'AE.'.$topic,
                'title' => $topic, 'title_ar' => $topic, 'test_only' => $forTesting,
            ], $this->curator());
            [$packVersion] = app(CountryPackRegistry::class)->recordVersion($pack, ['version_label' => '1', 'effective_from' => '2026-01-01'], $this->curator());
            [$rule] = app(LegalRuleRegistry::class)->createRule($pack, [
                'key' => 'draft.'.$code, 'kind' => RuleOutcome::APPLICABILITY, 'title' => $code, 'title_ar' => $code,
            ], $this->curator());
            [, $problems] = app(LegalRuleRegistry::class)->recordVersion($rule, $packVersion, [
                'version_label' => '1', 'expression' => $asks = ['any_in' => ['input' => 'activities', 'values' => [$code]]],
                'inputs' => self::inputsFor($asks), 'outcome' => [], 'effective_from' => '2026-01-01',
            ], $this->curator());
            self::assertSame([], $problems);
        }

        $empty = Jurisdiction::query()->create([
            'code' => 'SA', 'level' => 'country', 'country_code' => 'SA', 'name' => 'Saudi Arabia', 'name_ar' => 'السعودية',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN, 'created_by' => $this->curator()->id,
        ]);

        $body = $this->asked('GET', 'activity-coverage?as_of=2026-12-20')->assertOk();
        $rows = collect($body->json('data'))->keyBy('id');
        $here = $rows[(int) $this->jurisdiction()->id];

        self::assertSame([
            'cosmetics' => ['none' => false, 'rules_approved', 1, 1, 1],
            'hosting' => ['none' => true, 'rules_recorded_and_not_in_force', 1, 0, 0],
            'logistics' => ['none' => true, 'no_rules_researched', 0, 0, 0],
        ], collect($here['activities'])->only(['cosmetics', 'hosting', 'logistics'])->map(static fn (array $one): array => [
            'none' => $one['coverage'] === ActivityCoverage::NONE, $one['reason'], $one['recorded'], $one['sourced'], $one['approved'],
        ])->all());
        self::assertSame([1, ['value_added_tax']], [$here['rules_for_everybody'], $here['topics_in_force']]);

        // A country on the register with nothing at all still answers, for every activity.
        $nowhere = $rows[(int) $empty->id];
        self::assertSame(ActivityRegistry::keys(), array_keys($nowhere['activities']));
        self::assertSame(['none'], array_values(array_unique(array_column($nowhere['activities'], 'coverage'))));
        self::assertSame(['no_rules_researched'], array_values(array_unique(array_column($nowhere['activities'], 'reason'))));

        // Before the rule took effect there was nothing to go by either.
        $earlier = $this->asked('GET', "activity-coverage?as_of=2025-06-01&jurisdiction_id={$this->jurisdiction()->id}")->json('data.0.activities.cosmetics');
        self::assertSame(['none', 'rules_recorded_and_not_in_force', 0], [$earlier['coverage'], $earlier['reason'], $earlier['approved']]);
    }

    #[Test]
    public function what_the_dashboard_shows_for_a_company_is_named_and_decides_nothing(): void
    {
        [$connection, $mine, $notMine] = $this->seedCompanies();

        foreach ([$mine, $notMine] as $company) {
            LegalEntityCompany::query()->withoutLegalEntityScope()->create([
                'legal_entity_id' => $this->entity()->id, 'company_id' => $company->id, 'odoo_connection_id' => $connection->id,
                'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->curator()->id, 'verified_at' => now(),
            ]);
        }

        $this->manager()->companies()->sync([$mine->id]);
        BusinessProfile::set($mine, [ActivityRegistry::COSMETICS, ActivityRegistry::TRADING], null);
        BusinessProfile::set($notMine, [ActivityRegistry::HOSTING], null);
        $before = CompanyBusinessActivity::query()->orderBy('id')->get()->toArray();

        $this->activeFilingRules([$this->filing('cosmetics', ['any_in' => ['input' => 'activities', 'values' => ['cosmetics']]])]);
        $this->does('trading');
        $this->scan();

        $body = $this->ask('GET', 'activities');

        self::assertSame(['trading'], array_column($body->json('data.activities'), 'code'));
        self::assertSame([ActivityRequirements::ELSEWHERE], array_column($body->json('data.requirements'), 'group'));
        self::assertSame(['cosmetics'], array_column($body->json('data.dashboard.only_on_the_dashboard'), 'code'), 'and never what a company this reader cannot open does');
        self::assertSame($before, CompanyBusinessActivity::query()->orderBy('id')->get()->toArray());
    }

    #[Test]
    public function an_activity_is_recorded_confirmed_and_ended_and_each_step_is_on_the_trail(): void
    {
        $recorded = $this->ask('POST', 'activities', [
            'kind' => LegalFactKey::LICENSED_ACTIVITY, 'code' => 'cosmetics', 'effective_from' => '2026-02-01', 'authority' => 'A synthetic authority',
        ])->assertCreated()->json('data');

        self::assertSame([false, LegalFactKey::ASSERTED, 'Cosmetics and personal care', null], [
            $recorded['is_confirmed'], $recorded['provenance'], $recorded['value']['label'], $recorded['verified_at'],
        ]);

        $confirm = fn (?string $against): TestResponse => $this->ask('POST', "activities/{$recorded['id']}/confirmation", ['checked_against' => $against]);

        self::assertSame(['say_what_it_was_checked_against'], $confirm(' ')->assertUnprocessable()->json('problems'));
        $confirmed = $confirm('Licence SYN-44')->assertOk()->json('data');
        self::assertSame([true, 'Licence SYN-44', '2026-02-01'], [$confirmed['is_confirmed'], $confirmed['source_note'], $confirmed['effective_from']]);
        self::assertSame(['it_is_already_confirmed'], $confirm('again')->assertUnprocessable()->json('problems'));

        $end = fn (string $day): TestResponse => $this->ask('POST', "activities/{$recorded['id']}/end", ['last_day' => $day]);

        self::assertSame(['it_ended_before_it_began'], $end('2026-01-31')->assertUnprocessable()->json('problems'));
        self::assertSame('2026-08-31', $end('2026-08-31')->assertOk()->json('data.effective_to'));
        self::assertSame(['it_has_already_ended'], $end('2026-09-30')->assertUnprocessable()->json('problems'));

        // It is over, and it still held in August.
        self::assertSame([], $this->ask('GET', 'activities?as_of=2026-09-01')->json('data.activities'));
        self::assertCount(1, $this->ask('GET', 'activities?as_of=2026-08-31')->json('data.activities'));

        self::assertSame(
            ['legal.fact.recorded', 'legal.fact.confirmed', 'legal.fact.ended'],
            AuditLog::query()->where('action', 'like', 'legal.fact.%')->orderBy('id')->pluck('action')->all(),
        );
        self::assertStringNotContainsString('SYN-44', (string) AuditLog::query()->get()->toJson());
    }

    /**
     * A rule reads an activity only once somebody has checked it, so the check is what brings the duty.
     */
    #[Test]
    public function checking_an_activity_works_the_duties_out_again_from_either_page(): void
    {
        $this->activeFilingRules([
            $this->filing('cosmetics', ['any_in' => ['input' => 'activities', 'values' => ['cosmetics']]]),
            $this->filing('hosting', ['any_in' => ['input' => 'activities', 'values' => ['hosting']]]),
        ]);
        $record = fn (string $code): int => $this->ask('POST', 'activities', [
            'kind' => LegalFactKey::ACTUAL_ACTIVITY, 'code' => $code, 'effective_from' => '2026-02-01',
        ])->assertCreated()->json('data.id');
        $applies = fn (): array => collect($this->ask('GET', 'activities')->json('data.requirements'))->pluck('applicability', 'title')->sortKeys()->all();

        $cosmetics = $record('cosmetics');
        self::assertSame(['cosmetics' => 'unknown', 'hosting' => 'unknown'], $applies());

        $this->ask('POST', "activities/{$cosmetics}/confirmation", ['checked_against' => 'Licence SYN-46'])->assertOk();
        // What is on record is not known to be the whole of it, so nobody is told that hosting is no.
        self::assertSame(['cosmetics' => 'yes', 'hosting' => 'unknown'], $applies());

        // One that nobody has checked leaves in doubt what hangs on it, until the entity's own page
        // checks it, and nothing that a checked one had settled.
        $hosting = $record('hosting');
        self::assertSame(['cosmetics' => 'yes', 'hosting' => 'unknown'], $applies());

        $this->ask('POST', "facts/{$hosting}/verify")->assertOk();
        self::assertSame(['cosmetics' => 'yes', 'hosting' => 'yes'], $applies());

        $this->ask('POST', "activities/{$hosting}/end", ['last_day' => '2026-12-31'])->assertOk();

        $changes = LegalEntityChange::query()->withoutLegalEntityScope()->orderBy('id')->get();
        self::assertSame(['recorded', 'verified', 'recorded', 'verified', 'ended'], $changes->pluck('action')->all());
        self::assertSame([], $changes->whereNull('evaluated_at')->modelKeys(), 'a change was left unanswered');
    }

    #[Test]
    public function what_is_recorded_twice_or_by_a_name_no_rule_knows_is_refused_with_its_reason(): void
    {
        $save = fn (array $more): TestResponse => $this->ask('POST', 'activities', [
            'kind' => LegalFactKey::ACTUAL_ACTIVITY, 'code' => 'cosmetics', 'effective_from' => '2026-02-01', ...$more,
        ]);

        $save(['code' => 'beauty_products'])->assertUnprocessable()->assertJsonValidationErrorFor('code');
        self::assertSame(['choose_an_activity_from_the_list'], $save(['code' => null, 'label' => 'Beauty products'])->assertUnprocessable()->json('problems'));

        $save([])->assertCreated();
        $refused = $save([])->assertUnprocessable();
        self::assertSame(['it_is_already_on_record_for_that_date'], $refused->json('problems'));
        self::assertNotSame($refused->json('details.0.en'), $refused->json('details.0.ar'));

        // The licence for the same activity is another fact, and so is a second country.
        $save(['kind' => LegalFactKey::LICENSED_ACTIVITY])->assertCreated();
        $save(['kind' => LegalFactKey::MARKET, 'country' => 'SA'])->assertCreated();
        $save(['kind' => LegalFactKey::MARKET, 'country' => 'QA'])->assertCreated();
        self::assertSame(['something_required_is_missing:country'], $save(['kind' => LegalFactKey::MARKET])->assertUnprocessable()->json('problems'));

        // A region nobody has put on the register is refused in words, and by the box it was typed in.
        $nowhere = $save(['kind' => LegalFactKey::MARKET, 'country' => 'KW', 'jurisdiction_code' => 'KW-ZZ'])->assertUnprocessable();
        self::assertSame(['the_region_is_not_on_the_register'], $nowhere->json('problems'));
        self::assertStringContainsString('not on the register of places', $nowhere->json('details.0.en'));

        // One that is on it, in another country than the one given.
        Jurisdiction::query()->create([
            'code' => 'SA-01', 'level' => 'emirate', 'country_code' => 'SA', 'name' => 'Example region', 'name_ar' => 'منطقة مثال',
        ]);
        $elsewhere = $save(['kind' => LegalFactKey::MARKET, 'country' => 'KW', 'jurisdiction_code' => 'SA-01'])->assertUnprocessable();
        self::assertSame(['not_in_that_country:jurisdiction_code'], $elsewhere->json('problems'));
        self::assertSame(['not_in_that_country:jurisdiction_code'], $elsewhere->json('details.*.code'));
        self::assertNotSame($elsewhere->json('details.0.en'), $elsewhere->json('details.0.ar'));
    }

    #[Test]
    public function what_a_model_proposed_becomes_a_fact_only_when_a_person_confirms_it(): void
    {
        $proposal = $this->fact(LegalFactKey::LICENSED_ACTIVITY, ['label' => 'Cosmetics', 'code' => 'cosmetics'], provenance: LegalFactKey::AI_PROPOSED);
        $proposal->forceFill(['confidence' => '0.9100', 'source_note' => 'Read by a model'])->save();

        self::assertSame(BusinessScope::NOT_CONFIRMED, $this->ask('GET', 'activities')->json('data.activities.0.standing'));

        $kept = $this->ask('POST', "activities/{$proposal->id}/confirmation", ['checked_against' => 'Licence SYN-45'])->assertOk()->json('data');

        self::assertNotSame((int) $proposal->id, $kept['id']);
        self::assertSame([LegalFactKey::AI_PROPOSED, $kept['id']], [$proposal->fresh()->provenance, (int) $proposal->fresh()->superseded_by_id]);

        $after = $this->ask('GET', 'activities')->json('data.activities');
        self::assertCount(1, $after);
        self::assertSame([BusinessScope::LICENSED_ONLY, [$kept['id']]], [$after[0]['standing'], array_column($after[0]['licensed'], 'id')]);
    }

    #[Test]
    public function only_somebody_who_may_manage_the_entity_changes_what_it_does(): void
    {
        $fact = $this->does('cosmetics');
        $reader = $this->userWith([Permissions::LEGAL_VIEW]);
        UserLegalEntityAccess::query()->create(['user_id' => $reader->id, 'legal_entity_id' => $this->entity()->id]);
        $path = "entities/{$this->entity()->id}/activities";

        $this->asked('GET', $path, as: $reader)->assertOk();
        $this->asked('POST', $path, ['kind' => LegalFactKey::MARKET, 'country' => 'SA', 'effective_from' => '2026-01-01'], $reader)->assertForbidden();
        $this->asked('POST', "{$path}/{$fact->id}/confirmation", ['checked_against' => 'x'], $reader)->assertForbidden();
        $this->asked('POST', "{$path}/{$fact->id}/end", ['last_day' => '2026-12-01'], $reader)->assertForbidden();

        // Holding the permission reaches the entities one was given, and only facts of this kind.
        $elsewhere = $this->secondEntity();
        $theirs = LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $elsewhere->id, 'fact_key' => LegalFactKey::MARKET, 'value' => ['country' => 'SA'],
            'provenance' => LegalFactKey::ASSERTED, 'effective_from' => '2026-01-01', 'recorded_at' => now(),
        ]);
        $staff = $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 4]);

        foreach ([$theirs, $staff] as $other) {
            $this->ask('POST', "activities/{$other->id}/end", ['last_day' => '2026-12-01'])->assertNotFound();
            self::assertNull(LegalEntityFact::query()->withoutLegalEntityScope()->find($other->id)?->effective_to);
        }

        $this->asked('POST', "entities/{$elsewhere->id}/activities", ['kind' => LegalFactKey::MARKET, 'country' => 'SA', 'effective_from' => '2026-01-01'])->assertNotFound();
    }

    /** @param  array<string, mixed>  $body */
    private function ask(string $method, string $path, array $body = []): TestResponse
    {
        return $this->asked($method, "entities/{$this->entity()->id}/{$path}", $body);
    }

    /** @param  array<string, mixed>  $body */
    private function asked(string $method, string $path, array $body = [], ?User $as = null): TestResponse
    {
        $this->travelTo($this->asOf()->setTime(9, 0));
        $this->app['auth']->forgetGuards();

        return $this->actingAs($as ?? $this->manager(), 'sanctum')->json($method, '/api/v1/legal/'.$path, $body);
    }

    private function manager(): User
    {
        if ($this->manager === null) {
            $this->curator();
            $this->manager = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES]);
            UserLegalEntityAccess::query()->create(['user_id' => $this->manager->id, 'legal_entity_id' => $this->entity()->id]);
        }

        return $this->manager;
    }

    private function scan(): void
    {
        $this->resolveForCurator();
        $this->engine()->evaluateEntity($this->entity(), $this->asOf());
    }

    private function does(string $code): LegalEntityFact
    {
        return $this->fact(LegalFactKey::ACTUAL_ACTIVITY, ['label' => $code, 'code' => $code], provenance: LegalFactKey::VERIFIED);
    }

    /**
     * @param  array<string, mixed>  $expression
     * @return array<string, mixed>
     */
    private function filing(string $key, array $expression): array
    {
        return ['expression' => $expression, 'ruleOverrides' => ['key' => 'filing.'.$key, 'title' => $key]];
    }
}
