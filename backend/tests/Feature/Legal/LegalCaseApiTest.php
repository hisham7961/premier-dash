<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Cases\CaseFile;
use App\Domain\Legal\Cases\CaseVocabulary;
use App\Domain\Legal\Risk\RiskRegister;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\Currency;
use App\Models\Jurisdiction;
use App\Models\LegalCase;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §21's case file — V4 R21.18.
 *
 * *"Build a legal case file covering disputes, claims, objections, appeals, proceedings and
 * violations … so an objection records the penalty it contests"*, and *"the case detail renders the
 * chain violation to penalty to objection to appeal without losing the link at any step."*
 *
 * The chain is what most of these cases are about. Every link in it is a different kind of fact,
 * and the way a case file goes wrong is that one of them is flattened into "related" — after which
 * nobody can tell which way round an objection and a penalty stand.
 */
final class LegalCaseApiTest extends TestCase
{
    use RefreshDatabase;

    private ?LegalEntity $entity = null;

    private ?Jurisdiction $jurisdictionRow = null;

    /** @var array<string, User> */
    private array $readers = [];

    #[Test]
    public function the_vocabulary_gives_a_client_the_stages_each_type_may_move_through(): void
    {
        // The part a client cannot guess. A form built from one shared stage list would offer an
        // objection a pleadings stage, which the server refuses.
        $response = $this->actingAs($this->readerWith([Permissions::LEGAL_VIEW]))
            ->getJson('/api/v1/legal/case-vocabulary');

        $response->assertOk();

        self::assertSame(CaseVocabulary::TYPES, $response->json('data.types'));
        self::assertCount(6, $response->json('data.types'));
        self::assertSame(
            CaseVocabulary::STAGES_BY_TYPE[CaseVocabulary::OBJECTION],
            $response->json('data.stages_by_type.objection'),
        );
        self::assertNotContains(CaseVocabulary::PLEADINGS, $response->json('data.stages_by_type.objection'));
        self::assertContains(CaseVocabulary::PLEADINGS, $response->json('data.stages_by_type.proceeding'));
    }

    #[Test]
    public function all_six_kinds_of_matter_can_be_opened(): void
    {
        // R21.18 names six, and they are not six severities of one thing: a violation is something
        // the business is said to have done, a claim is something it says is owed to it.
        $penalty = $this->riskWithPenalty();

        foreach (CaseVocabulary::TYPES as $type) {
            $contested = in_array($type, CaseVocabulary::CONTESTS_SOMETHING, true)
                ? ['contests_risk_id' => (int) $penalty->id]
                : [];

            $response = $this->actingAs($this->writer())
                ->postJson($this->url(), [...$this->payload(), 'type' => $type, ...$contested]);

            $response->assertCreated();
            self::assertSame($type, $response->json('data.type'));

            // Whatever the type, it starts a draft: a case that could be opened `decided` is a
            // case whose outcome is whatever somebody typed.
            self::assertSame(CaseVocabulary::DRAFT, $response->json('data.stage'));
        }
    }

    #[Test]
    public function an_objection_is_refused_unless_it_names_the_penalty_it_contests(): void
    {
        /*
         * R21.18's own sentence. A contesting case that names nothing is a record that the business
         * disagreed, with no record of what with — the one thing a case file exists to hold.
         */
        $refused = $this->actingAs($this->writer())
            ->postJson($this->url(), [...$this->payload(), 'type' => CaseVocabulary::OBJECTION]);

        $refused->assertStatus(422);
        self::assertContains('a_contest_names_what_it_contests', $refused->json('problems'));

        $accepted = $this->actingAs($this->writer())->postJson($this->url(), [
            ...$this->payload(),
            'type' => CaseVocabulary::OBJECTION,
            'contests_risk_id' => (int) $this->riskWithPenalty()->id,
        ]);

        $accepted->assertCreated();
        self::assertSame(1, $accepted->json('data.risk_count'));
    }

