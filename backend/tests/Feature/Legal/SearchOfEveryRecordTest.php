<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Business\GlobalSearch;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\LegalRegistrationKind;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\Task;
use App\Models\User;
use App\Providers\Legal\FindingsInSearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\LinksALegalEntity;
use Tests\TestCase;

/**
 * The one search over every kind of record that has a page: who finds which, and what comes first.
 *
 * Two companies have one of each, all called the same, so a kind that forgets whose it is answers two
 * where a reader of one company may be told of one.
 */
final class SearchOfEveryRecordTest extends TestCase
{
    use EngagesAnAdviser;
    use LinksALegalEntity;
    use RefreshDatabase;

    private const PERIOD = 'March 2026';

    /** Found by the period they are of, because they have no other name. */
    private const OF_A_PERIOD = ['legal_closing', 'legal_audit_period', 'legal_executive_review'];

    private Company $first;

    private Company $second;

    private LegalEntity $mine;

    private LegalEntity $theirs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [, $this->first, $this->second] = $this->seedCompanies();
        $this->mine = $this->legalEntity($this->first, ['name' => 'Northern Example']);
        $this->theirs = $this->legalEntity($this->second, ['name' => 'Southern Example']);
    }

    #[Test]
    public function each_kind_is_found_by_whoever_reaches_it_and_nobody_is_told_of_anybody_elses(): void
    {
        $mine = $this->everythingOf($this->mine, $this->first);
        $theirs = $this->everythingOf($this->theirs, $this->second);
        $reader = $this->userWithEverything([$this->first->id]);
        $owner = $this->userWith([], [], true);

        foreach ($mine as $kind => $id) {
            $words = in_array($kind, self::OF_A_PERIOD, true) ? self::PERIOD : 'falcon';

            self::assertSame([1, [$id]], $this->told($reader, $words, $kind), $kind.' for somebody who holds one of the two companies');
            self::assertEqualsCanonicalizing([$id, $theirs[$kind]], $this->told($owner, $words, $kind)[1], $kind.' for somebody who holds both');
        }

        // Taken away, and nothing of it is left.
        $reader->companies()->sync([$this->second->id]);
        self::assertSame([1, [$theirs['legal_agreement']]], $this->told($reader->fresh(), 'falcon', 'legal_agreement'));
    }

    #[Test]
    public function what_the_law_says_is_found_in_either_language_and_what_was_invented_for_practice_is_not(): void
    {
        $law = $this->theLaw();
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [$this->first->id]);

        foreach ($law as $kind => $id) {
            self::assertSame([1, [$id]], $this->told($reader, 'falcon', $kind), $kind);
            self::assertSame([1, [$id]], $this->told($reader, 'الصقر', $kind), $kind.' by its Arabic name');
        }

        DB::table('country_packs')->update(['test_only' => true]);
        self::assertSame([0, []], $this->told($reader, 'falcon', 'legal_rule'));
        self::assertSame([0, []], $this->told($reader, 'falcon', 'legal_pack'));
    }

    /** @return iterable<string, array{0: string, 1: list<string>, 2: bool}> what costs a permission of its own, and whether a reader without it is told that it was not searched */
    public static function whatCostsMore(): iterable
    {
        yield 'who a company is related to, and what was agreed with them' => [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, ['legal_related_party', 'legal_agreement', 'legal_pricing_file'], true];
        yield 'who was let in from outside' => [Permissions::LEGAL_MANAGE_ADVISORS, ['legal_adviser', 'legal_engagement', 'legal_data_room'], false];
        yield 'companies that are read together' => [Permissions::FINANCE_VIEW_CONSOLIDATION, ['consolidation_group'], false];
    }

    /** @param  list<string>  $kinds */
    #[Test]
    #[DataProvider('whatCostsMore')]
    public function a_kind_somebody_may_not_read_is_not_searched_for_them(string $permission, array $kinds, bool $isTold): void
    {
        $this->everythingOf($this->mine, $this->first);
        $answer = $this->look($this->without($permission), 'falcon');

        foreach ($kinds as $kind) {
            self::assertNotContains($kind, $answer['meta']['searched']);
            self::assertNotContains($kind, array_column($answer['data']['groups'], 'type'));
            self::assertSame($isTold, in_array($kind, array_column($answer['meta']['skipped'], 'type'), true), $kind);
            self::assertSame(1, $this->told($this->userWithEverything([$this->first->id]), 'falcon', $kind)[0], 'the premise: it is there to be found');
        }
    }

    /** An area is a page, found by its name before any record, and one with a permission of its own by whoever holds it. */
    #[Test]
    public function an_area_is_found_by_either_of_its_names_by_whoever_may_open_it(): void
    {
        $named = fn (User $reader, string $words): array => array_column($this->look($reader, $words)['data']['pages'], 'to');
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [$this->first->id]);
        $permits = '/legal/controls/licences_permits';
        $screening = '/legal/controls/sanctions_screening';

        self::assertContains($permits, $named($reader, 'licences and'));
        self::assertContains($permits, $named($reader, 'الرخص'));
        self::assertSame([], $named($reader, 'sanctions scr'));
        self::assertSame([$screening], $named($this->userWithEverything([$this->first->id]), 'sanctions scr'));
        self::assertSame([], $named($this->userWith([Permissions::SALES_VIEW], [$this->first->id]), 'licences and'), 'somebody without the legal centre');
    }

    /** Within a kind that is open, the words that cost more are left out of the hits and of the count. */
    #[Test]
    public function words_that_cost_more_are_not_found_within_a_kind_that_is_open(): void
    {
        $of = ['legal_entity_id' => $this->mine->id, 'created_at' => now(), 'updated_at' => now()];
        $this->everythingOf($this->mine, $this->first);
        $everything = $this->userWithEverything([$this->first->id]);
        $noParties = $this->without(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);

        // What a recall was called, and not its number.
        DB::table('product_recalls')->update(['title' => 'Harrier incident']);
        self::assertSame([1, 0], [$this->told($everything, 'harrier', 'legal_recall')[0], $this->told($noParties, 'harrier', 'legal_recall')[0]]);
        self::assertSame(1, $this->told($noParties, 'falcon', 'legal_recall')[0]);
        self::assertStringNotContainsStringIgnoringCase('harrier', (string) json_encode($this->look($noParties, 'falcon')));

        // Work that says in its title whom it is about.
        DB::table('tasks')->insert($of + ['kind' => Task::CORRESPONDENCE_ACTION, 'scope_kind' => 'legal_entity', 'title' => 'Harrier to be looked at']);
        self::assertSame([1, 0], [$this->told($everything, 'harrier', 'legal_task')[0], $this->told($noParties, 'harrier', 'legal_task')[0]]);

        // A register whose own page is closed to them, on a kind that is open.
        DB::table('compliance_records')->insert($of + ['module_key' => 'banking_kyc', 'kind' => 'bank_account', 'label' => 'Harrier Bank']);
        self::assertSame([1, 0], [$this->told($everything, 'harrier', 'legal_register_entry')[0], $this->told($noParties, 'harrier', 'legal_register_entry')[0]]);

        // A contract somebody is writing is called after whom it is with. The template it came from is not.
        $template = (int) DB::table('legal_contract_texts')->where('legal_entity_id', $this->mine->id)->value('id');
        $words = DB::table('legal_contract_text_versions')->insertGetId([
            'legal_entity_id' => $this->mine->id, 'legal_contract_text_id' => $template, 'version' => 1, 'how' => 'written',
            'clauses' => json_encode([['key' => 'c1', 'heading' => 'Subject', 'text' => 'Invented words']]), 'filled' => '[]', 'text_sha256' => str_repeat('a', 64), 'written_at' => now(),
        ]);
        DB::table('legal_contract_texts')->insert($of + ['kind' => 'draft', 'contract_type' => 'supply', 'language' => 'en', 'title' => 'Harrier supply', 'title_ar' => 'توريد الباز', 'template_version_id' => $words]);
        self::assertSame([1, 0], [$this->told($everything, 'harrier', 'legal_contract_text')[0], $this->told($noParties, 'harrier', 'legal_contract_text')[0]]);
        self::assertSame(1, $this->told($noParties, 'falcon', 'legal_contract_text')[0]);

        // A tax number, and a finding of a check over figures somebody may not see.
        self::assertSame([1, 0], [$this->told($everything, 'falcon', 'legal_registration')[0], $this->told($this->without(Permissions::TAX_VIEW_REGISTRATIONS), 'falcon', 'legal_registration')[0]]);
        self::assertSame([1, 0], [$this->told($everything, 'falcon', 'legal_finding')[0], $this->told($this->without(Permissions::FINANCE_VIEW), 'falcon', 'legal_finding')[0]]);
    }

    /** One of the owner's own companies is a name like any other, and it is not everybody's to know. */
    #[Test]
    public function a_company_of_the_owners_own_that_a_reader_does_not_hold_is_not_found_as_a_related_party(): void
    {
        $this->party($this->mine, 'Falcon Twin', $this->theirs);
        $file = $this->pricingFile($this->mine, $this->party($this->mine, 'Falcon Sibling', $this->theirs));

        self::assertSame(2, $this->told($this->userWith([], [], true), 'falcon', 'legal_related_party')[0]);
        self::assertSame([1, [$file]], $this->told($this->userWith([], [], true), 'sibling', 'legal_pricing_file'));

        $reader = $this->userWithEverything([$this->first->id]);
        self::assertSame(0, $this->told($reader, 'falcon', 'legal_related_party')[0]);
        self::assertSame(0, $this->told($reader, 'sibling', 'legal_pricing_file')[0]);

        // Nor by what somebody called an agreement with it, which named it.
        $party = $this->party($this->mine, 'A company of ours', $this->theirs);
        $agreement = DB::table('intercompany_arrangements')->insertGetId([
            'legal_entity_id' => $this->mine->id, 'related_party_id' => $party, 'kind' => 'shared_expense', 'allocation_basis' => 'headcount', 'our_side' => 'provider',
            'title' => 'Rent shared with Harrier', 'currency_code' => 'KWD', 'effective_from' => '2026-01-01', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $about = $this->pricingFile($this->mine, $party, $agreement);

        foreach (['legal_agreement' => $agreement, 'legal_pricing_file' => $about] as $kind => $id) {
            self::assertSame([1, [$id]], $this->told($this->userWith([], [], true), 'harrier', $kind), $kind);
            self::assertSame([0, []], $this->told($reader, 'harrier', $kind), $kind);
        }
    }

    #[Test]
    public function a_scenario_is_its_makers_until_it_is_shared(): void
    {
        $made = DB::table('what_if_scenarios')->insertGetId($this->scenario($this->mine, $this->userWithEverything([$this->first->id]), false));
        $reader = $this->userWithEverything([$this->first->id]);
        self::assertSame(0, $this->told($reader, 'falcon', 'legal_scenario')[0]);

        DB::table('what_if_scenarios')->where('id', $made)->update(['shared' => true]);
        self::assertSame([1, [$made]], $this->told($reader, 'falcon', 'legal_scenario'));
    }

    #[Test]
    public function a_duty_somebody_recorded_by_hand_is_found_by_the_name_they_gave_it(): void
    {
        $duty = $this->dutyOf($this->mine, ['manual_title' => 'Renew the falconry permit', 'manual_title_ar' => 'تجديد تصريح الصقارة']);
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [$this->first->id]);

        self::assertSame([1, [(int) $duty->id]], $this->told($reader, 'falconry', 'legal_obligation'));
        self::assertSame([1, [(int) $duty->id]], $this->told($reader, 'الصقارة', 'legal_obligation'));
        self::assertSame(0, $this->told($this->userWith([Permissions::LEGAL_VIEW], [$this->second->id]), 'falconry', 'legal_obligation')[0]);
    }

    #[Test]
    public function what_is_called_by_the_words_comes_before_what_only_holds_them(): void
    {
        foreach (['Lease' => 'FALCON-9', 'Old falcon lease' => null, 'Falcon lease' => null, 'Falcon' => null] as $title => $reference) {
            LegalDocument::query()->withoutLegalEntityScope()->create([
                'legal_entity_id' => $this->mine->id, 'classification' => 'commercial_licence', 'title' => $title, 'title_ar' => 'وثيقة', 'reference' => $reference, 'state' => LegalDocument::ACTIVE,
            ]);
        }

        $this->placeCalled('XF', 'Falconia');
        $groups = $this->look($this->userWith([Permissions::LEGAL_VIEW], [$this->first->id]), 'falcon')['data']['groups'];

        self::assertSame(['Falcon', 'Falcon lease', 'Old falcon lease', 'Lease'], array_column(collect($groups)->firstWhere('type', 'legal_document')['results'], 'title'));
        // Places stand before documents where neither is called exactly this.
        self::assertSame(['legal_document', 'legal_place'], array_column($groups, 'type'));
        self::assertSame([], array_filter($groups, static fn (array $group): bool => array_diff(array_keys($group), ['type', 'route', 'total', 'results']) !== []));
    }

    #[Test]
    public function nothing_is_asked_of_a_kind_the_reader_may_not_open(): void
    {
        $asked = [];
        DB::listen(static function ($query) use (&$asked): void {
            $asked[] = $query->sql;
        });
        $this->look($this->userWith([Permissions::LEGAL_VIEW], [$this->first->id]), 'falcon');

        foreach (['legal_data_rooms', 'related_parties', 'legal_cases', 'legal_risks', 'consolidation_groups', 'invoices', 'partners'] as $table) {
            self::assertSame([], array_filter($asked, static fn (string $sql): bool => preg_match('/from "'.$table.'"/', $sql) === 1), $table);
        }

        self::assertNotSame([], array_filter($asked, static fn (string $sql): bool => str_contains($sql, 'from "legal_documents"')), 'the premise: it did search');
    }

    /** The findings of the books are handed to the search by another part of the program, and are among its kinds. */
    #[Test]
    public function every_kind_leads_to_a_page_under_the_address_it_names(): void
    {
        $this->everythingOf($this->mine, $this->first);
        $this->theLaw();
        $reader = $this->userWithEverything([$this->first->id]);
        self::assertArrayHasKey('legal_finding', app(FindingsInSearch::class)->definitions($reader));
        $led = [];

        foreach (['falcon', self::PERIOD] as $words) {
            foreach ($this->look($reader, $words)['data']['groups'] as $group) {
                foreach ($group['results'] as $hit) {
                    if (str_starts_with($group['type'], 'legal_')) {
                        self::assertStringStartsWith('/legal/', (string) $hit['to'], $group['type']);
                        self::assertNotSame('', $hit['title'], $group['type']);
                        $led[$group['type']] = true;
                    }
                }
            }
        }

        $kinds = array_diff(app(GlobalSearch::class)->within('legal', $reader, 'zz')['searched'], ['legal_entity', 'legal_obligation', 'legal_filing', 'legal_document', 'legal_governance_act', 'legal_correspondence', 'legal_case', 'legal_risk']);
        self::assertEqualsCanonicalizing(array_values($kinds), array_keys($led), 'a kind that is added needs a record here');
    }

    // ------------------------------------------------------------------ the records

    /**
     * One of every kind that is somebody's, called the same whoever's it is.
     *
     * @return array<string, int>
     */
    private function everythingOf(LegalEntity $entity, Company $company): array
    {
        $of = ['legal_entity_id' => $entity->id, 'created_at' => now(), 'updated_at' => now()];
        $books = ['company_id' => $company->id, 'created_at' => now(), 'updated_at' => now()];
        $digest = str_repeat('a', 64);
        $made = static fn (string $table, array $row): int => DB::table($table)->insertGetId($row);
        $party = $this->party($entity, 'Falcon Affiliate');
        $product = $made('products', $books + ['odoo_connection_id' => $company->odoo_connection_id, 'odoo_id' => 70_000 + $entity->id, 'name' => 'Falcon Lens']);
        $ofTheProduct = $of + ['company_id' => $company->id, 'product_id' => $product];
        $method = $made('books_audit_methods', [
            'check_key' => 'entries_balance', 'digest' => hash('sha256', 'fixture'.$entity->id), 'title' => 'Falcon check', 'title_ar' => 'فحص الصقر', 'method' => 'Fixture', 'method_ar' => 'تجربة',
            'remediation' => 'Fixture', 'remediation_ar' => 'تجربة', 'severity' => 'notable', 'confidence' => 'warning',
        ]);
        $policy = $made('legal_guardrail_policies', $of + ['scope_kind' => 'legal_entity']);
        DB::table('legal_guardrail_policy_versions')->insert([
            'legal_guardrail_policy_id' => $policy, 'version_number' => 1, 'title' => 'Falcon policy', 'title_ar' => 'سياسة الصقر', 'rationale' => 'Fixture',
            'on_outage' => 'proceed', 'on_stale_rule' => 'proceed', 'on_integration_unavailable' => 'proceed', 'on_missing_evidence' => 'proceed',
            'definition_version' => 1, 'definition_digest' => $digest, 'proposed_at' => now(),
        ]);
        $group = $made('consolidation_groups', $books + ['name' => 'Falcon Group']);
        DB::table('consolidation_group_companies')->insert($books + ['consolidation_group_id' => $group]);
        $adviser = $this->adviserFromOutside(name: 'Falcon Adviser');
        $agreement = $made('intercompany_arrangements', $of + [
            'kind' => 'shared_expense', 'allocation_basis' => 'headcount', 'our_side' => 'provider', 'title' => 'Falcon services', 'currency_code' => 'KWD', 'effective_from' => '2026-01-01', 'related_party_id' => $party,
        ]);

        return [
            'consolidation_group' => $group,
            'legal_register_entry' => $made('compliance_records', $of + ['module_key' => 'insurance', 'kind' => 'policy', 'label' => 'Falcon cover']),
            'legal_requirement' => $made('compliance_requirements', $of + ['module_key' => 'insurance', 'source_class' => 'guidance', 'title' => 'Falcon guidance', 'issuer' => 'A fixture body', 'is_binding' => false]),
            'legal_contract_text' => $made('legal_contract_texts', $of + ['kind' => 'template', 'contract_type' => 'supply', 'language' => 'en', 'title' => 'Falcon supply', 'title_ar' => 'توريد الصقر']),
            'legal_registration' => $made('legal_entity_registrations', $of + ['kind' => LegalRegistrationKind::TAXES[0], 'number' => 'FALCON-'.$entity->id, 'jurisdiction_id' => $this->nowhere()->id]),
            'legal_product_file' => $made('product_compliance_profiles', $ofTheProduct + ['jurisdiction_id' => $this->nowhere()->id, 'role' => 'importer']),
            'legal_recall' => $made('product_recalls', $ofTheProduct + ['reference' => 'RC-'.$entity->id, 'kind' => 'recall', 'title' => 'Falcon recall', 'reason' => 'Fixture', 'opened_at' => now()]),
            'legal_harm_report' => $made('product_adverse_events', $ofTheProduct + ['reference' => 'AE-'.$entity->id, 'reported_on' => '2026-01-01', 'source' => 'consumer', 'severity' => 'not_known']),
            'legal_related_party' => $party,
            'legal_agreement' => $agreement,
            'legal_pricing_file' => $this->pricingFile($entity, $party, $agreement),
            'legal_study' => $made('expansion_studies', $of + ['title' => 'Falcon market', 'title_ar' => 'سوق الصقر', 'definition_version' => 1, 'reporting_currency' => 'KWD', 'jurisdiction_ids' => '[1,2]', 'recorded_at' => now()]),
            'legal_scenario' => $made('what_if_scenarios', $this->scenario($entity, $this->userWith([]), true)),
            'legal_task' => $made('tasks', $of + ['kind' => 'general', 'scope_kind' => 'legal_entity', 'title' => 'Falcon follow up']),
            'legal_closing' => $made('legal_closing_periods', $books + ['scope' => 'month', 'period_start' => '2026-03-01', 'period_end' => '2026-03-31', 'label' => '2026-03', 'opened_at' => now()]),
            'legal_audit_period' => $made('legal_audit_runs', $of + ['scope_from' => '2026-03-01', 'scope_to' => '2026-03-31', 'requested_to' => '2026-03-31', 'period_frequency' => 'month', 'opened_at' => now()]),
            'legal_executive_review' => $made('legal_executive_runs', $of + ['slot' => 'month:2026-03', 'cause' => 'schedule', 'period_from' => '2026-03-01', 'period_to' => '2026-03-31', 'days_ahead' => 90]),
            'legal_adviser' => (int) $adviser->id,
            'legal_engagement' => (int) $this->engage($adviser, $entity)->id,
            'legal_data_room' => $made('legal_data_rooms', $of + ['name' => 'Falcon papers', 'recipient' => 'Cobble Bank', 'purpose' => 'To consider a loan', 'opens_at' => now(), 'closes_at' => now()->addWeek()]),
            'legal_guardrail_policy' => $policy,
            'legal_finding' => $made('books_audit_findings', $books + [
                'books_audit_method_id' => $method, 'check_key' => 'entries_balance', 'fingerprint' => $digest, 'kind' => 'fixture', 'reference' => 'MISC/2026/1',
                'starts_on' => '2026-01-01', 'ends_on' => '2026-01-31', 'evidence' => '{}', 'first_seen_at' => now(), 'last_seen_at' => now(),
            ]),
        ];
    }

    /** @return array<string, int> what is nobody's in particular, in both languages. The place, the texts and the forms are invented. */
    private function theLaw(): array
    {
        $said = ['created_at' => now(), 'updated_at' => now()];
        $named = ['title' => 'Falcon law', 'title_ar' => 'قانون الصقر'];
        $made = static fn (string $table, array $row): int => DB::table($table)->insertGetId($row + $said);
        $place = $this->placeCalled('XF', 'Falconia');
        $authority = $made('legal_authorities', ['jurisdiction_id' => $place->id, 'code' => 'FX', 'kind' => 'tax', 'name' => 'Fixture office']);
        $pack = $made('country_packs', $named + ['jurisdiction_id' => $place->id, 'topic' => 'value_added_tax', 'code' => 'XF.vat']);
        $source = $made('legal_sources', ['country_code' => 'XF', 'jurisdiction_id' => $place->id, 'kind' => 'official_gazette', 'name' => 'Falcon gazette', 'name_ar' => 'جريدة الصقر', 'original_language' => 'ar', 'trust_tier' => 'official']);
        $text = static fn (string $words): int => DB::table('legal_source_texts')->insertGetId([
            'legal_source_id' => $source, 'came_from' => 'typed', 'obtained_at' => now(), 'bytes' => 1, 'state' => 'read', 'body' => $words,
            'file_digest' => hash('sha256', $words), 'body_digest' => hash('sha256', $words), 'normalised_digest' => hash('sha256', $words),
        ]);
        $form = $named + ['jurisdiction_id' => $place->id, 'authority_id' => $authority, 'version' => '1', 'published_at' => 'https://example.test/form', 'effective_from' => '2026-01-01', 'status' => 'draft'];
        $treaty = $made('tax_treaties', $named + ['code' => 'XF-XG']);
        DB::table('tax_treaty_parties')->insert([['tax_treaty_id' => $treaty, 'jurisdiction_id' => $place->id], ['tax_treaty_id' => $treaty, 'jurisdiction_id' => $this->nowhere()->id]]);

        $formId = $made('legal_form_definitions', $form + ['code' => 'XF-1', 'fields' => '[]']);

        return [
            'legal_place' => (int) $place->id,
            'legal_pack' => $pack,
            'legal_rule' => $made('legal_rules', $named + ['country_pack_id' => $pack, 'key' => 'falcon.rule', 'kind' => 'filing_requirement']),
            'legal_source' => $source,
            'legal_source_change' => $made('legal_source_changes', ['legal_source_id' => $source, 'detected_at' => now(), 'found_by' => 'typed', 'before_text_id' => $text('1'), 'after_text_id' => $text('2'), 'after_digest' => str_repeat('a', 64), 'comparison' => '{}']),
            'legal_treaty' => $treaty,
            'legal_form' => $formId,
            'legal_layout' => $made('legal_form_layouts', $form + ['form_definition_id' => $formId, 'code' => 'XF-L', 'kind' => 'fixed', 'settings' => '{}', 'places' => '[]']),
            'legal_taxonomy' => $made('legal_taxonomies', $form + ['code' => 'XF-T', 'entry_point' => 'https://example.test/entry']),
        ];
    }

    private function party(LegalEntity $entity, string $name, ?LegalEntity $isOurs = null): int
    {
        return DB::table('related_parties')->insertGetId([
            'legal_entity_id' => $entity->id, 'name' => $name, 'basis' => 'common_ownership', 'provenance' => LegalFactKey::ASSERTED, 'effective_from' => '2026-01-01',
            'counterparty_legal_entity_id' => $isOurs?->id, 'recorded_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function pricingFile(LegalEntity $entity, int $party, ?int $agreement = null): int
    {
        return DB::table('transfer_pricing_workpapers')->insertGetId([
            'legal_entity_id' => $entity->id, 'related_party_id' => $party, 'intercompany_arrangement_id' => $agreement, 'category' => 'services', 'period_from' => '2026-01-01', 'period_to' => '2026-12-31',
            'tested_transactions' => '[]', 'rule_version_ids' => '[]', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function scenario(LegalEntity $entity, User $maker, bool $isShared): array
    {
        return [
            'legal_entity_id' => $entity->id, 'user_id' => $maker->id, 'name' => 'Falcon plan '.Str::random(6), 'shared' => $isShared, 'definition' => '{}',
            'legal_scenario_type' => 'growth', 'legal_definition' => '{}', 'legal_definition_version' => 1, 'created_at' => now(), 'updated_at' => now(),
        ];
    }

    private function placeCalled(string $code, string $name): Jurisdiction
    {
        return Jurisdiction::query()->create([
            'code' => $code, 'level' => 'country', 'country_code' => $code, 'name' => $name, 'name_ar' => 'بلاد الصقر', 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    private function nowhere(): Jurisdiction
    {
        return self::aPlaceThatIsNowhere();
    }

    // ------------------------------------------------------------------ asking

    /** Somebody at the first company who may do everything but this. */
    private function without(string $permission): User
    {
        return $this->userWith(array_values(array_diff(array_keys(Permissions::catalogue()), [$permission])), [$this->first->id]);
    }

    /** @return array{0: int, 1: list<int>} how many of a kind somebody is told of, and which */
    private function told(User $reader, string $words, string $kind): array
    {
        $group = collect($this->look($reader, $words)['data']['groups'])->firstWhere('type', $kind);

        return $group === null ? [0, []] : [$group['total'], array_map(intval(...), array_column($group['results'], 'id'))];
    }

    /** @return array<string, mixed> */
    private function look(User $reader, string $words): array
    {
        $address = '/api/v1/search?q='.urlencode($words);

        return $this->actingAs($reader)->getJson($reader->is_owner ? $this->acrossCompanies($address) : $address)->assertOk()->json();
    }
}
