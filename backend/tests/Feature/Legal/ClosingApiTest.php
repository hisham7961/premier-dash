<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\LegalFactKey;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityFact;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\NothingSoldBefore;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * §12's closing workspace and §13's filing draft on the wire.
 *
 * The domain rules are proved in `ClosingWorkspaceTest` and `FilingDraftTest`. What is left for this
 * file is what only the HTTP layer can get wrong: the scope a route reads under, the grant a route
 * costs, and whether a refusal reaches the client as a named problem or as a 500.
 *
 * The isolation test is the one that matters most. A period is reached by id, and an id is guessable,
 * so the question "can a reader of company A read company B's close" has to be asked of the route and
 * not of the model — a controller that dropped the scope for one action would pass every unit test in
 * the suite.
 */
final class ClosingApiTest extends TestCase
{
    use RefreshDatabase;
    use SignsInAfresh;

    private Company $company;

    private Company $other;

    private Jurisdiction $jurisdiction;

    private LegalEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $this->company = $first;
        $this->other = $second;

        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'KW',
            'level' => 'country',
            'country_code' => 'KW',
            'name' => 'Kuwait',
            'name_ar' => 'الكويت',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);

        $this->entity = $this->linkedEntity($this->company);
        $this->recordFiscalPeriod($this->entity);
    }

    // ── Reading ───────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_catalogue_publishes_the_declared_steps_and_the_closed_vocabularies(): void
    {
        $body = $this->actingAs($this->reader())
            ->getJson('/api/v1/legal/closing/catalogue')
            ->assertOk()->json();

        $scopes = array_column($body['data']['scopes'], null, 'scope');

        self::assertSame(ClosingScope::ALL, array_keys($scopes));
        self::assertFalse($scopes[ClosingScope::MONTH]['needs_fiscal_anchor']);
        self::assertTrue($scopes[ClosingScope::YEAR]['needs_fiscal_anchor']);

        // Declared in code, which is what R12.3 asks: a client reads the list, it does not supply it.
        self::assertCount(6, $scopes[ClosingScope::MONTH]['items']);
        self::assertCount(12, $scopes[ClosingScope::YEAR]['items']);

        foreach ($scopes[ClosingScope::MONTH]['items'] as $item) {
            foreach (['key', 'label', 'label_ar', 'evidence', 'evidence_ar', 'responsibility', 'blocking'] as $key) {
                self::assertArrayHasKey($key, $item);
            }

            self::assertNotSame('', trim((string) $item['label_ar']));
        }

        self::assertSame(ClosingLifecycle::ALL, $body['meta']['lifecycle']);
        self::assertSame(ClosingReadiness::STATES, $body['meta']['readiness_states']);
        self::assertNotSame('', trim((string) $body['meta']['disclaimer']['ar']));
    }

    #[Test]
    public function the_catalogue_needs_the_legal_grant(): void
    {
        $this->actingAs($this->userWith([Permissions::FINANCE_VIEW], [(int) $this->company->id]))
            ->getJson('/api/v1/legal/closing/catalogue')
            ->assertForbidden();
    }

    #[Test]
    public function opening_a_period_answers_the_span_it_resolved(): void
    {
        $body = $this->actingAs($this->closer())
            ->postJson('/api/v1/legal/closing/periods', [
                'company_id' => $this->company->id,
                'scope' => ClosingScope::QUARTER,
                'as_of' => '2026-11-15',
            ])
            ->assertCreated()->json();

        self::assertSame('2026-10-01', $body['data']['period_start']);
        self::assertSame('2026-12-31', $body['data']['period_end']);
        self::assertSame('FY2026-Q3', $body['data']['label']);
        self::assertSame(ClosingLifecycle::OPEN, $body['data']['status']);
        self::assertSame([ClosingLifecycle::IN_PROGRESS, ClosingLifecycle::IN_REVIEW], $body['data']['may_move_to']);
    }

    #[Test]
    public function opening_a_period_needs_the_permission_to_prepare_one(): void
    {
        foreach ([$this->reader(), $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_REVIEW_CLOSING, Permissions::LEGAL_APPROVE_CLOSING])] as $person) {
            $this->actingAs($person)
                ->postJson('/api/v1/legal/closing/periods', [
                    'company_id' => $this->company->id,
                    'scope' => ClosingScope::MONTH,
                    'as_of' => '2026-11-15',
                ])
                ->assertForbidden()
                ->assertJsonPath('problems', ['not_a_preparer']);
        }
    }

    #[Test]
    public function a_period_shows_its_readiness_and_what_is_holding_it(): void
    {
        $id = $this->openMonth();

        $body = $this->actingAs($this->reader())
            ->getJson('/api/v1/legal/closing/periods/'.$id)
            ->assertOk()->json();

        self::assertSame(ClosingReadiness::BLOCKED, $body['data']['readiness']['state']);
        self::assertNotSame([], $body['data']['readiness']['holding_the_close']);

        // This reader may not see financial figures: not told how the checks came out, told that.
        self::assertNull($body['data']['readiness']['reconciliation']['checks_run']);
        self::assertNull($body['data']['readiness']['reconciliation']['clean']);
        self::assertNotSame('', trim((string) $body['data']['readiness']['reconciliation']['reason_ar']));

        $shown = $this->actingAs($this->closer())
            ->getJson('/api/v1/legal/closing/periods/'.$id)
            ->assertOk()->json('data.readiness');

        // No books have been read for this company, so nothing in it is called clean.
        self::assertFalse($shown['reconciliation']['clean']);
        self::assertContains('books_never_read', array_column($shown['holding_the_close'], 'reason'));
        self::assertArrayNotHasKey('figures', $shown['reconciliation']);
        self::assertSame($shown['source_fingerprint'], $body['data']['readiness']['source_fingerprint']);

        // R12.17's sentence, on the wire, where a client that reads only JSON will still find it.
        self::assertNotSame('', trim((string) $body['meta']['closing_is_not_a_filing']));
        self::assertNotSame('', trim((string) $body['data']['readiness']['disclaimer']['ar']));
    }

    // ── Isolation ─────────────────────────────────────────────────────────────────────

    /**
     * §29, asked of the route rather than of the model.
     *
     * A reader holding only the second company is refused the first company's period with a 404 — the
     * same answer an id that does not exist gets, because telling a stranger that a period exists but
     * is not theirs is itself a disclosure about another company's books.
     */
    #[Test]
    public function a_reader_of_another_company_cannot_read_a_period_by_id(): void
    {
        $id = $this->openMonth();

        $stranger = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_PREPARE_CLOSING],
            [(int) $this->other->id],
        );

        $this->actingAs($stranger)->getJson('/api/v1/legal/closing/periods/'.$id)->assertNotFound();
        $this->actingAs($stranger)->getJson('/api/v1/legal/closing/periods/999999')->assertNotFound();

        // And the listing holds nothing of the first company's.
        $body = $this->actingAs($stranger)->getJson('/api/v1/legal/closing/periods')->assertOk()->json();
        self::assertSame([], $body['data']['periods']);
    }

    #[Test]
    public function a_reader_of_another_company_cannot_write_to_a_period_either(): void
    {
        $id = $this->openMonth();

        $stranger = $this->userWith([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_PREPARE_CLOSING,
            Permissions::FINANCE_VIEW,
        ], [(int) $this->other->id]);

        $this->actingAs($stranger)
            ->putJson('/api/v1/legal/closing/periods/'.$id.'/checklist/exchange_rates_recorded')
            ->assertNotFound();

        $this->actingAs($stranger)
            ->postJson('/api/v1/legal/closing/periods/'.$id.'/missing-data', [
                'subject' => 'x',
                'subject_ar' => 'س',
                'affects' => 'y',
                'affects_ar' => 'ص',
            ])
            ->assertNotFound();
    }

    /** A company this reader does not hold is answered the same as one that does not exist. */
    #[Test]
    public function opening_a_period_for_an_unheld_company_is_refused_without_saying_which(): void
    {
        $forOther = $this->actingAs($this->closer())
            ->postJson('/api/v1/legal/closing/periods', [
                'company_id' => $this->other->id,
                'scope' => ClosingScope::MONTH,
                'as_of' => '2026-11-15',
            ])
            ->assertStatus(422)->json();

        $forNothing = $this->actingAs($this->closer())
            ->postJson('/api/v1/legal/closing/periods', [
                'company_id' => 999999,
                'scope' => ClosingScope::MONTH,
                'as_of' => '2026-11-15',
            ])
            ->assertStatus(422)->json();

        self::assertSame($forNothing, $forOther);
        self::assertSame(['unknown:company'], $forOther['problems']);
    }

    // ── Writing ───────────────────────────────────────────────────────────────────────

    #[Test]
    public function completing_an_item_costs_that_items_own_permission(): void
    {
        $id = $this->openMonth();

        // May prepare the books and does not hold `finance.view_tax`, so the tax item costs what tax
        // costs everywhere else. §2: a close is not a cheaper address for a disclosure gated elsewhere.
        $body = $this->actingAs($this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_PREPARE_CLOSING],
            [(int) $this->company->id],
        ))
            ->putJson('/api/v1/legal/closing/periods/'.$id.'/checklist/tax_lines_reviewed')
            ->assertStatus(422)->json();

        self::assertSame(['not_permitted'], $body['problems']);

        // The same reader, the same period, an item whose figure they do hold.
        $this->actingAs($this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_PREPARE_CLOSING, Permissions::FINANCE_VIEW],
            [(int) $this->company->id],
        ))
            ->putJson('/api/v1/legal/closing/periods/'.$id.'/checklist/exchange_rates_recorded')
            ->assertOk();
    }

    #[Test]
    public function a_completion_and_its_withdrawal_both_answer_the_readiness(): void
    {
        $id = $this->openMonth();

        $completed = $this->actingAs($this->closer())
            ->putJson('/api/v1/legal/closing/periods/'.$id.'/checklist/exchange_rates_recorded', [
                'evidence_reference' => 'Rate table printed on 2026-12-01',
            ])
            ->assertOk()->json();

        self::assertNotContains('exchange_rates_recorded', array_column($completed['data']['holding_the_close'], 'subject'));

        $withdrawn = $this->actingAs($this->closer())
            ->deleteJson('/api/v1/legal/closing/periods/'.$id.'/checklist/exchange_rates_recorded')
            ->assertOk()->json();

        self::assertContains('exchange_rates_recorded', array_column($withdrawn['data']['holding_the_close'], 'subject'));
    }

    #[Test]
    public function an_undeclared_lifecycle_move_is_refused_by_name(): void
    {
        $id = $this->openMonth();

        // open → approved is not a declared transition, and the route refuses it rather than
        // writing a status the CHECK constraint would accept.
        $body = $this->actingAs($this->closer())
            ->patchJson('/api/v1/legal/closing/periods/'.$id, ['status' => ClosingLifecycle::APPROVED])
            ->assertStatus(422)->json();

        // The refusal names both ends of the move it refused, so a client can say which rather
        // than only that something was wrong.
        self::assertContains('cannot_move:open:approved', $body['problems']);
    }

    /** Two approvers let a period be opened again. Whoever prepares or approves one may ask them to. */
    #[Test]
    public function reopening_is_asked_for_only_by_whoever_prepares_or_approves_a_close(): void
    {
        $id = $this->openMonth();
        $address = '/api/v1/legal/closing/periods/'.$id.'/reopening';
        $asked = ['reason' => 'A late invoice.'];

        foreach ([$this->reader(), $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS, Permissions::LEGAL_REVIEW_CLOSING])] as $person) {
            $this->callAs($person, 'POST', $address, $asked)->assertForbidden();
        }

        foreach ([$this->closer(), $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_CLOSING])] as $person) {
            $this->callAs($person, 'POST', $address, $asked, freshPassword: false)
                ->assertForbidden()->assertJsonPath('error', 'reauth_required');
            // Nothing is signed yet, so there is nothing to open again.
            $this->callAs($person, 'POST', $address, $asked)
                ->assertUnprocessable()->assertJsonPath('problems', ['cannot_move:open:reopened']);
        }
    }

    #[Test]
    public function the_register_takes_both_languages_or_nothing(): void
    {
        $id = $this->openMonth();

        // Arabic is not optional: §34 wants every owner-facing string in both languages, and a
        // register entry is as owner-facing as anything in the product.
        $this->actingAs($this->closer())
            ->postJson('/api/v1/legal/closing/periods/'.$id.'/missing-data', [
                'subject' => 'The November bank statement',
                'affects' => 'Every liquidity movement in the period',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['subject_ar', 'affects_ar']);
    }

    // ── The filing draft ──────────────────────────────────────────────────────────────

    /**
     * A refused draft is a 200 with `may_be_exported: false`, not a 422.
     *
     * A refusal is the honest *answer* to "what would this filing say", not a malformed request. The
     * client's job is to show the owner which figures are missing; a 422 would leave it showing an
     * error where it should be showing a to-do list.
     */
    #[Test]
    public function a_refused_filing_draft_answers_two_hundred_and_names_what_is_missing(): void
    {
        $body = $this->actingAs($this->reader([
            Permissions::LEGAL_VIEW,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_TAX,
            Permissions::TAX_VIEW_EXPOSURE,
        ]))
            ->getJson('/api/v1/legal/entities/'.$this->entity->id.'/filing-draft?from=2026-01-01&to=2026-03-31')
            ->assertOk()->json();

        self::assertFalse($body['data']['may_be_exported']);
        self::assertNotSame([], $body['data']['refused_because']);
        self::assertSame('draft', $body['data']['artifact_class']);

        foreach ($body['data']['refused_because'] as $refusal) {
            self::assertNotSame('', trim((string) $refusal['detail']));
            self::assertNotSame('', trim((string) $refusal['detail_ar']));
        }

        // R13.28: nothing in this product sends anything to an authority, and it says so.
        self::assertFalse($body['meta']['external_submission_enabled']);
        self::assertNotSame('', trim((string) $body['meta']['closing_is_not_a_filing']));
    }

    #[Test]
    public function a_filing_draft_takes_no_default_period(): void
    {
        $this->actingAs($this->reader([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE]))
            ->getJson('/api/v1/legal/entities/'.$this->entity->id.'/filing-draft')
            ->assertStatus(422)
            ->assertJsonValidationErrors(['from', 'to']);
    }

    #[Test]
    public function a_filing_draft_for_an_entity_this_reader_cannot_see_is_not_found(): void
    {
        $othersEntity = $this->linkedEntity($this->other, 'Other Entity WLL');

        $this->actingAs($this->reader())
            ->getJson('/api/v1/legal/entities/'.$othersEntity->id.'/filing-draft?from=2026-01-01&to=2026-03-31')
            ->assertNotFound();
    }

    /** A draft bound to a close carries that close's label and fingerprint onto the artefact. */
    #[Test]
    public function a_draft_bound_to_a_close_names_the_close_it_was_taken_from(): void
    {
        $id = $this->openMonth();

        $body = $this->actingAs($this->closer())
            ->getJson('/api/v1/legal/entities/'.$this->entity->id.'/filing-draft?from=2026-11-01&to=2026-11-30&closing_period_id='.$id)
            ->assertOk()->json();

        $closing = $body['data']['provenance']['closing_period'];

        self::assertSame($id, $closing['id']);
        // The month carries its fiscal year, because this entity's year opens in April and
        // November is the eighth month of it, not the eleventh of a calendar nobody files under.
        self::assertSame('FY2026-11', $closing['label']);
        self::assertSame(ClosingLifecycle::OPEN, $closing['status']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', (string) $closing['source_fingerprint']);

        // And whether anything was outstanding when the statement was drawn. An accountant may well
        // draft a return while still chasing a bank statement; a reader six months later has to be
        // able to tell that is what happened, and a lifecycle status of `open` does not say it.
        self::assertSame(ClosingReadiness::BLOCKED, $closing['readiness_state']);
        self::assertGreaterThan(0, $closing['held_back_by']);
    }

    /**
     * The same reader holds both companies, and the entity keeps the books of only one of them.
     *
     * Every scope check passes here: the reader may see the close and may see the entity. What is
     * wrong is putting the two together.
     */
    #[Test]
    public function a_draft_cannot_be_bound_to_a_close_of_books_the_entity_does_not_keep(): void
    {
        $id = $this->openMonth();
        $othersEntity = $this->linkedEntity($this->other, 'Other Entity WLL');
        $both = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE, Permissions::REPORTS_VIEW_COMBINED],
            [(int) $this->company->id, (int) $this->other->id],
        );
        $query = $this->acrossCompanies('/filing-draft?from=2026-11-01&to=2026-11-30&closing_period_id='.$id);

        $body = $this->actingAs($both)
            ->getJson('/api/v1/legal/entities/'.$othersEntity->id.$query)
            ->assertStatus(422)->json();
        self::assertSame(['unknown:closing_period'], $body['problems']);

        $this->actingAs($both)
            ->getJson('/api/v1/legal/entities/'.$this->entity->id.$query)
            ->assertOk()
            ->assertJsonPath('data.provenance.closing_period.id', $id);
    }

    #[Test]
    public function a_draft_cannot_be_bound_to_another_companys_close(): void
    {
        $id = $this->openMonth();

        $stranger = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE],
            [(int) $this->other->id],
        );
        $othersEntity = $this->linkedEntity($this->other, 'Other Entity WLL');

        $body = $this->actingAs($stranger)
            ->getJson('/api/v1/legal/entities/'.$othersEntity->id.'/filing-draft?from=2026-11-01&to=2026-11-30&closing_period_id='.$id)
            ->assertStatus(422)->json();

        self::assertSame(['unknown:closing_period'], $body['problems']);
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    private function openMonth(): int
    {
        return (int) $this->actingAs($this->closer())
            ->postJson('/api/v1/legal/closing/periods', [
                'company_id' => $this->company->id,
                'scope' => ClosingScope::MONTH,
                'as_of' => '2026-11-15',
            ])
            ->assertCreated()->json('data.id');
    }

    /** @param list<string> $permissions */
    private function reader(array $permissions = [Permissions::LEGAL_VIEW]): User
    {
        return $this->userWith($permissions, [(int) $this->company->id]);
    }

    private function closer(): User
    {
        return $this->userWith([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_PREPARE_CLOSING,
            Permissions::FINANCE_VIEW,
            Permissions::FINANCE_VIEW_TAX,
            Permissions::TAX_VIEW_EXPOSURE,
            Permissions::FINANCE_VIEW_EXPENSES,
            Permissions::FINANCE_VIEW_PAYABLES,
            Permissions::FINANCE_VIEW_RECEIVABLES,
            Permissions::FINANCE_VIEW_BANK_BALANCES,
        ], [(int) $this->company->id]);
    }

    private function linkedEntity(Company $company, string $name = 'Closing Api Fixture WLL'): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name,
            'country_code' => 'KW',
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

    private function recordFiscalPeriod(LegalEntity $entity): void
    {
        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'fact_key' => LegalFactKey::FISCAL_PERIOD,
            'value' => ['start_month' => 4, 'start_day' => 1],
            'provenance' => LegalFactKey::ASSERTED,
            'effective_from' => '2020-01-01',
            'recorded_at' => now(),
            'recorded_by' => $this->userWith([], [], true)->id,
        ]);
    }
}
