<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Domain\Legal\Capabilities\CapabilitySwitches;
use App\Domain\Legal\ControlTower;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Status\StatusReport;
use App\Domain\Legal\Tower\AmountState;
use App\Domain\Legal\Tower\References;
use App\Domain\Money\CurrencyConverter;
use App\Models\Approval;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalChangeImpact;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\LegalSourceChange;
use App\Models\LegalSourceText;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\LinksALegalEntity;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/**
 * The figures of the control tower, each beside a value worked out by hand.
 *
 * One company in a place whose rules are approved and one in a place without any, on 15 December
 * 2026. `ControlTowerTest` holds what the figures may never claim; this holds what they add up to,
 * what they leave out, whom they are kept from and that none of them mixes two kinds of money.
 */
final class ControlTowerFiguresTest extends TestCase
{
    use BuildsAnApprovedRule, LinksALegalEntity, RefreshDatabase, WritesDatedLegalRecords;

    private const MONEY = [
        'estimated_tax_liability' => AmountState::ESTIMATED,
        'tax_recorded' => AmountState::RECORDED,
        'potential_penalty_exposure' => AmountState::POSSIBLE_PENALTY,
        'penalties_imposed' => AmountState::IMPOSED,
        'legal_cost_incurred' => AmountState::RECORDED,
        'legal_cost_committed' => AmountState::RECORDED,
        'legal_cost_forecast' => AmountState::ESTIMATED,
    ];

    private Company $first;

    private Company $second;

    private Jurisdiction $covered;

    private Jurisdiction $bare;

    private LegalRuleVersion $rule;

    private LegalEntity $here;

    private LegalEntity $there;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-15 09:00:00');
        $this->seedPermissions();
        [, $this->first, $this->second] = $this->seedCompanies();
        [$this->covered, $this->bare] = array_map(static fn (string $code): Jurisdiction => Jurisdiction::query()->create([
            'code' => $code, 'level' => 'country', 'country_code' => $code,
            'name' => 'Place '.$code, 'name_ar' => 'مكان '.$code, 'timezone' => 'Asia/Kuwait',
        ]), ['ZZ', 'QM']);
        $this->rule = $this->approvedRule($this->covered, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent']);
        $this->here = $this->legalEntity($this->first, ['country_code' => 'ZZ', 'jurisdiction_id' => $this->covered->id]);
        $this->there = $this->legalEntity($this->second, ['country_code' => 'QM', 'jurisdiction_id' => $this->bare->id]);
        $this->reader = $this->readerOf([$this->first, $this->second]);
    }

    #[Test]
    public function what_nobody_could_tell_neither_raises_nor_lowers_the_readiness_score(): void
    {
        $this->met($this->dueOn('2026-11-10'));
        $late = $this->dueOn('2026-11-20');

        // One of the two duties that came due within the year is proved. Neither company has a
        // closing, so the three parts read from one are left out: 1 of 2, and nothing beside it.
        $score = $this->figures()['audit_readiness'];
        self::assertSame([Metric::ESTIMATED, '50.00'], [$score->state, (string) $score->value]);
        self::assertSame([1, 2], [$score->meta['blocking_count'], $score->meta['unknown_count']]);
        self::assertSame('proof_on_file', $score->meta['blocking'][0]['check']);
        self::assertSame('/legal/status/'.$late->id.'?entity='.$this->here->id, $score->meta['blocking'][0]['link']);

        $this->dueOn('2026-11-25', ['applicability' => 'unknown', 'compliance_status' => LegalObligation::UNKNOWN]);

        $score = $this->figures()['audit_readiness'];
        self::assertSame('50.00', (string) $score->value);
        self::assertSame([1, 3], [$score->meta['blocking_count'], $score->meta['unknown_count']]);
    }

