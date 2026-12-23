<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Company;
use App\Models\CountryPack;
use App\Models\ExpansionFact;
use App\Models\ExpansionStudy;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\TestCase;

/**
 * What a comparison of places says about their taxes, who may open a study, and what changing one
 * does to the one before it.
 */
final class ExpansionAdvisorTest extends TestCase
{
    use RefreshDatabase, SupersedesAnApprovedRule;

    private Company $company;

    private User $author;

    private Jurisdiction $here;

    private Jurisdiction $there;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-07-15 09:00:00');
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();

        $this->here = $this->place('AE', 'First Emirate');
        $this->there = $this->place('BH', 'Second Island');
        $this->author = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE,
        ], [(int) $this->company->id]);
    }

    // ── Taxes and reliefs are the approved rules ─────────────────────────────────────

    #[Test]
    public function the_tax_cell_quotes_the_rule_version_the_tax_page_quotes_for_the_same_place(): void
    {
        $old = $this->rate('7');
        $entity = $this->entityHere();

        $this->assertBothQuote((int) $old->id, '7', $entity);

        // A new rate is approved months before it starts. Until then the old one is still the law.
        $new = $this->supersedeApprovedRule($old, $this->percent('9'));

        self::assertSame([(int) $old->id, '7'], $this->quotedRate());

        $this->travelTo('2027-01-10 09:00:00');

        $this->assertBothQuote((int) $new->id, '9', $entity);
    }

    #[Test]
    public function a_company_to_be_opened_later_is_compared_by_the_rules_of_that_day(): void
    {
        $old = $this->rate('7');
        $new = $this->supersedeApprovedRule($old, $this->percent('9'));
        $study = $this->save()->assertCreated()->json('data.id');

        foreach ([['2026-07-15', $old, '7'], ['2027-01-10', $new, '9']] as [$day, $version, $rate]) {
            $answer = $this->getJson("/api/v1/legal/expansion-studies/{$study}/comparison?as_of={$day}")->assertOk()->json('data');
            $line = array_column($this->cellIn($answer, 'taxes', $this->here)['rules']['groups'], null, 'tax')[TaxType::VAT]['lines'][0];

            self::assertSame([$day, (int) $version->id, $rate], [$answer['rules_as_of'], $line['rule_version_id'], $line['rate']]);
        }

        $this->getJson("/api/v1/legal/expansion-studies/{$study}/comparison?as_of=next-year")->assertUnprocessable();
    }

    #[Test]
    public function every_tax_is_listed_and_the_ones_no_rule_states_are_shown_as_unstated(): void
    {
        $this->rate('7');

        $cell = $this->cell('taxes', $this->here);

        self::assertNull($cell['figure'], 'a rate was published as an amount');
        self::assertNull($cell['unavailable']);
        self::assertTrue($cell['authoritative']);
        self::assertSame('2026-07-15', $cell['as_of']);

        $states = array_column($cell['rules']['groups'], 'state', 'tax');

        self::assertSame(['vat' => 'stated', ...array_fill_keys(
            ['sales_tax', 'gst', 'digital_services', 'corporate_income', 'withholding', 'payroll', 'customs'], 'silent',
        )], $states);

        // Never nought for want of a rule.
        foreach ($cell['rules']['groups'] as $group) {
            if ($group['state'] === 'silent') {
                self::assertSame([], $group['lines']);
            }
        }
    }

    #[Test]
    public function a_place_with_no_rules_and_a_place_whose_rules_say_nothing_read_differently(): void
    {
        $this->rate('7', place: $this->here);
        $this->approvedRule($this->there, RuleOutcome::RECORD_KEEPING, ['years' => 5], key: 'records.keep', packCode: 'BH.records', topic: 'accounting_and_audit');
        $elsewhere = $this->place('OM', 'Third Coast');

        $matrix = $this->comparison([$this->here, $this->there, $elsewhere]);

        $silent = $this->cellIn($matrix, 'taxes', $this->there)['unavailable'];
        $nothing = $this->cellIn($matrix, 'taxes', $elsewhere)['unavailable'];

        self::assertSame(Unavailable::NO_RATE_RULE_IN_FORCE, $silent['reason']);
        self::assertSame(Unavailable::NO_LEGAL_COVERAGE, $nothing['reason']);

        // What each place's rules speak on, and what they do not.
        $columns = array_column($matrix['jurisdictions'], null, 'id');
        self::assertSame(['accounting_and_audit'], $this->spokenOn($columns[$this->there->id]));
        self::assertSame(['value_added_tax'], $this->spokenOn($columns[$this->here->id]));
        self::assertSame([], $this->spokenOn($columns[$elsewhere->id]));
        self::assertTrue($columns[$this->there->id]['has_rules']);
        self::assertFalse($columns[$elsewhere->id]['has_rules']);
        self::assertCount(count(CountryPack::TOPICS), $columns[$elsewhere->id]['topics']);

        // And the place about which nothing is known is not put ahead of the one that charges.
        $row = $this->rowOf($matrix, 'taxes');
        self::assertFalse($row['comparable']);
        self::assertSame('rates_are_not_ranked', $row['comparability']['state']);
    }

    #[Test]
    public function a_place_nobody_has_reviewed_has_none_of_its_rules_quoted(): void
    {
        $this->rate('7');
        $this->here->update(['coverage_status' => 'researched']);

        $matrix = $this->comparison();
        $cell = $this->cellIn($matrix, 'taxes', $this->here);

        self::assertSame(Unavailable::NO_LEGAL_COVERAGE, $cell['unavailable']['reason']);
        self::assertNull($cell['rules']);
        self::assertFalse($cell['authoritative']);
        self::assertSame([], array_column($matrix['jurisdictions'], null, 'id')[$this->here->id]['topics']);
    }

    #[Test]
    public function two_versions_nothing_settles_are_named_and_neither_is_quoted(): void
    {
        $one = $this->rate('5');
        $two = $this->supersedeApprovedRule($one, $this->percent('10'), effectiveFrom: '2026-01-01');
        LegalRuleVersion::query()->whereKey($one->id)->update(['superseded_by_id' => null]);

        $cell = $this->cell('taxes', $this->here);
        $vat = array_column($cell['rules']['groups'], null, 'tax')[TaxType::VAT];

        self::assertSame(Unavailable::RATE_NOT_SETTLED, $cell['unavailable']['reason']);
        self::assertSame('not_settled', $vat['state']);
        self::assertSame([], $vat['lines']);
        self::assertSame([(int) $one->id, (int) $two->id], $vat['not_settled'][0]['rule_version_ids']);
        self::assertFalse($cell['authoritative']);
    }

    #[Test]
    public function a_rule_with_a_condition_says_what_it_turns_on_and_is_never_applied(): void
    {
        $this->rate('7', publish: false);
        $this->approvedRule(
            $this->here,
            RuleOutcome::EXEMPTION,
            ['scope' => 'qualifying free zone income', 'full' => true],
            key: 'vat.free_zone', packCode: 'AE.sales',
            expression: ['compare' => ['input' => 'free_zone', 'op' => '=', 'value' => true]],
            inputs: ['free_zone' => [
                'type' => 'boolean', 'source' => 'supplied',
                'label' => 'In a free zone', 'label_ar' => 'في منطقة حرة',
            ]],
        );
        $this->approvedRule(
            $this->here,
            RuleOutcome::LOSS_RELIEF,
            ['tax' => 'corporate_income', 'carry_forward' => 'years', 'carry_forward_years' => 3, 'cap' => '75', 'unit' => 'percent'],
            key: 'corporate_income.losses', packCode: 'AE.profit', topic: 'corporate_tax',
        );

        $cell = $this->cell('reliefs', $this->here);
        $groups = array_column($cell['rules']['groups'], null, 'tax');

        self::assertSame(['vat', 'corporate_income'], array_keys($groups));

        $relief = $groups['vat']['lines'][0];
        self::assertSame('qualifying free zone income', $relief['scope']);
        self::assertTrue($relief['full']);
        self::assertSame([['input' => 'free_zone', 'label' => 'In a free zone', 'label_ar' => 'في منطقة حرة']], $relief['depends_on']);
        self::assertNotSame([], $relief['source_version_ids']);

        $losses = $groups['corporate_income']['lines'][0];
        self::assertSame(['years', 3, '75'], [$losses['carry_forward'], $losses['carry_forward_years'], $losses['cap']]);
        self::assertSame([], $losses['depends_on']);

        // Whether either falls on a company nobody has formed is not for this page to say.
        self::assertNull($cell['for_this_study']);
        self::assertTrue($cell['needs_expert_verification']);
    }

    #[Test]
    public function a_rate_is_public_law_and_needs_no_permission_to_see_money(): void
    {
        $this->rate('7');
        ExpansionFact::query()->create([
            'jurisdiction_id' => $this->here->id, 'dimension' => 'formation_cost',
            'statement' => 'Licence fees', 'statement_ar' => 'رسوم الترخيص',
            'amount' => '900', 'currency' => 'KWD', 'provenance' => 'verified',
            'as_of' => '2026-06-01', 'recorded_at' => now(),
        ]);

        $study = $this->save()->json('data.id');
        $owner = $this->userWith([Permissions::LEGAL_VIEW], isOwner: true);
        $reader = $this->userWith([Permissions::LEGAL_VIEW]);
        ExpansionStudy::query()->withoutGlobalScopes()->whereKey($study)->update(['created_by' => $reader->id]);

        $seen = $this->actingAs($reader)->getJson('/api/v1/legal/expansion-studies/'.$study.'/comparison')->assertOk()->json('data');

        self::assertSame('7', $this->cellIn($seen, 'taxes', $this->here)['rules']['groups'][0]['lines'][0]['rate']);

        $cost = $this->cellIn($seen, 'formation_cost', $this->here);
        self::assertSame(Unavailable::NOT_PERMITTED, $cost['figure']['reason']);
        self::assertStringNotContainsString('legal.', $cost['figure']['detail'], 'a permission key is not a sentence');

        $open = $this->actingAs($owner)->getJson('/api/v1/legal/expansion-studies/'.$study.'/comparison')->assertOk()->json('data');
        self::assertSame('900.000', $this->cellIn($open, 'formation_cost', $this->here)['figure']['value']);
    }

    #[Test]
    public function no_rate_can_be_written_into_a_researched_cell(): void
    {
        foreach (['taxes', 'reliefs'] as $dimension) {
            try {
                DB::transaction(fn () => ExpansionFact::query()->create([
                    'jurisdiction_id' => $this->here->id, 'dimension' => $dimension,
                    'statement' => 'A rate somebody typed', 'statement_ar' => 'نسبة كتبها أحدهم',
                    'provenance' => 'verified', 'as_of' => '2026-06-01', 'recorded_at' => now(),
                ]));
                self::fail('a second place for '.$dimension.' was accepted');
            } catch (QueryException $refused) {
                self::assertStringContainsString('expansion_facts_tax_is_read_from_the_rules', $refused->getMessage());
            }
        }
    }

    // ── Who may open a study ─────────────────────────────────────────────────────────

    #[Test]
    public function a_study_follows_its_company_and_a_place_never_widens_the_list(): void
    {
        [, , $otherCompany] = $this->threeCompanies();
        $mine = $this->entityHere();
        $theirs = $this->entityLinkedTo($otherCompany);

        $this->save(['legal_entity_id' => $mine->id])->assertCreated();

        $colleague = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES], [(int) $otherCompany->id]);
        $about = $this->actingAs($colleague)
            ->postJson('/api/v1/legal/expansion-studies', $this->payload(['legal_entity_id' => $theirs->id]))
            ->assertCreated()->json('data.id');

        // Reached through the company, with no grant of its own to the entity.
        $list = fn (User $reader, string $query = ''): array => $this->actingAs($reader)
            ->getJson('/api/v1/legal/expansion-studies'.$query)->assertOk()->json('data');

        self::assertSame([$about], array_column($list($colleague), 'id'));
        self::assertNotContains($about, array_column($list($this->author), 'id'));

        // The same place is in both studies. Asking for it narrows, and shows nobody else's.
        self::assertSame([$about], array_column($list($colleague, '?jurisdiction_id='.$this->here->id), 'id'));
        self::assertSame([], $list($colleague, '?jurisdiction_id='.$this->place('OM', 'Third Coast')->id));

        // Somebody who reaches no company and wrote nothing.
        $stranger = $this->userWith([Permissions::LEGAL_VIEW]);
        self::assertSame([], $list($stranger));
        self::assertSame([], $list($stranger, '?jurisdiction_id='.$this->here->id));

        foreach (['', '/comparison', '/recommendations'] as $page) {
            $this->actingAs($this->author)->getJson('/api/v1/legal/expansion-studies/'.$about.$page)->assertNotFound();
        }

        // Another company's entity cannot be named on a study either.
        $this->save(['legal_entity_id' => $theirs->id])->assertStatus(422)->assertJsonPath('problems', ['legal_entity_not_found']);
    }

    #[Test]
    public function a_study_of_a_planned_company_changes_no_company_that_exists(): void
    {
        $this->rate('7');
        $registered = $this->entityHere();
        $planned = $this->plannedEntity();

        $before = $this->everyRegisteredCompany();

        $study = $this->save(['legal_entity_id' => $planned->id])->assertCreated()
            ->assertJsonPath('data.legal_entity_kind', LegalEntity::KIND_PLANNED)
            ->json('data.id');

        foreach (['', '/comparison', '/recommendations'] as $page) {
            $this->actingAs($this->author)->getJson('/api/v1/legal/expansion-studies/'.$study.$page)->assertOk();
        }

        $this->save(['legal_entity_id' => $planned->id, 'revises_id' => $study])->assertCreated();

        self::assertSame($before, $this->everyRegisteredCompany());
        self::assertSame(LegalEntity::KIND_REGISTERED, $registered->fresh()?->kind);
        self::assertSame(LegalEntity::KIND_PLANNED, $planned->fresh()?->kind);
    }

    // ── A change is a new version ────────────────────────────────────────────────────

    #[Test]
    public function changing_a_study_keeps_the_earlier_one_and_says_what_changed(): void
    {
        $first = $this->save()->assertCreated()->json('data.id');
        $payload = $this->payload(['revises_id' => $first]);
        $payload['profile']['headcount'] = 40;
        $payload['reporting_currency'] = 'AED';

        $second = $this->actingAs($this->author)->postJson('/api/v1/legal/expansion-studies', $payload)
            ->assertCreated()->assertJsonPath('data.revises_id', $first)->json('data.id');

        // The list offers the latest; the earlier one is still there as it was asked.
        self::assertSame([[$second, 2]], array_map(
            static fn (array $study): array => [$study['id'], $study['version']],
            $this->actingAs($this->author)->getJson('/api/v1/legal/expansion-studies')->json('data'),
        ));

        $old = $this->actingAs($this->author)->getJson('/api/v1/legal/expansion-studies/'.$first)->assertOk()->json('data');
        self::assertSame(6, $old['profile']['headcount']);

        foreach ([$first, $second] as $opened) {
            $versions = $this->actingAs($this->author)->getJson('/api/v1/legal/expansion-studies/'.$opened)->json('data.versions');

            self::assertSame([$first, $second], array_column($versions, 'id'));
            self::assertSame([1, 2], array_column($versions, 'version'));
            self::assertSame([], $versions[0]['changed']);
            self::assertEqualsCanonicalizing(['headcount', 'reporting_currency'], $versions[1]['changed']);
            self::assertSame($opened, collect($versions)->firstWhere('is_this', true)['id']);
        }

        // One successor each.
        $refused = $this->actingAs($this->author)->postJson('/api/v1/legal/expansion-studies', $payload)->assertStatus(422);
        self::assertSame(['a_later_version_exists'], $refused->json('problems'));
        self::assertNotSame('', $refused->json('details.0.ar'));
    }

    #[Test]
    public function a_version_cannot_carry_a_study_to_other_readers(): void
    {
        $entity = $this->entityHere();
        $aboutNobody = $this->save()->json('data.id');

        // From nobody's company to a real one, whose readers would then see the question.
        $this->save(['revises_id' => $aboutNobody, 'legal_entity_id' => $entity->id])
            ->assertStatus(422)->assertJsonPath('problems', ['a_revision_keeps_its_subject']);

        // Somebody else's prospect, which this reader cannot open at all.
        $colleague = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES]);
        $this->actingAs($colleague)->postJson('/api/v1/legal/expansion-studies', $this->payload(['revises_id' => $aboutNobody]))
            ->assertStatus(422)->assertJsonPath('problems', ['study_to_revise_not_found']);

        // The owner can open it, and still may not write a version its author could not read.
        $owner = $this->userWith([], isOwner: true);
        $this->actingAs($owner)->getJson('/api/v1/legal/expansion-studies/'.$aboutNobody)->assertOk();
        $this->actingAs($owner)->postJson('/api/v1/legal/expansion-studies', $this->payload(['revises_id' => $aboutNobody]))
            ->assertStatus(422)->assertJsonPath('problems', ['only_its_author_may_revise_it']);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────────────

    private function assertBothQuote(int $versionId, string $rate, LegalEntity $entity): void
    {
        self::assertSame([$versionId, $rate], $this->quotedRate());

        $centre = $this->actingAs($this->author)->getJson(sprintf(
            '/api/v1/legal/entities/%d/tax-position?from=%s&to=%s',
            $entity->id,
            now()->startOfMonth()->toDateString(),
            now()->toDateString(),
        ))->assertOk()->json('data.basis.rates_in_force');

        self::assertSame(
            [['vat.standard', $versionId, $rate]],
            array_map(static fn (array $row): array => [$row['rule_key'], $row['rule_version_id'], $row['rate']], $centre),
        );
    }

    /** @return array{0: int, 1: string} */
    private function quotedRate(): array
    {
        $line = array_column($this->cell('taxes', $this->here)['rules']['groups'], null, 'tax')[TaxType::VAT]['lines'][0];

        return [$line['rule_version_id'], $line['rate']];
    }

    /** @return array<string, string> */
    private function percent(string $rate): array
    {
        return ['rate' => $rate, 'unit' => 'percent', 'taxable_base' => 'sale_price', 'tax' => 'vat'];
    }

    private function rate(string $percent, ?Jurisdiction $place = null, bool $publish = true): LegalRuleVersion
    {
        return $this->approvedRule($place ?? $this->here, RuleOutcome::RATE, $this->percent($percent), key: 'vat.standard', packCode: 'AE.sales', publish: $publish);
    }

    private function place(string $code, string $name): Jurisdiction
    {
        return Jurisdiction::query()->create([
            'code' => $code, 'level' => 'country', 'country_code' => $code,
            'name' => $name, 'name_ar' => $name.' بالعربية', 'coverage_status' => 'reviewed',
        ]);
    }

    private function entityHere(): LegalEntity
    {
        return $this->entityLinkedTo($this->company);
    }

    private function entityLinkedTo(Company $company): LegalEntity
    {
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Fixture Trading '.$company->id, 'country_code' => 'AE',
            'jurisdiction_id' => $this->here->id, 'functional_currency' => 'KWD',
        ]);

        DB::table('legal_entity_companies')->insert([
            'legal_entity_id' => $entity->id, 'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id, 'link_state' => 'verified',
            'verified_by' => $this->author->id, 'verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $entity;
    }

    private function plannedEntity(): LegalEntity
    {
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'A Company Not Yet Formed', 'kind' => LegalEntity::KIND_PLANNED, 'country_code' => 'BH',
        ]);

        UserLegalEntityAccess::query()->create(['user_id' => $this->author->id, 'legal_entity_id' => $entity->id]);

        return $entity;
    }

    /** @return array{0: Company, 1: Company, 2: Company} */
    private function threeCompanies(): array
    {
        $companies = Company::query()->orderBy('id')->get();

        return [$companies[0], $companies[0], $companies[1]];
    }

    private function everyRegisteredCompany(): string
    {
        return json_encode([
            'entities' => DB::table('legal_entities')->where('kind', LegalEntity::KIND_REGISTERED)->orderBy('id')->get(),
            'links' => DB::table('legal_entity_companies')->orderBy('id')->get(),
            'facts' => DB::table('legal_entity_facts')->orderBy('id')->get(),
            'companies' => DB::table('companies')->orderBy('id')->get(),
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * @param  array<string, mixed>  $with
     * @return array<string, mixed>
     */
    private function payload(array $with = [], ?array $places = null): array
    {
        return [
            'title' => 'A second home',
            'title_ar' => 'مقر ثانٍ',
            'reporting_currency' => 'KWD',
            'jurisdiction_ids' => array_map(static fn (Jurisdiction $j): int => (int) $j->id, $places ?? [$this->here, $this->there]),
            'profile' => [
                'activities' => ['trading'], 'target_markets' => ['AE'], 'owner_nationalities' => ['KW'],
                'intended_ownership_percent' => '100', 'headcount' => 6,
            ],
            ...$with,
        ];
    }

    /** @param  array<string, mixed>  $with */
    private function save(array $with = [], ?array $places = null): TestResponse
    {
        return $this->actingAs($this->author)->postJson('/api/v1/legal/expansion-studies', $this->payload($with, $places));
    }

    /**
     * @param  list<Jurisdiction>|null  $places
     * @return array<string, mixed>
     */
    private function comparison(?array $places = null): array
    {
        $id = $this->save(places: $places)->assertCreated()->json('data.id');

        return $this->actingAs($this->author)->getJson('/api/v1/legal/expansion-studies/'.$id.'/comparison')->assertOk()->json('data');
    }

    /** @return array<string, mixed> */
    private function cell(string $dimension, Jurisdiction $place): array
    {
        return $this->cellIn($this->comparison(), $dimension, $place);
    }

    /**
     * @param  array<string, mixed>  $matrix
     * @return array<string, mixed>
     */
    private function rowOf(array $matrix, string $dimension): array
    {
        return array_column($matrix['dimensions'], null, 'dimension')[$dimension];
    }

    /**
     * @param  array<string, mixed>  $matrix
     * @return array<string, mixed>
     */
    private function cellIn(array $matrix, string $dimension, Jurisdiction $place): array
    {
        return $this->rowOf($matrix, $dimension)['cells'][(string) $place->id];
    }

    /**
     * @param  array<string, mixed>  $column
     * @return list<string>
     */
    private function spokenOn(array $column): array
    {
        return array_values(array_column(array_filter(
            $column['topics'],
            static fn (array $topic): bool => $topic['state'] === 'stated',
        ), 'topic'));
    }
}
