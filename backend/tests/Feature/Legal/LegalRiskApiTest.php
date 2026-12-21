<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Risk\RiskRegister;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\LegalRiskEvidence;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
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
    use RefreshDatabase;

    private ?LegalEntity $entity = null;

    private ?Jurisdiction $jurisdictionRow = null;

    /** @var array<string, User> */
    private array $readers = [];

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
            ->postJson($this->url().'/'.$risk->id.'/remediation', [
                'remediation_state' => RiskVocabulary::RESOLVED,
                'note' => 'Filed and the penalty paid.',
            ]);

        $refused->assertStatus(422);
        self::assertSame(['missing_document:filing_receipt'], $refused->json('problems'));

        // And with the document attached it closes, recording the digest of what was seen.
        $this->actingAs($this->writer())->postJson($this->url().'/'.$risk->id.'/evidence', [
            'kind' => LegalRiskEvidence::FILING_RECEIPT,
            'reference' => 'VAT-201-2026-Q3',
            'provenance' => 'the authority portal',
        ])->assertCreated();

        $closed = $this->actingAs($this->writer())
            ->postJson($this->url().'/'.$risk->id.'/remediation', [
                'remediation_state' => RiskVocabulary::RESOLVED,
                'note' => 'Filed and the penalty paid.',
            ]);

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

    // ── fixtures ──────────────────────────────────────────────────────────────────────────────

    private function url(): string
    {
        return '/api/v1/legal/entities/'.$this->entity()->id.'/risks';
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
