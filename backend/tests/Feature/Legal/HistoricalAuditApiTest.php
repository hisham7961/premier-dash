<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Audit\AuditPeriod;
use App\Domain\Legal\Audit\FindingType;
use App\Domain\Legal\Audit\RemediationRequests;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\LegalRuleRegistry;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Work\TaskBoard;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalAuditFinding;
use App\Models\LegalAuditRemediationRequest;
use App\Models\LegalAuditRun;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalObligation;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\BuildsASale;
use Tests\Support\NothingSoldBefore;
use Tests\Support\RuleCase;
use Tests\TestCase;

/**
 * The §11 historical audit on the wire — R11.23.
 *
 * The walk and the arithmetic are `HistoricalAuditTest`'s. This is about the five things an endpoint
 * adds to an engine, each of which can be got wrong on its own.
 *
 * **Who may open one.** A sweep works tax out again and writes rows, so opening and advancing cost
 * `tax.prepare_calculations`. A reader with `legal.view` alone may read every sweep and open none.
 *
 * **Which entity.** Bound from the path and narrowed by `LegalEntityScope`; an entity this reader
 * does not reach answers 404, and a run belonging to a *different* entity the reader does reach is
 * refused through this entity's URL rather than served under the wrong subject.
 *
 * **Which figures.** The record costs `finance.view_tax` and the estimate
 * `legal.view_financial_exposure`, each beside `tax.view_exposure`, exactly as the tax position's do.
 * A reader holding neither gets
 * the finding, its periods, its evidence, its methodology and its rule versions — with the two
 * numbers named as withheld, never silently absent.
 *
 * **What the coverage looks like on the wire.** `not_checked` and `not_attempted` are separate keys
 * beside `findings`, because a client that rendered only the findings would present a sweep over an
 * empty mirror as a clean one.
 *
 * **What the payload says it is not.** Every response carries the sentence that this is a set of
 * checks and not an audit opinion, in both languages.
 */
final class HistoricalAuditApiTest extends TestCase
{
    use BuildsAnApprovedRule, BuildsASale, RefreshDatabase;

    /** Opens a sweep, and records what is to be put right about what it found. */
    private const RUNS_AN_AUDIT = [
        Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::TAX_PREPARE_CALCULATIONS,
    ];

    private Company $company;

