<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Risk\RiskRegister;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\Currency;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\LegalRiskEvidence;
use App\Models\Task;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\ClosesARisk;
use Tests\TestCase;

/**
 * §21's register on the wire.
 *
 * The register answers to three grants and this is where the three are held apart. `legal.view`
 * opens it; the money inside needs `legal.view_financial_exposure` and the words need
 * `legal.view_sensitive_parties`. Each case below is a payload that would otherwise disclose
 * something, refuse something it should serve, or publish a figure that is not a figure.
 */
final class LegalRiskApiTest extends TestCase
{
    use BuildsAnApprovedRule;
    use ClosesARisk;
    use RefreshDatabase;

    private ?LegalEntity $entity = null;

    private ?Jurisdiction $jurisdictionRow = null;

    /** @var array<string, User> */
    private array $readers = [];

    private ?int $citedVersion = null;

    #[Test]
    public function the_vocabulary_costs_nothing_beyond_the_centre_itself(): void
    {
        // A catalogue, not anybody's data. A client cannot draw a severity chip or grey out an
        // impossible remediation move without it.
        $response = $this->actingAs($this->readerWith([Permissions::LEGAL_VIEW]))
            ->getJson('/api/v1/legal/risk-vocabulary');

        $response->assertOk();

        self::assertSame(RiskVocabulary::SEVERITIES, $response->json('data.severities'));
        self::assertSame(RiskVocabulary::DETERMINATIONS, $response->json('data.determinations'));
        self::assertSame(RiskVocabulary::IMPOSED_BASES, $response->json('data.imposed_bases'));
        self::assertSame(LegalRiskEvidence::KINDS, $response->json('data.evidence_kinds'));
        self::assertNotSame('', trim((string) $response->json('meta.note_ar')));
    }

    #[Test]
    public function the_register_is_closed_to_a_reader_without_the_centre(): void
    {
        $this->risk();

        $this->actingAs($this->readerWith([Permissions::DASHBOARD_VIEW]))
            ->getJson($this->url())
            ->assertForbidden();
    }