    #[Test]
    public function the_health_score_publishes_its_parts_and_none_of_them_is_another_score(): void
    {
        $this->dueOn('2026-12-10');
        $this->dueOn('2026-12-31');
        $this->risk($this->here, null);
        array_map(fn (?string $end) => $this->licence($end), ['2026-12-01', '2027-01-31', null, '2027-12-31']);
        $this->matter($this->here, ['action_deadline' => '2026-12-14']);
        $this->matter($this->here, ['action_deadline' => '2026-12-20']);
        $this->matter($this->here);

        $figures = $this->figures();
        $score = $figures['legal_health'];

        // Duties 1 of 2, serious risks 0 of 1, licences 2 of the 3 whose end is known, cases 1 of the
        // 2 with a next date. No decision is on record, so its weight is in neither half:
        // (3 × 1/2 + 3 × 0 + 2 × 2/3 + 1 × 1/2) ÷ (3 + 3 + 2 + 1) = 37.037…
        self::assertSame([Metric::ESTIMATED, '37.04'], [$score->state, (string) $score->value]);
        self::assertSame(
            [[3, 1, 2, 0], [3, 0, 1, 0], [2, 2, 3, 1], [1, 0, 0, 0], [1, 1, 2, 1]],
            array_map(static fn (array $one): array => [$one['weight'], $one['met'], $one['of'], $one['unknown']], $score->meta['inputs']),
        );
        self::assertSame(10, $score->meta['weights_add_up_to']);

        foreach (['legal_health', 'audit_readiness'] as $which) {
            self::assertSame([], array_intersect(array_column($figures[$which]->meta['inputs'], 'id'), array_keys($figures)));
        }
    }

    #[Test]
    public function a_new_company_nobody_has_described_is_nought_per_cent_recorded_with_every_detail_named(): void
    {
        $new = $this->legalEntity(null, ['name_ar' => null, 'country_code' => 'ZZ']);
        $reader = $this->readerOf([]);
        DB::table('user_legal_entity_access')->insert([
            'user_id' => $reader->id, 'legal_entity_id' => $new->id, 'granted_by' => $reader->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $recorded = $this->figures($reader)['data_completeness'];
        [$company] = $recorded->meta['missing_fields'];

        self::assertSame([Metric::OK, '0.00', 0], [$recorded->state, (string) $recorded->value, $recorded->meta['numerator']]);
        self::assertSame((int) $new->id, $company['id']);
        self::assertCount($recorded->meta['denominator'], $company['missing_fields']);
        self::assertContains('registration_number', array_column($company['missing_fields'], 'about'));

        foreach ($company['missing_fields'] as $field) {
            self::assertStringNotContainsString('legal_entities.', $field['name'].$field['name_ar'], 'every detail has a name in both languages');
        }
    }

    #[Test]
    public function a_licence_is_expired_due_or_without_an_end_and_never_quietly_in_date(): void
    {
        array_map(fn (?string $end) => $this->licence($end), ['2026-12-01', '2027-01-31', null, '2027-12-31']);

        $licences = $this->figures()['licences_to_renew'];

        // The one that ended and the one that ends within ninety days. The one that ends next
        // December asks for nothing, and is counted among those on record.
        self::assertSame(2, $licences->value);
        self::assertSame([1, 1, 1, 4], array_map(static fn (string $key): int => $licences->meta[$key], ['expired', 'due', 'not_recorded', 'on_record']));
        self::assertSame(
            [['expired', '2026-12-01'], ['due', '2027-01-31'], ['not_recorded', null]],
            array_map(static fn (array $one): array => [$one['state'], $one['expires_on']], $licences->meta['rows']),
        );
    }

    #[Test]
    public function a_change_in_the_law_waits_until_its_assessment_is_approved(): void
    {
        $change = $this->changeIn($this->covered);

        $tower = $this->tower();
        $waiting = $tower['figures']['regulatory_changes'];
        self::assertSame([1, false, 'not_assessed'], [
            $waiting->value, $waiting->meta['changes'][0]['reviewed'], $waiting->meta['changes'][0]['impact']['code'],
        ]);
        $asked = collect($tower['attention']['rows'])->firstWhere('key', 'changes');
        self::assertSame([1, $waiting->meta['changes'][0]['link']], [$asked['count'], $asked['link']]);

        // Somebody worked out whom it touches. Nobody has approved that yet, so it goes on waiting.
        LegalChangeImpact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->here->id, 'legal_source_change_id' => $change->id,
            'reasons' => [['code' => LegalChangeImpact::IN_THE_JURISDICTION]], 'activities' => [], 'rule_version_ids' => [], 'assessed_at' => now(),
        ]);
        $assessed = $this->figures()['regulatory_changes'];
        self::assertSame([1, false, 'assessed'], [
            $assessed->value, $assessed->meta['changes'][0]['reviewed'], $assessed->meta['changes'][0]['impact']['code'],
        ]);

        $change->forceFill([
            'state' => LegalSourceChange::ACCEPTED, 'change_kind' => 'amendment', 'read_at' => now(), 'decided_at' => now(),
            'approval_id' => $this->approval(ApprovalOperation::SOURCE_CHANGE_ACCEPT, null, Approval::APPROVED)->id,
        ])->save();
        $settled = $this->figures()['regulatory_changes'];
        self::assertSame([0, 1, true, 'approved'], [
            $settled->value, $settled->meta['settled'], $settled->meta['changes'][0]['reviewed'], $settled->meta['changes'][0]['impact']['code'],
        ]);
    }