    private Jurisdiction $jurisdiction;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $this->company = $company;

        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    #[Test]
    public function a_sweep_opened_over_http_reports_its_periods_findings_and_coverage(): void
    {
        $entity = $this->linkedEntity();
        [, $new] = $this->twoDatedRates();

        // 2025 sales taxed at the 2024 rate. 2024 has no documents at all.
        $this->sale('1000.000', '50.000', '2025-06-15');

        // `finance.view` as well as `finance.view_tax`: the catalogue makes the first the parent of
        // the second, so a reader granted only the narrow one holds neither.
        $reader = $this->reader([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_MANAGE_OBLIGATIONS,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_TAX,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            Permissions::TAX_VIEW_EXPOSURE,
            Permissions::TAX_PREPARE_CALCULATIONS,
        ]);

        $created = $this->actingAs($reader)
            ->postJson('/api/v1/legal/entities/'.$entity->id.'/audit-runs', [
                'frequency' => AuditPeriod::YEAR,
                'from' => '2024-01-01',
                'to' => '2025-12-31',
            ])
            ->assertCreated()
            ->json();

        self::assertSame(2, $created['data']['period_counts']['total']);
        self::assertSame('2024-01-01', $created['data']['scope']['from']);
        self::assertSame('2025-12-31', $created['data']['scope']['to']);
        self::assertSame('2025-06-15', $created['data']['earliest_mirrored_document']);
        self::assertNotSame('', $created['meta']['not_an_audit_opinion']);
        self::assertNotSame('', $created['meta']['not_an_audit_opinion_ar']);

        $runId = (int) $created['data']['id'];

        $body = $this->actingAs($reader)
            ->getJson('/api/v1/legal/entities/'.$entity->id.'/audit-runs/'.$runId)
            ->assertOk()
            ->json();

        self::assertSame(['2024', '2025'], array_column($body['data']['periods'], 'key'));
        // How many, beside which, and under the same name wherever a run is told about.
        $counts = ['total' => 2, 'examined' => 1, 'not_checked' => 1, 'not_attempted' => 0];
        self::assertEquals($counts, $body['data']['period_counts']);
        self::assertEquals($counts, $created['data']['period_counts']);
        self::assertArrayNotHasKey('periods', $created['data']);
        self::assertSame([], $body['data']['not_attempted']);
        self::assertSame([], $body['data']['withheld']);

        // 2024 could not be checked, and the payload says why in both languages rather than leaving
        // a reader to read an absence as an agreement.
        self::assertSame('2024', $body['data']['not_checked'][0]['period_key']);
        self::assertSame(Unavailable::BEFORE_COVERAGE, $body['data']['not_checked'][0]['unavailable_reason']);
        self::assertNotSame('', $body['data']['not_checked'][0]['reason']);
        self::assertNotSame('', $body['data']['not_checked'][0]['reason_ar']);

        $difference = collect($body['data']['findings'])
            ->firstWhere('finding_type', FindingType::RECORDED_TAX_DIFFERS_FROM_RULE_IN_FORCE);

        self::assertNotNull($difference);
        self::assertSame('50.000', $difference['figures']['tax_recorded']);
        self::assertSame('100.000', $difference['figures']['tax_estimated']);
        self::assertSame(['KWD', 3], [$difference['currency'], $difference['currency_decimals']]);
        self::assertSame([(int) $new->id], $difference['rule_version_ids']);
        self::assertSame(['2025'], $difference['affected_periods']);

        // All seven of owner §11's attributes are present on the wire, which is R11.2's acceptance.
        foreach (['finding_type', 'scope', 'evidence', 'methodology', 'confidence', 'affected_periods', 'remediation'] as $attribute) {
            self::assertArrayHasKey($attribute, $difference, "the payload drops §11's {$attribute}");
            self::assertNotEmpty($difference[$attribute], "§11's {$attribute} is empty on the wire");
        }

        self::assertNotSame('', $difference['methodology_ar']);
        self::assertNotSame('', $difference['remediation_ar']);
        self::assertNotSame('', $difference['finding_type_description_ar']);
        self::assertNotSame('', $difference['confidence_description_ar']);
    }

    /**
     * A reader without the figure grants sees the finding and is told which grants hold the numbers.
     *
     * The failure this catches is the quiet one: a presenter that dropped the figures key for an
     * unauthorised reader would render as a finding whose difference is nothing.
     */
    #[Test]
    public function a_reader_without_the_figure_grants_sees_the_finding_with_its_numbers_named_as_withheld(): void
    {
        $entity = $this->linkedEntity();
        [, $new] = $this->twoDatedRates();
        $this->sale('1000.000', '50.000', '2025-06-15');

        $this->actingAs($this->reader(self::RUNS_AN_AUDIT))
            ->postJson('/api/v1/legal/entities/'.$entity->id.'/audit-runs', [
                'frequency' => AuditPeriod::YEAR, 'from' => '2025-01-01', 'to' => '2025-12-31',
            ])->assertCreated();

        $run = LegalAuditRun::query()->withoutLegalEntityScope()->firstOrFail();

        $body = $this->actingAs($this->reader([Permissions::LEGAL_VIEW]))
            ->getJson('/api/v1/legal/entities/'.$entity->id.'/audit-runs/'.$run->id)
            ->assertOk()
            ->json();

        $difference = collect($body['data']['findings'])
            ->firstWhere('finding_type', FindingType::RECORDED_TAX_DIFFERS_FROM_RULE_IN_FORCE);

        self::assertNotNull($difference);
        self::assertNull($difference['figures']);
        self::assertSame('not_permitted', $difference['figures_state']);
        self::assertNotSame('', $difference['figures_reason']);
        self::assertNotSame('', $difference['figures_reason_ar']);
        self::assertNull($difference['currency']);
        self::assertNull($difference['currency_decimals']);

        // Everything that is not a figure is still there, so the finding is readable as a finding.
        self::assertNotSame('', $difference['methodology']);
        self::assertSame(['2025'], $difference['affected_periods']);
        self::assertSame([(int) $new->id], $difference['rule_version_ids']);

        // And what was withheld is named with the grants that would open it.
        self::assertSame('finding_figures', $body['data']['withheld'][0]['what']);
        self::assertStringContainsString('finance.view_tax', $body['data']['withheld'][0]['needs']);
        self::assertStringContainsString('legal.view_financial_exposure', $body['data']['withheld'][0]['needs']);
        self::assertStringContainsString('tax.view_exposure', $body['data']['withheld'][0]['needs']);
    }

