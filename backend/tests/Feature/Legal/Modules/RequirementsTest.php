<?php

declare(strict_types=1);

namespace Tests\Feature\Legal\Modules;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleInputs;
use App\Models\AuditLog;
use App\Models\ComplianceRequirement;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorksWithComplianceModules;
use Tests\TestCase;

/** What asks for a requirement, whether it applies, and what it takes to call it met. */
final class RequirementsTest extends TestCase
{
    use RefreshDatabase;
    use WorksWithComplianceModules;

    // ── Who asks ────────────────────────────────────────────────────────────────────────────

    #[Test]
    public function one_list_holds_every_kind_of_source_and_counts_each_apart(): void
    {
        $this->rule('privacy.notice');
        $this->derive();

        foreach (['contract', 'platform_rule', 'internal_policy', 'guidance'] as $class) {
            $this->enter($class)->assertCreated();
        }

        $all = $this->actingAs($this->reader())->getJson($this->url('compliance-requirements'))->assertOk();
        $all->assertJsonCount(5, 'data');

        // Read back from the row and not from what was sent.
        self::assertEqualsCanonicalizing(
            ['statute', 'contract', 'platform_rule', 'internal_policy', 'guidance'],
            array_column($all->json('data'), 'source_class'),
        );

        foreach ($all->json('meta.by_source') as $line) {
            self::assertSame(1, $line['total'], $line['source_class']);

            $one = $this->getJson($this->url('compliance-requirements?source_class='.$line['source_class']))->assertOk();
            $one->assertJsonCount(1, 'data');
            // The counts beside the choices do not move when one is chosen.
            self::assertSame(5, $one->json('meta.total'));
        }

        self::assertArrayNotHasKey('met_share', $all->json('meta'), 'five kinds of source were given one score');
        self::assertCount(5, array_unique(array_column($all->json('meta.by_source'), 'label')));
        self::assertCount(5, array_unique(array_column($all->json('meta.by_source'), 'label_ar')));
    }

    #[Test]
    public function a_workspace_lists_what_its_own_modules_ask_for(): void
    {
        $this->enter('guidance', ['module_key' => 'insurance', 'title' => 'Fixture cover'])->assertCreated();
        $this->enter('guidance', ['module_key' => 'hosting', 'title' => 'Fixture hosting'])->assertCreated();
        $this->enter('guidance', ['module_key' => 'privacy', 'title' => 'Fixture privacy'])->assertCreated();

        $titles = fn (string $workspace): array => $this->actingAs($this->reader())
            ->getJson($this->url('compliance-requirements?workspace='.$workspace))->assertOk()->json('data.*.title');

        // Privacy belongs to both, and is one requirement in either.
        self::assertEqualsCanonicalizing(['Fixture cover', 'Fixture privacy'], $titles('controls'));
        self::assertEqualsCanonicalizing(['Fixture hosting', 'Fixture privacy'], $titles('technology'));
    }