    #[Test]
    public function a_closed_case_is_not_counted_and_one_without_an_amount_says_that_nobody_recorded_it(): void
    {
        $this->matter($this->here, ['action_deadline' => '2026-12-14']);
        $this->matter($this->here);
        $this->matter($this->here, ['stage' => 'settled']);

        $cases = $this->figures()['cases_open'];

        self::assertSame(2, $cases->value);
        self::assertSame([1, 1, 1], array_map(static fn (string $key): int => $cases->meta[$key], ['late', 'without_a_next_date', 'closed']));
        self::assertCount(2, $cases->meta['cases']);

        foreach ($cases->meta['cases'] as $case) {
            self::assertSame([Unavailable::NOBODY_RECORDED_IT], array_map(static fn (Metric $amount): ?string => $amount->reason, $case['exposure']));
        }
    }

    #[Test]
    public function every_amount_says_what_kind_it_is_and_no_two_kinds_are_one_figure(): void
    {
        $this->penalty($this->here, '10.000', 'KWD', RiskVocabulary::ESTIMATED_FROM_A_RULE);
        $this->penalty($this->here, '3.000', 'KWD', RiskVocabulary::IMPOSED);

        $figures = $this->figures();

        self::assertSame(self::MONEY, array_map(static fn (string $key): string => $figures[$key]->meta['amount_is'], array_combine(array_keys(self::MONEY), array_keys(self::MONEY))));
        self::assertSame([Metric::ESTIMATED, '10.000'], [$figures['potential_penalty_exposure']->state, $figures['potential_penalty_exposure']->decimal()]);
        self::assertSame([Metric::OK, '3.000'], [$figures['penalties_imposed']->state, $figures['penalties_imposed']->decimal()]);
        self::assertSame([], array_filter(
            $figures,
            static fn (Metric $figure): bool => $figure->isAvailable() && in_array($figure->decimal(), ['13.000', '13'], true),
        ), 'no figure is what may be asked for and what was imposed together');
    }

    #[Test]
    public function amounts_of_a_group_are_converted_at_each_company_s_own_rate_or_not_given_at_all(): void
    {
        $this->penalty($this->here, '10.000', 'KWD', RiskVocabulary::ESTIMATED_FROM_A_RULE);
        $this->penalty($this->there, '100.00', 'AED', RiskVocabulary::ESTIMATED_FROM_A_RULE);
        $group = fn (): Metric => $this->figures()['potential_penalty_exposure'];

        self::assertSame([null, Unavailable::MISSING_EXCHANGE_RATE, 'a_rate_is_missing'], [
            $group()->decimal(), $group()->reason, $group()->meta['conversion']['state'],
        ]);

        // The other company keeps a rate, and it is not the rate of the books this amount belongs to.
        $this->rate($this->first, 'AED', 'KWD', '10', '0.1');
        self::assertSame(Unavailable::MISSING_EXCHANGE_RATE, $group()->reason);

        // One dirham is 0.08 of a dinar in its own books: 10.000 + 100 × 0.08.
        $this->rate($this->second, 'KWD', 'AED', '0.08', '12.5');
        self::assertSame(['18.000', 'KWD', 'converted'], [
            $group()->decimal(), $group()->meta['currency'], $group()->meta['conversion']['state'],
        ]);

        // Two accounts in Odoo number their records apart, and nothing is added across them.
        $this->moveToAnotherAccount($this->second);
        $tower = $this->tower();
        self::assertSame([null, Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS], [
            $tower['figures']['potential_penalty_exposure']->decimal(), $tower['figures']['potential_penalty_exposure']->reason,
        ]);
        self::assertSame(['10.000', '100.00'], array_map(
            static fn (array $company): ?string => $company['penalties_possible']->decimal(),
            $tower['companies'],
        ), 'each company keeps its own');
    }