    /** Told to check a rule version against its published text, a reader has to know which one it was. */
    #[Test]
    public function a_finding_names_the_rules_it_was_read_under_and_the_days_each_answered_for(): void
    {
        $entity = $this->linkedEntity();
        $this->twoDatedRates();
        $this->sale('1000.000', '10.000', '2024-06-15');
        $this->sale('1000.000', '50.000', '2025-06-15');
        $reader = $this->reader(self::RUNS_AN_AUDIT);

        $run = $this->actingAs($reader)->postJson('/api/v1/legal/entities/'.$entity->id.'/audit-runs', [
            'frequency' => AuditPeriod::YEAR, 'from' => '2024-01-01', 'to' => '2025-12-31',
        ])->assertCreated()->json('data.id');

        $findings = collect($this->getJson('/api/v1/legal/entities/'.$entity->id.'/audit-runs/'.$run)->assertOk()->json('data.findings'))
            ->where('finding_type', FindingType::RECORDED_TAX_DIFFERS_FROM_RULE_IN_FORCE);

        self::assertSame(
            [['Standard rate', 'النسبة القياسية', '2024.01', '2024-01-01', '2024-12-31'], ['Standard rate', 'النسبة القياسية', '2025.01', '2025-01-01', '2025-12-31']],
            $findings->map(static fn (array $row): array => array_map(static fn (string $key): mixed => $row['rules'][0][$key], ['title', 'title_ar', 'version', 'from', 'to']))->values()->all(),
        );
        self::assertSame($findings->pluck('rule_version_ids')->all(), $findings->map(static fn (array $row): array => array_column($row['rules'], 'rule_version_id'))->all());
    }

