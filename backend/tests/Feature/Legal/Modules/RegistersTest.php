<?php

declare(strict_types=1);

namespace Tests\Feature\Legal\Modules;

use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Legal\Modules\Records\RecordField;
use App\Domain\Legal\Modules\Records\RecordKind;
use App\Domain\Legal\Modules\Records\RecordKindRegistry;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\ComplianceRecord;
use App\Models\Permission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorksWithComplianceModules;
use Tests\TestCase;

/** The registers of the compliance modules: one writer and one page for all of them. */
final class RegistersTest extends TestCase
{
    use RefreshDatabase;
    use WorksWithComplianceModules;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15 09:00:00');
    }

    // ── Every register, from its own declaration ────────────────────────────────────────────

    /** @return iterable<string, array{string}> */
    public static function kinds(): iterable
    {
        foreach (array_keys(RecordKindRegistry::all()) as $key) {
            yield $key => [$key];
        }
    }

    #[Test]
    #[DataProvider('kinds')]
    public function what_a_register_declares_is_what_it_takes_and_gives_back(string $key): void
    {
        $kind = RecordKindRegistry::get($key);
        self::assertInstanceOf(RecordKind::class, $kind);

        $this->rule('aml.covered');
        $parent = $kind->parent === null ? [] : ['parent_record_id' => $this->ancestor($kind->parent)];
        $fields = $this->valuesFor($kind);

        $created = $this->recording($key, $kind->namesPeople ? null : 'Fixture entry', $fields, [
            'jurisdiction_id' => $this->country()->id, ...$parent,
            ...($kind->holdsPersonalData() ? ['retain_until' => '2027-06-30'] : []),
        ])->assertCreated();

        $created->assertJsonPath('data.kind', $key);
        $created->assertJsonPath('data.missing', []);
        $created->assertJsonPath('data.definition.key', $key);

        $answered = array_column($created->json('data.fields'), 'value', 'key');

        foreach ($fields as $name => $sent) {
            $field = $kind->field($name);
            $back = $answered[$name];

            match ($field?->type) {
                RecordField::AMOUNT => self::assertSame($sent, $back, $name.': a price finer than the coin is not rounded'),
                RecordField::MOMENT => self::assertSame(strtotime($sent), strtotime((string) $back), $name),
                RecordField::JURISDICTIONS => self::assertSame($sent, array_column($back, 'id'), $name),
                RecordField::PLACE => self::assertSame($sent, $back['code'], $name),
                RecordField::PLACES => self::assertSame($sent, array_column($back, 'code'), $name),
                default => self::assertEquals($sent, $back, $name),
            };
        }

        // Nothing it declares is left without words in either language.
        foreach ([$kind->label, $kind->plural, $kind->about] as $en) {
            self::assertNotSame('', $en);
        }

        foreach ([$kind->labelAr, $kind->pluralAr, $kind->aboutAr, ...array_map(static fn (RecordField $f): string => $f->labelAr, $kind->fields)] as $ar) {
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $ar);
        }

        // It is listed under its module and moves only where its declaration allows.
        $list = $this->getJson($this->url('compliance-records?kind='.$key))->assertOk();
        self::assertContains($created->json('data.id'), array_column($list->json('data'), 'id'));
    }

    #[Test]
    public function every_module_with_a_register_answers_its_page(): void
    {
        foreach ([ComplianceModule::CONTROLS, ComplianceModule::TECHNOLOGY] as $workspace) {
            foreach (ComplianceModuleRegistry::in($workspace) as $module) {
                $page = $this->actingAs($this->person('all', array_keys(Permissions::catalogue())))
                    ->getJson($this->url('compliance-modules/'.$module->key))->assertOk();

                self::assertCount(count($module->kinds()), $page->json('data.registers'), $module->key);
                self::assertSame($module->panels, $page->json('data.panels'), $module->key);

                // A date is called what its register calls it, and only a date the register has is named.
                foreach ($page->json('data.registers') as $register) {
                    foreach ($register['dates'] as $column => $words) {
                        self::assertContains($column, ['ends_on', 'due_on', 'review_on']);
                        self::assertContains($words['label'], array_column($register['fields'], 'label'), $register['key']);
                    }
                }
            }
        }
    }

    #[Test]
    public function an_undeclared_field_or_a_value_of_the_wrong_kind_is_refused_by_name(): void
    {
        $refused = $this->recording('software_licence', 'Office suite', [
            'licensor' => 'Fixture Software', 'product' => 'Suite', 'licence_type' => 'nonsense', 'entitled' => 'many', 'colour' => 'blue',
        ])->assertUnprocessable();

        self::assertContains('unknown:fields.colour', $refused->json('problems'));
        self::assertContains('invalid:fields.licence_type', $refused->json('problems'));
        self::assertContains('invalid:fields.entitled', $refused->json('problems'));
        self::assertSame(0, ComplianceRecord::query()->withoutLegalEntityScope()->count());
    }

    // ── Names and money ─────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_persons_name_is_masked_encrypted_and_out_of_the_log(): void
    {
        $name = 'Nadia Example-Person';
        $id = $this->record('workforce_document', '', ['document_type' => 'residence', 'person_name' => $name, 'ends_on' => '2026-12-31'], ['retain_until' => '2027-12-31']);

        $seen = $this->actingAs($this->reader())->getJson($this->url('compliance-records/'.$id))->assertOk();
        self::assertSame(LegalFactKey::MASK, self::fieldOf($seen, 'person_name'));
        self::assertTrue(collect($seen->json('data.fields'))->firstWhere('key', 'person_name')['withheld']);
        self::assertStringNotContainsString($name, (string) $seen->getContent());
        self::assertStringNotContainsString($name, (string) $this->getJson($this->url('compliance-records?kind=workforce_document'))->getContent());

        // Nor by looking for it, which would say it is there.
        $this->getJson($this->url('compliance-records?search=Nadia'))->assertOk()->assertJsonCount(0, 'data');

        self::assertSame($name, self::fieldOf($this->actingAs($this->manager())->getJson($this->url('compliance-records/'.$id)), 'person_name'));

        $raw = (array) DB::table('compliance_records')->where('id', $id)->first();
        self::assertStringNotContainsString($name, (string) json_encode($raw, JSON_UNESCAPED_UNICODE));
        self::assertStringNotContainsString($name, (string) AuditLog::query()->get()->toJson(JSON_UNESCAPED_UNICODE));
        self::assertSame(1, AuditLog::query()->where('action', 'legal.record.people_read')->count(), 'opening a name left no line');
    }

    #[Test]
    public function what_was_masked_is_not_saved_back_and_a_reader_without_the_key_writes_no_names(): void
    {
        $id = $this->record('workforce_document', '', ['document_type' => 'residence', 'person_name' => 'A Person', 'ends_on' => '2026-12-31'], ['retain_until' => '2027-12-31']);
        $clerk = $this->person('clerk', ['legal.view', 'legal.manage_obligations']);

        $this->actingAs($clerk)->patchJson($this->url('compliance-records/'.$id), ['fields' => ['person_name' => LegalFactKey::MASK]])
            ->assertUnprocessable()->assertJsonPath('problems.0', 'masked:fields.person_name');
        $this->patchJson($this->url('compliance-records/'.$id), ['fields' => ['person_name' => 'Somebody Else']])
            ->assertUnprocessable()->assertJsonPath('problems.0', 'needs:legal.view_sensitive_parties');

        // The rest of the entry is theirs to keep up to date.
        $this->patchJson($this->url('compliance-records/'.$id), ['fields' => ['ends_on' => '2027-01-31']])->assertOk()
            ->assertJsonPath('data.ends_on', '2027-01-31');
        self::assertSame('A Person', self::fieldOf($this->actingAs($this->manager())->getJson($this->url('compliance-records/'.$id)), 'person_name'));
    }

    #[Test]
    public function a_person_takes_no_heading_and_needs_a_day_to_forget_them(): void
    {
        $refused = $this->recording('workforce_document', 'Nadia passport', ['document_type' => 'residence', 'person_name' => 'A Person'])->assertUnprocessable();

        self::assertContains('this_kind_takes_no_title', $refused->json('problems'));
        self::assertContains('required:retain_until', $refused->json('problems'));
    }

    #[Test]
    public function money_says_it_is_withheld_and_is_not_a_nought(): void
    {
        $id = $this->record('insurance_policy', 'Public liability', [
            'cover_type' => 'public_liability', 'insurer' => 'Fixture Insurance', 'policy_number' => 'P-1', 'starts_on' => '2026-01-01',
            'insured_sum' => ['amount' => '1000000.500', 'currency' => 'AED'], 'ends_on' => '2027-01-01',
        ]);

        $line = collect($this->actingAs($this->reader())->getJson($this->url('compliance-records/'.$id))->json('data.fields'))->firstWhere('key', 'insured_sum');
        self::assertTrue($line['withheld']);
        self::assertSame(LegalFactKey::MASK, $line['value']);

        $mine = self::fieldOf($this->actingAs($this->manager())->getJson($this->url('compliance-records/'.$id)), 'insured_sum');
        self::assertSame(['AED', 0], [$mine['currency'], bccomp('1000000.5', $mine['amount'], 6)]);
    }

    // ── What an entry says about itself ─────────────────────────────────────────────────────

    #[Test]
    public function an_agreement_that_ran_out_says_so_and_so_do_the_services_that_leaned_on_it(): void
    {
        $agreement = $this->record('processing_agreement', 'Processor terms', [
            'counterparty' => 'Fixture Cloud', 'role' => 'processor', 'signed_version' => 'v2', 'starts_on' => '2025-01-01', 'ends_on' => '2026-06-20',
        ], ['retain_until' => '2030-01-01']);
        $service = $this->record('service_dependency', 'Hosting', [
            'provider' => 'Fixture Cloud', 'service_kind' => 'hosting', 'role' => 'processor', 'hosting_region' => 'AE', 'agreement' => [$agreement],
        ]);

        self::assertSame('expiring', $this->reading($agreement)->json('data.standing'));
        self::assertSame([], $this->findings($service));

        $this->travelTo('2026-06-21 09:00:00');

        self::assertSame('expired', $this->reading($agreement)->json('data.standing'));
        self::assertSame(-1, $this->reading($agreement)->json('data.days_left'));
        self::assertSame(['no_current_agreement'], $this->findings($service));
    }

    #[Test]
    public function a_certificate_with_no_end_date_is_not_current(): void
    {
        $id = $this->record('security_certification', 'Security certificate', ['standard' => 'Fixture 1', 'certificate_number' => 'C-1', 'issuer' => 'Fixture body', 'scope' => 'All', 'starts_on' => '2026-01-01']);

        $this->reading($id)->assertJsonPath('data.standing', 'undated')->assertJsonPath('data.counts', false);
        $this->actingAs($this->manager())->patchJson($this->url('compliance-records/'.$id), ['fields' => ['ends_on' => '2027-06-01']])->assertOk()
            ->assertJsonPath('data.standing', 'current')->assertJsonPath('data.counts', true);
        $this->patchJson($this->url('compliance-records/'.$id), ['fields' => ['ends_on' => '2026-06-14']])
            ->assertJsonPath('data.standing', 'expired')->assertJsonPath('data.counts', false);
    }

    #[Test]
    public function more_installations_than_were_bought_is_an_exception_with_both_numbers(): void
    {
        $id = $this->record('software_licence', 'Design tool', [
            'licensor' => 'Fixture Software', 'product' => 'Design tool', 'licence_type' => 'subscription', 'metric' => 'seats',
            'entitled' => 10, 'deployed' => 10, 'ends_on' => '2026-08-01',
        ]);
        self::assertSame([], $this->findings($id));

        $this->actingAs($this->manager())->patchJson($this->url('compliance-records/'.$id), ['fields' => ['deployed' => 12]])->assertOk();
        $line = $this->reading($id)->json('data.findings.0');
        self::assertSame('over_deployed', $line['key']);
        self::assertStringContainsString('12', $line['en']);
        self::assertStringContainsString('10', $line['ar']);
    }

    #[Test]
    public function a_copyleft_part_in_a_closed_product_waits_for_a_person_and_a_permissive_one_does_not(): void
    {
        $part = fn (string $spdx): int => $this->record('software_component', $spdx, [
            'component' => $spdx, 'component_version' => '1.0', 'spdx_id' => $spdx, 'distribution' => 'proprietary_distributed',
        ]);

        self::assertSame([], $this->findings($part('MIT')));
        $copyleft = $part('GPL-3.0-only');
        self::assertSame(['licence_needs_review'], $this->findings($copyleft));
        self::assertNotSame([], self::fieldOf($this->reading($copyleft), 'obligations'), 'the licence implied nothing');
        self::assertSame(['licence_not_known'], $this->findings($part('Fixture-Licence-9')));

        $this->actingAs($this->manager())->patchJson($this->url('compliance-records/'.$copyleft), [
            'fields' => ['determination' => array_key_first(RecordKindRegistry::get('software_component')->field('determination')->options), 'determination_note' => 'Read by counsel.'],
        ])->assertOk();
        self::assertSame([], $this->findings($copyleft), 'somebody decided and it still asks');
    }

    #[Test]
    public function data_kept_somewhere_else_than_a_rule_requires_names_both_places_and_the_rule(): void
    {
        $id = $this->record('residency_record', 'Customer database', [
            'required_places' => ['AE'], 'actual_place' => 'DE', 'asked_by' => 'statute', 'asked_by_reference' => 'Fixture rule 7',
        ]);

        $line = $this->reading($id)->json('data.findings.0');
        self::assertSame('place_mismatch', $line['key']);

        // The rule's name is held together, or its number would leave it in an Arabic sentence.
        self::assertSame("Stored in Germany, but it has to be in United Arab Emirates. Asked for by: \u{2068}Fixture rule 7\u{2069}.", $line['en']);
        self::assertSame("محفوظة في ألمانيا، ويجب أن تكون في الإمارات العربية المتحدة. الجهة الطالبة: \u{2068}Fixture rule 7\u{2069}.", $line['ar']);

        // The entry itself names the places too, beside the codes a form sends back.
        $fields = collect($this->reading($id)->json('data.fields'))->pluck('value', 'key');
        self::assertSame(['code' => 'DE', 'name' => 'Germany', 'name_ar' => 'ألمانيا'], $fields['actual_place']);
        self::assertSame(['AE'], array_column($fields['required_places'], 'code'));

        // A form chooses from the server's own list, and a code that is no country is refused.
        $places = array_column($this->getJson('/api/v1/legal/compliance-places')->assertOk()->json('data'), 'label', 'value');
        self::assertSame('European Union', $places['EU']);
        self::assertSame('Kuwait', $places['KW']);
        self::assertArrayNotHasKey('ZZ', $places);
        $this->recording('residency_record', 'Nowhere', ['required_places' => ['AE'], 'actual_place' => 'ZZ', 'asked_by' => 'statute', 'asked_by_reference' => 'Fixture rule 7'])
            ->assertStatus(422)->assertJsonPath('problems', ['invalid:fields.actual_place']);
    }

    #[Test]
    public function a_transfer_nobody_justified_is_unresolved(): void
    {
        $id = $this->record('data_transfer', 'Support desk', ['destination' => 'IN', 'data_categories' => ['contact'], 'mechanism' => 'unknown']);
        self::assertSame(['transfer_unresolved'], $this->findings($id));
    }

    // ── Versions and decisions ──────────────────────────────────────────────────────────────

    #[Test]
    public function a_new_version_ends_the_old_one_the_day_before_and_both_stay_readable(): void
    {
        $first = $this->record('published_policy', 'Returns policy', [
            'policy_type' => 'returns', 'locale' => 'ar', 'version_label' => '1', 'location' => 'https://shop.example.test/returns', 'approved_by' => 'A Director', 'starts_on' => '2026-01-01',
        ]);

        $second = (int) $this->actingAs($this->manager())->postJson($this->url("compliance-records/{$first}/versions"), [
            'fields' => ['version_label' => '2', 'starts_on' => '2026-06-01'],
        ])->assertCreated()->json('data.id');

        $old = $this->reading($first);
        $old->assertJsonPath('data.starts_on', '2026-01-01');
        $old->assertJsonPath('data.ends_on', '2026-05-31');
        $old->assertJsonPath('data.status', 'superseded');
        $old->assertJsonPath('data.superseded_by_id', $second);
        $this->reading($second)->assertJsonPath('data.version', 2)->assertJsonPath('data.supersedes_id', $first);

        // The replaced one is closed for good.
        $this->actingAs($this->manager())->patchJson($this->url('compliance-records/'.$first), ['label' => 'x'])->assertUnprocessable();
        $this->getJson($this->url('compliance-records?kind=published_policy'))->assertJsonCount(1, 'data');
        $this->getJson($this->url('compliance-records?kind=published_policy&include_ended=1'))->assertJsonCount(2, 'data');
    }

    #[Test]
    public function a_party_is_confirmed_by_somebody_else_and_a_change_undoes_it(): void
    {
        $id = $this->record('kyc_party', '', [
            'party_role' => array_key_first(RecordKindRegistry::get('kyc_party')->field('party_role')->options),
            'party_kind' => array_key_first(RecordKindRegistry::get('kyc_party')->field('party_kind')->options),
            'party_name' => 'A Person', 'documents_held' => [array_key_first(RecordKindRegistry::get('kyc_party')->field('documents_held')->options)],
            'ends_on' => '2027-01-01', 'review_on' => '2026-12-01',
        ], ['retain_until' => '2030-01-01']);

        self::assertSame(['awaiting_decision'], $this->findings($id));
        $standing = fn (): array => [$this->reading($id)->json('data.standing'), $this->waitingIn('banking_kyc')['entries']['not_counted']];
        self::assertSame(['not_counted', 1], $standing(), 'an entry nobody approved was called current');
        $asked = $this->actingAs($this->manager())->postJson($this->url("compliance-records/{$id}/decision-request"))->assertCreated();
        $asked->assertJsonPath('data.decided.state', 'pending');
        $approval = (int) $asked->json('data.decided.approval_id');

        // Whoever asked cannot answer, however wide their permissions are.
        $this->manager()->role->permissions()->syncWithoutDetaching(
            Permission::query()->where('key', 'legal.approve_actions')->pluck('id'),
        );
        $this->approve($approval);

        $decided = $this->reading($id);
        $decided->assertJsonPath('data.decided.state', 'approved');
        $decided->assertJsonPath('data.decided.decided_by', $this->signer()->name);
        self::assertNotNull($decided->json('data.decided.decided_at'));
        $decided->assertJsonPath('data.counts', true);
        self::assertSame(['current', 0], $standing());

        $this->actingAs($this->manager())->patchJson($this->url('compliance-records/'.$id), ['fields' => ['party_name' => 'Somebody Else']])->assertOk();
        self::assertSame(['not_counted', 1], $standing(), 'an approval of other words still counted');
        $after = $this->reading($id);
        self::assertNotSame('approved', $after->json('data.decided.state'), 'the approval followed a change nobody approved');
        $after->assertJsonPath('data.counts', false);

        // The approvals page carries fingerprints, never the name.
        self::assertStringNotContainsString('A Person', (string) DB::table('approvals')->where('id', $approval)->value('payload'));
    }

    /** @return iterable<string, array{string}> */
    public static function decidedKinds(): iterable
    {
        foreach (RecordKindRegistry::all() as $key => $kind) {
            if ($kind->decided) {
                yield $key => [$key];
            }
        }
    }

    #[Test]
    #[DataProvider('decidedKinds')]
    public function whoever_asks_for_a_decision_cannot_give_it(string $key): void
    {
        $kind = RecordKindRegistry::get($key);
        $this->rule('aml.covered');
        $id = $this->record($key, $kind->namesPeople ? '' : 'Fixture entry', $this->valuesFor($kind), [
            'jurisdiction_id' => $this->country()->id,
            ...($kind->parent === null ? [] : ['parent_record_id' => $this->ancestor($kind->parent)]),
            ...($kind->holdsPersonalData() ? ['retain_until' => '2030-01-01'] : []),
        ]);
        $approval = (int) $this->actingAs($this->manager())->postJson($this->url("compliance-records/{$id}/decision-request"))->assertCreated()->json('data.decided.approval_id');

        $everything = Permission::query()->pluck('id');
        $this->manager()->role->permissions()->syncWithoutDetaching($everything);
        $seen = ['seen_digest' => Approval::query()->findOrFail($approval)->payload_digest];

        $this->actingAs($this->manager()->fresh())->postJson("/api/v1/legal/approvals/{$approval}/approval", $seen)
            ->assertUnprocessable()->assertJsonPath('problems', ['needs_a_second_person']);
        $this->reading($id)->assertJsonPath('data.decided.state', 'pending');

        $this->approve($approval);
        $this->reading($id)->assertJsonPath('data.decided.state', 'approved');
    }

    #[Test]
    public function money_laundering_duties_exist_only_where_an_approved_rule_says_so(): void
    {
        $entry = fn (): TestResponse => $this->recording('aml_risk_assessment', 'Yearly assessment', ['scope' => 'All sales', 'overall' => 'low', 'measures' => 'x', 'starts_on' => '2026-06-01', 'review_on' => '2027-01-01']);

        $entry()->assertUnprocessable()->assertJsonPath('problems.0', 'no_approved_rule_applies');
        $this->ruleForActivity('aml.covered', 'gold');
        $this->activity('cosmetics');
        $entry()->assertUnprocessable();

        $this->activity('gold');
        $this->app->forgetScopedInstances();
        $entry()->assertCreated();
        self::assertNotNull(ComplianceRecord::query()->withoutLegalEntityScope()->sole()->legal_rule_version_id, 'the rule behind it was not kept');
    }

    #[Test]
    public function a_date_read_by_a_machine_is_not_relied_on_until_a_person_confirms_it(): void
    {
        $contract = $this->record('contract', 'Warehouse lease', [
            'contract_type' => 'lease', 'parties' => ['Fixture Landlord'], 'value' => ['amount' => '90000', 'currency' => 'AED'], 'governing_law' => 'Fixture law',
            'starts_on' => '2026-01-01', 'ends_on' => '2027-01-01', 'renewal' => 'none',
        ], ['retain_until' => '2032-01-01']);
        $refused = $this->recording('contract_obligation', 'Notice', ['obligation_type' => 'notice', 'owed_by' => 'us', 'wording' => 'Give notice', 'due_on' => '2026-06-20'], [
            'parent_record_id' => $contract, 'provenance' => 'extracted',
        ])->assertUnprocessable();
        self::assertEqualsCanonicalizing(['required:citation', 'required:confidence'], $refused->json('problems'));

        $id = $this->record('contract_obligation', 'Notice', ['obligation_type' => 'notice', 'owed_by' => 'us', 'wording' => 'Give notice', 'due_on' => '2026-06-20'], [
            'parent_record_id' => $contract, 'provenance' => 'extracted', 'citation' => 'Clause 9: sixty days before the end', 'confidence' => 0.42,
        ]);

        self::assertSame(['not_confirmed'], $this->findings($id));
        $due = $this->actingAs($this->reader())->getJson($this->url('compliance-due-items'))->assertOk();
        self::assertSame(1, $due->json('meta.not_confirmed'));
        self::assertNotContains($id, array_column($due->json('data'), 'subject_id'));

        $this->actingAs($this->manager())->postJson($this->url("compliance-records/{$id}/confirmation"))->assertOk();
        $due = $this->actingAs($this->reader())->getJson($this->url('compliance-due-items'))->assertOk();
        self::assertSame(0, $due->json('meta.not_confirmed'));
        $line = collect($due->json('data'))->firstWhere('subject_id', $id);
        self::assertSame(['contracts', ComplianceModuleRegistry::get('contracts')?->label], [$line['module'], $line['module_label']], 'a date says which area it is in');
        self::assertNotSame($line['module_label'], $line['module_label_ar']);
    }

    #[Test]
    public function a_register_without_a_classification_number_is_incomplete_and_not_wrong(): void
    {
        $declared = [
            'direction' => 'import', 'declaration_number' => 'D-1', 'goods' => 'Fixture goods', 'origin' => 'FR', 'starts_on' => '2026-06-01',
            'ends_on' => '2026-06-30', 'customs_value' => ['amount' => '100', 'currency' => 'AED'], 'duty_status' => 'owed', 'due_on' => '2026-07-15',
        ];

        $line = $this->reading($this->record('customs_declaration', 'June import', $declared));
        $line->assertJsonPath('data.standing', 'incomplete');
        $line->assertJsonPath('data.missing', ['classification_code']);

        // Whether the duty of the period was paid is not known until somebody says so.
        $line = $this->reading($this->record('customs_declaration', 'July import', ['classification_code' => '9018', 'duty_status' => null, ...array_diff_key($declared, ['duty_status' => 1])]));
        $line->assertJsonPath('data.missing', ['duty_status']);

        $due = collect($this->getJson($this->url('compliance-due-items').'?module=customs')->assertOk()->json('data'))->where('event', 'Duty to be paid by');
        self::assertSame(['2026-07-15', '2026-07-15'], $due->pluck('due_on')->all());
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────────────────

    private function reading(int $id): TestResponse
    {
        return $this->actingAs($this->manager())->getJson($this->url('compliance-records/'.$id))->assertOk();
    }

    /** @return list<string> */
    private function findings(int $id): array
    {
        return array_column($this->reading($id)->json('data.findings'), 'key');
    }

    /** What a record sits under, built from the top down. */
    private function ancestor(string $kind): int
    {
        $declared = RecordKindRegistry::get($kind);

        return $this->record($kind, 'What it belongs to', $this->valuesFor($declared), [
            ...($declared->parent === null ? [] : ['parent_record_id' => $this->ancestor($declared->parent)]),
            ...($declared->holdsPersonalData() ? ['retain_until' => '2027-06-30'] : []),
        ]);
    }

    /**
     * A plausible value for every field a register declares, read from the declaration itself.
     *
     * @return array<string, mixed>
     */
    private function valuesFor(RecordKind $kind): array
    {
        $values = [];

        foreach ($kind->fields as $field) {
            $values[$field->key] = match ($field->type) {
                RecordField::TEXT, RecordField::NOTE => 'Fixture text',
                RecordField::NUMBER => 3,
                RecordField::DATE => match ($field->column) {
                    'starts_on' => '2026-01-01', 'ends_on' => '2027-05-01', 'due_on' => '2027-03-01', 'review_on' => '2027-02-01', default => '2026-05-01',
                },
                RecordField::MOMENT => $field->column === 'occurred_at' ? '2026-06-10T06:00:00+00:00' : '2026-06-11T06:00:00+00:00',
                // An entry that never ends has no end date, so these two are not both sent.
                RecordField::YES_NO => $field->key !== 'open_ended',
                RecordField::CHOICE => (string) array_key_first($field->options),
                RecordField::CHOICES => [(string) array_key_first($field->options)],
                RecordField::WORDS => ['First', 'Second'],
                RecordField::AMOUNT => ['amount' => '1250.125', 'currency' => 'AED'],
                RecordField::URL => 'https://shop.example.test/page',
                RecordField::PLACE => 'AE',
                RecordField::PLACES => ['AE', 'EU'],
                RecordField::JURISDICTIONS => [(int) $this->country()->id],
                RecordField::RECORDS => null,
            };
        }

        return array_filter($values, static fn (mixed $value): bool => $value !== null);
    }
}