    #[Test]
    public function an_unnamed_or_unknown_source_is_refused(): void
    {
        $this->enter('contract', ['source_class' => 'habit'])->assertUnprocessable()->assertJsonPath('problems.0', 'unknown:source_class');
        $this->enter('contract', ['source_class' => null])->assertUnprocessable();
        self::assertSame(0, ComplianceRequirement::query()->withoutLegalEntityScope()->count());

        $refused = $this->attempt(fn () => ComplianceRequirement::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity()->id, 'module_key' => 'privacy', 'title' => 'x', 'source_class' => 'habit',
        ]));
        self::assertStringContainsString('compliance_requirements_source_class_known', (string) $refused);
    }

    /** @return iterable<string, array{string, array<string, mixed>, string}> */
    public static function borrowedAuthority(): iterable
    {
        yield 'a platform rule without its document' => ['platform_rule', ['document_reference' => null], 'required:document_reference'];
        yield 'a platform rule nobody dated' => ['platform_rule', ['document_retrieved_on' => null], 'required:document_retrieved_on'];
        yield 'a platform rule claiming a rule version' => ['platform_rule', ['legal_rule_version_id' => 1], 'not_for_this_source:legal_rule_version_id'];
        yield 'a contract without its paper' => ['contract', ['agreement_document_id' => null], 'required:agreement_document_id'];
        yield 'a policy nobody approved' => ['internal_policy', ['approved_by_name' => null], 'required:approved_by_name'];
        yield 'guidance from nobody' => ['guidance', ['issuer' => null], 'required:issuer'];
        yield 'a law without a rule' => ['statute', [], 'required:legal_rule_version_id'];
    }

    #[Test]
    #[DataProvider('borrowedAuthority')]
    public function each_source_has_to_show_where_it_comes_from(string $class, array $change, string $problem): void
    {
        $refused = $this->enter($class, $change)->assertUnprocessable();

        self::assertContains($problem, $refused->json('problems'));
        self::assertNotSame('', $refused->json('message'));
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $refused->json('message_ar'));
    }

    #[Test]
    public function a_platform_rule_carries_no_field_a_reader_could_take_for_an_authority(): void
    {
        $line = $this->enter('platform_rule')->assertCreated()->json('data');

        self::assertSame('platform_rule', $line['source_class']);
        self::assertNotContains('authority', array_keys($line));
        self::assertStringNotContainsStringIgnoringCase('gazette', (string) json_encode($line));
        self::assertNull($line['rule'] ?? null);

        // And the database keeps a platform rule from being given a rule version afterwards.
        $version = $this->rule('privacy.notice');
        $refused = $this->attempt(fn () => DB::table('compliance_requirements')->where('id', $line['id'])
            ->update(['legal_rule_version_id' => $version->id, 'legal_rule_id' => $version->legal_rule_id]));
        self::assertStringContainsString('compliance_requirements_a_law_names_its_rule', (string) $refused);
    }

    // ── Whether it applies ──────────────────────────────────────────────────────────────────

    #[Test]
    public function an_activity_adds_its_own_requirements_and_no_others(): void
    {
        $this->ruleForActivity('hosting.registration', 'hosting');
        $this->ruleForActivity('digital_service.marketplace', 'marketplace');

        // Nobody has verified what the business does, so nothing is owed and the page can say why.
        $this->derive();
        self::assertSame(['undecided', 'undecided'], $this->column('applicability'));
        self::assertSame(['unknown', 'unknown'], $this->column('status'));

        $this->activity('hosting');
        $this->derive();

        self::assertSame(['hosting'], ComplianceRequirement::query()->withoutLegalEntityScope()
            ->where('applicability', 'applies')->pluck('module_key')->all());
        self::assertSame('not_applicable', ComplianceRequirement::query()->withoutLegalEntityScope()
            ->where('module_key', 'digital_services')->value('status'));
    }

    #[Test]
    public function a_second_activity_does_not_make_the_first_ones_duty_undecided(): void
    {
        $this->ruleForActivity('hosting.registration', 'hosting');
        $this->activity('retail');
        $this->activity('hosting');
        $this->derive();

        $row = ComplianceRequirement::query()->withoutLegalEntityScope()->sole();
        self::assertSame('applies', $row->applicability);
        self::assertSame(['hosting'], $row->activity_codes, 'the duty was put on the other line of business as well');

        // The page asks about each by the name the entity's file gives it, and not by its code.
        $lines = $this->actingAs($this->reader())->getJson($this->url('compliance-modules/hosting'))->assertOk()->json('data.applicability_lines');
        self::assertSame([['hosting', 'What it does', 'applicable'], ['retail', 'What it does', 'not_applicable']], array_map(
            static fn (array $line): array => [$line['activity_code'], $line['activity'], $line['state']], $lines,
        ));
    }

    #[Test]
    public function a_country_with_only_a_draft_is_not_covered_and_nothing_applies(): void
    {
        $this->rule('privacy.notice', approved: false);
        $summary = $this->derive();

        self::assertSame(0, $summary['applies'] + $summary['added']);

        $line = $this->actingAs($this->reader())->getJson($this->url('compliance-modules/privacy'))->assertOk()->json('data.coverage.0');
        self::assertSame('no_approved_rule_version', $line['state']);
        self::assertSame([], $line['rule_version_ids']);
        self::assertSame(1, $line['drafts'], 'the draft waiting for approval was not mentioned');
        self::assertNotSame('', $line['jurisdiction']['name_ar']);
    }

    #[Test]
    public function the_country_whose_rule_is_approved_is_covered_and_names_the_version(): void
    {
        $version = $this->rule('privacy.notice');

        $answer = $this->actingAs($this->reader())->getJson($this->url('compliance-modules/privacy'))->assertOk();
        $answer->assertJsonPath('data.coverage.0.state', 'covered');
        $answer->assertJsonPath('data.coverage.0.rule_version_ids', [(int) $version->id]);
        $answer->assertJsonPath('data.applicability.state', 'applicable');
    }

    #[Test]
    public function what_has_to_be_held_is_set_against_what_is_held_and_an_unresearched_country_is_not_known(): void
    {
        foreach (['public_liability', 'stock', 'vehicle', 'cyber'] as $cover) {
            $this->rule('insurance.'.$cover);
        }

        $this->rule('insurance.health', ['compare' => ['input' => 'staff', 'op' => '>', 'value' => 0]], [
            'staff' => ['type' => RuleInputs::INTEGER, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::EMPLOYEE_COUNT],
        ]);

        // A second country, where nobody has approved a rule about cover.
        $france = $this->country('FR', 'France', 'Europe/Paris');
        LegalEntityRegistration::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity()->id, 'kind' => 'vat', 'number' => 'FR-1', 'status' => 'active', 'jurisdiction_id' => $france->id,
        ]);
        $this->derive();

        $cover = fn (string $type, array $more = []): int => $this->record('insurance_policy', 'Fixture '.$type, [
            'cover_type' => $type, 'insurer' => 'Fixture Insurance', 'policy_number' => 'P-1',
            'insured_sum' => ['amount' => '1000', 'currency' => 'AED'], 'starts_on' => '2025-06-01', 'ends_on' => now()->addMonths(6)->toDateString(), ...$more,
        ], ['jurisdiction_id' => $this->country()->id]);

        $cover('public_liability');
        $cover('stock', ['ends_on' => '2026-06-14']);
        $cover('vehicle', ['policy_number' => null]);

        $lines = $this->actingAs($this->reader())->getJson($this->url('compliance-modules/insurance'))->assertOk()->json('data.required_and_held');

        self::assertSame(
            ['cyber' => 'missing', 'stock' => 'lapsed', 'vehicle' => 'incomplete', 'health' => 'unknown', 'public_liability' => 'held'],
            collect($lines)->whereNotNull('type')->pluck('state', 'type')->all(),
        );

        $abroad = collect($lines)->whereNull('type')->sole();
        self::assertSame(['France', 'unknown', 'no_approved_rule_version'], [$abroad['jurisdiction']['name'], $abroad['state'], $abroad['because']]);
    }

    #[Test]
    public function a_foreign_address_alone_does_not_put_a_business_under_another_regime(): void
    {
        // The rule asks whether the business sells to the market. The entity has only an address.
        $this->rule(
            'privacy.gdpr_applies',
            ['any_in' => ['input' => 'markets', 'values' => ['FR', 'DE']]],
            ['markets' => ['type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_FACT, 'fact_key' => LegalFactKey::MARKET, 'reads' => RuleInputs::READS_SET]],
        );
        $this->derive();

        $row = ComplianceRequirement::query()->withoutLegalEntityScope()->sole();
        self::assertSame('undecided', $row->applicability);
        self::assertSame('facts_are_missing', $row->applicability_reason);
        self::assertNotSame([], $row->applicability_gaps);
    }

    #[Test]
    public function how_a_service_is_classed_decides_that_service_and_an_unclassed_one_owes_nothing_yet(): void
    {
        $classed = fn (string $class): array => [
            ['compare' => ['input' => 'service_classification', 'op' => '=', 'value' => $class]],
            ['service_classification' => ['type' => RuleInputs::STRING, 'source' => RuleInputs::FROM_SUPPLIED]],
        ];
        $this->rule('digital_service.marketplace_duties', ...$classed('online_marketplace'));
        $this->rule('digital_service.conduit_duties', ...$classed('mere_conduit'));

        $shop = $this->record('digital_service', 'Marketplace', [
            'service_type' => 'marketplace', 'classification' => 'online_marketplace', 'classification_basis' => 'It joins two parties.',
        ], ['jurisdiction_id' => $this->country()->id]);
        $unclassed = $this->record('digital_service', 'Newsletter', ['service_type' => 'content'], ['jurisdiction_id' => $this->country()->id]);

        $this->derive();

        $about = fn (int $id) => ComplianceRequirement::query()->withoutLegalEntityScope()->where('compliance_record_id', $id);
        self::assertSame(1, $about($shop)->where('applicability', 'applies')->count());
        self::assertSame(0, $about($unclassed)->count(), 'a service nobody classed was given duties');

        $line = $this->actingAs($this->reader())->getJson($this->url('compliance-records/'.$unclassed))->assertOk();
        self::assertContains('classification', $line->json('data.missing'));
        self::assertSame([], $line->json('data.requirements'));
    }

    #[Test]
    public function a_conclusion_is_set_aside_when_the_rule_it_was_drawn_about_is_replaced(): void
    {
        $version = $this->rule('privacy.notice');
        $this->derive();
        $id = (int) ComplianceRequirement::query()->withoutLegalEntityScope()->value('id');
        $this->assess($id, 'met', [$this->documentOnFile()->id])->assertCreated();

        $successor = $this->supersedeApprovedRule($version, []);
        $this->derive();

        $line = $this->actingAs($this->reader())->getJson($this->url('compliance-requirements/'.$id))->assertOk();
        $line->assertJsonPath('data.status', 'needs_review');
        $line->assertJsonPath('data.source.rule_version_id', (int) $successor->id);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', (string) $line->json('data.status_reason_ar'));
        // What was concluded about the old text stays, and says which text it was about.
        $line->assertJsonPath('data.assessments.0.rule_version_id', (int) $version->id);
    }

    #[Test]
    public function a_duty_whose_rule_stops_reaching_the_business_is_ended_and_kept(): void
    {
        $this->rule('privacy.notice');
        $this->derive();

        // The business moves to a country nobody has approved a rule for.
        $this->entity()->update(['jurisdiction_id' => $this->country('KW', 'Kuwait', 'Asia/Kuwait')->id, 'country_code' => 'KW']);
        $this->derive();

        $row = ComplianceRequirement::query()->withoutLegalEntityScope()->sole();
        self::assertNotNull($row->retired_at);
        self::assertSame('the_rule_no_longer_governs', $row->retired_because);
        $this->actingAs($this->reader())->getJson($this->url('compliance-requirements'))->assertJsonCount(0, 'data');
        $this->getJson($this->url('compliance-requirements?include_retired=1'))->assertJsonCount(1, 'data');
    }

    #[Test]
    public function a_duty_two_versions_of_whose_rule_disagree_is_undecided_and_not_ended(): void
    {
        $first = $this->rule('privacy.notice');
        $this->derive();
        $id = (int) ComplianceRequirement::query()->withoutLegalEntityScope()->sole()->id;
        $this->assess($id, 'met', [$this->documentOnFile()->id])->assertCreated();

        $this->contestedBy($first, []);
        $this->derive();

        $row = ComplianceRequirement::query()->withoutLegalEntityScope()->sole();
        self::assertNull($row->retired_at, 'the duty was ended because its rule could not be read');
        self::assertSame(['undecided', 'two_versions_of_the_rule_claim_the_date', 'needs_review'], [$row->applicability, $row->applicability_reason, $row->status]);

        // The module says so too, where "no approved rule" would be false: there are two.
        $page = $this->actingAs($this->reader())->getJson($this->url('compliance-modules/privacy'))->assertOk();
        $page->assertJsonPath('data.coverage.0.state', 'approved_versions_disagree');
        $page->assertJsonPath('data.coverage.0.contested.0.title', $first->rule?->title);
        $page->assertJsonPath('data.applicability.state', 'unknown');
        self::assertStringContainsString('Two approved versions', (string) $page->json('data.applicability.basis'));
        self::assertStringContainsString('نسختان معتمدتان', (string) $page->json('data.applicability_lines.0.basis_ar'));
    }

    // ── What it takes to be met ─────────────────────────────────────────────────────────────

    #[Test]
    public function a_document_on_file_does_not_move_a_status(): void
    {
        $id = (int) $this->enter('contract')->json('data.id');
        $document = $this->documentOnFile('A policy somebody uploaded');

        $after = $this->actingAs($this->manager())
            ->postJson($this->url("compliance-requirements/{$id}/evidence"), ['legal_document_id' => $document->id])->assertCreated();

        $after->assertJsonPath('data.status', 'unknown');
        $after->assertJsonCount(1, 'data.evidence');

        // Saying "met" outright is refused, with the document sitting right there.
        $this->patchJson($this->url("compliance-requirements/{$id}"), ['status' => 'met'])
            ->assertUnprocessable()->assertJsonPath('problems.0', 'needs_an_assessment:met');
        self::assertSame('unknown', $this->column('status')[0]);
    }

    #[Test]
    public function met_needs_evidence_a_date_and_a_person(): void
    {
        $id = (int) $this->enter('internal_policy')->json('data.id');

        $this->assess($id, 'met', [])->assertUnprocessable()->assertJsonPath('problems.0', 'required:document_ids');
        $this->assess($id, 'met', [$this->documentOnFile(entity: $this->entityIn($this->country(), 'Another'))->id])
            ->assertUnprocessable()->assertJsonPath('problems.0', 'unknown:legal_document');
        // The day after the company's own: where it is, it can be tomorrow already.
        $tomorrow = app(EntityClock::class)->today($this->entity())->addDay()->toDateString();
        $this->assess($id, 'met', [$this->documentOnFile()->id], ['assessed_on' => $tomorrow])
            ->assertUnprocessable()->assertJsonPath('problems.0', 'in_the_future:assessed_on');

        $done = $this->assess($id, 'met', [$this->documentOnFile()->id])->assertCreated();
        $done->assertJsonPath('data.status', 'met');
        self::assertSame($this->manager()->name, $done->json('data.assessments.0.assessed_by'));

        // The database refuses the same shortcut to anybody who reaches the table another way.
        $other = (int) $this->enter('guidance')->json('data.id');
        $refused = $this->attempt(fn () => DB::table('compliance_requirements')->where('id', $other)->update(['status' => 'met']));
        self::assertStringContainsString('marked met and its assessment does not say so', (string) $refused);
    }

    #[Test]
    public function a_duty_resting_on_a_policy_on_file_is_judged_against_one_version_of_it(): void
    {
        $terms = ['policy_type' => 'returns', 'locale' => 'en', 'version_label' => '4', 'location' => 'https://example.test/returns', 'approved_by' => 'A director', 'starts_on' => '2026-01-01'];
        $policy = $this->record('published_policy', 'Returns policy', $terms);
        $this->grant($this->manager(), $another = $this->entityIn($this->country(), 'Another'));
        $theirs = $this->record('published_policy', 'Somebody else\'s', $terms, entity: $another);

        $this->enter('internal_policy', ['policy_record_id' => $theirs])->assertUnprocessable()->assertJsonPath('problems.0', 'unknown:policy_record_id');

        $entered = $this->enter('internal_policy', ['policy_record_id' => $policy])->assertCreated()->json('data');
        self::assertSame(
            ['Returns policy', 1, 'e_commerce'],
            [$entered['source']['policy']['label'], $entered['source']['policy']['version'], $entered['source']['policy']['module']],
        );

        $paper = $this->documentOnFile()->id;
        $this->assess($entered['id'], 'met', [$paper])->assertUnprocessable()->assertJsonPath('problems.0', 'required:policy_record_id');
        $this->assess($entered['id'], 'met', [$paper], ['policy_record_id' => $policy])
            ->assertCreated()->assertJsonPath('data.assessments.0.policy_record_id', $policy);
    }

    #[Test]
    public function an_older_assessment_is_kept_and_does_not_replace_a_newer_one(): void
    {
        $id = (int) $this->enter('contract')->json('data.id');
        $this->assess($id, 'not_met', [], ['assessed_on' => now()->toDateString()])->assertCreated();
        $late = $this->assess($id, 'met', [$this->documentOnFile()->id], ['assessed_on' => now()->subMonth()->toDateString()])->assertCreated();

        $late->assertJsonPath('data.status', 'not_met');
        $late->assertJsonCount(2, 'data.assessments');
    }

    #[Test]
    public function the_share_met_counts_the_unknown_against_it_and_shows_every_bucket(): void
    {
        $ids = array_map(fn (int $n): int => (int) $this->enter('contract', ['title' => 'Duty '.$n])->json('data.id'), range(1, 4));
        $this->assess($ids[0], 'met', [$this->documentOnFile()->id])->assertCreated();
        $this->assess($ids[1], 'not_met', [])->assertCreated();
        $this->actingAs($this->manager())->patchJson($this->url('compliance-requirements/'.$ids[2]), [
            'status' => 'blocked', 'status_reason' => 'Waiting for the other party.',
        ])->assertOk();

        $meta = $this->actingAs($this->reader())->getJson($this->url('compliance-requirements'))->json('meta');
        self::assertSame(1, $meta['by_status']['met']);
        self::assertSame(1, $meta['by_status']['not_met']);
        self::assertSame(1, $meta['by_status']['blocked']);
        self::assertSame(1, $meta['by_status']['unknown'], 'the one nobody assessed disappeared');

        $share = collect($meta['by_source'])->sole()['met_share'];
        // One in four. Leaving out the unknown and the blocked would have said one in two.
        self::assertSame(0, bccomp('25', (string) $share['value'], 4), 'the share met was '.$share['value']);
        // Two of the four have no assessment, so it is a floor and says so.
        self::assertSame('estimated', $share['state']);
    }

    #[Test]
    public function blocked_says_by_what_and_every_move_leaves_a_line(): void
    {
        $id = (int) $this->enter('contract')->json('data.id');

        $this->actingAs($this->manager())->patchJson($this->url('compliance-requirements/'.$id), ['status' => 'blocked'])
            ->assertUnprocessable()->assertJsonPath('problems.0', 'required:status_reason');
        $this->patchJson($this->url('compliance-requirements/'.$id), ['status' => 'blocked', 'status_reason' => 'No access to the portal.'])->assertOk();

        $line = AuditLog::query()->where('action', 'legal.requirement.status_changed')->sole();
        self::assertEquals(['from' => 'unknown', 'to' => 'blocked'], $line->changes['status']);
        self::assertSame((int) $this->manager()->id, (int) $line->user_id);
        self::assertStringNotContainsString('portal', (string) json_encode([$line->changes, $line->context]));
    }

    #[Test]
    public function a_derived_requirement_is_not_reworded_and_its_due_date_is_the_laws(): void
    {
        $this->rule('privacy.notice');
        $this->derive();
        $id = (int) ComplianceRequirement::query()->withoutLegalEntityScope()->value('id');

        $this->actingAs($this->manager())->patchJson($this->url('compliance-requirements/'.$id), ['title' => 'Something softer'])
            ->assertUnprocessable()->assertJsonPath('problems.0', 'decided_by_the_rule:title');
    }

    // ── Controls and tasks ──────────────────────────────────────────────────────────────────

    #[Test]
    public function a_requirement_no_control_answers_is_unknown_and_not_a_failure(): void
    {
        $id = (int) $this->enter('contract', ['module_key' => 'cybersecurity'])->json('data.id');
        $line = $this->actingAs($this->reader())->getJson($this->url('compliance-requirements/'.$id))->assertOk();

        $line->assertJsonPath('data.status', 'unknown');
        $line->assertJsonPath('data.controls.state', 'unknown');
        $line->assertJsonPath('data.controls.controls', []);

        $control = $this->actingAs($this->manager())->postJson($this->url('internal-controls'), [
            'control_key' => 'access.review', 'title' => 'Access review',
        ])->assertCreated()->json('data.id');

        $linked = $this->postJson($this->url("compliance-requirements/{$id}/controls"), ['compliance_control_id' => $control])->assertCreated();
        $linked->assertJsonPath('data.status', 'unknown');
        // Half a definition is not a control that works, and not one that failed either.
        $linked->assertJsonPath('data.controls.state', 'not_tested');
    }

    #[Test]
    public function the_review_of_a_requirement_is_somebodys_task(): void
    {
        $id = (int) $this->enter('contract')->json('data.id');
        $ask = fn () => $this->actingAs($this->manager())->postJson($this->url("compliance-requirements/{$id}/review-task"), [
            'assigned_to' => $this->reader()->id, 'target_on' => now()->addWeek()->toDateString(),
        ])->assertCreated();
        $ask();

        $this->assertDatabaseHas('tasks', [
            'kind' => 'compliance_review', 'subject_id' => $id, 'assigned_to' => $this->reader()->id,
            'legal_entity_id' => $this->entity()->id,
        ]);

        // Asked for twice it is still one review, and one line on the trail.
        $ask();
        $line = DB::table('audit_logs')->where('action', 'legal.task.opened')->sole();
        self::assertSame([$this->manager()->id, $this->entity()->id, $this->reader()->id], [
            $line->user_id, json_decode($line->context, true)['legal_entity_id'], json_decode($line->context, true)['assigned_to'],
        ]);
    }

    /** Asked for and forgotten looks like asked for and done, unless the page says who has it. */
    #[Test]
    public function the_page_says_who_was_asked_to_review_it_by_when_and_whether_they_did(): void
    {
        $page = $this->url('compliance-requirements/'.(int) $this->enter('contract')->json('data.id'));
        $by = now()->addWeek()->toDateString();
        $ask = fn (User $of) => $this->actingAs($this->manager())->postJson($page.'/review-task', ['assigned_to' => $of->id, 'target_on' => $by]);

        self::assertSame([], $this->actingAs($this->manager())->getJson($page)->assertOk()->json('data.work'));
        $task = (int) $ask($this->reader())->assertCreated()->json('data.task_id');

        $asked = $this->getJson($page)->assertOk()->json('data.work.0');
        self::assertSame([$this->reader()->name, $this->manager()->name, $by, 'open', null], [$asked['holder'], $asked['asked_by'], $asked['target_on'], $asked['state']['code'], $asked['done_at']]);
        self::assertSame($task, $asked['hand_on']['id']);
        self::assertNull($this->actingAs($this->reader())->getJson($page)->assertOk()->json('data.work.0.hand_on'));

        // One review at a time. A second person is given that one, and is not asked for another.
        $ask($this->signer())->assertUnprocessable()->assertJsonPath('problems.0', 'a_review_is_open');
        $this->postJson("/api/v1/legal/tasks/{$task}/assignment", ['assigned_to' => $this->signer()->id])->assertOk();

        $this->actingAs($this->signer())->postJson("/api/v1/legal/inbox/tasks/{$task}/progress", ['state' => 'done', 'completion_note' => 'Still as it stands.'])->assertOk();
        $done = $this->getJson($page)->assertOk()->json('data.work.0');
        self::assertSame(['done', $this->signer()->name, 'Still as it stands.', null], [$done['state']['code'], $done['done_by'], $done['done_note'], $done['hand_on']]);
        // Reviewed is not met. The requirement stands where it stood.
        self::assertNotSame('met', $this->getJson($page)->json('data.status'));
    }

    #[Test]
    public function reading_does_not_let_anybody_write(): void
    {
        $id = (int) $this->enter('contract')->json('data.id');

        $this->actingAs($this->reader())->patchJson($this->url('compliance-requirements/'.$id), ['status' => 'blocked', 'status_reason' => 'x'])->assertForbidden();
        $this->postJson($this->url('compliance-requirements/derivation'))->assertForbidden();
        $this->postJson($this->url("compliance-requirements/{$id}/assessments"), [])->assertForbidden();
    }

    #[Test]
    public function no_law_asks_anything_of_a_company_that_does_not_exist_yet(): void
    {
        $this->rule('privacy.duty.notice');
        $planned = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Planned fixture', 'kind' => 'planned', 'status' => 'draft',
            'country_code' => 'AE', 'jurisdiction_id' => $this->country()->id,
        ]);
        $this->grant($this->manager(), $planned);

        $this->actingAs($this->manager())->postJson($this->url('compliance-requirements/derivation', $planned))
            ->assertUnprocessable()
            ->assertJsonPath('problems', ['entity_not_formed_yet'])
            ->assertJsonPath('details.0.en', 'This company does not exist yet, so no law asks anything of it.');
        self::assertSame([], $this->column('id'));

        // The same rule and the same country, for a company that does exist.
        self::assertSame(1, $this->derive()['added']);
    }

    // ── Helpers ─────────────────────────────────────────────────────────────────────────────

    /** @return array<string, int> */
    private function derive(): array
    {
        return $this->actingAs($this->manager())->postJson($this->url('compliance-requirements/derivation'))->assertOk()->json('data');
    }

    /** A requirement of one class with everything that class has to show. */
    private function enter(string $class, array $change = [])
    {
        $provenance = match ($class) {
            'contract' => ['counterparty' => 'Fixture Payments Co.', 'agreement_document_id' => $this->documentOnFile('Merchant agreement')->id, 'clause' => '4.2'],
            'platform_rule' => [
                'platform' => 'apple', 'document_reference' => 'guidelines/5.1', 'document_title' => 'Review guidelines',
                'document_version' => '2026-06', 'document_retrieved_on' => now()->subWeek()->toDateString(),
            ],
            'internal_policy' => ['approved_by_name' => 'Fixture Director', 'approved_on' => '2026-02-01'],
            'guidance' => ['issuer' => 'Fixture standards body'],
            default => [],
        };

        return $this->actingAs($this->manager())->postJson($this->url('compliance-requirements'), [
            'module_key' => 'privacy', 'source_class' => $class, 'title' => 'Fixture duty', ...$provenance, ...$change,
        ]);
    }

    /** @param  list<int>  $documents */
    private function assess(int $id, string $outcome, array $documents, array $change = [])
    {
        return $this->actingAs($this->manager())->postJson($this->url("compliance-requirements/{$id}/assessments"), [
            'outcome' => $outcome, 'assessed_on' => now()->toDateString(), 'note' => 'What was looked at.', 'document_ids' => $documents, ...$change,
        ]);
    }

    /** @return list<mixed> */
    private function column(string $column): array
    {
        return ComplianceRequirement::query()->withoutLegalEntityScope()->orderBy('id')->pluck($column)->all();
    }

    /** The database's refusal in words, inside a savepoint so the test can go on. */
    private function attempt(callable $write): ?string
    {
        DB::beginTransaction();

        try {
            $write();

            return null;
        } catch (\Throwable $refused) {
            return $refused->getMessage();
        } finally {
            DB::rollBack();
        }
    }
}