    /** Whoever reads a finding sees that somebody has it in hand, and the words only where they may. */
    #[Test]
    public function what_was_asked_for_stands_beside_the_finding(): void
    {
        [$entity, $finding, $asker] = $this->findingToPutRight();
        $this->ask($asker, $entity, $finding, ['note' => 'Ask Fixture Person for the filed return.', 'target_on' => '2027-03-01'])->assertCreated();
        $as = function (User $reader) use ($entity, $finding): array {
            $body = $this->actingAs($reader)->getJson('/api/v1/legal/entities/'.$entity->id.'/audit-runs/'.$finding->legal_audit_run_id)->assertOk();

            return [collect($body->json('data.findings'))->firstWhere('id', $finding->id)['requests'], $body->json('meta.may'), (string) $body->getContent()];
        };

        [$own, $may] = $as($asker);
        self::assertSame(['Ask Fixture Person for the filed return.', false, $asker->name], [$own[0]['note'], $own[0]['withheld'], $own[0]['requested_by']]);
        self::assertSame([Task::OPEN, null, '2027-03-01'], [$own[0]['task']['state'], $own[0]['task']['assigned_to'], $own[0]['task']['target_on']]);
        self::assertSame(['run' => true, 'act' => true], $may);

        [$others, $may, $whole] = $as($this->reader([Permissions::LEGAL_VIEW]));
        self::assertSame([null, true, 'requested'], [$others[0]['note'], $others[0]['withheld'], $others[0]['state']]);
        self::assertSame(['run' => false, 'act' => false], $may);
        self::assertStringNotContainsString('Fixture Person', $whole);

        [$entitled] = $as($this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]));
        self::assertSame('Ask Fixture Person for the filed return.', $entitled[0]['note']);
    }

    /** Reading is not opening: `legal.view` alone cannot start a sweep or advance one. */
    #[Test]
    public function a_reader_without_the_manage_grant_may_read_sweeps_and_open_none(): void
    {
        $entity = $this->linkedEntity();
        $reader = $this->reader([Permissions::LEGAL_VIEW]);

        $this->actingAs($reader)
            ->postJson('/api/v1/legal/entities/'.$entity->id.'/audit-runs', [
                'frequency' => AuditPeriod::YEAR, 'to' => '2025-12-31',
            ])->assertForbidden();

        self::assertSame(0, LegalAuditRun::query()->withoutLegalEntityScope()->count());

        $this->actingAs($reader)
            ->getJson('/api/v1/legal/entities/'.$entity->id.'/audit-runs')
            ->assertOk()
            ->assertJsonPath('data', []);
    }

    /**
     * An entity this reader does not reach answers 404, and so does another entity's run asked for
     * through an entity they do reach.
     */
    #[Test]
    public function a_run_is_reachable_only_through_the_entity_it_belongs_to(): void
    {
        $mine = $this->linkedEntity();

        [, $otherCompany] = $this->seedCompanies();
        $theirs = $this->linkedEntity($otherCompany, 'Somebody Else Trading LLC');

        // Both entities have verified company links, and a request naming no company is answered
        // for ONE company — so the legal-entity scope would otherwise reach only the first. Asking
        // across companies is what a reader with two businesses actually does, and it is what makes
        // this test about the cross-URL refusal rather than about the scope refusing anyway.
        $owner = $this->reader(
            [
                ...self::RUNS_AN_AUDIT,
                Permissions::REPORTS_VIEW_COMBINED,
            ],
            [(int) $this->company->id, (int) $otherCompany->id],
        );

        $created = $this->actingAs($owner)
            ->postJson($this->acrossCompanies('/api/v1/legal/entities/'.$theirs->id.'/audit-runs'), [
                'frequency' => AuditPeriod::YEAR, 'from' => '2025-01-01', 'to' => '2025-12-31',
            ])->assertCreated()->json();

        $runId = (int) $created['data']['id'];

        // The same reader, the same run, through the wrong entity's URL: refused, because the audit
        // log would otherwise record the sweep under a subject it is not about.
        $this->actingAs($owner)
            ->getJson($this->acrossCompanies('/api/v1/legal/entities/'.$mine->id.'/audit-runs/'.$runId))
            ->assertNotFound();

        $this->actingAs($owner)
            ->postJson($this->acrossCompanies('/api/v1/legal/entities/'.$mine->id.'/audit-runs/'.$runId.'/passes'))
            ->assertNotFound();

        // And a reader who reaches neither entity does not even reach the entity.
        $stranger = $this->reader([Permissions::LEGAL_VIEW], []);

        $this->actingAs($stranger)
            ->getJson('/api/v1/legal/entities/'.$theirs->id.'/audit-runs/'.$runId)
            ->assertNotFound();
    }

    /** A bounded pass is advanced explicitly, and a finished run says so. */
    #[Test]
    public function a_pass_advances_the_run_and_the_payload_reports_what_is_left(): void
    {
        $entity = $this->linkedEntity();
        $this->twoDatedRates();
        $this->sale('1000.000', '100.000', '2025-06-15');

        $reader = $this->reader(self::RUNS_AN_AUDIT);

        // Eighteen months of months: more than one pass's budget of twelve, so the first pass
        // leaves work and the payload has to say how much.
        $created = $this->actingAs($reader)
            ->postJson('/api/v1/legal/entities/'.$entity->id.'/audit-runs', [
                'frequency' => AuditPeriod::MONTH, 'from' => '2025-01-01', 'to' => '2026-06-30',
            ])->assertCreated()->json();

        self::assertSame(18, $created['data']['period_counts']['total']);
        self::assertSame(6, $created['data']['period_counts']['not_attempted']);
        self::assertSame(LegalAuditRun::OPEN, $created['data']['state']);
        self::assertSame(12, $created['meta']['pass']['periods_settled']);

        $advanced = $this->actingAs($reader)
            ->postJson('/api/v1/legal/entities/'.$entity->id.'/audit-runs/'.$created['data']['id'].'/passes')
            ->assertOk()
            ->json();

        self::assertSame(6, $advanced['meta']['pass']['periods_settled']);
        self::assertSame(0, $advanced['data']['period_counts']['not_attempted']);
        self::assertSame(LegalAuditRun::COMPLETE, $advanced['data']['state']);
        self::assertSame(2, $advanced['data']['passes_run']);
    }

    /** An unreasonable window is refused with its reasons rather than written down. */
    #[Test]
    public function an_unreasonable_window_is_refused_with_its_reasons(): void
    {
        $entity = $this->linkedEntity();

        $body = $this->actingAs($this->reader(self::RUNS_AN_AUDIT))
            ->postJson('/api/v1/legal/entities/'.$entity->id.'/audit-runs', [
                'frequency' => AuditPeriod::MONTH, 'from' => '1900-01-01', 'to' => '2025-12-31',
            ])->assertStatus(422)->json();

        self::assertSame(['too_many_periods:1512'], $body['problems']);
        self::assertStringContainsString('1512', $body['details'][0]['en']);
        self::assertStringContainsString('1512', $body['details'][0]['ar']);
        self::assertSame(0, LegalAuditRun::query()->withoutLegalEntityScope()->count());
    }

    /**
     * A remediation request is recorded in Premier's own table and nothing is sent anywhere.
     *
     * The response says so explicitly, because the one thing a person reading "remediation
     * requested" might assume is that something was requested *of Odoo*.
     */
    #[Test]
    public function a_remediation_request_is_recorded_here_and_nowhere_else(): void
    {
        [$entity, $finding, $reader] = $this->findingToPutRight();

        $body = $this->ask($reader, $entity, $finding, ['note' => 'Ask the accountant which return this quarter was filed on.'])
            ->assertCreated()->json();

        self::assertSame(LegalAuditRemediationRequest::REQUESTED, $body['data']['state']);
        self::assertNotSame('', $body['meta']['nothing_was_sent_to_the_source']);
        self::assertNotSame('', $body['meta']['nothing_was_sent_to_the_source_ar']);

        self::assertSame(1, LegalAuditRemediationRequest::query()->withoutLegalEntityScope()->count());

        // A reader who may not manage obligations may not record one.
        $this->ask($this->reader([Permissions::LEGAL_VIEW]), $entity, $finding, ['note' => 'This should not be recorded.'])
            ->assertForbidden();

        self::assertSame(1, LegalAuditRemediationRequest::query()->withoutLegalEntityScope()->count());
    }

    /** Nobody can ask for something and say in the same breath that it has been done. */
    #[Test]
    public function a_request_cannot_be_opened_as_already_done(): void
    {
        [$entity, $finding, $reader] = $this->findingToPutRight();

        foreach (LegalAuditRemediationRequest::STATES as $state) {
            $this->ask($reader, $entity, $finding, ['note' => 'Correct the rate.', 'state' => $state])
                ->assertStatus(422)->assertJsonValidationErrors('state');
        }

        self::assertSame(0, LegalAuditRemediationRequest::query()->withoutLegalEntityScope()->count());
        self::assertSame(0, Task::query()->withoutGlobalScopes()->count());
    }

    /** It is work on the board, and it stands wherever that work stands. */
    #[Test]
    public function a_request_stands_where_its_task_stands(): void
    {
        [$entity, $finding, $reader] = $this->findingToPutRight();

        $moves = [
            [['state' => Task::IN_PROGRESS], LegalAuditRemediationRequest::IN_PROGRESS],
            [['state' => Task::BLOCKED, 'reason' => 'Waiting for the return.'], LegalAuditRemediationRequest::IN_PROGRESS],
            [['state' => Task::OPEN], LegalAuditRemediationRequest::REQUESTED],
            [['state' => Task::DONE], LegalAuditRemediationRequest::DONE],
        ];

        $first = $this->ask($reader, $entity, $finding, ['note' => "Correct the rate.\nIt is the second quarter.", 'target_on' => '2027-03-01'])
            ->assertCreated()->json('data');
        $second = $this->ask($reader, $entity, $finding, ['note' => 'Ask for the filed return.'])->assertCreated()->json('data');

        $task = Task::query()->withoutGlobalScopes()->findOrFail($first['task_id']);
        self::assertSame(
            [Task::AUDIT_REMEDIATION, 'Correct the rate.', "Correct the rate.\nIt is the second quarter.", '2027-03-01', (int) $entity->id],
            [$task->kind, $task->title, $task->detail, $task->target_on->toDateString(), $task->legal_entity_id],
        );
        self::assertNotSame($first['task_id'], $second['task_id'], 'Two things to do about one finding are two tasks.');

        foreach ($moves as [$move, $expected]) {
            $this->actingAs($reader)->patchJson('/api/v1/legal/tasks/'.$first['task_id'], $move)->assertOk();
            self::assertSame($expected, $this->stateOf($first['id']));
            self::assertSame(LegalAuditRemediationRequest::REQUESTED, $this->stateOf($second['id']), 'And the other is where it was.');
        }

        $this->actingAs($reader)->patchJson('/api/v1/legal/tasks/'.$second['task_id'], ['state' => Task::CANCELLED])->assertOk();
        self::assertSame(LegalAuditRemediationRequest::DECLINED, $this->stateOf($second['id']));
    }

    /** An obligation may have the number a request has, and work of the same kind may be opened on it. */
    #[Test]
    public function finishing_work_on_another_record_of_the_same_number_moves_no_request(): void
    {
        [$entity, $finding, $reader] = $this->findingToPutRight();
        $request = $this->ask($reader, $entity, $finding, ['note' => 'Correct the rate.'])->assertCreated()->json('data');

        $other = Task::query()->withoutGlobalScopes()->findOrFail($request['task_id'])->replicate()
            ->forceFill(['subject_type' => (new LegalObligation)->getMorphClass()]);
        $other->save();
        app(TaskBoard::class)->move($other, Task::DONE, $reader);

        self::assertSame(LegalAuditRemediationRequest::REQUESTED, $this->stateOf($request['id']));
    }

    /** What somebody wrote may name people, and the log is read by those who may not see them. */
    #[Test]
    public function the_words_of_a_request_are_not_in_the_log_and_are_masked_on_the_board(): void
    {
        [$entity, $finding, $reader] = $this->findingToPutRight();
        $task = $this->ask($reader, $entity, $finding, ['note' => 'Ask Fixture Person where the money went.'])->assertCreated()->json('data.task_id');

        $entry = AuditLog::query()->where('action', 'legal.audit.remediation_requested')->sole();
        self::assertSame($reader->id, $entry->user_id);
        self::assertSame([(int) $finding->id, $task], [$entry->context['legal_audit_finding_id'], $entry->context['task_id']]);
        self::assertStringNotContainsString('Fixture Person', (string) json_encode(AuditLog::query()->get()->toArray(), JSON_UNESCAPED_UNICODE));

        $board = $this->actingAs($reader)->getJson('/api/v1/legal/tasks')->assertOk();
        self::assertTrue($board->json('data.0.masked'));
        self::assertStringNotContainsString('Fixture Person', (string) $board->getContent());

        $entitled = $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]);
        self::assertSame('Ask Fixture Person where the money went.', $this->actingAs($entitled)->getJson('/api/v1/legal/tasks')->json('data.0.title'));
    }

    /** A target nobody can meet the format of is refused, and no half of the request is left behind. */
    #[Test]
    public function a_request_that_cannot_become_work_leaves_nothing(): void
    {
        [$entity, $finding, $reader] = $this->findingToPutRight();

        $this->ask($reader, $entity, $finding, ['note' => 'Correct the rate.', 'target_on' => 'next week'])->assertStatus(422);

        [$request, $problems] = app(RemediationRequests::class)->open($entity, $finding, "  \n ", $reader);

        self::assertSame([null, ['note_is_blank']], [$request, $problems]);
        self::assertSame(0, LegalAuditRemediationRequest::query()->withoutLegalEntityScope()->count());
        self::assertSame(0, Task::query()->withoutGlobalScopes()->count());
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    /** @return array{0: LegalEntity, 1: LegalAuditFinding, 2: User} a year taxed at the rate of the one before it */
    private function findingToPutRight(): array
    {
        $entity = $this->linkedEntity();
        $this->twoDatedRates();
        $this->sale('1000.000', '50.000', '2025-06-15');
        $reader = $this->reader(self::RUNS_AN_AUDIT);

        $this->actingAs($reader)
            ->postJson('/api/v1/legal/entities/'.$entity->id.'/audit-runs', [
                'frequency' => AuditPeriod::YEAR, 'from' => '2025-01-01', 'to' => '2025-12-31',
            ])->assertCreated();

        $finding = LegalAuditFinding::query()->withoutLegalEntityScope()
            ->where('finding_type', FindingType::RECORDED_TAX_DIFFERS_FROM_RULE_IN_FORCE)
            ->firstOrFail();

        return [$entity, $finding, $reader];
    }

    /** @param  array<string, string>  $body */
    private function ask(User $reader, LegalEntity $entity, LegalAuditFinding $finding, array $body): TestResponse
    {
        return $this->actingAs($reader)
            ->postJson('/api/v1/legal/entities/'.$entity->id.'/audit-findings/'.$finding->id.'/remediation-requests', $body);
    }

    private function stateOf(int $requestId): string
    {
        return (string) LegalAuditRemediationRequest::query()->withoutLegalEntityScope()->whereKey($requestId)->value('state');
    }

    /** @param  list<string>  $permissions */
    private function reader(array $permissions, ?array $companyIds = null): User
    {
        return $this->userWith($permissions, $companyIds ?? [(int) $this->company->id]);
    }

    private function linkedEntity(?Company $company = null, string $name = 'Historical Audit Fixture FZ-LLC'): LegalEntity
    {
        $company ??= $this->company;

        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name,
            'country_code' => 'AE',
            'jurisdiction_id' => $this->jurisdiction->id,
            'functional_currency' => 'KWD',
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->userWith([], [], true)->id,
            'verified_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);

        return $entity;
    }

    private function sale(string $base, ?string $tax, string $date): void
    {
        $this->aSale(
            connectionId: (int) $this->company->odoo_connection_id,
            companyId: (int) $this->company->id,
            moveType: 'out_invoice',
            base: $base,
            tax: $tax,
            date: $date,
        );
    }

    /**
     * 5% for 2024, 10% from 2025 — the same two dated versions `HistoricalAuditTest` builds.
     *
     * Duplicated rather than shared because the two files differ in what they already have: this one
     * holds a `Company` and that one a company id, and a trait taking both would be a third shape
     * nobody reads. If a third file needs it, that is when it moves to `tests/Support`.
     *
     * @return array{0: LegalRuleVersion, 1: LegalRuleVersion}
     */
    private function twoDatedRates(): array
    {
        $packs = app(CountryPackRegistry::class);
        $rules = app(LegalRuleRegistry::class);

        [$pack] = $packs->createPack([
            'jurisdiction_id' => $this->jurisdiction->id,
            'topic' => 'value_added_tax',
            'code' => 'AE.vat.history',
            'title' => 'Historical fixture pack',
            'title_ar' => 'حزمة اختبارية تاريخية',
        ], $this->ruleCurator());

        /** @var CountryPack $pack */
        [$packVersion] = $packs->recordVersion($pack, [
            'version_label' => '2023.01',
            'effective_from' => '2023-01-01',
        ], $this->ruleCurator());

        /** @var CountryPackVersion $packVersion */
        [$rule] = $rules->createRule($pack, [
            'key' => 'vat.standard',
            'kind' => RuleOutcome::RATE,
            'title' => 'Standard rate',
            'title_ar' => 'النسبة القياسية',
        ], $this->ruleCurator());

        /** @var LegalRule $rule */
        $old = $this->activateVersion($rule, $packVersion, '2024.01', '5', '2024-01-01', '2024-12-31', null);
        $new = $this->activateVersion($rule, $packVersion, '2025.01', '10', '2025-01-01', null, (int) $old->id);

        $this->publishPackVersion($packVersion);

        return [$old->fresh() ?? $old, $new->fresh() ?? $new];
    }

    private function activateVersion(
        LegalRule $rule,
        CountryPackVersion $packVersion,
        string $label,
        string $rate,
        string $from,
        ?string $to,
        ?int $supersedes,
    ): LegalRuleVersion {
        $rules = app(LegalRuleRegistry::class);

        [$version, $problems] = $rules->recordVersion($rule, $packVersion, [
            'version_label' => $label,
            'expression' => ['always' => true],
            'inputs' => [],
            'outcome' => ['rate' => $rate, 'unit' => 'percent'],
            'cases' => RuleCase::withNothingOnRecord(),
            'effective_from' => $from,
            'effective_to' => $to,
            'supersedes_id' => $supersedes,
        ], $this->ruleCurator());
        self::assertSame([], $problems, 'recordVersion('.$label.')');

        /** @var LegalRuleVersion $version */
        $rules->cite($version, (int) $this->acceptedSourceText()->id, 'Article 1');
        $rules->markVersion($version, LegalRuleVersion::REVIEWED, $this->ruleCurator());
        $version = $version->fresh() ?? $version;

        [$approval] = $rules->requestActivation($version, $this->ruleCurator());
        self::assertNotNull($approval);

        [$active, $problems] = $rules->activate(
            $version,
            $this->ruleApprover(),
            (int) $this->decideApproval($approval)->id,
        );
        self::assertSame([], $problems, 'activate('.$label.')');

        /** @var LegalRuleVersion $active */
        return $active;
    }
}
