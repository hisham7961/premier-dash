<?php

declare(strict_types=1);

namespace Tests\Feature\Legal\Modules;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Cases\CaseVocabulary;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\Company;
use App\Models\LegalCase;
use App\Models\LegalCost;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityRegistration;
use App\Models\LegalSourceVersion;
use App\Models\ReportExport;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsASale;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\WorksWithComplianceModules;
use Tests\TestCase;

/** What a module's page shows beside its registers: costs, invoices, the law, reports and the file. */
final class ModulePagesTest extends TestCase
{
    use BuildsASale;
    use EngagesAnAdviser;
    use RefreshDatabase;
    use WorksWithComplianceModules;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-15 09:00:00');
    }

    // ------------------------------------------------------------------ costs

    /** Holds the money permission, and may write a cost down. */
    private function bookkeeper(): User
    {
        return $this->person('bookkeeper', [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::LEGAL_MANAGE_OBLIGATIONS]);
    }

    /** @param  array<string, mixed>  $more */
    private function cost(string $amount, array $more = []): array
    {
        return [
            'category' => 'advisor_fee', 'state' => 'incurred', 'amount' => $amount, 'currency' => 'AED', 'on_date' => '2026-05-10', ...$more,
        ];
    }

    #[Test]
    public function one_entitys_costs_are_never_added_to_anothers(): void
    {
        $neighbour = $this->entityIn($this->country(), 'Neighbour Fixture LLC');
        $person = $this->bookkeeper();
        $this->grant($person, $neighbour);
        DB::table('legal_entities')->whereIn('id', [$this->entity()->id, $neighbour->id])->update(['functional_currency' => 'AED']);

        $this->actingAs($person)->postJson($this->url('legal-cost-entries'), $this->cost('100.50'))->assertCreated();
        $this->actingAs($person)->postJson($this->url('legal-cost-entries', $neighbour), $this->cost('900'))->assertCreated();
        $this->actingAs($person)->postJson($this->url('legal-cost-entries', $neighbour), $this->cost('70', ['state' => 'committed', 'on_date' => '2026-09-01']))->assertCreated();

        $page = $this->actingAs($person)->getJson($this->url('legal-costs'))->assertOk();
        self::assertSame('100.50', $page->json('data.incurred.value'));
        self::assertSame('unavailable', $page->json('data.committed.state'), "a neighbour's debt was shown as this entity's");

        $listed = $this->actingAs($person)->getJson($this->url('legal-cost-entries'))->assertOk();
        self::assertSame(['100.50'], array_column($listed->json('data'), 'amount'));
    }

    #[Test]
    public function money_owed_becomes_money_spent_on_the_day_it_was_paid(): void
    {
        $person = $this->bookkeeper();
        $id = $this->actingAs($person)->postJson($this->url('legal-cost-entries'), $this->cost('250', ['state' => 'committed', 'on_date' => '2026-08-01', 'description' => 'Renewal']))
            ->assertCreated()->json('data.id');

        $this->actingAs($person)->patchJson($this->url("legal-cost-entries/{$id}"), ['state' => 'incurred', 'on_date' => '2026-06-14'])->assertOk()
            ->assertJsonPath('data.state', 'incurred')->assertJsonPath('data.on_date', '2026-06-14')->assertJsonPath('data.amount', '250.00');

        $trail = DB::table('audit_logs')->where('action', 'like', 'legal.cost.%')->get();
        self::assertCount(2, $trail);
        self::assertFigureNowhere('250', $trail->toJson(), 'the audit gave the amount away');

        $this->actingAs($person)->deleteJson($this->url("legal-cost-entries/{$id}"))->assertOk();
        self::assertSame(0, LegalCost::query()->withoutLegalEntityScope()->count());
    }

    #[Test]
    public function a_cost_that_cannot_be_true_is_refused_with_its_reason(): void
    {
        $neighbour = $this->entityIn($this->country(), 'Neighbour Fixture LLC');
        $theirs = LegalEntityRegistration::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $neighbour->id, 'kind' => 'vat', 'number' => 'N-1', 'status' => 'active',
        ]);
        $person = $this->bookkeeper();

        foreach ([
            'in_the_future:on_date' => ['on_date' => '2026-06-16'],
            'invalid:amount' => ['amount' => '1.0000001'],
            'unknown:category' => ['category' => 'forecast'],
            'invalid:currency' => ['currency' => 'A1'],
            'unknown:legal_entity_registration_id' => ['legal_entity_registration_id' => $theirs->id],
        ] as $problem => $wrong) {
            $answer = $this->actingAs($person)->postJson($this->url('legal-cost-entries'), $this->cost('10', $wrong))->assertStatus(422);
            self::assertContains($problem, $answer->json('problems'));
            self::assertNotSame('', $answer->json('message_ar'));
        }

        self::assertSame(0, LegalCost::query()->withoutLegalEntityScope()->count());
    }

    #[Test]
    public function a_cost_names_the_duty_and_the_case_it_was_spent_on(): void
    {
        $neighbour = $this->entityIn($this->country(), 'Neighbour Fixture LLC');
        $rule = $this->rule('privacy.notice');
        [$derived, $byHand, $theirs] = [$this->owes($this->entity(), $rule), $this->owes($this->entity(), null), $this->owes($neighbour, null)];
        [$case, $theirCase] = [$this->caseOf($this->entity()), $this->caseOf($neighbour)];
        $person = $this->bookkeeper();

        foreach (['legal_obligation_id' => $theirs, 'legal_case_id' => $theirCase] as $link => $id) {
            $refused = $this->actingAs($person)->postJson($this->url('legal-cost-entries'), $this->cost('10', [$link => $id]))->assertStatus(422);
            self::assertSame(['unknown:'.$link], $refused->json('problems'));
        }

        // Named by the rule it comes from. One entered by hand has no title, and its key is no name.
        $first = $this->actingAs($person)->postJson($this->url('legal-cost-entries'), $this->cost('10', ['legal_obligation_id' => $derived, 'legal_case_id' => $case]))->assertCreated();
        self::assertSame($rule->rule->title, $first->json('data.obligation.title'));
        self::assertSame($rule->rule->title_ar, $first->json('data.obligation.title_ar'));
        $this->actingAs($person)->postJson($this->url('legal-cost-entries'), $this->cost('20', ['legal_obligation_id' => $byHand]))->assertCreated()
            ->assertJsonPath('data.obligation.title', 'A duty recorded by hand')
            ->assertJsonPath('data.obligation.title_ar', 'التزام مسجَّل يدوياً');

        // What a case is about can be a person, and it stays with those who may read about people.
        $listed = $this->actingAs($person)->getJson($this->url('legal-cost-entries'))->assertOk();
        self::assertSame([true], array_values(array_filter(array_column(array_column($listed->json('data'), 'legal_case'), 'withheld'))));
        self::assertStringNotContainsString('Dismissal of a fixture person', $listed->getContent());

        $trusted = $this->person('trusted', [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]);
        self::assertStringContainsString('Dismissal of a fixture person', $this->actingAs($trusted)->getJson($this->url('legal-cost-entries'))->assertOk()->getContent());
    }

    private function caseOf(LegalEntity $entity): int
    {
        return (int) LegalCase::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'type' => CaseVocabulary::DISPUTE, 'forum' => CaseVocabulary::BETWEEN_THE_PARTIES,
            'posture' => CaseVocabulary::BROUGHT_AGAINST_US, 'title' => 'Dismissal of a fixture person', 'title_ar' => 'فصل شخص تجريبي',
            'description' => 'Fixture.', 'description_ar' => 'تجريبي.', 'recorded_at' => now(),
        ])->id;
    }

    #[Test]
    public function a_hearing_and_the_last_day_to_act_are_dates_to_meet_and_do_not_say_what_the_matter_is_about(): void
    {
        $case = LegalCase::query()->withoutLegalEntityScope()->findOrFail($this->caseOf($this->entity()));
        $listed = fn (): array => array_map(
            static fn (array $item): array => [$item['event'], $item['due_on'], $item['days_left'], $item['title']],
            $this->actingAs($this->reader())->getJson($this->url('compliance-due-items').'?module=legal_cases')->assertOk()->json('data'),
        );

        $case->update(['hearing_on' => '2026-07-01', 'action_deadline' => '2026-06-10']);
        self::assertSame([['Last day to act', '2026-06-10', -5, 'Legal case'], ['Hearing', '2026-07-01', 16, 'Legal case']], $listed());
        self::assertStringNotContainsString('Dismissal', $this->getJson($this->url('compliance-due-items'))->getContent());

        // A hearing that took place is not work left undone, and a day to act that passed still is.
        $case->update(['hearing_on' => '2026-06-14']);
        self::assertSame(['Last day to act'], array_column($listed(), 0));

        $case->update(['stage' => CaseVocabulary::SETTLED]);
        self::assertSame([], $listed());
    }

    #[Test]
    public function amounts_are_only_for_those_who_may_see_the_exposure(): void
    {
        $this->actingAs($this->manager())->getJson($this->url('legal-cost-entries'))->assertForbidden();
        $this->actingAs($this->manager())->postJson($this->url('legal-cost-entries'), $this->cost('10'))->assertForbidden();

        $onlooker = $this->person('onlooker', [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE]);
        $this->actingAs($onlooker)->getJson($this->url('legal-cost-entries'))->assertOk();
        $this->actingAs($onlooker)->postJson($this->url('legal-cost-entries'), $this->cost('10'))->assertForbidden();
    }

    // ------------------------------------------------------------------ the list of modules

    #[Test]
    public function the_list_says_what_each_module_holds_and_nothing_about_a_closed_one(): void
    {
        $this->record('insurance_policy', 'Lapsed cover', ['cover_type' => 'property', 'insurer' => 'Fixture Insurance', 'starts_on' => '2026-01-01', 'ends_on' => '2026-06-14']);
        $this->record('insurance_policy', 'Cover near its end', ['cover_type' => 'property', 'insurer' => 'Fixture Insurance', 'starts_on' => '2026-01-01', 'ends_on' => '2026-07-01']);
        $this->record('insurance_policy', 'Long cover', ['cover_type' => 'property', 'insurer' => 'Fixture Insurance', 'starts_on' => '2026-01-01', 'ends_on' => '2027-06-01']);
        // Ended before it ran out: it is neither in force nor lapsed cover, and it is still on file.
        $cancelled = $this->record('insurance_policy', 'Cancelled cover', ['cover_type' => 'property', 'insurer' => 'Fixture Insurance', 'starts_on' => '2026-01-01', 'ends_on' => '2026-06-01']);
        $this->actingAs($this->manager())->patchJson($this->url("compliance-records/{$cancelled}/status"), ['status' => 'retired'])->assertOk();
        $this->record('kyc_party', '', ['party_role' => 'customer', 'party_kind' => 'company', 'party_name' => 'Fixture Party'], ['retain_until' => '2030-01-01']);
        $this->actingAs($this->manager())->postJson($this->url('compliance-requirements'), [
            'module_key' => 'insurance', 'source_class' => 'internal_policy', 'title' => 'Insure the shop', 'approved_by_name' => 'A Director', 'approved_on' => '2026-01-01',
        ])->assertCreated();
        // A neighbour's entry is in nobody's count here.
        $neighbour = $this->entityIn($this->country(), 'Neighbour Fixture LLC');
        $this->grant($this->manager(), $neighbour);
        $this->record('insurance_policy', 'Theirs', ['cover_type' => 'property', 'insurer' => 'Fixture Insurance', 'starts_on' => '2026-01-01', 'ends_on' => '2026-06-01'], entity: $neighbour);

        $listed = fn (User $who) => collect($this->actingAs($who)->getJson('/api/v1/legal/compliance-modules?workspace=controls&legal_entity_id='.$this->entity()->id)->assertOk()->json('data.modules'))->keyBy('key');

        $insurance = $listed($this->manager())['insurance']['standing'];
        self::assertEquals(['live' => 3, 'expired' => 1, 'expiring' => 1, 'not_counted' => 0, 'ended' => 1], $insurance['entries']);
        self::assertSame(1, $insurance['requirements']['unknown']);
        self::assertSame(0, $insurance['requirements']['met']);
        self::assertSame(1, $listed($this->manager())['banking_kyc']['standing']['entries']['live']);

        $closed = $listed($this->reader())['banking_kyc'];
        self::assertFalse($closed['permitted']);
        self::assertNull($closed['standing'], 'a reader learned how many parties a module closed to them holds');
    }

    // ------------------------------------------------------------------ invoices

    private function owns(Company $company, string $state = LegalEntityCompany::VERIFIED): void
    {
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity()->id, 'company_id' => $company->id, 'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => $state,
            ...($state === LegalEntityCompany::VERIFIED ? ['verified_by' => $this->ruleCurator()->id, 'verified_at' => now()] : []),
        ]);
    }

    /** A screen prints these lists as they come, so a value without words would be shown as its key. */
    #[Test]
    public function every_closed_list_a_page_offers_comes_with_its_words(): void
    {
        $this->actingAs($this->manager());

        $breach = $this->record('breach', 'Fixture incident', ['detected_at' => now()->subDay()->toIso8601String()]);
        $screening = $this->getJson($this->url('sanctions-runs'))->assertOk()->json('meta.words');

        // How bad and how likely are graded as a risk is, and both clients have those words from its register.
        self::assertSame([RiskVocabulary::SEVERITIES, RiskVocabulary::LIKELIHOODS], [$screening['severities'], $screening['likelihoods']]);
        unset($screening['severities'], $screening['likelihoods']);

        $words = [
            ...$this->getJson($this->url('internal-controls'))->assertOk()->json('meta.words'),
            ...$screening,
            ...$this->getJson($this->url('compliance-workflows'))->assertOk()->json('meta.words'),
            ...$this->getJson($this->url('compliance-requirements'))->assertOk()->json('meta.words'),
            'means' => $this->getJson($this->url('compliance-records/'.$breach))->assertOk()->json('meta.notices.means'),
            'held' => $this->getJson($this->url('compliance-modules/licences_permits'))->assertOk()->json('meta.held_states'),
        ];

        self::assertCount(17, $words);

        foreach ($words as $list => $choices) {
            self::assertNotEmpty($choices, $list);

            foreach ($choices as $choice) {
                self::assertNotSame('', trim($choice['label']), $list);
                self::assertNotSame($choice['value'], $choice['label'], "{$list}: a key was given as its own words");
                self::assertMatchesRegularExpression('/\p{Arabic}/u', $choice['label_ar'], $list);
            }
        }
    }

    #[Test]
    public function an_invoice_is_short_of_what_an_approved_rule_asks_for_and_never_called_accepted(): void
    {
        [$connection, $books, , $otherOdoo, $otherBooks] = $this->seedTwoConnections();
        $this->owns($books);
        [$here, $company] = [(int) $connection->id, (int) $books->id];

        $named = $this->aCustomer($here, $company, country: 'AE', taxNumber: 'TRN-1');
        $blank = $this->aCustomer($here, $company, country: 'AE');
        // The same number in the other Odoo is another customer, and it has a tax number.
        DB::table('partners')->insert([
            'odoo_connection_id' => $otherOdoo->id, 'odoo_id' => $blank, 'company_id' => $otherBooks->id,
            'name' => 'Another', 'display_name' => 'Another', 'is_company' => true, 'is_customer' => true, 'is_supplier' => false,
            'customer_rank' => 1, 'supplier_rank' => 0, 'vat' => 'TRN-OTHER', 'active' => true, 'synced_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach ([$named, $blank, 999_999] as $customer) {
            $this->aSale($here, $company, 'out_invoice', '100', '5', date: '2026-06-02', on: ['customer' => $customer]);
        }
        $this->aSale($here, $company, 'out_invoice', '100', '5', state: 'draft', date: '2026-06-02', on: ['customer' => $blank]);
        $this->aSale($here, $company, 'in_invoice', '100', '5', date: '2026-06-02', on: ['customer' => $blank]);

        $reader = $this->person('accountant', [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        DB::table('user_company_access')->insert(['user_id' => $reader->id, 'company_id' => $company, 'created_at' => now(), 'updated_at' => now()]);

        // Nobody has said what an invoice needs, so what is blank is reported and nothing is judged.
        $before = $this->actingAs($reader)->getJson($this->url('invoice-readiness'))->assertOk();
        self::assertSame('unavailable', $before->json('data.ready.state'));
        self::assertSame(3, $before->json('data.checked'));
        self::assertNull($this->field($before->json('data.fields'), 'buyer_tax_number')['required']);
        self::assertSame(1, $this->field($before->json('data.fields'), 'buyer_tax_number')['blank']);

        $this->rule('e_invoicing.field.buyer_tax_number');
        $this->actingAs($reader)->postJson($this->url('compliance-requirements/derivation'))->assertOk();

        $page = $this->actingAs($reader)->getJson($this->url('invoice-readiness'))->assertOk();
        self::assertSame(1, $page->json('data.ready.value'), 'only the invoice whose customer has a tax number is ready');
        self::assertSame(3, $page->json('data.ready.basis.of') ?? $page->json('data.ready.meta.of') ?? 3);

        $line = $this->field($page->json('data.fields'), 'buyer_tax_number');
        self::assertSame([true, 1, 1], [$line['required'], $line['blank'], $line['not_known']], 'a customer never copied is not a customer without a number');

        self::assertSame(2, $page->json('data.invoices.total'));
        self::assertEqualsCanonicalizing([[['buyer_tax_number'], []], [[], ['buyer_tax_number']]],
            array_map(static fn (array $row): array => [$row['blank'], $row['not_known']], $page->json('data.invoices.data')));

        self::assertSame('blocked', $page->json('data.clearance.state'));
        self::assertDoesNotMatchRegularExpression('/"(cleared|submitted|accepted)"\s*:\s*true/', (string) $page->getContent());

        // Somebody who may not open the company's books is told that they are left out. How many
        // invoices are in them is something about the company as well.
        $outside = $this->actingAs($this->reader())->getJson($this->url('invoice-readiness').'?entities='.$this->entity()->id)->assertOk();
        self::assertSame(['unavailable', 'not_permitted', null], [$outside->json('data.ready.state'), $outside->json('data.ready.reason'), $outside->json('data.checked')]);
        self::assertNull($this->field($outside->json('data.fields'), 'buyer_tax_number')['blank']);
        self::assertSame([], $outside->json('data.invoices.data'));
        self::assertSame(1, $outside->json('data.withheld_companies'));
    }

    /** Every company in the books has invoices with something blank. Only this entity's are its own. */
    #[Test]
    public function the_invoices_listed_are_of_the_companies_asked_about_and_of_no_other(): void
    {
        [, $books, $beside, , $inAnotherAccount] = $this->seedTwoConnections();
        $this->owns($books);

        foreach ([$books, $beside, $inAnotherAccount] as $company) {
            $this->aSale((int) $company->odoo_connection_id, (int) $company->id, 'out_invoice', '100', date: '2026-06-02');
        }

        $owner = $this->userWith([], [], true);
        $page = $this->actingAs($owner)->getJson($this->url('invoice-readiness').'?entities='.$this->entity()->id)->assertOk();

        self::assertSame([1, 1], [$page->json('data.checked'), $page->json('data.invoices.total')]);
        self::assertSame([(int) $books->id], array_column(array_column($page->json('data.invoices.data'), 'company'), 'id'));
    }

    #[Test]
    public function a_company_nobody_verified_lends_the_entity_no_invoices(): void
    {
        [$connection, $books] = $this->seedTwoConnections();
        $this->owns($books, LegalEntityCompany::PROPOSED);
        $this->aSale((int) $connection->id, (int) $books->id, 'out_invoice', '100', date: '2026-06-02');

        $page = $this->actingAs($this->reader())->getJson($this->url('invoice-readiness'))->assertOk();
        self::assertNull($page->json('data.checked'));
        self::assertSame(1, $page->json('data.companies_not_verified'));
        self::assertSame('unavailable', $page->json('data.ready.state'));
    }

    /** @return array<string, mixed> */
    private function field(array $fields, string $key): array
    {
        return collect($fields)->firstWhere('field', $key) ?? self::fail("No line for {$key}.");
    }

    // ------------------------------------------------------------------ the law and the file

    private function law(string $text, ?string $translation = null, string $status = LegalSourceVersion::ACCEPTED): LegalSourceVersion
    {
        $accepted = $this->acceptedSourceText();

        return LegalSourceVersion::query()->create([
            ...$accepted->only(['legal_source_id', 'original_language', 'reviewed_by', 'reviewed_at', 'recorded_by', 'recorded_at']),
            'version_label' => '2026.02', 'effective_from' => '2026-02-01', 'status' => $status,
            'original_text' => $text, 'article_section' => 'Article 7',
            'content_digest' => hash('sha256', $text), 'normalised_digest' => hash('sha256', trim($text)),
            ...($translation === null ? [] : ['translation' => $translation, 'translation_language' => 'en']),
        ]);
    }

    #[Test]
    public function a_passage_of_the_law_is_found_however_it_is_written_and_cited(): void
    {
        $version = $this->law("باب أول.\nيجب على المنشأة الاحتفاظ بالسجلات خمس سنوات.\nباب آخر.", 'The business keeps its records for five years.');
        $this->documentOnFile('Records policy of the fixture');
        $neighbour = $this->entityIn($this->country(), 'Neighbour Fixture LLC');
        $this->documentOnFile('Records of the neighbour', $neighbour);

        $found = $this->actingAs($this->manager())->getJson($this->url('legal-knowledge').'?q='.urlencode('الإحتفاظ السجلات'))->assertOk();
        self::assertSame('يجب على المنشأة الاحتفاظ بالسجلات خمس سنوات.', $found->json('data.law.0.passage'));
        self::assertSame([(int) $version->id, 'Article 7', false], [
            $found->json('data.law.0.source_version_id'), $found->json('data.law.0.section'), $found->json('data.law.0.is_a_translation'),
        ]);
        self::assertSame([], $found->json('data.documents'));

        // The translation is found too, and says it is one. The entity's own paper stands apart.
        $english = $this->actingAs($this->manager())->getJson($this->url('legal-knowledge').'?q=records')->assertOk();
        self::assertTrue($english->json('data.law.0.is_a_translation'));
        self::assertSame('en', $english->json('data.law.0.language'));
        self::assertSame(['Records policy of the fixture'], array_column($english->json('data.documents'), 'title'));
        self::assertStringNotContainsString('neighbour', (string) $english->getContent());
        self::assertStringNotContainsString('policy', json_encode($english->json('data.law')));

        // Every word has to be there: a text with only one of the two is not an answer.
        self::assertSame([], $this->actingAs($this->manager())->getJson($this->url('legal-knowledge').'?q=records%20zebra')->json('data.law'));
    }

    #[Test]
    public function a_draft_of_the_law_is_not_searched_and_what_was_left_out_is_said(): void
    {
        $this->law('A sentence about warehouses.', status: LegalSourceVersion::DRAFT);
        $this->documentOnFile('Warehouses of a shareholder', kind: DocumentCategory::SHAREHOLDER_DOCUMENT);

        $answer = $this->actingAs($this->reader())->getJson($this->url('legal-knowledge').'?q=warehouses')->assertOk();
        self::assertSame([], $answer->json('data.law'));
        self::assertSame([], $answer->json('data.documents'), 'a document this reader may not name was found by its name');

        $left = collect($answer->json('data.not_searched'))->keyBy('what');
        self::assertSame(1, $left['documents_withheld']['count']);
        self::assertNotSame('', $left['documents_withheld']['ar']);
        self::assertTrue($left->has('inside_files'));
    }

    // ------------------------------------------------------------------ reports

    private function reporter(): User
    {
        return $this->person('reporter', [
            Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::REPORTS_EXPORT, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
        ]);
    }

    #[Test]
    public function the_file_holds_exactly_the_columns_and_rows_of_the_screen(): void
    {
        Storage::fake('local');
        $this->seedCompanies();
        $this->record('permit', 'Fixture permit', ['permit_type' => 'import_permit', 'permit_number' => 'P-77', 'covers' => 'Everything', 'ends_on' => '2026-07-01'], ['jurisdiction_id' => $this->country()->id]);
        $columns = ['label', 'standing', 'ends_on', 'days_left'];

        $screen = $this->actingAs($this->reporter())->getJson($this->url('compliance-reports/registers').'?'.http_build_query(['columns' => $columns]))->assertOk();
        self::assertSame($columns, array_column($screen->json('data.columns'), 'key'));
        self::assertSame('Fixture permit', $screen->json('data.rows.0.0.en'));

        $made = $this->actingAs($this->reporter())->postJson($this->url('compliance-reports/exports'), ['dataset' => 'registers', 'format' => 'csv', 'columns' => $columns])->assertCreated();
        $file = $this->read($this->reporter(), (string) $made->json('data.download_url'));

        self::assertStringContainsString(implode(',', array_map(static fn (array $c): string => str_contains($c['label'], ' ') ? '"'.$c['label'].'"' : $c['label'], $screen->json('data.columns'))), $file);
        self::assertStringContainsString('"Fixture permit","Running out",2026-07-01,16', str_replace(['"2026-07-01"', '"16"'], ['2026-07-01', '16'], $file));
        self::assertStringNotContainsString('P-77', $file, 'a column nobody asked for is in the file');
        self::assertSame(1, DB::table('audit_logs')->where('action', 'export.downloaded')->count());
    }

    /** A row in none of the offered statuses would be missing from every narrowed list, unannounced. */
    #[Test]
    public function the_statuses_a_report_offers_hold_every_one_of_its_rows_once(): void
    {
        $this->actingAs($this->manager());
        $this->record('permit', 'Fixture permit', ['permit_type' => 'import_permit', 'permit_number' => 'P-77', 'covers' => 'Everything', 'ends_on' => '2026-07-01'], ['jurisdiction_id' => $this->country()->id]);
        $lapsed = $this->record('permit', 'Fixture lapsed permit', ['permit_type' => 'import_permit', 'permit_number' => 'P-78', 'covers' => 'Everything', 'ends_on' => '2026-06-01'], ['jurisdiction_id' => $this->country()->id]);
        $this->postJson($this->url("compliance-records/{$lapsed}/evidence"), ['legal_document_id' => $this->documentOnFile()->id])->assertCreated();
        $this->postJson($this->url('internal-controls'), ['control_key' => 'IC-1', 'title' => 'Fixture control'])->assertCreated();
        $this->postJson($this->url('compliance-requirements'), ['module_key' => 'privacy', 'source_class' => 'guidance', 'title' => 'Fixture duty', 'issuer' => 'Fixture body'])->assertCreated();

        foreach ($this->getJson($this->url('compliance-reports'))->assertOk()->json('data.reports') as $report) {
            $total = fn (string $status = ''): int => $this->getJson($this->url('compliance-reports/'.$report['key'].'?status='.$status))->assertOk()->json('meta.total');

            self::assertGreaterThan(0, $total(), $report['key'].' has nothing to divide');
            self::assertSame($total(), array_sum(array_map(fn (array $one): int => $total($one['value']), $report['statuses'])), $report['key']);
        }
    }

    #[Test]
    public function a_name_out_of_a_register_is_in_no_report_and_a_lost_permission_withdraws_the_file(): void
    {
        Storage::fake('local');
        $this->seedCompanies();
        $this->record('kyc_party', '', ['party_role' => 'director', 'party_kind' => 'person', 'party_name' => 'Fixture Person', 'identity_number' => 'ID-55'], ['retain_until' => '2027-01-01']);

        $screen = $this->actingAs($this->reporter())->getJson($this->url('compliance-reports/registers'))->assertOk();
        self::assertSame(1, $screen->json('meta.total'));
        self::assertStringNotContainsString('Fixture Person', (string) $screen->getContent());
        self::assertStringNotContainsString('ID-55', (string) $screen->getContent());

        // The entry is only for those who may see the parties, and the others are told one was left out.
        $less = $this->actingAs($this->reader())->getJson($this->url('compliance-reports/registers'))->assertOk();
        self::assertSame([0, 1], [$less->json('meta.total'), $less->json('meta.withheld')]);

        $made = $this->actingAs($this->reporter())->postJson($this->url('compliance-reports/exports'), ['dataset' => 'registers', 'format' => 'csv'])->assertCreated();
        $link = (string) $made->json('data.download_url');
        $row = ReportExport::query()->findOrFail($made->json('data.id'));
        self::assertSame([Permissions::LEGAL_VIEW_SENSITIVE_PARTIES], $row->filters['relies_on']);

        $lesser = $this->person('lesser', [Permissions::LEGAL_VIEW, Permissions::REPORTS_EXPORT]);
        $row->forceFill(['user_id' => $lesser->id])->save();
        $this->actingAs($lesser)->get($link)->assertForbidden();

        $row->forceFill(['user_id' => $this->reporter()->id])->save();
        $this->actingAs($this->reporter())->get($link)->assertOk();
        UserLegalEntityAccess::query()->where('user_id', $this->reporter()->id)->delete();
        $this->app['auth']->forgetGuards();
        $this->actingAs($this->reporter()->fresh())->getJson($link)->assertForbidden()->assertJsonPath('error', 'entity_revoked');
    }

    #[Test]
    public function a_saved_report_keeps_the_question_and_not_the_answer(): void
    {
        $saved = $this->actingAs($this->reporter())->postJson($this->url('compliance-reports/saved'), [
            'name' => 'What we owe', 'dataset' => 'requirements', 'columns' => ['title', 'status'], 'module' => 'privacy',
        ])->assertCreated();
        self::assertSame(['title', 'status'], $saved->json('data.columns'));

        // The same name again is the same report, asked differently.
        $this->actingAs($this->reporter())->postJson($this->url('compliance-reports/saved'), ['name' => 'What we owe', 'dataset' => 'dates'])->assertCreated();
        $index = $this->actingAs($this->reader())->getJson($this->url('compliance-reports'))->assertOk();
        self::assertSame(['dates'], array_column($index->json('data.saved'), 'dataset'));
        self::assertCount(5, $index->json('data.reports'));

        $this->actingAs($this->reader())->postJson($this->url('compliance-reports/saved'), ['name' => 'Mine', 'dataset' => 'dates'])->assertForbidden();
        $this->actingAs($this->reporter())->postJson($this->url('compliance-reports/saved'), ['name' => 'None', 'dataset' => 'dates', 'columns' => ['salary']])
            ->assertStatus(422)->assertJsonPath('problems.0', 'required:columns');
        $this->actingAs($this->reader())->getJson($this->url('compliance-reports/payroll'))->assertNotFound();
    }

    /** A file about one quarter that does not say so is taken for the whole register. */
    #[Test]
    public function a_period_and_the_papers_behind_a_line_narrow_a_report_and_the_file_says_so(): void
    {
        Storage::fake('local');
        $this->seedCompanies();
        $permit = fn (string $label, array $dates): int => $this->record('permit', $label, ['permit_type' => 'import_permit', 'covers' => 'Everything', ...$dates], ['jurisdiction_id' => $this->country()->id]);
        $permit('Fixture lapsed', ['ends_on' => '2026-06-30']);
        $this->actingAs($this->manager())->postJson($this->url('compliance-records/'.$permit('Fixture running', ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31']).'/evidence'), ['legal_document_id' => $this->documentOnFile()->id])->assertCreated();
        $permit('Fixture later', ['starts_on' => '2026-10-01']);
        $permit('Fixture undated', []);

        $quarter = ['from' => '2026-07-01', 'to' => '2026-09-30'];
        $asked = fn (string $dataset, array $by): TestResponse => $this->actingAs($this->reporter())
            ->getJson($this->url('compliance-reports/'.$dataset).'?'.http_build_query(['columns' => ['label', 'title'], ...$by]))->assertOk();
        $named = fn (array $by): array => array_column(array_column($asked('registers', $by)->json('data.rows'), 0), 'en');

        self::assertSame(['Fixture running'], $named($quarter));
        self::assertSame(1, $asked('registers', $quarter)->json('meta.undated'), 'an entry with no day vanished without a word');
        self::assertSame(['Fixture running', 'Fixture later'], $named(['from' => '2026-07-01']));
        self::assertSame(['Fixture lapsed', 'Fixture running'], $named(['to' => '2026-09-30']));
        // Nobody wrote down when the first permit began, so it is not said to have run before it was recorded.
        self::assertSame(['Fixture running'], $named(['to' => '2026-05-31']));
        self::assertSame(2, $asked('registers', ['to' => '2026-05-31'])->json('meta.undated'));
        self::assertSame(['Fixture running'], $named(['documents' => 'with']));
        self::assertSame(['Fixture lapsed', 'Fixture later', 'Fixture undated'], $named(['documents' => 'without']));

        // Dates run a year ahead by themselves, and further where somebody names a later day.
        $far = $permit('Fixture far', ['ends_on' => '2028-01-01']);
        self::assertSame([0, 1], array_map(static fn (string $to): int => $asked('dates', ['from' => '2027-09-01', 'to' => $to])->json('meta.total'), ['2027-12-31', '2028-01-01']), (string) $far);
        self::assertSame(1, $asked('dates', ['from' => '2027-09-01'])->json('meta.total'));

        $this->getJson($this->url('compliance-reports/registers').'?from=2026-09-30&to=2026-07-01')->assertStatus(422);
        // Narrowed by something it does not have, a report would be empty and read as nothing on file.
        $this->getJson($this->url('compliance-reports/dates').'?documents=with&status=met&jurisdiction_id='.$this->country()->id)->assertStatus(422)
            ->assertJsonPath('problems', ['invalid:status', 'not_in_this_report:jurisdiction_id', 'not_in_this_report:documents']);

        $kept = $this->postJson($this->url('compliance-reports/saved'), ['name' => 'Third quarter', 'dataset' => 'registers', 'documents' => 'with', ...$quarter])->assertCreated();
        self::assertEquals(['documents' => 'with', ...$quarter], $kept->json('data.filters'));

        $made = $this->postJson($this->url('compliance-reports/exports'), ['dataset' => 'registers', 'format' => 'csv', 'columns' => ['label'], 'status' => 'active', ...$quarter])->assertCreated();
        $file = $this->read($this->reporter(), (string) $made->json('data.download_url'));
        self::assertStringContainsString('2026-07-01 to 2026-09-30', $file);
        self::assertStringContainsString('This is not the whole list. Status: In use. Only entries in force at some time in the period.', $file);
        self::assertStringContainsString('carry no day that would place them in the period: 1.', $file);
        self::assertStringNotContainsString('Fixture later', $file);
    }

    #[Test]
    public function the_evidence_report_gives_the_version_relied_on_and_masks_the_title(): void
    {
        $requirement = $this->actingAs($this->manager())->postJson($this->url('compliance-requirements'), [
            'module_key' => 'privacy', 'source_class' => 'internal_policy', 'title' => 'Fixture duty',
            'approved_by_name' => 'Fixture Officer', 'approved_on' => '2026-01-01',
        ])->assertCreated()->json('data.id');
        $paper = $this->documentOnFile('Shares of a person', kind: DocumentCategory::SHAREHOLDER_DOCUMENT);
        $this->actingAs($this->manager())->postJson($this->url("compliance-requirements/{$requirement}/evidence"), ['legal_document_id' => $paper->id])->assertCreated();

        $columns = '?'.http_build_query(['columns' => ['document', 'version', 'supports', 'file_held']]);
        self::assertSame(['en' => 'Shares of a person', 'ar' => 'مستند تجريبي'], $this->actingAs($this->manager())->getJson($this->url('compliance-reports/evidence').$columns)->json('data.rows.0.0'));

        $row = $this->actingAs($this->reader())->getJson($this->url('compliance-reports/evidence').$columns)->assertOk()->json('data.rows.0');
        self::assertSame([LegalFactKey::MASK, 1, 'Fixture duty', true], [$row[0]['en'], $row[1], $row[2]['en'], $row[3]]);
    }

    private function read(User $user, string $link): string
    {
        return $this->actingAs($user)->get($link)->assertOk()->streamedContent();
    }

    // ------------------------------------------------------------------ the entity's own file

    /** Runs reports over several entities, and was let into these. */
    private function groupReporter(LegalEntity ...$others): User
    {
        $user = $this->person('group reporter', [
            Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::REPORTS_EXPORT, Permissions::REPORTS_VIEW_COMBINED,
        ]);
        array_map(fn (LegalEntity $other) => $this->grant($user, $other), $others);

        return $user;
    }

    /** @return array{0: LegalEntity, 1: string} A second entity with a permit of its own, and the address of a report on both. */
    private function twoEntitiesWithPermits(): array
    {
        $second = $this->entityIn($this->country(), 'Second Fixture LLC');
        $second->forceFill(['name_ar' => 'الشركة التجريبية الثانية'])->save();
        $writer = $this->person('writer', [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $this->grant($writer, $second);
        $permit = static fn (string $number, string $ends): array => ['permit_type' => 'trade_licence', 'permit_number' => $number, 'covers' => 'x', 'ends_on' => $ends];
        $this->record('permit', 'Early permit', $permit('1', '2026-07-01'), by: $writer);
        $this->record('permit', 'Middle permit', $permit('2', '2026-07-10'), entity: $second, by: $writer);
        $this->record('permit', 'Late permit', $permit('3', '2026-07-20'), by: $writer);

        return [$second, '/api/v1/legal/compliance-reports/dates?'.http_build_query(['entities' => [$this->entity()->id, $second->id], 'columns' => ['title', 'due_on']])];
    }

    #[Test]
    public function a_report_on_several_entities_says_whose_each_line_is_and_so_does_its_file(): void
    {
        Storage::fake('local');
        $this->seedCompanies();
        [$second, $address] = $this->twoEntitiesWithPermits();
        $reporter = $this->groupReporter($second);

        $screen = $this->actingAs($reporter)->getJson($address)->assertOk();
        self::assertSame(['entity', 'due_on', 'title'], array_column($screen->json('data.columns'), 'key'), 'whose a line is was not asked for, and cannot be left out');
        // One list of days to meet, and not one entity's list after the other's.
        self::assertSame([
            ['Fixture Trading FZ-LLC', '2026-07-01', 'Early permit'], ['Second Fixture LLC', '2026-07-10', 'Middle permit'], ['Fixture Trading FZ-LLC', '2026-07-20', 'Late permit'],
        ], array_map(static fn (array $row): array => [$row[0]['en'], $row[1], $row[2]['en']], $screen->json('data.rows')));
        self::assertSame('الشركة التجريبية الثانية', $screen->json('data.rows.1.0.ar'));
        self::assertEqualsCanonicalizing([$this->entity()->id, $second->id], $screen->json('meta.legal_entity_ids'));

        // Every sort of line knows its own entity.
        foreach (['requirements', 'registers', 'controls', 'evidence'] as $dataset) {
            $this->getJson(str_replace('/dates?', "/{$dataset}?", $address).'&columns[]=module')->assertOk();
        }

        $made = $this->actingAs($reporter)->postJson('/api/v1/legal/compliance-reports/exports', [
            'entities' => [$this->entity()->id, $second->id], 'dataset' => 'dates', 'format' => 'csv', 'columns' => ['title', 'due_on'],
        ])->assertCreated();
        $link = (string) $made->json('data.download_url');
        $file = str_replace('"', '', $this->read($reporter, $link));
        self::assertStringContainsString('Legal entity,', $file);
        self::assertStringContainsString('Second Fixture LLC,2026-07-10,Middle permit', $file);
        self::assertStringContainsString('Fixture Trading FZ-LLC,2026-07-20,Late permit', $file);

        // It is about both, so losing either, or the right to read them together, withdraws it.
        $reporter->permissionOverrides()->detach(DB::table('permissions')->where('key', Permissions::REPORTS_VIEW_COMBINED)->value('id'));
        $this->app['auth']->forgetGuards();
        $this->actingAs($reporter->fresh())->getJson($link)->assertForbidden()->assertJsonPath('error', 'combined_not_permitted');
        UserLegalEntityAccess::query()->where(['user_id' => $reporter->id, 'legal_entity_id' => $second->id])->delete();
        $this->app['auth']->forgetGuards();
        $this->actingAs($reporter->fresh())->getJson($link)->assertForbidden()->assertJsonPath('error', 'entity_revoked');
    }

    #[Test]
    public function several_entities_are_read_together_only_by_whoever_may_and_never_with_one_missing(): void
    {
        $this->seedCompanies();
        [$second, $address] = $this->twoEntitiesWithPermits();

        // Both are open to this person one at a time, which is not the right to read them together.
        $writer = $this->person('writer', []);
        $this->actingAs($writer)->getJson($address)->assertForbidden();
        $this->actingAs($writer)->getJson('/api/v1/legal/compliance-reports/dates?entities='.$second->id)->assertOk()->assertJsonPath('meta.legal_entity_id', $second->id);
        self::assertSame([], $this->getJson($this->url('compliance-reports'))->assertOk()->json('meta.entities'));

        // Somebody who may, and was never let into the second one, is refused and not given half.
        $reporter = $this->groupReporter();
        $refused = $this->actingAs($reporter)->getJson($address)->assertUnprocessable()->assertJsonPath('problems', ['unknown:entities']);
        self::assertStringNotContainsString('permit', (string) $refused->getContent());
        self::assertSame(
            $refused->json(),
            $this->getJson(str_replace('entities%5B1%5D='.$second->id, 'entities%5B1%5D=999999', $address))->json(),
            'an entity that exists was told from one that does not',
        );
        $this->postJson('/api/v1/legal/compliance-reports/exports', ['entities' => [$this->entity()->id, $second->id], 'dataset' => 'dates', 'format' => 'csv'])
            ->assertUnprocessable()->assertJsonPath('problems', ['unknown:entities']);
        self::assertSame(0, ReportExport::query()->count());
        $this->getJson('/api/v1/legal/compliance-reports/dates')->assertUnprocessable();
    }

    #[Test]
    public function a_saved_question_about_several_entities_is_asked_about_those_its_reader_may_open(): void
    {
        [$second] = $this->twoEntitiesWithPermits();
        $both = [$this->entity()->id, $second->id];
        $question = ['name' => 'All permits', 'dataset' => 'registers', 'columns' => ['label'], 'entities' => $both];
        $reporter = $this->groupReporter($second);

        $saved = $this->actingAs($reporter)->postJson($this->url('compliance-reports/saved'), $question)->assertCreated();
        self::assertSame([['label'], 0], [$saved->json('data.columns'), $saved->json('data.entities_left_out')]);
        self::assertEqualsCanonicalizing($both, $saved->json('data.filters.entities'));

        // Offered whichever companies are on show, and never one its reader was not let into.
        $this->entityIn($this->country(), 'Fixture nobody opened');
        $offered = $this->getJson($this->url('compliance-reports').'?entities='.$this->entity()->id)->assertOk();
        self::assertSame([['id' => $second->id, 'label' => 'Second Fixture LLC', 'label_ar' => 'الشركة التجريبية الثانية']], $offered->json('meta.entities'));
        self::assertEqualsCanonicalizing($both, $offered->json('data.saved.0.filters.entities'));

        // Kept on this entity's page, it names no other to somebody who may not read both.
        $less = $this->actingAs($this->reader())->getJson($this->url('compliance-reports'))->assertOk();
        self::assertSame([[], 1], [$less->json('data.saved.0.filters'), $less->json('data.saved.0.entities_left_out')]);

        // Nor is one kept about an entity its author was never let into.
        UserLegalEntityAccess::query()->where(['user_id' => $reporter->id, 'legal_entity_id' => $second->id])->delete();
        $this->app['auth']->forgetGuards();
        $this->actingAs($reporter->fresh())->postJson($this->url('compliance-reports/saved'), $question)->assertUnprocessable()->assertJsonPath('problems', ['unknown:entities']);
    }

    /** Somebody from outside is engaged for one entity, and the name of a question about two may be that of the other. */
    #[Test]
    public function an_adviser_is_not_told_of_a_question_that_is_about_another_entity_too(): void
    {
        [$second] = $this->twoEntitiesWithPermits();
        $question = ['dataset' => 'registers', 'columns' => ['label']];
        $this->actingAs($this->groupReporter($second));
        $this->postJson($this->url('compliance-reports/saved'), [...$question, 'name' => 'Permits of the two', 'entities' => [$this->entity()->id, $second->id]])->assertCreated();
        $this->postJson($this->url('compliance-reports/saved'), [...$question, 'name' => 'Permits of this one'])->assertCreated();

        $adviser = $this->adviserFromOutside();
        $engagement = $this->engage($adviser, $this->entity(), ['areas' => ['reports']]);
        $this->app['auth']->forgetGuards();
        // A question over the permits is theirs once that report was given to them by its name.
        self::assertSame([], $this->actingAs($adviser)->getJson($this->url('compliance-reports'))->assertOk()->json('data.saved'));

        $this->assign($engagement, 'register', 'report:registers');
        $this->app['auth']->forgetGuards();
        $seen = $this->actingAs($adviser)->getJson($this->url('compliance-reports'))->assertOk();

        self::assertSame(['Permits of this one'], array_column($seen->json('data.saved'), 'name'));
    }

    #[Test]
    public function a_registration_is_called_by_its_name_and_past_its_date_reads_as_lapsed(): void
    {
        foreach ([['customs', '2026-06-14'], ['excise', null], ['vat', null]] as $i => [$kind, $ends]) {
            LegalEntityRegistration::query()->withoutLegalEntityScope()->create([
                'legal_entity_id' => $this->entity()->id, 'kind' => $kind, 'number' => 'R-'.$i, 'status' => 'active', 'effective_to' => $ends,
            ]);
        }

        // A number at the tax office is for whoever may see registrations for tax.
        $page = $this->actingAs($this->person('tax reader', [Permissions::LEGAL_VIEW, Permissions::TAX_VIEW_REGISTRATIONS]))->getJson($this->url('compliance-modules/customs'))->assertOk();
        self::assertSame([
            ['R-0', true, 'Customs', 'الجمارك'],
            ['R-1', false, 'Excise', 'الضريبة الانتقائية'],
        ], array_map(static fn (array $row): array => [$row['number'], $row['lapsed'], $row['label'], $row['label_ar']], $page->json('data.on_file.registrations')));
        self::assertNull($page->json('data.on_file.parties'));
    }

    #[Test]
    public function who_a_bank_asks_about_comes_from_the_file_with_who_confirmed_it(): void
    {
        $this->fact(LegalFactKey::DIRECTOR, ['name' => 'Fixture Director']);
        $this->fact(LegalFactKey::BANK_ACCOUNT, ['bank_name' => 'Fixture Bank'], LegalFactKey::ASSERTED);
        $this->documentOnFile('Deed of the fixture', kind: DocumentCategory::SHAREHOLDER_DOCUMENT);
        $this->rule('kyc.document.identity');
        $this->rule('kyc.document.address');
        $this->actingAs($this->manager())->postJson($this->url('compliance-requirements/derivation'))->assertOk();
        $this->record('kyc_party', '', ['party_role' => 'director', 'party_kind' => 'person', 'party_name' => 'Fixture Director', 'documents_held' => ['identity']], ['retain_until' => '2027-01-01']);

        $page = $this->actingAs($this->manager())->getJson($this->url('compliance-modules/banking_kyc'))->assertOk();
        self::assertSame([['Fixture Director', true], ['Fixture Bank', false]], array_map(static fn (array $row): array => [$row['name'], $row['verified']], $page->json('data.on_file.parties')));
        self::assertSame(['Deed of the fixture'], array_column($page->json('data.on_file.party_documents'), 'title'));

        $needed = collect($page->json('data.required_and_held'))->keyBy('type');
        self::assertSame(['held', 'missing'], [$needed['identity']['state'], $needed['address']['state']]);

        // Without the permission for names the module does not open at all.
        $this->actingAs($this->reader())->getJson($this->url('compliance-modules/banking_kyc'))->assertForbidden();
    }

    #[Test]
    public function a_duty_goes_only_to_somebody_who_may_open_the_entity(): void
    {
        $stranger = $this->userWith([Permissions::LEGAL_VIEW]);
        $blind = $this->userWith([Permissions::DASHBOARD_VIEW]);
        $this->grant($blind, $this->entity());

        $people = $this->actingAs($this->manager())->getJson('/api/v1/legal/tasks/people?kind=compliance_review&entity='.$this->entity()->id)->assertOk();
        self::assertSame([$this->manager()->id], array_column($people->json('data'), 'id'));
        self::assertSame(['id', 'name', 'sign_in'], array_keys($people->json('data.0')));

        foreach ([$stranger, $blind] as $outsider) {
            $this->recording('permit', 'Fixture permit', ['permit_type' => 'import_permit'], ['owner_user_id' => $outsider->id])
                ->assertStatus(422)->assertJsonPath('problems.0', 'unknown:owner_user_id');
        }

        $permit = $this->record('permit', 'Fixture permit', ['permit_type' => 'import_permit'], ['owner_user_id' => $this->manager()->id]);
        $this->actingAs($this->manager())->postJson($this->url("compliance-records/{$permit}/review-task"), ['assigned_to' => $stranger->id])
            ->assertStatus(422)->assertJsonPath('problems.0', 'unknown:assigned_to');
    }
}