    #[Test]
    public function the_chain_runs_from_the_violation_to_the_penalty_to_the_objection_to_the_appeal(): void
    {
        /*
         * R21.18's acceptance, end to end. Four steps, three different kinds of link, and the test
         * is that none of them is lost: the appeal knows the objection, the objection knows the
         * penalty, and the penalty is read off the risk rather than copied anywhere.
         */
        $penalty = $this->riskWithPenalty();

        $violation = $this->openCase([
            'type' => CaseVocabulary::VIOLATION,
            'title' => 'Late filing of the Q3 return',
            'title_ar' => 'تأخّر تقديم إقرار الربع الثالث',
        ]);

        $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$violation->id.'/risks', [
                'legal_risk_id' => (int) $penalty->id,
                'link' => CaseVocabulary::CONCERNS,
            ])
            ->assertCreated();

        $objection = $this->openCase([
            'type' => CaseVocabulary::OBJECTION,
            'title' => 'Objection to the late-filing penalty',
            'title_ar' => 'اعتراض على غرامة التأخير',
            'contests_risk_id' => (int) $penalty->id,
        ]);

        $appeal = $this->openCase([
            'type' => CaseVocabulary::APPEAL,
            'title' => 'Appeal against the objection decision',
            'title_ar' => 'استئناف على قرار الاعتراض',
            'contests_case_id' => (int) $objection->id,
        ]);

        // Read from the top of the chain down.
        $response = $this->actingAs($this->fullReader())->getJson($this->url().'/'.$appeal->id);

        $response->assertOk();

        // Up: the appeal contests the objection.
        self::assertSame([(int) $objection->id], array_column($response->json('data.chain.contests'), 'id'));
        self::assertSame(CaseVocabulary::OBJECTION, $response->json('data.chain.contests.0.type'));

        // And from the objection: down to the appeal, sideways to the penalty.
        $fromObjection = $this->actingAs($this->fullReader())->getJson($this->url().'/'.$objection->id);

        $fromObjection->assertOk();

        self::assertSame([(int) $appeal->id], array_column($fromObjection->json('data.chain.contested_by'), 'id'));

        $risks = $fromObjection->json('data.chain.risks');

        self::assertCount(1, $risks);
        self::assertSame(CaseVocabulary::CONTESTS_PENALTY, $risks[0]['link']);
        self::assertSame((int) $penalty->id, $risks[0]['risk_id']);

        // The figure is read off the risk, where §35's basis says what it rests on.
        self::assertSame('4500.000000', $risks[0]['risk']['penalty']['amount']);
        self::assertSame(RiskVocabulary::IMPOSED, $risks[0]['risk']['penalty']['basis']);

        // And the violation still names the same risk, under its own kind of link.
        $fromViolation = $this->actingAs($this->fullReader())->getJson($this->url().'/'.$violation->id);