    #[Test]
    public function every_figure_names_what_it_rests_on_and_what_is_withheld_is_withheld_in_one_sentence(): void
    {
        $duty = $this->dueOn('2026-12-10');
        $opinion = LegalDocument::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->here->id, 'classification' => 'legal_opinion', 'title' => 'Fixture opinion', 'title_ar' => 'رأي اختباري', 'state' => LegalDocument::ACTIVE,
        ]);
        $this->evidence($duty, ['legal_document_id' => $opinion->id]);

        foreach ($this->figures() as $key => $figure) {
            self::assertSame(References::KINDS, array_keys($figure->meta['references']), $key);
        }

        $evidence = static fn (array $figures): array => $figures['obligations_overdue']->meta['references']['evidence'];
        self::assertSame([References::NAMED, 1], [$evidence($this->figures())['state'], $evidence($this->figures())['count']]);

        $withoutTax = $this->figures($this->readerOf([$this->first, $this->second], [Permissions::FINANCE_VIEW_TAX]));
        $withoutParties = $this->figures($this->readerOf([$this->first, $this->second], [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]));
        $opinion->forceFill(['privileged_by' => $this->reader->id, 'privileged_at' => now(), 'privilege_reason' => 'Written for a fixture.'])->save();
        $withoutPrivilege = $this->figures($this->readerOf([$this->first, $this->second], [Permissions::LEGAL_VIEW_PRIVILEGED]));

        // Whichever of the reasons it is, the answer is the same, or it would tell which.
        $withheld = [
            $withoutTax['tax_recorded']->meta['references']['transactions'],
            $withoutTax['estimated_tax_liability']->meta['references']['transactions'],
            $evidence($withoutParties),
            $evidence($withoutPrivilege),
        ];
        self::assertSame(array_fill(0, 4, References::withheld()), $withheld);
    }

    #[Test]
    public function without_the_permission_no_amount_and_nothing_behind_it_is_given(): void
    {
        $this->penalty($this->here, '10.000', 'KWD', RiskVocabulary::ESTIMATED_FROM_A_RULE);
        $tower = $this->tower($this->readerOf([$this->first, $this->second], [Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE]));

        foreach (array_diff(array_keys(self::MONEY), ['tax_recorded']) as $key) {
            $figure = $tower['figures'][$key];
            self::assertSame([null, Unavailable::NOT_PERMITTED], [$figure->decimal(), $figure->reason], $key);
            self::assertSame([References::WITHHELD], array_values(array_unique(array_column($figure->meta['references'], 'state'))), $key);
        }

        self::assertStringNotContainsString('10.000', json_encode($tower, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function choosing_a_place_narrows_the_figures_and_never_what_is_confirmed_to_be_wrong(): void
    {
        $this->dueOn('2026-12-10', ['compliance_status' => LegalObligation::NON_COMPLIANT]);
        $this->matter($this->here, ['jurisdiction_id' => $this->covered->id]);

        $whole = $this->tower();
        $narrowed = $this->tower(place: (int) $this->bare->id);

        self::assertSame([2, 1], [$whole['figures']['legal_entities_live']->value, $narrowed['figures']['legal_entities_live']->value]);
        self::assertSame([1, 0], [$whole['figures']['obligations_overdue']->value, $narrowed['figures']['obligations_overdue']->value]);
        self::assertSame(1, $whole['figures']['cases_open']->value);
        self::assertSame([(int) $this->there->id], array_column($narrowed['companies'], 'id'));
        self::assertSame(['QM'], array_column($narrowed['places'], 'code'));
        self::assertSame($whole['confirmed_critical'], $narrowed['confirmed_critical']);
        self::assertSame(1, $narrowed['confirmed_critical']['count']);
    }

    #[Test]
    public function the_list_a_figure_opens_holds_the_duties_the_figure_counted(): void
    {
        $late = [$this->dueOn('2026-12-10'), $this->dueOn('2026-11-30')];
        $soon = $this->dueOn('2026-12-31');
        $this->dueOn('2027-06-30');
        $this->met($this->dueOn('2026-12-01'));
        $this->dueOn('2026-12-05', ['applicability' => 'no', 'compliance_status' => LegalObligation::NOT_APPLICABLE]);

        $figures = $this->figures();
        $listed = fn (string $due): array => array_column(app(StatusReport::class)->of($this->here, ['due' => $due])['rows'], 'id');

        self::assertSame([2, 1], [$figures['obligations_overdue']->value, $figures['obligations_due_soon']->value]);
        self::assertEqualsCanonicalizing([(int) $late[0]->id, (int) $late[1]->id], $listed(StatusReport::OVERDUE));
        self::assertSame([(int) $soon->id], $listed(StatusReport::DUE_SOON));
    }

    #[Test]
    public function what_wants_somebody_is_counted_and_what_could_not_be_read_is_not_called_nothing(): void
    {
        $this->dueOn('2026-12-10');
        $this->risk($this->here, null, ['severity' => RiskVocabulary::CRITICAL]);

        $attention = $this->tower()['attention'];
        self::assertSame([['duties_late', 1], ['risks_suspected', 1]], array_map(static fn (array $row): array => [$row['key'], $row['count']], $attention['rows']));
        // No licence and no case is on record. That is nobody's word that there is none.
        self::assertStringNotContainsStringIgnoringCase('licence', $attention['none']['en']);
        self::assertStringNotContainsStringIgnoringCase('case', $attention['none']['en']);

        // Turned off, the part is neither a nought nor something that asks for somebody.
        app(CapabilitySwitches::class)->decide('risks', false, $this->reader);
        app(CapabilityStates::class)->forget();
        $tower = $this->tower();
        self::assertSame(['duties_late'], array_column($tower['attention']['rows'], 'key'));
        self::assertStringNotContainsStringIgnoringCase('risk', $tower['attention']['none']['en']);
        self::assertSame('risks', $tower['figures']['critical_legal_risks']->meta['part_off']);
        self::assertNull($tower['companies'][0]['penalties_possible'], 'nothing to show, and not nought');
    }

    #[Test]
    public function work_that_names_the_other_side_is_listed_without_its_words(): void
    {
        foreach ([[Task::GENERAL, 'Collect the certificate'], [Task::CORRESPONDENCE_ACTION, 'Answer Saffron Trading']] as [$kind, $title]) {
            Task::query()->create([
                'kind' => $kind, 'title' => $title, 'state' => Task::BLOCKED, 'blocked_reason' => 'Waiting for Saffron Trading',
                'scope_kind' => Task::SCOPE_LEGAL_ENTITY, 'legal_entity_id' => $this->here->id,
            ]);
        }

        $stopped = $this->figures($this->readerOf([$this->first, $this->second], [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]))['tasks_blocked'];
        $kept = collect($stopped->meta['rows'])->firstWhere('is_title_withheld', true);

        self::assertSame(2, $stopped->value, 'that there is work is no secret');
        self::assertSame([null, null], [$kept['title'], $kept['because']]);
        self::assertSame([false, false], array_column($this->figures()['tasks_blocked']->meta['rows'], 'is_title_withheld'));
    }

    #[Test]
    public function an_approval_about_a_company_the_reader_was_not_given_is_not_counted(): void
    {
        $this->approval(ApprovalOperation::EVIDENCE_ACCEPT, $this->here);
        $this->approval(ApprovalOperation::EVIDENCE_ACCEPT, $this->there);

        self::assertSame(2, $this->figures()['approvals_pending']->value);
        self::assertSame(1, $this->figures($this->readerOf([$this->first]))['approvals_pending']->value);
    }

    // -----------------------------------------------------------------------------------

    /**
     * @param  list<Company>  $companies
     * @param  list<string>  $without
     */
    private function readerOf(array $companies, array $without = []): User
    {
        return $this->userWith(
            array_values(array_diff(array_keys(Permissions::catalogue()), $without)),
            array_map(static fn (Company $one): int => (int) $one->id, $companies),
        );
    }

    /** @return array<string, mixed> */
    private function tower(?User $reader = null, ?int $place = null): array
    {
        $reader ??= $this->reader;
        app(CompanyContext::class)->resolve($reader, $reader->companies->map(static fn (Company $one): int => (int) $one->id)->all());
        app(LegalEntityContext::class)->resolveAll($reader);

        return app(ControlTower::class)->figures(null, $reader->hasPermission(Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE), null, $reader, $place);
    }

    /** @return array<string, Metric> */
    private function figures(?User $reader = null): array
    {
        return $this->tower($reader)['figures'];
    }

    /** @param array<string, mixed> $overrides */
    private function dueOn(string $day, array $overrides = []): LegalObligation
    {
        return $this->duty($this->here, $this->covered, $this->rule, $day, $overrides);
    }

    /** With evidence somebody accepted, without which the database refuses to call a duty met. */
    private function met(LegalObligation $duty): void
    {
        $this->evidence($duty, ['review_state' => LegalObligationEvidence::ACCEPTED, 'reviewed_at' => now()]);
        $duty->forceFill(['compliance_status' => LegalObligation::COMPLIANT])->save();
    }

    /** @param array<string, mixed> $overrides */
    private function evidence(LegalObligation $duty, array $overrides = []): void
    {
        LegalObligationEvidence::query()->withoutLegalEntityScope()->create($overrides + [
            'legal_obligation_id' => $duty->id, 'legal_entity_id' => $duty->legal_entity_id,
            'kind' => LegalObligationEvidence::FILING_RECEIPT, 'reference' => 'FIXTURE-'.$duty->id, 'description' => 'Written by a fixture.',
            'occurred_on' => '2026-11-09', 'recorded_at' => now(), 'recorded_by' => $this->reader->id,
        ]);
    }

    private function licence(?string $end): void
    {
        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->here->id, 'fact_key' => LegalFactKey::LICENCE,
            'value' => array_filter(['label' => 'Fixture licence', 'number' => 'L-'.($end ?? 'open'), 'expires_on' => $end]),
            'provenance' => LegalFactKey::ASSERTED, 'effective_from' => '2024-01-01',
        ]);
    }

    private function penalty(LegalEntity $entity, string $amount, string $currency, string $basis): void
    {
        $this->risk($entity, null, ['penalty_amount' => $amount, 'penalty_currency' => $currency, 'penalty_basis' => $basis]
            + ($basis === RiskVocabulary::IMPOSED ? ['determination' => 'established', 'attested_by' => $this->reader->id, 'attested_at' => now()] : []));
    }

    /** What one company's books say one currency is worth, as its account in Odoo keeps it. */
    private function rate(Company $of, string $currency, string $base, string $rate, string $inverse): void
    {
        DB::table('currency_rates')->insert([
            'odoo_connection_id' => $of->odoo_connection_id, 'company_id' => $of->id, 'currency_code' => $currency, 'base_currency_code' => $base,
            'rate_date' => '2026-12-14', 'rate' => $rate, 'inverse_rate' => $inverse, 'source' => 'test', 'created_at' => now(), 'updated_at' => now(),
        ]);
        app()->forgetInstance(CurrencyConverter::class);
    }

    private function moveToAnotherAccount(Company $company): void
    {
        $account = (array) DB::table('odoo_connections')->find($company->odoo_connection_id);
        unset($account['id']);
        $other = DB::table('odoo_connections')->insertGetId(['name' => 'Another account', 'base_url' => 'https://second.odoo.example'] + $account);
        DB::table('companies')->where('id', $company->id)->update(['odoo_connection_id' => $other]);
    }

    private function changeIn(Jurisdiction $place): LegalSourceChange
    {
        $source = LegalSource::query()->create([
            'country_code' => $place->country_code, 'jurisdiction_id' => $place->id, 'kind' => 'tax_authority', 'name' => 'Example authority',
            'name_ar' => 'جهة مثال', 'original_language' => 'en', 'url' => 'https://tax.example.gov/fixture', 'trust_tier' => 'official',
        ]);
        [$before, $after] = array_map(static fn (string $body): LegalSourceText => LegalSourceText::query()->create([
            'legal_source_id' => $source->id, 'came_from' => LegalSourceText::TYPED, 'obtained_at' => now(), 'bytes' => strlen($body),
            'file_digest' => hash('sha256', $body), 'state' => LegalSourceText::READ, 'body' => $body,
            'body_digest' => hash('sha256', $body), 'normalised_digest' => hash('sha256', $body), 'created_at' => now(),
        ]), ['before', 'after']);

        return LegalSourceChange::query()->create([
            'legal_source_id' => $source->id, 'detected_at' => now(), 'found_by' => LegalSourceChange::BY_TYPING,
            'before_text_id' => $before->id, 'after_text_id' => $after->id, 'after_digest' => $after->normalised_digest,
            'comparison' => ['unit' => 'lines', 'passages' => []],
        ]);
    }

    private function approval(string $operation, ?LegalEntity $about, string $status = Approval::PENDING): Approval
    {
        return Approval::query()->create([
            'operation' => $operation, 'subject_type' => 'fixture', 'subject_id' => 1,
            'scope_kind' => $about === null ? Approval::SCOPE_GLOBAL : Approval::SCOPE_LEGAL_ENTITY, 'legal_entity_id' => $about?->id,
            'payload' => ['fixture' => true], 'payload_digest' => str_repeat('a', 64), 'status' => $status,
            'requested_by' => $this->reader->id, 'requested_at' => now(), 'expires_at' => now()->addDay(),
            ...$status === Approval::PENDING ? [] : ['decided_by' => $this->reader->id, 'decided_at' => now()],
        ]);
    }
}