    #[Test]
    public function an_entity_outside_the_readers_scope_is_a_404_not_a_403(): void
    {
        // A 403 would confirm the entity exists, which is the one thing a reader outside its scope
        // must not learn. The same rule the rest of this module answers by.
        $mine = $this->entity();
        $this->risk();

        /** @var LegalEntity $theirs */
        $theirs = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Someone Else Holdings',
            'name_ar' => 'شركة أخرى',
            'country_code' => 'KW',
            'status' => 'active',
        ]);

        self::assertNotSame((int) $mine->id, (int) $theirs->id);

        $this->actingAs($this->fullReader())
            ->getJson('/api/v1/legal/entities/'.$theirs->id.'/risks')
            ->assertNotFound();
    }

    #[Test]
    public function the_register_sorts_the_critical_rows_to_the_top(): void
    {
        // An owner opening this wants the critical rows first, and a text sort puts `critical`
        // after `none` alphabetically — which is the order this would have had.
        $this->risk(['severity' => RiskVocabulary::LOW, 'title' => 'Low']);
        $this->risk(['severity' => RiskVocabulary::CRITICAL, 'title' => 'Critical']);
        $this->risk(['severity' => RiskVocabulary::MEDIUM, 'title' => 'Medium']);

        $response = $this->actingAs($this->fullReader())->getJson($this->url());

        $response->assertOk();

        self::assertSame(
            [RiskVocabulary::CRITICAL, RiskVocabulary::MEDIUM, RiskVocabulary::LOW],
            array_column($response->json('data'), 'severity'),
        );
    }

    #[Test]
    public function a_reader_without_the_parties_grant_gets_the_shape_and_not_the_words(): void
    {
        /*
         * A risk's title and description are where the facts of a dispute live, and those facts
         * name employees, customers and counterparties. Both languages are masked together:
         * masking the English title and publishing the Arabic one returns the protected name one
         * field lower down, on a payload that visibly looks masked.
         */
        $this->risk();

        $response = $this->actingAs($this->readerWith([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
        ]))->getJson($this->url());

        $response->assertOk();

        $row = $response->json('data.0');

        self::assertNull($row['title']);
        self::assertNull($row['title_ar']);
        self::assertNull($row['description']);
        self::assertNull($row['description_ar']);
        self::assertTrue($row['masked']);

        // And the shape is all there, so the register is still usable.
        self::assertSame(RiskVocabulary::HIGH, $row['severity']);
        self::assertNotNull($row['detected_on']);
        self::assertFalse($response->json('meta.may_read_parties'));
    }

    #[Test]
    public function the_amount_on_a_risk_says_what_kind_of_figure_it_is(): void
    {
        $this->seedCurrency();
        $kwd = ['penalty_currency' => 'KWD'];
        $rows = [
            'imposed' => [...$kwd, 'penalty_amount' => '4500', 'penalty_basis' => RiskVocabulary::IMPOSED],
            'agreed' => [...$kwd, 'penalty_amount' => '1200', 'penalty_basis' => RiskVocabulary::AGREED],
            'estimated' => [...$kwd, 'penalty_amount' => '300', 'penalty_basis' => RiskVocabulary::ESTIMATED_FROM_A_RULE],
            'band' => [...$kwd, 'penalty_low' => '500', 'penalty_high' => '2000', 'penalty_basis' => RiskVocabulary::ASSUMED],
            'no_rule' => ['amount_unavailable_reason' => Unavailable::NO_RATE_RULE_IN_FORCE],
            'silent' => [],
        ];

        $figures = [];

        foreach ($rows as $name => $row) {
            $id = $this->risk($row)->id;
            $figures[$name] = $this->actingAs($this->fullReader())->getJson($this->url()."/{$id}")->assertOk()->json('data.penalty.figure');
        }

        self::assertSame(['ok', 'ok', 'estimated', 'range', 'unavailable', 'unavailable'], array_column($figures, 'state'));
        self::assertSame('4500.000', $figures['imposed']['value']);
        self::assertSame(['500.000', '2000.000'], [$figures['band']['low'], $figures['band']['high']]);

        foreach (['estimated', 'band'] as $modelled) {
            self::assertNotEmpty($figures[$modelled]['basis']);
            self::assertNotEmpty($figures[$modelled]['basis_ar']);
        }

        // Two reasons there is no figure, and neither of them is a nought.
        self::assertNotSame($figures['no_rule']['detail'], $figures['silent']['detail']);
        self::assertNull($figures['silent']['value']);
        self::assertNotEmpty($figures['silent']['detail_ar']);
    }

    #[Test]
    public function a_reader_without_the_exposure_grant_is_told_the_money_is_withheld(): void
    {
        /*
         * R21.16's third clause. Withheld by name rather than removed: a key that vanishes from
         * the payload reads as a figure of nought, and a compliance surface that quietly shrinks
         * for some readers is worse than one that says "not yours to see".
         */
        $this->risk([
            'penalty_amount' => '750.000',
            'penalty_currency' => 'KWD',
            'penalty_basis' => RiskVocabulary::ESTIMATED_FROM_A_RULE,
        ]);

        $response = $this->actingAs($this->readerWith([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
        ]))->getJson($this->url());

        $response->assertOk();

        $row = $response->json('data.0');

        self::assertNull($row['penalty']);
        self::assertTrue($row['exposure_withheld']);
        self::assertFalse($response->json('meta.may_read_financial_exposure'));

        // The payload carries the figure nowhere else either.
        $response->assertJsonMissing(['amount' => '750.000000']);
        self::assertStringNotContainsString('750.000', $response->getContent() ?: '');

        // While a reader who holds the grant sees it, so the gate is a gate and not a deletion.
        $held = $this->actingAs($this->fullReader())->getJson($this->url());

        // The stored precision, not the currency's: this field is the record, and a client
        // formats it with `moneyDecimals`. Rounding on the way out would be this surface deciding
        // how much of a recorded amount a reader may see.
        self::assertSame('750.000000', $held->json('data.0.penalty.amount'));
        self::assertFalse($held->json('data.0.penalty.is_imposed'));
    }

    #[Test]
    public function the_index_refuses_a_filter_it_does_not_declare(): void
    {
        // The closed list, which is a disclosure control and not tidiness: a `?title=` filter is a
        // binary search over content the reader may not read.
        $this->risk();

        $this->actingAs($this->fullReader())
            ->getJson($this->url().'?severity=catastrophic')
            ->assertStatus(422);

        $this->actingAs($this->fullReader())
            ->getJson($this->url().'?severity='.RiskVocabulary::HIGH)
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    #[Test]
    public function one_risk_carries_its_evidence_and_the_moves_open_from_where_it_stands(): void
    {
        $risk = $this->risk();

        app(RiskRegister::class)->attachEvidence($risk, [
            'kind' => LegalRiskEvidence::FILING_RECEIPT,
            'reference' => 'VAT-201-2026-Q3',
            'provenance' => 'the authority portal',
        ], $this->fullReader());

        $response = $this->actingAs($this->fullReader())
            ->getJson($this->url().'/'.$risk->id);

        $response->assertOk();

        self::assertSame('VAT-201-2026-Q3', $response->json('data.evidence.0.reference'));
        self::assertTrue($response->json('data.evidence.0.is_independent'));

        // A screen greys out the moves that are closed rather than offering one and showing a
        // refusal afterwards.
        self::assertContains(RiskVocabulary::IN_HAND, $response->json('data.may_move_to'));
        self::assertNotContains(RiskVocabulary::OPEN, $response->json('data.may_move_to'));
        self::assertSame([RiskVocabulary::ESTABLISHED], $response->json('data.may_promote_to'));
    }

    #[Test]
    public function a_risk_of_another_entity_is_not_readable_through_this_entitys_url(): void
    {
        // The composite guard: both ids are checked, so a reader cannot walk another entity's
        // register by pairing their own entity with somebody else's risk id.
        $mine = $this->risk();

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

        self::assertNotSame((int) $mine->id, $strayId);

        $this->actingAs($this->fullReader())
            ->getJson($this->url().'/'.$strayId)
            ->assertNotFound();
    }

    #[Test]
    public function a_writer_cannot_type_a_determination(): void
    {
        /*
         * R21.8. The register's whole value is that nobody could have written "an authority
         * determined this" without the document, so the class is not settable by a writer: it
         * arrives as a suspicion and is promoted by an act that costs evidence and a name.
         */
        $response = $this->actingAs($this->writer())
            ->postJson($this->url(), [
                ...$this->payload(),
                'determination' => RiskVocabulary::DETERMINED,
            ]);

        $response->assertCreated();

        self::assertSame(RiskVocabulary::POSSIBLE, $response->json('data.determination'));
        self::assertFalse($response->json('data.is_settled'));
    }

    #[Test]
    public function a_penalty_band_is_accepted_and_an_imposed_band_is_refused(): void
    {
        // R4.13 and §35's strictest line. A statute may state a band; an authority that imposed a
        // penalty imposed a number.
        $this->seedCurrency();

        $accepted = $this->actingAs($this->writer())->postJson($this->url(), [
            ...$this->payload(),
            'penalty_low' => '1000.000',
            'penalty_high' => '5000.000',
            'penalty_currency' => 'KWD',
            'penalty_basis' => RiskVocabulary::ESTIMATED_FROM_A_RULE,
        ]);

        $accepted->assertCreated();
        self::assertTrue($accepted->json('data.penalty.is_band'));
        self::assertSame('1000.000000', $accepted->json('data.penalty.low'));
        self::assertNull($accepted->json('data.penalty.amount'));

        $refused = $this->actingAs($this->writer())->postJson($this->url(), [
            ...$this->payload(),
            'penalty_low' => '1000.000',
            'penalty_high' => '5000.000',
            'penalty_currency' => 'KWD',
            'penalty_basis' => RiskVocabulary::IMPOSED,
        ]);

        $refused->assertStatus(422);
        self::assertContains('an_imposed_penalty_is_never_a_band', $refused->json('problems'));
    }

    #[Test]
    public function a_promotion_is_refused_without_evidence_and_named_for_what_is_missing(): void
    {
        $risk = $this->risk();

        $refused = $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$risk->id.'/promotion', [
                'determination' => RiskVocabulary::ESTABLISHED,
            ]);

        $refused->assertStatus(422);
        self::assertSame(['nothing_evidences_this_risk'], $refused->json('problems'));

        $this->actingAs($this->writer())->postJson($this->url().'/'.$risk->id.'/evidence', [
            'kind' => LegalRiskEvidence::FILING_RECEIPT,
            'reference' => 'VAT-201-2026-Q3',
            'provenance' => 'the authority portal',
        ])->assertCreated();

        $promoted = $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$risk->id.'/promotion', [
                'determination' => RiskVocabulary::ESTABLISHED,
            ]);

        $promoted->assertOk();
        self::assertSame(RiskVocabulary::ESTABLISHED, $promoted->json('data.determination'));
        self::assertNotNull($promoted->json('data.attested_at'));
    }

    #[Test]
    public function a_closure_names_the_document_it_is_missing(): void
    {
        // R21.13. The required list is part of what the reviewer approved, so closing without it
        // is refused and the refusal says which item is absent rather than "cannot close".
        $risk = $this->risk([
            'required_closure_documents' => [LegalRiskEvidence::FILING_RECEIPT],
        ]);

        $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$risk->id.'/remediation', ['remediation_state' => RiskVocabulary::IN_HAND])
            ->assertOk();

        // Resolved is not reachable from in hand: somebody has to review it first. The refusal
        // names the move it refused rather than saying "cannot move", so a screen can say why.
        $shortcut = $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$risk->id.'/remediation', [
                'remediation_state' => RiskVocabulary::RESOLVED,
                'note' => 'Filed and the penalty paid.',
            ]);

        $shortcut->assertStatus(422);
        self::assertSame(['cannot_move:in_hand:resolved'], $shortcut->json('problems'));

        $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$risk->id.'/remediation', ['remediation_state' => RiskVocabulary::AWAITING_REVIEW])
            ->assertOk();

        $refused = $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$risk->id.'/closure-approval', [
                'close_as' => RiskVocabulary::RESOLVED,
                'note' => 'Filed and the penalty paid.',
            ]);

        $refused->assertStatus(422);
        self::assertSame(['missing_document:filing_receipt'], $refused->json('problems'));
        self::assertStringContainsString('the filing receipt', (string) $refused->json('details.0.en'));
        self::assertStringContainsString('إيصال التقديم', (string) $refused->json('details.0.ar'));

        // And with the document attached it closes, recording the digest of what was seen.
        $this->actingAs($this->writer())->postJson($this->url().'/'.$risk->id.'/evidence', [
            'kind' => LegalRiskEvidence::FILING_RECEIPT,
            'reference' => 'VAT-201-2026-Q3',
            'provenance' => 'the authority portal',
        ])->assertCreated();

        $asked = $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$risk->id.'/closure-approval', [
                'close_as' => RiskVocabulary::RESOLVED,
                'note' => 'Filed and the penalty paid.',
            ])->assertCreated();

        $this->actingAs($this->approver())
            ->postJson('/api/v1/legal/approvals/'.$asked->json('data.approval_id').'/approval', [
                'seen_digest' => $asked->json('data.payload_digest'),
            ])->assertOk();

        $closed = $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$risk->id.'/closure', ['approval_id' => $asked->json('data.approval_id')]);

        $closed->assertOk();
        self::assertTrue($closed->json('data.is_closed'));
        self::assertNotNull($closed->json('data.closed_at'));
        self::assertNotNull(LegalRisk::query()->whereKey($risk->id)->value('closure_evidence_digest'));
    }

    #[Test]
    public function the_exposure_route_answers_both_figures_and_the_caveat(): void
    {
        $this->risk([
            'penalty_amount' => '400.000',
            'penalty_currency' => 'KWD',
            'penalty_basis' => RiskVocabulary::ESTIMATED_FROM_A_RULE,
        ]);

        $response = $this->actingAs($this->fullReader())
            ->getJson($this->exposureUrl().'?from=2026-10-01&to=2026-12-31');

        $response->assertOk();

        self::assertSame('400.000', $response->json('data.potential.value'));
        self::assertSame('estimated', $response->json('data.potential.state'));
        self::assertSame(Unavailable::NOT_YET_MEASURED, $response->json('data.imposed.reason'));
        self::assertStringContainsString('not an imposed penalty', (string) $response->json('data.caveat'));
        self::assertNotSame('', trim((string) $response->json('data.caveat_ar')));
    }

    #[Test]
    public function the_exposure_route_publishes_a_band_as_a_band(): void
    {
        // R4.21 on the wire: `state: range` with both bounds and no value, so a client that has
        // not been taught the state shows "not available" instead of one end of the band.
        $this->risk([
            'penalty_low' => '1000.000',
            'penalty_high' => '5000.000',
            'penalty_currency' => 'KWD',
            'penalty_basis' => RiskVocabulary::ESTIMATED_FROM_A_RULE,
        ]);

        $response = $this->actingAs($this->fullReader())
            ->getJson($this->exposureUrl().'?from=2026-10-01&to=2026-12-31');

        $response->assertOk();

        self::assertSame('range', $response->json('data.potential.state'));
        self::assertSame('1000.000', $response->json('data.potential.low'));
        self::assertSame('5000.000', $response->json('data.potential.high'));
        self::assertNull($response->json('data.potential.value'));
        self::assertSame('KWD', $response->json('data.potential.currency'));
    }

    #[Test]
    public function the_exposure_route_needs_a_period_and_refuses_a_backwards_one(): void
    {
        $this->actingAs($this->fullReader())
            ->getJson($this->exposureUrl())
            ->assertStatus(422);

        $this->actingAs($this->fullReader())
            ->getJson($this->exposureUrl().'?from=2026-12-31&to=2026-10-01')
            ->assertStatus(422);
    }

    #[Test]
    public function the_heatmap_counts_each_cell_and_hands_back_the_filter_that_opens_it(): void
    {
        // R21.15. The cell's filter, pasted into the register, must return exactly the rows the
        // cell counted — otherwise a drill-down shows a different number from the thing clicked.
        $this->risk(['severity' => RiskVocabulary::CRITICAL, 'likelihood' => RiskVocabulary::ALMOST_CERTAIN]);
        $this->risk(['severity' => RiskVocabulary::CRITICAL, 'likelihood' => RiskVocabulary::ALMOST_CERTAIN]);
        $this->risk(['severity' => RiskVocabulary::LOW, 'likelihood' => RiskVocabulary::RARE]);

        $response = $this->actingAs($this->fullReader())
            ->getJson($this->heatmapUrl().'?from=2026-10-01&to=2026-12-31');

        $response->assertOk();

        $cells = collect($response->json('data.cells'))->keyBy(
            static fn (array $cell): string => $cell['severity'].'/'.$cell['axis'],
        );

        self::assertSame(2, $cells['critical/almost_certain']['count']);
        self::assertSame(1, $cells['low/rare']['count']);
        self::assertSame(3, $response->json('data.counted'));

        // Both axes travel, so a client draws the whole grid rather than inferring it.
        self::assertSame(RiskVocabulary::SEVERITIES, $response->json('data.severities'));
        self::assertCount(count(RiskVocabulary::LIKELIHOODS), $response->json('data.axis_values'));

        // And the drill-down holds: the filter returns the rows the cell counted.
        $filter = $cells['critical/almost_certain']['filter'];

        self::assertSame(RiskVocabulary::CRITICAL, $filter['severity']);
        self::assertSame(RiskVocabulary::ALMOST_CERTAIN, $filter['likelihood']);
        self::assertSame('2026-10-01', $filter['detected_from']);

        $drilled = $this->actingAs($this->fullReader())
            ->getJson($this->url().'?'.http_build_query($filter));

        $drilled->assertOk()->assertJsonCount(2, 'data');
    }

    #[Test]
    public function a_cell_of_open_risks_opens_the_risks_it_counted(): void
    {
        $this->risk(['severity' => RiskVocabulary::HIGH, 'likelihood' => RiskVocabulary::LIKELY]);
        $this->close($this->risk(['severity' => RiskVocabulary::HIGH, 'likelihood' => RiskVocabulary::LIKELY]));

        $filter = $this->actingAs($this->fullReader())
            ->getJson($this->heatmapUrl().'?from=2026-10-01&to=2026-12-31&open=1')->assertOk()
            ->assertJsonPath('data.cells.0.count', 1)->json('data.cells.0.filter');

        $this->getJson($this->url().'?'.http_build_query($filter))->assertOk()->assertJsonCount(1, 'data');
    }

    #[Test]
    public function a_deadline_passes_when_the_day_ends_where_the_business_is(): void
    {
        $this->risk(['severity' => RiskVocabulary::HIGH, 'likelihood' => RiskVocabulary::LIKELY, 'detected_on' => '2026-11-02', 'statutory_deadline' => '2026-12-01']);
        $reader = $this->fullReader();

        // 02:00 on the second in Kuwait, and still the first by the server's clock.
        $this->travelTo(CarbonImmutable::parse('2026-12-01 23:00:00', 'UTC'));

        $this->actingAs($reader)->getJson($this->url().'?overdue=1')->assertOk()
            ->assertJsonCount(1, 'data')->assertJsonPath('data.0.is_overdue', true);
        $this->getJson($this->heatmapUrl().'?from=2026-10-01&to=2026-12-31')->assertOk()->assertJsonPath('data.cells.0.overdue', 1);

        $this->travelTo(CarbonImmutable::parse('2026-12-01 20:00:00', 'UTC'));

        $this->getJson($this->url().'?overdue=1')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($this->heatmapUrl().'?from=2026-10-01&to=2026-12-31')->assertOk()->assertJsonPath('data.cells.0.overdue', 0);
    }

    #[Test]
    public function an_empty_cell_is_absent_rather_than_a_count_of_nothing(): void
    {
        /*
         * §4's rule about coverage, applied to a grid. A heatmap full of noughts reads as a
         * business with nothing wrong, and this register cannot support that claim: it shows what
         * has been worked out, and what nobody has looked at is not on it at all.
         */
        $this->risk(['severity' => RiskVocabulary::CRITICAL, 'likelihood' => RiskVocabulary::RARE]);

        $response = $this->actingAs($this->fullReader())
            ->getJson($this->heatmapUrl().'?from=2026-10-01&to=2026-12-31');

        $response->assertOk()->assertJsonCount(1, 'data.cells');

        self::assertStringContainsString('not the same as nothing being wrong', (string) $response->json('data.note'));
        self::assertNotSame('', trim((string) $response->json('data.note_ar')));
    }

    #[Test]
    public function a_reader_outside_the_scope_gets_no_cells_rather_than_a_clean_grid(): void
    {
        // R21.15's own test, verbatim. A grid of noughts would tell a reader both that the entity
        // exists and that it is in order, neither of which they are entitled to be told.
        $this->risk();

        /** @var LegalEntity $theirs */
        $theirs = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Someone Else Holdings',
            'name_ar' => 'شركة أخرى',
            'country_code' => 'KW',
            'status' => 'active',
        ]);

        $this->actingAs($this->fullReader())
            ->getJson('/api/v1/legal/entities/'.$theirs->id.'/risk-heatmap?from=2026-10-01&to=2026-12-31')
            ->assertNotFound();
    }

    #[Test]
    public function the_heatmap_counts_overdue_rows_in_the_same_pass(): void
    {
        // Two queries over one grid is how a cell's count and its overdue count come to disagree,
        // and the disagreement shows on screen as an overdue count larger than the cell.
        $this->travelTo('2026-12-15 09:00:00');
        $this->risk(['statutory_deadline' => '2026-11-10']);
        $this->risk(['statutory_deadline' => '2027-11-10']);

        $response = $this->actingAs($this->fullReader())
            ->getJson($this->heatmapUrl().'?from=2026-10-01&to=2026-12-31');

        $response->assertOk();

        self::assertSame(2, $response->json('data.cells.0.count'));
        self::assertSame(1, $response->json('data.cells.0.overdue'));
        self::assertSame(1, $response->json('data.overdue'));
    }

    #[Test]
    public function a_cell_never_reports_more_overdue_than_it_reports_risks(): void
    {
        /*
         * Found by a review of this commit. The cell's count filtered out a model's proposals and
         * the overdue count did not, so a cell holding one human finding and two overdue proposals
         * published `{count: 1, overdue: 2}` — an overdue count larger than the cell it sits in,
         * read by an owner as two missed statutory deadlines nobody has reviewed.
         */
        $this->risk(['severity' => RiskVocabulary::CRITICAL]);

        foreach ([1, 2] as $n) {
            $this->risk([
                'severity' => RiskVocabulary::CRITICAL,
                'provenance' => 'ai_proposed',
                'legal_rule_version_id' => $this->citedRuleVersion(),
                'statutory_deadline' => '2026-11-0'.$n,
                'detected_on' => '2026-10-15',
            ]);
        }

        $response = $this->actingAs($this->fullReader())
            ->getJson($this->heatmapUrl().'?from=2026-10-01&to=2026-12-31');

        $response->assertOk();

        $cell = $response->json('data.cells.0');

        self::assertSame(1, $cell['count']);
        self::assertSame(0, $cell['overdue'], 'the findings are not overdue');
        self::assertSame(2, $cell['proposed']);
        self::assertSame(2, $cell['proposed_overdue'], 'the proposals are, and are counted as proposals');
        self::assertLessThanOrEqual($cell['count'], $cell['overdue']);
        self::assertSame(0, $response->json('data.overdue'));
        self::assertSame(2, $response->json('data.proposed_overdue'));
    }

    #[Test]
    public function the_open_grid_draws_no_column_for_a_jurisdiction_whose_risks_all_closed(): void
    {
        // The axis was derived from every row in the period while the cells held only the open
        // ones, so a jurisdiction whose risks were all resolved drew a fully blank column — under
        // a note saying a blank cell means nothing was recorded there, which is the opposite of
        // what had happened.
        $bahrain = $this->jurisdiction('BH', 'Bahrain', 'البحرين');

        $this->risk();
        $closed = $this->risk(['jurisdiction_id' => (int) $bahrain->id]);

        $this->close($closed);

        $response = $this->actingAs($this->fullReader())
            ->getJson($this->heatmapUrl().'?from=2026-10-01&to=2026-12-31&against=jurisdiction&open=1');

        $response->assertOk();

        self::assertSame(
            [(string) $this->jurisdiction()->id],
            array_column($response->json('data.axis_values'), 'key'),
        );
    }

    #[Test]
    public function the_heatmap_refuses_an_axis_it_cannot_draw(): void
    {
        $this->actingAs($this->fullReader())
            ->getJson($this->heatmapUrl().'?from=2026-10-01&to=2026-12-31&against=penalty_amount')
            ->assertStatus(422);

        $this->actingAs($this->fullReader())
            ->getJson($this->heatmapUrl().'?from=2026-10-01&to=2026-12-31&against=jurisdiction')
            ->assertOk();
    }

    #[Test]
    public function every_act_on_a_risk_leaves_a_line_in_its_history(): void
    {
        // R21.14. Each act is named for itself rather than logged as "changed", because the
        // history is read by somebody asking what happened and "changed" answers nothing.
        $risk = $this->risk();

        $this->actingAs($this->writer())->postJson($this->url().'/'.$risk->id.'/evidence', [
            'kind' => LegalRiskEvidence::FILING_RECEIPT,
            'reference' => 'VAT-201-2026-Q3',
            'provenance' => 'the authority portal',
        ])->assertCreated();

        $this->actingAs($this->writer())->postJson($this->url().'/'.$risk->id.'/promotion', [
            'determination' => RiskVocabulary::ESTABLISHED,
        ])->assertOk();

        $this->actingAs($this->writer())->postJson($this->url().'/'.$risk->id.'/remediation', [
            'remediation_state' => RiskVocabulary::IN_HAND,
        ])->assertOk();

        $response = $this->actingAs($this->fullReader())
            ->getJson($this->url().'/'.$risk->id.'/history');

        $response->assertOk();

        self::assertSame([
            RiskRegister::REMEDIATION_MOVED,
            RiskRegister::PROMOTED,
            RiskRegister::EVIDENCE_ATTACHED,
            RiskRegister::RECORDED,
        ], array_column($response->json('data'), 'action'));

        // The field-level pair, which is what makes a trail readable.
        $promotion = collect($response->json('data'))
            ->firstWhere('action', RiskRegister::PROMOTED);

        self::assertSame(RiskVocabulary::POSSIBLE, $promotion['changes']['determination']['from']);
        self::assertSame(RiskVocabulary::ESTABLISHED, $promotion['changes']['determination']['to']);
        self::assertNotNull($promotion['actor']);
        self::assertNotNull($promotion['at']);
    }

    #[Test]
    public function the_history_carries_neither_the_words_of_a_risk_nor_its_figures(): void
    {
        /*
         * The audit table has no notion of either narrower grant, so the acts that write it record
         * the shape of each change and never its words. Without that, the history would be a side
         * door around both the party masking and the exposure gate — readable, on this evidence, by
         * anybody holding legal.view.
         */
        $risk = $this->risk([
            'penalty_amount' => '750.000',
            'penalty_currency' => 'KWD',
            'penalty_basis' => RiskVocabulary::ESTIMATED_FROM_A_RULE,
        ]);

        $response = $this->actingAs($this->readerWith([Permissions::LEGAL_VIEW]))
            ->getJson($this->url().'/'.$risk->id.'/history');

        $response->assertOk();

        $body = (string) $response->getContent();

        self::assertFigureNowhere('750', $body);
        self::assertStringNotContainsString('filed late', $body);
        self::assertStringNotContainsString('قُدِّم', $body);

        // What it does carry: that there is a penalty, not how much.
        self::assertTrue($response->json('data.0.context.has_penalty'));
    }

    #[Test]
    public function the_history_of_another_entitys_risk_is_not_reachable(): void
    {
        // The entries are found by the risk's number, so what stands between a reader and any
        // entity's trail is that the risk is resolved through its scoped model first. This is the
        // case that proves it.
        $this->risk();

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

        $this->actingAs($this->fullReader())
            ->getJson($this->url().'/'.$strayId.'/history')
            ->assertNotFound();
    }

    #[Test]
    public function one_entitys_risk_is_not_reachable_through_another_entity_the_reader_also_holds(): void
    {
        /*
         * The case the scope alone does not catch, and the reason `belongsTo()` exists.
         *
         * Route-model binding resolves `{risk}` through `LegalEntityScope`, so a risk belonging to
         * an entity the reader cannot see 404s before any controller code runs. But a reader with
         * two entities passes that test for BOTH of them — so pairing entity A's id in the path
         * with a risk of entity B would bind, and without the pair check it would answer. On a
         * screen that shows one entity at a time, that is one entity's compliance history served
         * under another's name.
         *
         * Negative check 164 proved the point: removing the guard left every other case green.
         */
        $mine = $this->risk();

        /** @var LegalEntity $second */
        $second = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Cedarline Logistics WLL',
            'name_ar' => 'سيدارلاين للخدمات اللوجستية',
            'country_code' => 'KW',
            'status' => 'active',
            'functional_currency' => 'KWD',
        ]);

        // The same reader holds both, which is what makes this different from the scope cases.
        UserLegalEntityAccess::query()->create([
            'user_id' => $this->fullReader()->id,
            'legal_entity_id' => $second->id,
        ]);

        app(LegalEntityContext::class)->resolve($this->fullReader()->fresh());

        [$theirs, $problems] = app(RiskRegister::class)->record([
            ...$this->payload(),
            'legal_entity_id' => (int) $second->id,
            'title' => 'A risk of the second company',
            'title_ar' => 'مخاطرة على الشركة الثانية',
        ], $this->fullReader());

        self::assertSame([], $problems, var_export($problems, true));
        self::assertInstanceOf(LegalRisk::class, $theirs);
        self::assertNotSame((int) $mine->id, (int) $theirs->id);

        // Both are readable under their own entity.
        $this->actingAs($this->fullReader())
            ->getJson('/api/v1/legal/entities/'.$second->id.'/risks/'.$theirs->id)
            ->assertOk();

        // And neither is readable under the other's.
        foreach (['', '/history'] as $suffix) {
            $this->actingAs($this->fullReader())
                ->getJson($this->url().'/'.$theirs->id.$suffix)
                ->assertNotFound();
        }
    }

    #[Test]
    public function a_corrective_action_cannot_be_opened_without_somebody_responsible(): void
    {
        // R21.11's own test. An action with nobody named is a plan that says something will be
        // done by no one, and this refuses it twice over: the request validates it and the
        // database constrains it.
        $risk = $this->risk();

        $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$risk->id.'/actions', ['title' => 'Amend and refile the return'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('responsible_user_id');

        // And an id pointing at nobody names nobody.
        $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$risk->id.'/actions', [
                'title' => 'Amend and refile the return',
                'responsible_user_id' => 999_999,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('responsible_user_id');
    }

    #[Test]
    public function work_is_offered_and_given_only_to_somebody_who_can_open_it(): void
    {
        $risk = $this->risk();
        $officer = $this->fullReader();
        $outsider = $this->userWith([Permissions::LEGAL_VIEW]);
        $elsewhere = $this->userWith([Permissions::FINANCE_VIEW]);

        $asked = '/api/v1/legal/tasks/people?kind=risk_corrective_action&entity='.$risk->legal_entity_id;
        $people = $this->actingAs($officer)->getJson($asked)->assertOk()->json('data');

        self::assertContains((int) $officer->id, array_column($people, 'id'));
        self::assertNotContains((int) $outsider->id, array_column($people, 'id'), 'somebody with no access to this entity was offered');
        self::assertNotContains((int) $elsewhere->id, array_column($people, 'id'), 'somebody who cannot open the centre was offered');

        $refused = $this->postJson($this->url()."/{$risk->id}/actions", ['title' => 'File the late return', 'responsible_user_id' => $outsider->id])
            ->assertUnprocessable();

        self::assertSame(['the_person_does_not_reach_this_entity'], $refused->json('problems'));
        self::assertStringContainsString('would never see this', (string) $refused->json('details.0.en'));

        // Colleagues' names are for whoever may give work out.
        $this->actingAs($this->readerWith([Permissions::LEGAL_VIEW]))->getJson($asked)->assertForbidden();
    }

    #[Test]
    public function a_risk_holds_as_many_live_corrective_actions_as_its_plan_has_steps(): void
    {
        /*
         * The shared board allows one live task per subject per kind, because the thing that opens
         * obligation tasks is a nightly run. A remediation plan is the other case: three steps on
         * one risk, all live, each with a different person responsible — and collapsing them to one
         * would make R21.11's "actions" singular, which is not what a plan is.
         */
        $risk = $this->risk();
        $owner = $this->fullReader();

        foreach (['Amend and refile the return', 'Pay the assessed penalty', 'Change the approval step'] as $title) {
            $this->actingAs($this->writer())
                ->postJson($this->url().'/'.$risk->id.'/actions', [
                    'title' => $title,
                    'responsible_user_id' => (int) $owner->id,
                ])
                ->assertCreated();
        }

        $response = $this->actingAs($this->fullReader())->getJson($this->url().'/'.$risk->id);

        $response->assertOk();

        $actions = $response->json('data.corrective_actions');

        self::assertCount(3, $actions);
        self::assertSame(['Amend and refile the return', 'Pay the assessed penalty', 'Change the approval step'], array_column($actions, 'title'));

        foreach ($actions as $action) {
            self::assertSame($owner->name, $action['responsible']);
            self::assertNotNull($action['assigned_by']);
            self::assertNotNull($action['assigned_at']);
            self::assertTrue($action['is_live']);
        }
    }

    #[Test]
    public function a_corrective_action_reads_the_law_date_through_the_risk_and_never_copies_it(): void
    {
        // A deadline that moves must move everywhere at once. The action carries the team's own
        // target; the statutory date is read through the subject, so there is no stale copy to
        // disagree with the risk.
        $risk = $this->risk(['statutory_deadline' => '2026-12-20']);

        $response = $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$risk->id.'/actions', [
                'title' => 'Amend and refile the return',
                'responsible_user_id' => (int) $this->fullReader()->id,
                'target_on' => '2026-12-28',
            ]);

        $response->assertCreated();

        self::assertSame('2026-12-20', $response->json('data.statutory_due_on'));
        self::assertSame('2026-12-28', $response->json('data.target_on'));
        self::assertNull($response->json('data.deadline_absence'));

        // Shown rather than refused: somebody chose that target for a reason, and the reason may be
        // that the deadline moved.
        self::assertTrue($response->json('data.target_misses_the_deadline'));

        // Move the risk's deadline and the action follows, because there is nothing to update.
        $risk->forceFill(['statutory_deadline' => '2027-01-31'])->save();

        $after = $this->actingAs($this->fullReader())->getJson($this->url().'/'.$risk->id);

        self::assertSame('2027-01-31', $after->json('data.corrective_actions.0.statutory_due_on'));
        self::assertFalse($after->json('data.corrective_actions.0.target_misses_the_deadline'));
    }

    #[Test]
    public function a_closed_risk_takes_no_new_corrective_action(): void
    {
        // Not a database rule — the tasks table cannot see a risk's remediation state — but the
        // alternative is work opened against something already accepted, sitting on somebody's
        // list for ever with nothing on the risk explaining why.
        $risk = $this->risk();

        $this->close($risk);

        $refused = $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$risk->id.'/actions', [
                'title' => 'Amend and refile the return',
                'responsible_user_id' => (int) $this->fullReader()->id,
            ]);

        $refused->assertStatus(422);
        self::assertSame(['the_risk_is_closed:accepted'], $refused->json('problems'));
    }

    #[Test]
    public function a_corrective_action_moves_along_the_board_and_stops_when_it_is_settled(): void
    {
        $risk = $this->risk();

        $opened = $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$risk->id.'/actions', [
                'title' => 'Amend and refile the return',
                'responsible_user_id' => (int) $this->fullReader()->id,
            ]);

        $opened->assertCreated();

        $actionId = (int) $opened->json('data.id');
        $moveUrl = $this->url().'/'.$risk->id.'/actions/'.$actionId;

        $this->actingAs($this->writer())
            ->postJson($moveUrl, ['state' => Task::IN_PROGRESS, 'percent' => 40])
            ->assertOk()
            ->assertJsonPath('data.state', Task::IN_PROGRESS)
            ->assertJsonPath('data.percent', 40);

        // `blocked` needs a reason, which the board insists on rather than the database alone.
        $this->actingAs($this->writer())
            ->postJson($moveUrl, ['state' => Task::BLOCKED])
            ->assertStatus(422);

        $this->actingAs($this->writer())
            ->postJson($moveUrl, ['state' => Task::DONE])
            ->assertOk()
            ->assertJsonPath('data.is_live', false);

        // Done is the end: new work is a new action, which is how the record of the work survives
        // alongside the record of what was decided.
        $this->actingAs($this->writer())
            ->postJson($moveUrl, ['state' => Task::IN_PROGRESS])
            ->assertStatus(422);
    }

    #[Test]
    public function one_risks_action_cannot_be_moved_through_another_risks_url(): void
    {
        $mine = $this->risk();
        $other = $this->risk(['title' => 'A second risk', 'title_ar' => 'مخاطرة ثانية']);

        $opened = $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$other->id.'/actions', [
                'title' => 'Amend and refile the return',
                'responsible_user_id' => (int) $this->fullReader()->id,
            ]);

        $opened->assertCreated();

        $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$mine->id.'/actions/'.$opened->json('data.id'), ['state' => Task::IN_PROGRESS])
            ->assertNotFound();
    }

    #[Test]
    public function a_models_proposal_is_in_the_register_marked_and_counted_apart(): void
    {
        /*
         * R21.19, both halves at once. The proposal is listed — a review queue nobody can open is
         * a queue nothing leaves — and it is marked, counted apart, and filterable, so no screen
         * can show a model's reading beside a reviewer's finding with nothing between them.
         */
        $observed = $this->risk();
        $proposed = $this->risk([
            'provenance' => 'ai_proposed',
            'legal_rule_version_id' => $this->citedRuleVersion(),
            'title' => 'A model read this out of a notice',
            'title_ar' => 'قرأ نموذجٌ هذا من إشعار',
        ]);

        $all = $this->actingAs($this->fullReader())->getJson($this->url());

        $all->assertOk()->assertJsonCount(2, 'data');
        self::assertSame(1, $all->json('meta.proposals'));

        $marked = collect($all->json('data'))->keyBy('id');

        self::assertTrue($marked[$proposed->id]['is_proposal']);
        self::assertFalse($marked[$observed->id]['is_proposal']);

        // And either question can be asked on its own.
        $this->actingAs($this->fullReader())
            ->getJson($this->url().'?authoritative=1')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', (int) $observed->id);

        $this->actingAs($this->fullReader())
            ->getJson($this->url().'?authoritative=0')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', (int) $proposed->id);
    }

    #[Test]
    public function the_heatmap_counts_a_models_proposals_apart_from_findings(): void
    {
        // A grid that mixes them overstates what is known, and a heatmap is read as what is known.
        $this->risk(['severity' => RiskVocabulary::CRITICAL]);
        $this->risk([
            'severity' => RiskVocabulary::CRITICAL,
            'provenance' => 'ai_proposed',
            'legal_rule_version_id' => $this->citedRuleVersion(),
        ]);

        $response = $this->actingAs($this->fullReader())
            ->getJson($this->heatmapUrl().'?from=2026-10-01&to=2026-12-31');

        $response->assertOk();

        self::assertSame(1, $response->json('data.cells.0.count'));
        self::assertSame(1, $response->json('data.cells.0.proposed'));
        self::assertSame(1, $response->json('data.counted'));
        self::assertSame(1, $response->json('data.proposed'));
    }

    #[Test]
    public function the_api_refuses_a_model_a_penalty_an_authority_imposed(): void
    {
        // R21.22 through the route: the named refusal, not a constraint violation.
        $this->seedCurrency();

        $refused = $this->actingAs($this->writer())->postJson($this->url(), [
            ...$this->payload(),
            'provenance' => 'ai_proposed',
            'legal_rule_version_id' => $this->citedRuleVersion(),
            'penalty_amount' => '5000.000',
            'penalty_currency' => 'KWD',
            'penalty_basis' => RiskVocabulary::IMPOSED,
        ]);

        $refused->assertStatus(422);
        self::assertContains('a_proposal_is_never_an_imposed_penalty', $refused->json('problems'));

        // And a proposal that cites nothing at all is refused by name too.
        $uncited = $this->actingAs($this->writer())->postJson($this->url(), [
            ...$this->payload(),
            'provenance' => 'ai_proposed',
        ]);

        $uncited->assertStatus(422);
        self::assertContains('a_proposal_says_what_it_read', $uncited->json('problems'));
    }

    #[Test]
    public function the_forecast_publishes_everything_that_decided_it(): void
    {
        /*
         * R21.21's five, all in one payload: the input series, the chosen method, the competing
         * methods with their backtest errors, the rule versions, and the label. A forecast of legal
         * exposure is the most misreadable figure in this platform — read loosely it says "you will
         * owe this" — so what makes it publishable is that a reader can see it is arithmetic over
         * recorded figures and judge how much to trust it.
         */
        $this->seedCurrency();
        $version = $this->citedRuleVersion();

        foreach (['2026-07-05', '2026-08-05', '2026-09-05', '2026-10-05', '2026-11-05'] as $index => $date) {
            $this->risk([
                'detected_on' => $date,
                'penalty_amount' => (string) (400 + ($index * 100)).'.000',
                'penalty_currency' => 'KWD',
                'penalty_basis' => RiskVocabulary::ESTIMATED_FROM_A_RULE,
                'legal_rule_version_id' => $version,
            ]);
        }

        $response = $this->actingAs($this->fullReader())
            ->getJson($this->forecastUrl().'?from=2026-01-01&to=2026-12-31&horizon=3');

        $response->assertOk();

        // The series it was fitted to, month by month.
        self::assertSame(5, $response->json('data.observations'));
        self::assertArrayHasKey('2026-07', $response->json('data.series'));

        // The method, and every method that lost with the error it scored.
        self::assertTrue($response->json('data.projection.available'));
        self::assertNotNull($response->json('data.projection.method'));
        self::assertNotSame([], $response->json('data.projection.considered'));

        // The rules the amounts rest on, by name as well as by number.
        self::assertSame([$version], array_column($response->json('data.rules'), 'rule_version_id'));
        self::assertNotEmpty($response->json('data.rules.0.title'));
        self::assertNotEmpty($response->json('data.rules.0.title_ar'));

        foreach ($response->json('data.projection.considered') as $candidate) {
            self::assertArrayHasKey('method', $candidate);
            self::assertArrayHasKey('accuracy', $candidate);
        }

        // The rule versions the amounts rest on, which is what makes the figure checkable.
        self::assertSame([$version], $response->json('data.rule_versions'));

        // And the label: the weakest stratum there is, with the caveat in both languages.
        self::assertSame('assumed', $response->json('data.stratum'));
        self::assertStringContainsString('not a probability of legal fault', (string) $response->json('data.caveat'));
        self::assertNotSame('', trim((string) $response->json('data.caveat_ar')));
    }

    #[Test]
    public function the_forecast_carries_no_probability_of_liability(): void
    {
        /*
         * §21 asks for the figure to be labelled an estimate *rather than* a probability of legal
         * fault, and the difference is not wording: a percentage beside a legal risk reads as a
         * chance of losing, and nothing in this platform measures that. This reads the whole body
         * for the words that would say otherwise.
         */
        $this->seedCurrency();

        foreach (['2026-08-05', '2026-09-05', '2026-10-05', '2026-11-05'] as $date) {
            $this->risk([
                'detected_on' => $date,
                'penalty_amount' => '500.000',
                'penalty_currency' => 'KWD',
                'penalty_basis' => RiskVocabulary::ESTIMATED_FROM_A_RULE,
            ]);
        }

        $response = $this->actingAs($this->fullReader())
            ->getJson($this->forecastUrl().'?from=2026-01-01&to=2026-12-31');

        $response->assertOk();

        /*
         * Walked key by key rather than searched as text, which is the distinction the requirement
         * turns on: the caveat SAYS "not a probability of legal fault", and a test that banned the
         * word would ban the sentence that does the work. What must not exist is a FIELD holding
         * one — a number a client could put a per-cent sign after.
         */
        $keys = [];
        $walk = static function (mixed $node, string $path) use (&$walk, &$keys): void {
            if (! is_array($node)) {
                return;
            }

            foreach ($node as $key => $value) {
                $here = is_string($key) ? trim($path.'.'.$key, '.') : $path;

                if (is_string($key)) {
                    $keys[] = $key;
                }

                $walk($value, $here);
            }
        };

        $walk($response->json(), '');

        foreach ($keys as $key) {
            foreach (['probability', 'chance', 'odds', 'likely', 'confidence'] as $forbidden) {
                self::assertStringNotContainsStringIgnoringCase(
                    $forbidden,
                    $key,
                    'the forecast publishes a field called "'.$key.'", which a client would render as a chance of losing',
                );
            }
        }

        // And the word appears in the payload only where it is being denied.
        $body = (string) $response->getContent();

        self::assertSame(
            1,
            substr_count(mb_strtolower($body), 'probability'),
            'the only place "probability" belongs is the sentence saying this is not one',
        );
        self::assertStringContainsString('not a probability of legal fault', (string) $response->json('data.caveat'));
    }

    #[Test]
    public function an_imposed_penalty_is_not_projected(): void
    {
        /*
         * The separation `CashFlowEngine` keeps, applied here: an amount an authority has already
         * imposed is a liability with a date, not a thing to project. In the series it would be
         * counted twice — once in the projection and once in the imposed total — by any owner who
         * added the two figures on the screen.
         */
        $this->seedCurrency();

        foreach (['2026-08-05', '2026-09-05', '2026-10-05'] as $date) {
            $this->risk([
                'detected_on' => $date,
                'penalty_amount' => '9000.000',
                'penalty_currency' => 'KWD',
                'penalty_basis' => RiskVocabulary::IMPOSED,
            ]);
        }

        $response = $this->actingAs($this->fullReader())
            ->getJson($this->forecastUrl().'?from=2026-01-01&to=2026-12-31');

        $response->assertOk();

        self::assertSame(0, $response->json('data.observations'));
        self::assertSame(0, $response->json('data.contributions'));
        self::assertFalse($response->json('data.projection.available'));
        self::assertFigureNowhere('9000', $response->getContent());
    }

    #[Test]
    public function a_month_holding_a_band_contributes_its_floor_and_says_so(): void
    {
        // A series is one number per bucket and the honest one is the floor: a forecaster handed
        // midpoints would be fitting a trend through figures nobody computed.
        $this->seedCurrency();

        $this->risk([
            'detected_on' => '2026-09-05',
            'penalty_low' => '1000.000',
            'penalty_high' => '5000.000',
            'penalty_currency' => 'KWD',
            'penalty_basis' => RiskVocabulary::ESTIMATED_FROM_A_RULE,
        ]);

        $response = $this->actingAs($this->fullReader())
            ->getJson($this->forecastUrl().'?from=2026-01-01&to=2026-12-31');

        $response->assertOk();

        self::assertSame(['2026-09'], $response->json('data.banded_buckets'));
        self::assertSame('KWD', $response->json('data.currency'));

        // The stored precision, as the register holds it. Not the midpoint, which is the point.
        self::assertSame('1000.000000', $response->json('data.series.2026-09'));
        self::assertFigureNowhere('3000', $response->getContent());
    }

    #[Test]
    public function the_forecast_is_withheld_entire_without_the_exposure_grant(): void
    {
        // Every number in a projection is money, so there is nothing in it to publish in part.
        $this->seedCurrency();

        $this->risk([
            'detected_on' => '2026-09-05',
            'penalty_amount' => '500.000',
            'penalty_currency' => 'KWD',
            'penalty_basis' => RiskVocabulary::ESTIMATED_FROM_A_RULE,
        ]);

        $response = $this->actingAs($this->readerWith([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_VIEW_SENSITIVE_PARTIES,
        ]))->getJson($this->forecastUrl().'?from=2026-01-01&to=2026-12-31');

        $response->assertOk();

        self::assertNull($response->json('data.projection'));
        self::assertNull($response->json('data.series'));

        // The band months are the exposure gate's own bit: a bucket is listed there exactly when a
        // risk in it carries a band, which is what `penalty.is_band` says on the register.
        self::assertNull($response->json('data.banded_buckets'));
        self::assertTrue($response->json('data.exposure_withheld'));
        self::assertStringNotContainsString('500.000', $response->getContent() ?: '');

        // The shape is still there, so a screen says "not yours to see" rather than going blank.
        self::assertSame(1, $response->json('data.observations'));
    }

    // ── fixtures ──────────────────────────────────────────────────────────────────────────────

    private function url(): string
    {
        return '/api/v1/legal/entities/'.$this->entity()->id.'/risks';
    }

    private function heatmapUrl(): string
    {
        return '/api/v1/legal/entities/'.$this->entity()->id.'/risk-heatmap';
    }

    private function forecastUrl(): string
    {
        return '/api/v1/legal/entities/'.$this->entity()->id.'/penalty-forecast';
    }

    private function exposureUrl(): string
    {
        return '/api/v1/legal/entities/'.$this->entity()->id.'/penalty-exposure';
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return [
            'title' => 'The quarterly return was filed late',
            'title_ar' => 'قُدِّم الإقرار الربع سنوي متأخراً',
            'description' => 'The return was filed after the statutory date.',
            'description_ar' => 'قُدِّم الإقرار بعد الموعد النظامي.',
            'severity' => RiskVocabulary::HIGH,
            'likelihood' => RiskVocabulary::LIKELY,
            'provenance' => 'observed',
            'detected_on' => '2026-11-01',
            'jurisdiction_id' => (int) $this->jurisdiction()->id,
        ];
    }

    /** @param array<string, mixed> $overrides */
    private function risk(array $overrides = []): LegalRisk
    {
        [$risk, $problems] = app(RiskRegister::class)->record(
            [...$this->payload(), ...$overrides, 'legal_entity_id' => $this->entity()->id],
            $this->fullReader(),
        );

        self::assertSame([], $problems, var_export($problems, true));
        self::assertInstanceOf(LegalRisk::class, $risk);

        return $risk;
    }

    /**
     * The currencies a penalty may be recorded in.
     *
     * `Currency::codeRules()` checks a code against what this installation has actually
     * synchronised, so a fixture that posts a penalty needs the currency on the books. Which is
     * the rule's whole point: a penalty in a currency nothing can price is a figure no roll-up can
     * ever total.
     */
    private function seedCurrency(string $code = 'KWD', int $decimals = 3): void
    {
        Currency::query()->firstOrCreate(['code' => $code], [
            'name' => $code,
            'symbol' => $code,
            'decimal_places' => $decimals,
            'is_active' => true,
        ]);

        cache()->forget('currency_codes');
    }

    /** An approved penalty rule. A figure said to be estimated from one cannot rest on a draft. */
    private function citedRuleVersion(): int
    {
        if ($this->citedVersion !== null) {
            return $this->citedVersion;
        }

        $this->citedVersion = (int) $this->approvedRule(
            $this->jurisdiction(),
            'penalty',
            ['amount' => '1000', 'unit' => 'currency:KWD'],
            key: 'penalty.late_filing',
            packCode: 'KW.penalties',
            topic: 'penalties',
        )->id;

        // Approving a rule was somebody else's session; what follows is the reader's again.
        app(LegalEntityContext::class)->resolve($this->fullReader()->fresh());

        return $this->citedVersion;
    }

    private function close(LegalRisk $risk): void
    {
        $asker = $this->writer();
        $approver = $this->approver();
        app(LegalEntityContext::class)->resolve($asker->fresh());

        $this->closeRisk($risk, $asker, $approver);
    }

    /** The second person. Holds the one permission that agrees to a closure, and did not ask. */
    private function approver(): User
    {
        return $this->readerWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_ACTIONS]);
    }

    private function jurisdiction(string $code = 'KW', string $name = 'Kuwait', string $nameAr = 'الكويت'): Jurisdiction
    {
        if ($code === 'KW' && $this->jurisdictionRow !== null) {
            return $this->jurisdictionRow;
        }

        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->create([
            'code' => $code,
            'level' => 'country',
            'country_code' => $code,
            'name' => $name,
            'name_ar' => $nameAr,
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);

        if ($code === 'KW') {
            $this->jurisdictionRow = $jurisdiction;
        }

        return $jurisdiction;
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

    /**
     * A reader holding exactly these permissions, with access to the entity.
     *
     * Memoised per permission set, because every `actingAs` in a case must be the same row: a
     * second user would carry a second legal-entity grant and the scope would be resolved twice.
     *
     * An instance property rather than a `static`, which is the shape this started as and was
     * wrong: a static survives `RefreshDatabase`, so the second test in the file reached for a
     * user whose row had been rolled back under it and every case but the first failed.
     *
     * @param  list<string>  $permissions
     */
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