        self::assertSame(CaseVocabulary::CONCERNS, $fromViolation->json('data.chain.risks.0.link'));
        self::assertSame((int) $penalty->id, $fromViolation->json('data.chain.risks.0.risk_id'));
    }

    #[Test]
    public function a_case_cannot_contest_itself_or_close_a_loop(): void
    {
        /*
         * A row-level CHECK sees one hop. A contests B contests C contests A is invisible to every
         * one of them, and the chain renderer would walk it for ever — so the walk happens before
         * the link is written.
         */
        $a = $this->openCase(['title' => 'A', 'title_ar' => 'أ']);
        $b = $this->openCase(['title' => 'B', 'title_ar' => 'ب', 'contests_case_id' => (int) $a->id]);
        $c = $this->openCase(['title' => 'C', 'title_ar' => 'ج', 'contests_case_id' => (int) $b->id]);

        $itself = $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$a->id.'/contest', ['contests_case_id' => (int) $a->id]);

        $itself->assertStatus(422);
        self::assertSame(['a_case_does_not_contest_itself'], $itself->json('problems'));

        $loop = $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$a->id.'/contest', ['contests_case_id' => (int) $c->id]);

        $loop->assertStatus(422);
        self::assertSame(['a_contest_chain_does_not_loop'], $loop->json('problems'));

        // And the chain still reads, which is the point of refusing.
        $this->actingAs($this->fullReader())->getJson($this->url().'/'.$c->id)->assertOk();
    }

    #[Test]
    public function a_case_moves_only_along_its_own_types_stages(): void
    {
        // An objection is reviewed by the authority that made the decision; a proceeding goes
        // through pleadings. Offering either the other's stages would be offering a refusal.
        $objection = $this->openCase([
            'type' => CaseVocabulary::OBJECTION,
            'contests_risk_id' => (int) $this->riskWithPenalty()->id,
        ]);

        $refused = $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$objection->id.'/stage', ['stage' => CaseVocabulary::PLEADINGS]);

        $refused->assertStatus(422);
        self::assertSame(['cannot_move:objection:draft:pleadings'], $refused->json('problems'));

        // Lodging it needs the date it was filed.
        $undated = $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$objection->id.'/stage', ['stage' => CaseVocabulary::LODGED]);

        $undated->assertStatus(422);
        self::assertSame(['missing:filed_on'], $undated->json('problems'));

        $lodged = $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$objection->id.'/stage', [
                'stage' => CaseVocabulary::LODGED,
                'filed_on' => '2026-11-20',
                'action_deadline' => '2027-01-20',
            ]);

        $lodged->assertOk();
        self::assertSame(CaseVocabulary::LODGED, $lodged->json('data.stage'));
        self::assertSame('2027-01-20', $lodged->json('data.action_deadline'));

        // Backwards is refused: a case that went back a stage is one somebody is rewriting.
        $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$objection->id.'/stage', ['stage' => CaseVocabulary::DRAFT])
            ->assertStatus(422);
    }

    #[Test]
    public function a_decision_names_the_day_it_was_made_and_what_it_held(): void
    {
        // A decided case with no date is an outcome nobody can place in time, and every deadline
        // that runs from a decision would run from nothing.
        $case = $this->openCase([
            'type' => CaseVocabulary::OBJECTION,
            'contests_risk_id' => (int) $this->riskWithPenalty()->id,
        ]);

        $this->actingAs($this->writer())->postJson($this->url().'/'.$case->id.'/stage', [
            'stage' => CaseVocabulary::LODGED,
            'filed_on' => '2026-11-20',
        ])->assertOk();

        $undated = $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$case->id.'/stage', ['stage' => CaseVocabulary::DECIDED]);

        $undated->assertStatus(422);
        self::assertSame(['missing:decision_on'], $undated->json('problems'));

        $wordless = $this->actingAs($this->writer())->postJson($this->url().'/'.$case->id.'/stage', [
            'stage' => CaseVocabulary::DECIDED,
            'decision_on' => '2026-12-15',
        ]);

        $wordless->assertStatus(422);
        self::assertSame(['missing:decision_summary'], $wordless->json('problems'));

        $decided = $this->actingAs($this->writer())->postJson($this->url().'/'.$case->id.'/stage', [
            'stage' => CaseVocabulary::DECIDED,
            'decision_on' => '2026-12-15',
            'decision_summary' => 'The objection was refused and the penalty stands.',
            'decision_summary_ar' => 'رُفض الاعتراض وبقيت الغرامة قائمة.',
        ]);

        $decided->assertOk();
        self::assertTrue($decided->json('data.is_closed'));

        // Over is over: a new matter is a new case, so the record of what was decided survives.
        $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$case->id.'/stage', ['stage' => CaseVocabulary::UNDER_REVIEW])
            ->assertStatus(422);
    }

    #[Test]
    public function a_reader_without_the_parties_grant_sees_the_matter_and_not_the_other_side(): void
    {
        /*
         * The counterparty is the sharpest of the gated fields: on a case brought against the
         * business it may be a former employee, and the forum's name is not a substitute — "the
         * Labour Court" plus a date identifies a person to a colleague who knows.
         */
        $case = $this->openCase([
            'counterparty' => 'Al-Rayyan Trading WLL',
            'reference' => 'TAX/OBJ/2026/4471',
            'type' => CaseVocabulary::OBJECTION,
            'contests_risk_id' => (int) $this->riskWithPenalty()->id,
        ]);

        $response = $this->actingAs($this->readerWith([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
        ]))->getJson($this->url().'/'.$case->id);

        $response->assertOk();

        self::assertNull($response->json('data.counterparty'));
        self::assertNull($response->json('data.title'));
        self::assertNull($response->json('data.description'));
        self::assertNull($response->json('data.reference'));
        self::assertTrue($response->json('data.masked'));
        self::assertStringNotContainsString('Al-Rayyan', $response->getContent() ?: '');

        // And what a compliance centre is for is all still there.
        self::assertSame(CaseVocabulary::OBJECTION, $response->json('data.type'));
        self::assertSame(CaseVocabulary::AUTHORITY, $response->json('data.forum'));
        self::assertNotNull($response->json('data.action_deadline'));
    }

    #[Test]
    public function a_reader_without_the_exposure_grant_sees_the_chain_without_its_figures(): void
    {
        // The penalty lives on the risk, so the gate is applied where the chain reads it — and
        // withheld as a block, because a currency and a basis with no amount still say roughly how
        // much.
        $case = $this->openCase([
            'type' => CaseVocabulary::OBJECTION,
            'contests_risk_id' => (int) $this->riskWithPenalty()->id,
        ]);

        $response = $this->actingAs($this->readerWith([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
        ]))->getJson($this->url().'/'.$case->id);

        $response->assertOk();

        $risk = $response->json('data.chain.risks.0.risk');

        self::assertNull($risk['penalty']);
        self::assertTrue($risk['exposure_withheld']);
        self::assertStringNotContainsString('4500', $response->getContent() ?: '');

        // The link and the severity are not gated: that there IS a penalty being contested, and
        // how serious the risk behind it is, is the shape of the matter rather than its figures.
        self::assertSame(CaseVocabulary::CONTESTS_PENALTY, $response->json('data.chain.risks.0.link'));
        self::assertSame(RiskVocabulary::HIGH, $risk['severity']);
    }

    #[Test]
    public function a_case_cannot_cite_a_risk_of_another_entity(): void
    {
        /*
         * The composite foreign key is what makes the chain safe to walk: without it a case of one
         * entity could cite a risk of another, and a reader of the first would read the second's
         * penalty straight off the chain.
         */
        $case = $this->openCase();

        /** @var LegalEntity $theirs */
        $theirs = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Someone Else Holdings',
            'name_ar' => 'شركة أخرى',
            'country_code' => 'KW',
            'status' => 'active',
        ]);

        $strayId = (int) LegalRisk::query()->withoutLegalEntityScope()->insertGetId([
            'legal_entity_id' => $theirs->id,
            'title' => 'Not yours',
            'title_ar' => 'ليست لك',
            'description' => 'A risk belonging to another legal person.',
            'description_ar' => 'مخاطرة تخص شخصاً اعتبارياً آخر.',
            'severity' => RiskVocabulary::HIGH,
            'likelihood' => RiskVocabulary::LIKELY,
            'provenance' => 'observed',
            'determination' => RiskVocabulary::POSSIBLE,
            'remediation_state' => RiskVocabulary::OPEN,
            'detected_on' => '2026-11-01',
            'recorded_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $refused = $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$case->id.'/risks', [
                'legal_risk_id' => $strayId,
                'link' => CaseVocabulary::CONCERNS,
            ]);

        $refused->assertStatus(422);
        self::assertSame(['risk_not_found'], $refused->json('problems'));
    }

    #[Test]
    public function a_forum_that_is_not_in_this_platform_names_itself(): void
    {
        // Without this a case "before a court" is a case nobody can find the file of.
        $refused = $this->actingAs($this->writer())->postJson($this->url(), [
            ...$this->payload(),
            'type' => CaseVocabulary::PROCEEDING,
            'forum' => CaseVocabulary::COURT,
            'authority_id' => null,
            'forum_name' => null,
        ]);

        $refused->assertStatus(422);
        self::assertContains('a_forum_is_named', $refused->json('problems'));

        // A matter between the parties is before nobody, and needs no forum name.
        $this->actingAs($this->writer())->postJson($this->url(), [
            ...$this->payload(),
            'type' => CaseVocabulary::DISPUTE,
            'forum' => CaseVocabulary::BETWEEN_THE_PARTIES,
            'authority_id' => null,
            'forum_name' => null,
        ])->assertCreated();
    }

    #[Test]
    public function a_decision_cannot_be_written_onto_a_case_without_a_stage_saying_so(): void
    {
        // A decision is recorded by moving the stage, which insists on the date and on what the
        // decision held in both languages. Written straight onto the case it would get past all of
        // it, leaving an outcome on a draft with no stage saying so. Refused, not dropped.
        $refused = $this->actingAs($this->writer())->postJson($this->url(), [
            ...$this->payload(),
            'decision_summary' => 'The authority upheld the assessment.',
            'decision_on' => '2026-12-15',
        ]);

        $refused->assertStatus(422);
        self::assertContains('a_decision_is_recorded_by_the_stage', $refused->json('problems'));
    }

    #[Test]
    public function a_model_may_propose_a_case_and_may_not_record_a_decision_on_it(): void
    {
        // §33, one step on from the risk register's version. Recording what an authority held from
        // a document a model read would be this platform asserting the decision itself.
        $proposal = $this->openCase(['provenance' => 'ai_proposed', 'type' => CaseVocabulary::CLAIM]);

        $this->actingAs($this->writer())->postJson($this->url().'/'.$proposal->id.'/stage', [
            'stage' => CaseVocabulary::LODGED,
            'filed_on' => '2026-11-20',
        ])->assertOk();

        $refused = $this->actingAs($this->writer())->postJson($this->url().'/'.$proposal->id.'/stage', [
            'stage' => CaseVocabulary::DECIDED,
            'decision_on' => '2026-12-15',
            'decision_summary' => 'The authority upheld the assessment.',
            'decision_summary_ar' => 'أيّدت الجهة الربط.',
        ]);

        $refused->assertStatus(422);
        self::assertSame(['a_proposal_records_no_decision'], $refused->json('problems'));

        $proposed = $this->actingAs($this->writer())->postJson($this->url(), [
            ...$this->payload(),
            'provenance' => 'ai_proposed',
        ]);

        $proposed->assertCreated();
        self::assertTrue($proposed->json('data.is_proposal'));

        /*
         * In the file, marked, counted apart, and filterable — R21.19's shape. Two proposals by
         * now: the one this case opened to try the decision on, and the one just created. Both are
         * listed, because a review queue nobody can open is a queue nothing leaves.
         */
        $index = $this->actingAs($this->fullReader())->getJson($this->url());

        self::assertSame(2, $index->json('meta.proposals'));
        self::assertCount(2, $index->json('data'));

        $this->actingAs($this->fullReader())
            ->getJson($this->url().'?authoritative=1')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $this->actingAs($this->fullReader())
            ->getJson($this->url().'?authoritative=0')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    #[Test]
    public function only_a_draft_is_revisable(): void
    {
        // A draft authorises nothing and is freely editable; once it is lodged the file is what was
        // filed, and a correction belongs in a stage note rather than in a rewrite.
        $case = $this->openCase(['type' => CaseVocabulary::CLAIM]);

        $this->actingAs($this->writer())
            ->patchJson($this->url().'/'.$case->id, [...$this->payload(), 'type' => CaseVocabulary::CLAIM, 'title' => 'Revised'])
            ->assertOk()
            ->assertJsonPath('data.title', 'Revised');

        $this->actingAs($this->writer())->postJson($this->url().'/'.$case->id.'/stage', [
            'stage' => CaseVocabulary::LODGED,
            'filed_on' => '2026-11-20',
        ])->assertOk();

        $refused = $this->actingAs($this->writer())
            ->patchJson($this->url().'/'.$case->id, [...$this->payload(), 'type' => CaseVocabulary::CLAIM, 'title' => 'Again']);

        $refused->assertStatus(422);
        self::assertSame(['only_a_draft_is_revisable:lodged'], $refused->json('problems'));
    }

    #[Test]
    public function the_file_is_closed_to_a_reader_without_the_centre(): void
    {
        $this->openCase();

        $this->actingAs($this->readerWith([Permissions::DASHBOARD_VIEW]))
            ->getJson($this->url())
            ->assertForbidden();
    }

    // ── fixtures ──────────────────────────────────────────────────────────────────────────────

    private function url(): string
    {
        return '/api/v1/legal/entities/'.$this->entity()->id.'/cases';
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return [
            'type' => CaseVocabulary::DISPUTE,
            'forum' => CaseVocabulary::AUTHORITY,
            'posture' => CaseVocabulary::BROUGHT_AGAINST_US,
            'title' => 'A matter with the tax authority',
            'title_ar' => 'مسألة مع الجهة الضريبية',
            'description' => 'The authority has questioned the Q3 return.',
            'description_ar' => 'استفسرت الجهة عن إقرار الربع الثالث.',
            'jurisdiction_id' => (int) $this->jurisdiction()->id,
            'forum_name' => 'The tax authority',
            'action_deadline' => '2027-01-20',
        ];
    }

    /** @param array<string, mixed> $overrides */
    private function openCase(array $overrides = []): LegalCase
    {
        [$case, $problems] = app(CaseFile::class)->open(
            [...$this->payload(), ...$overrides, 'legal_entity_id' => (int) $this->entity()->id],
            $this->fullReader(),
        );

        self::assertSame([], $problems, var_export($problems, true));
        self::assertInstanceOf(LegalCase::class, $case);

        return $case;
    }

    /** A risk carrying a penalty an authority imposed — the thing an objection contests. */
    private function riskWithPenalty(): LegalRisk
    {
        Currency::query()->firstOrCreate(['code' => 'KWD'], [
            'name' => 'KWD',
            'symbol' => 'KWD',
            'decimal_places' => 3,
            'is_active' => true,
        ]);

        [$risk, $problems] = app(RiskRegister::class)->record([
            'legal_entity_id' => (int) $this->entity()->id,
            'jurisdiction_id' => (int) $this->jurisdiction()->id,
            'title' => 'The quarterly return was filed late',
            'title_ar' => 'قُدِّم الإقرار الربع سنوي متأخراً',
            'description' => 'The return was filed after the statutory date.',
            'description_ar' => 'قُدِّم الإقرار بعد الموعد النظامي.',
            'severity' => RiskVocabulary::HIGH,
            'likelihood' => RiskVocabulary::LIKELY,
            'provenance' => 'observed',
            'detected_on' => '2026-11-01',
            'penalty_amount' => '4500.000000',
            'penalty_currency' => 'KWD',
            'penalty_basis' => RiskVocabulary::IMPOSED,
        ], $this->fullReader());

        self::assertSame([], $problems, var_export($problems, true));
        self::assertInstanceOf(LegalRisk::class, $risk);

        return $risk;
    }

    private function jurisdiction(): Jurisdiction
    {
        if ($this->jurisdictionRow !== null) {
            return $this->jurisdictionRow;
        }

        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->create([
            'code' => 'KW',
            'level' => 'country',
            'country_code' => 'KW',
            'name' => 'Kuwait',
            'name_ar' => 'الكويت',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);

        return $this->jurisdictionRow = $jurisdiction;
    }

    private function entity(): LegalEntity
    {
        if ($this->entity !== null) {
            return $this->entity;
        }

        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Cedarline Trading FZ-LLC',
            'name_ar' => 'سيدارلاين للتجارة',
            'country_code' => 'KW',
            'status' => 'active',
            'functional_currency' => 'KWD',
        ]);

        return $this->entity = $entity;
    }

    private function fullReader(): User
    {
        return $this->readerWith([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
            Permissions::LEGAL_MANAGE_OBLIGATIONS,
        ]);
    }

    private function writer(): User
    {
        return $this->fullReader();
    }

    /** @param list<string> $permissions */
    private function readerWith(array $permissions): User
    {
        $key = implode('|', $permissions);

        if (isset($this->readers[$key])) {
            return $this->readers[$key];
        }

        $this->seedPermissions();

        $user = $this->userWith($permissions);

        UserLegalEntityAccess::query()->create([
            'user_id' => $user->id,
            'legal_entity_id' => $this->entity()->id,
        ]);

        app(LegalEntityContext::class)->resolve($user->fresh());

        return $this->readers[$key] = $user;
    }
}
