<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Tax\TaxCredits;
use App\Domain\Legal\Tax\TaxLedger;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Approval;
use App\Models\ApprovalEvent;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalTaxCredit;
use App\Models\LegalTaxPeriodResult;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RunsATaxLedger;
use Tests\TestCase;

/**
 * The life of a figure on any of §10's three tax registers — V4 R10.16, R10.17 and R10.18.
 *
 * Nothing supports a number on these registers except that somebody proposed it, wrote down what it
 * rests on, and somebody approved exactly that. So every test here asks the same thing from another
 * side: can a figure come to be carried, or stop being carried, without an approval of it?
 *
 * Each one runs against all three registers. They share one implementation today, and the tests are
 * what keeps that true of their behaviour if somebody gives one of them its own.
 */
final class TaxLedgerLifecycleTest extends TestCase
{
    use RefreshDatabase;
    use RunsATaxLedger;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedATaxLedger();
    }

    // ── Proposing ─────────────────────────────────────────────────────────────────────────

    #[Test]
    #[DataProvider('registers')]
    public function a_proposal_is_carried_by_nobody(string $register): void
    {
        $id = $this->propose($register);
        $served = $this->served($register);

        self::assertSame('proposed', $served['entries'][$id]['status']);
        self::assertFalse($served['entries'][$id]['is_carried']);
        self::assertSame(0, $served['counts']['carried']);
        self::assertSame(1, $served['counts']['awaiting_decision']);
    }

    /**
     * The grant to propose is not the grant to read. A proposal that answered with the register
     * would hand every figure on it to somebody the read route turns away.
     */
    #[Test]
    #[DataProvider('registers')]
    public function a_write_answers_with_the_row_it_wrote_and_no_figure(string $register): void
    {
        $carried = $this->carried($register);

        $answer = $this->actingAs($this->staff('proposer'))
            ->postJson($this->stepUrl($register, $carried, 'supersede'), $this->claim($register, '55000'))
            ->assertCreated()
            ->json();

        self::assertSame(['data'], array_keys($answer));
        self::assertSame(['id', 'status'], array_keys($answer['data']));
        self::assertSame('proposed', $answer['data']['status']);
    }

    // ── Approving ─────────────────────────────────────────────────────────────────────────

    #[Test]
    #[DataProvider('registers')]
    public function an_approved_entry_is_carried_as_an_estimate_with_its_basis_in_both_languages(string $register): void
    {
        $id = $this->carried($register);
        $entry = $this->served($register)['entries'][$id];
        $figure = $entry[$this->figureOf($register)];

        self::assertSame('approved', $entry['status']);
        self::assertTrue($entry['is_carried']);

        // Never `ok`. Nobody measured this and no authority agreed it.
        self::assertSame(Metric::ESTIMATED, $figure['state']);
        self::assertSame('40000.000', $figure['value'], 'A dinar amount is stated to three places.');
        self::assertSame('KWD', $figure['currency']);
        self::assertStringContainsString('fixture adviser', $figure['basis']);
        self::assertStringContainsString('المستشار', $figure['basis_ar']);
        self::assertSame(['from' => '2025-01-01', 'to' => '2025-12-31'], $entry['period']);
    }

    /**
     * What the approvals screen shows somebody about to sign: the act by its name, and the figure,
     * the tax and the period. Not the basis, which the register serves to whoever may read it and
     * which would otherwise be copied into a table kept with every approval.
     */
    #[Test]
    #[DataProvider('registers')]
    public function a_decider_is_shown_what_they_are_signing_and_not_the_sentence_behind_it(string $register): void
    {
        $id = $this->propose($register, with: $register === self::CREDITS ? ['evidence_reference' => 'FIXTURE-REFERENCE'] : []);
        $approval = $this->askForApproval($register, $id);

        $shown = $this->actingAs($this->staff('decider'))
            ->getJson('/api/v1/legal/approvals/'.$approval)
            ->assertOk()
            ->json('data');

        self::assertSame($this->operationOf($register), $shown['operation']);
        self::assertSame(__('legal.approval_operation')[$this->operationOf($register)], $shown['operation_label']);
        self::assertSame('40000.000000', $shown['payload'][$this->figureOf($register)]);
        self::assertSame('2025-12-31', $shown['payload']['period_to']);
        self::assertSame((int) $this->jurisdiction->id, $shown['payload']['jurisdiction_id']);

        if ($register === self::CREDITS) {
            // Without this a decider would be signing an amount, and not whether it counts.
            self::assertSame(LegalTaxCredit::ELIGIBLE, $shown['payload']['eligibility']);
        }

        $kept = json_encode($shown, JSON_UNESCAPED_UNICODE);
        self::assertStringNotContainsString('fixture adviser', $kept);
        self::assertStringNotContainsString('المستشار', $kept);
        self::assertStringNotContainsString('FIXTURE-REFERENCE', $kept);
    }

    /**
     * The approval is granted on the approvals screen for exactly what the entry said. Whatever is
     * moved afterwards — the number, what it is of, or the sentence behind it — is a different
     * claim, and the approval is not for that one.
     *
     * Done with a direct UPDATE, because nothing in this platform offers it as an action. The
     * absence of a route is not the guarantee being tested.
     */
    #[Test]
    #[DataProvider('registers')]
    public function an_approval_is_for_every_part_of_what_was_signed(string $register): void
    {
        $elsewhere = Jurisdiction::query()->create([
            'code' => 'KW',
            'level' => 'country',
            'country_code' => 'KW',
            'name' => 'Kuwait',
            'name_ar' => 'الكويت',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
        $basis = $this->basisOf($register);

        $moves = [
            $this->figureOf($register) => '999999.000000',
            'currency_code' => 'AED',
            'jurisdiction_id' => (int) $elsewhere->id,
            'tax_type' => TaxType::WITHHOLDING,
            'period_from' => '2025-02-01',
            'period_to' => '2025-11-30',
            $basis => 'Another sentence entirely, put here after the approval.',
            $basis.'_ar' => 'جملة أخرى تماماً وُضعت هنا بعد الاعتماد.',
            ...($register === self::CREDITS ? [
                'eligibility' => LegalTaxCredit::UNCERTAIN,
                'evidence_kind' => 'assessment',
                'evidence_reference' => 'FIXTURE-REFERENCE',
            ] : []),
        ];

        foreach ($moves as $column => $value) {
            $id = $this->propose($register);
            $approval = $this->grant($this->askForApproval($register, $id));

            DB::table($this->tableOf($register))->where('id', $id)->update([$column => $value]);

            $refused = $this->spend($register, $id, $approval)
                ->assertStatus(422)
                ->assertJsonPath('problems', ['digest_mismatch'])
                ->assertJsonPath('digests.approved', DB::table('approvals')->where('id', $approval)->value('payload_digest'));

            self::assertNotSame($refused->json('digests.approved'), $refused->json('digests.now'), "{$column} moved, and both fingerprints are the same.");
            self::assertSame('proposed', $this->stored($register, $id)->status, "{$column} moved under its approval.");
            self::assertFalse($this->wasSpent($approval), "{$column} moved, and the approval was spent anyway.");
        }
    }

    /**
     * The gate answers in a transaction of its own, so there is a moment between its answer and the
     * write. A row that moves in that moment has passed the check above.
     *
     * The change is made by listening for the gate's own record that the approval was used, which is
     * the last thing it writes. That is the moment, and no other place in the code can reach it.
     */
    #[Test]
    #[DataProvider('registers')]
    public function an_entry_that_moves_between_the_gate_and_the_write_is_not_carried(string $register): void
    {
        $id = $this->propose($register);
        $approval = $this->grant($this->askForApproval($register, $id));
        $table = $this->tableOf($register);
        $figure = $this->figureOf($register);

        $moved = $this->afterTheGateAnswers(static function () use ($table, $id, $figure): void {
            DB::table($table)->where('id', $id)->update([$figure => '999999.000000']);
        });

        $this->spend($register, $id, $approval)
            ->assertStatus(422)
            ->assertJsonPath('problems', [TaxLedger::CHANGED_WHILE_APPROVING]);

        self::assertTrue($moved(), 'The row was never moved, so nothing was tested.');

        // The digest written when it was proposed still reads as it did, which is why comparing
        // that column would have let this through.
        $stored = $this->stored($register, $id);
        self::assertSame('proposed', $stored->status);
        self::assertSame('999999.000000', (string) $stored->figure());
        self::assertNotSame($stored->content_digest, $stored->signature());
        self::assertSame(0, $this->served($register)['counts']['carried']);
    }

    #[Test]
    #[DataProvider('registers')]
    public function a_settled_entry_is_not_settled_again(string $register): void
    {
        $withdrawn = $this->propose($register);
        $this->close($register, $withdrawn, 'withdraw')->assertOk()->assertJsonPath('data.status', 'withdrawn');

        $carried = $this->carried($register);

        foreach ([$withdrawn, $carried] as $id) {
            foreach (['withdraw', 'reject'] as $how) {
                $this->close($register, $id, $how)
                    ->assertStatus(422)
                    ->assertJsonPath('problems', [TaxLedger::ALREADY_SETTLED]);
            }

            $this->actingAs($this->staff('proposer'))
                ->postJson($this->stepUrl($register, $id, 'approval'))
                ->assertStatus(422)
                ->assertJsonPath('problems', [TaxLedger::ALREADY_SETTLED]);
        }
    }

    /** A request left waiting would ask somebody to approve a figure that has been taken away. */
    #[Test]
    #[DataProvider('registers')]
    public function closing_a_proposal_closes_the_request_waiting_on_it(string $register): void
    {
        foreach (['withdraw' => 'withdrawn', 'reject' => 'rejected'] as $how => $status) {
            $id = $this->propose($register);
            $approval = $this->askForApproval($register, $id);

            $this->close($register, $id, $how)->assertOk()->assertJsonPath('data.status', $status);

            $request = Approval::query()->withoutGlobalScopes()->findOrFail($approval);
            self::assertSame(Approval::SUPERSEDED, $request->status);

            $this->actingAs($this->staff('decider'))
                ->postJson('/api/v1/legal/approvals/'.$approval.'/approval', [
                    'seen_digest' => (string) $request->payload_digest,
                    'qualification' => 'chartered accountant',
                ])
                ->assertStatus(422);
        }
    }

    // ── Revising ──────────────────────────────────────────────────────────────────────────

    /**
     * The rule this ledger was rebuilt for. Proposing costs `tax.prepare_calculations`, so if a
     * proposal retired what it revises, that grant alone would take an approved figure out of the
     * accounts.
     */
    #[Test]
    #[DataProvider('registers')]
    public function a_revision_replaces_nothing_until_it_is_approved(string $register): void
    {
        $original = $this->carried($register, '40000');
        $revision = $this->revise($register, $original, '55000');

        $served = $this->served($register);

        self::assertTrue($served['entries'][$original]['is_carried']);
        self::assertNull($served['entries'][$original]['superseded_by_id']);
        self::assertSame($original, $served['entries'][$revision]['supersedes_id'], 'The proposal says what it would replace.');
        self::assertFalse($served['entries'][$revision]['is_carried']);
        self::assertSame(['carried' => 1, 'awaiting_decision' => 1, 'superseded' => 0], $this->countsIn($served));

        $this->carry($register, $revision);
        $served = $this->served($register);

        self::assertFalse($served['entries'][$original]['is_carried']);
        self::assertSame($revision, $served['entries'][$original]['superseded_by_id']);
        self::assertTrue($served['entries'][$revision]['is_carried']);
        self::assertSame(['carried' => 1, 'awaiting_decision' => 0, 'superseded' => 1], $this->countsIn($served));

        // The old figure is still what somebody once cited, word for word.
        self::assertSame('approved', $served['entries'][$original]['status']);
        self::assertSame('40000.000', $served['entries'][$original][$this->figureOf($register)]['value']);
        self::assertSame('55000.000', $served['entries'][$revision][$this->figureOf($register)]['value']);
    }

    #[Test]
    #[DataProvider('registers')]
    public function a_revision_nobody_approved_leaves_the_original_where_it_was(string $register): void
    {
        $original = $this->carried($register);

        foreach (['reject', 'withdraw'] as $how) {
            $revision = $this->revise($register, $original);
            $this->close($register, $revision, $how)->assertOk();

            $served = $this->served($register);

            self::assertTrue($served['entries'][$original]['is_carried'], "A revision closed by `{$how}` took the original with it.");
            self::assertNull($served['entries'][$original]['superseded_by_id']);
        }
    }

    /** Two people revise one figure. The first approval settles it, and the second is told so. */
    #[Test]
    #[DataProvider('registers')]
    public function only_one_revision_takes_an_entrys_place(string $register): void
    {
        $original = $this->carried($register);
        $first = $this->revise($register, $original, '55000');
        $second = $this->revise($register, $original, '60000');
        $approval = $this->grant($this->askForApproval($register, $second));

        $this->carry($register, $first);

        $this->spend($register, $second, $approval)
            ->assertStatus(422)
            ->assertJsonPath('problems', [TaxLedger::ORIGINAL_NO_LONGER_CARRIED]);

        self::assertFalse($this->wasSpent($approval), 'Knowable beforehand, so the approval is not spent finding out.');
        self::assertSame('proposed', $this->stored($register, $second)->status);
        self::assertSame($first, (int) $this->stored($register, $original)->superseded_by_id);
    }

    /** The same clash, arriving in the moment between the gate's answer and the write. */
    #[Test]
    #[DataProvider('registers')]
    public function a_revision_that_loses_the_race_changes_nothing(string $register): void
    {
        $original = $this->carried($register);
        $winner = $this->revise($register, $original, '55000');
        $loser = $this->revise($register, $original, '60000');
        $approval = $this->grant($this->askForApproval($register, $loser));
        $table = $this->tableOf($register);

        $moved = $this->afterTheGateAnswers(static function () use ($table, $original, $winner): void {
            DB::table($table)->where('id', $original)->update(['superseded_by_id' => $winner]);
            DB::table($table)->where('id', $winner)->update(['status' => 'approved', 'decided_at' => now()]);
        });

        $this->spend($register, $loser, $approval)
            ->assertStatus(422)
            ->assertJsonPath('problems', [TaxLedger::ORIGINAL_NO_LONGER_CARRIED]);

        self::assertTrue($moved(), 'Nothing raced, so nothing was tested.');
        self::assertSame('proposed', $this->stored($register, $loser)->status);
        self::assertSame($winner, (int) $this->stored($register, $original)->superseded_by_id);
    }

    #[Test]
    #[DataProvider('registers')]
    public function only_a_carried_entry_can_be_revised(string $register): void
    {
        $open = $this->propose($register);
        $original = $this->carried($register, '40000', ['period_from' => '2024-01-01', 'period_to' => '2024-12-31']);
        $this->carry($register, $this->revise($register, $original));

        foreach ([$open, $original] as $id) {
            $this->actingAs($this->staff('proposer'))
                ->postJson($this->stepUrl($register, $id, 'supersede'), $this->claim($register))
                ->assertStatus(422)
                ->assertJsonPath('problems', [TaxLedger::ONLY_CARRIED_IS_SUPERSEDED]);
        }
    }

    /**
     * A revision answers the question the original answered. Letting it move the period would leave
     * a year with no figure at all and nothing on the register saying so.
     */
    #[Test]
    #[DataProvider('registers')]
    public function a_revision_keeps_the_period_the_tax_and_the_jurisdiction(string $register): void
    {
        $original = $this->carried($register);
        $url = $this->stepUrl($register, $original, 'supersede');

        $this->actingAs($this->staff('proposer'))
            ->postJson($url, [
                ...$this->claim($register),
                'jurisdiction_id' => 999_999,
                'tax_type' => TaxType::CUSTOMS,
                'period_from' => '2024-01-01',
                'period_to' => '2024-12-31',
            ])
            ->assertStatus(422)
            ->assertJsonPath('problems', [
                'a_revision_keeps:jurisdiction_id',
                'a_revision_keeps:tax_type',
                'a_revision_keeps:period_from',
                'a_revision_keeps:period_to',
            ]);

        // Saying the same thing again is not asking to change it.
        $id = $this->postJson($url, $this->draft($register, '55000'))->assertCreated()->json('data.id');
        $revision = $this->stored($register, (int) $id);

        self::assertSame((int) $this->jurisdiction->id, (int) $revision->jurisdiction_id);
        self::assertSame('2025-01-01', $revision->period_from->toDateString());
        self::assertSame('2025-12-31', $revision->period_to->toDateString());
    }

    // ── One answer per period ─────────────────────────────────────────────────────────────

    #[Test]
    #[DataProvider('registersWithOneAnswerPerPeriod')]
    public function a_second_answer_for_a_carried_period_is_refused_before_anything_is_spent(string $register): void
    {
        // Proposed while the period was free, so that each reaches a later step than the last.
        $asked = $this->propose($register, '1000', ['period_from' => '2025-10-01']);
        $granted = $this->propose($register, '2000', ['period_to' => '2025-03-31']);
        $approval = $this->grant($this->askForApproval($register, $granted));

        $this->carried($register);

        $this->actingAs($this->staff('proposer'))
            ->postJson($this->registerUrl($register), $this->draft($register, '3000', ['period_from' => '2025-12-31']))
            ->assertStatus(422)
            ->assertJsonPath('problems', [TaxLedger::PERIOD_ALREADY_CARRIED]);

        $this->postJson($this->stepUrl($register, $asked, 'approval'))
            ->assertStatus(422)
            ->assertJsonPath('problems', [TaxLedger::PERIOD_ALREADY_CARRIED]);

        $this->spend($register, $granted, $approval)
            ->assertStatus(422)
            ->assertJsonPath('problems', [TaxLedger::PERIOD_ALREADY_CARRIED]);

        self::assertFalse($this->wasSpent($approval));

        // The year that ends the day before is free.
        $this->propose($register, '4000', ['period_from' => '2024-01-01', 'period_to' => '2024-12-31']);
    }

    /**
     * Held by the database, on overlap and not on equality: a quarter inside a year that is already
     * carried would be counted twice, and two equal dates are not needed for that.
     */
    #[Test]
    #[DataProvider('registersWithOneAnswerPerPeriod')]
    public function the_database_refuses_two_carried_entries_that_share_a_day(string $register): void
    {
        $id = $this->carried($register);

        $this->carriedInTheDatabase($register, $id, '2026-01-01', '2026-03-31');

        $this->assertRefusedByTheDatabase('23P01', fn () => $this->carriedInTheDatabase($register, $id, '2025-12-31', '2025-12-31'));
        $this->assertRefusedByTheDatabase('23P01', fn () => $this->carriedInTheDatabase($register, $id, '2025-10-01', '2025-12-15'));
    }

    /** What the constraint finds in the moment nobody could look is an answer, and not a 500. */
    #[Test]
    #[DataProvider('registersWithOneAnswerPerPeriod')]
    public function a_clash_only_the_database_saw_is_a_named_refusal(string $register): void
    {
        $id = $this->propose($register);
        $approval = $this->grant($this->askForApproval($register, $id));

        $moved = $this->afterTheGateAnswers(
            fn () => $this->carriedInTheDatabase($register, $id, '2025-06-01', '2025-06-30'),
        );

        $this->spend($register, $id, $approval)
            ->assertStatus(422)
            ->assertJsonPath('problems', [TaxLedger::PERIOD_ALREADY_CARRIED]);

        self::assertTrue($moved(), 'Nothing raced, so nothing was tested.');
        self::assertSame('proposed', $this->stored($register, $id)->status);
    }

    /** Two credits for one year are two credits. Refusing the second would refuse a true statement. */
    #[Test]
    public function credits_from_different_sources_may_cover_one_period(): void
    {
        $this->carried(self::CREDITS, '400');
        $this->carried(self::CREDITS, '250', ['period_from' => '2025-07-01']);

        self::assertSame(2, $this->served(self::CREDITS)['counts']['carried']);
    }

    // ── What a caller can send ────────────────────────────────────────────────────────────

    /**
     * Each of these reached PostgreSQL and came back as a 500 before, or was rounded to something
     * nobody had written.
     */
    #[Test]
    #[DataProvider('registers')]
    public function a_figure_or_currency_that_cannot_be_kept_exactly_is_refused_at_the_edge(string $register): void
    {
        $figure = $this->figureOf($register);

        $bad = [
            [$figure, '1.1234567'],
            [$figure, '100000000000000'],
            [$figure, '1e400'],
            [$figure, 'forty thousand'],
            ['currency_code', 'ZZZ'],
            ['currency_code', 'KW'],
        ];

        foreach ($bad as [$field, $value]) {
            $this->actingAs($this->staff('proposer'))
                ->postJson($this->registerUrl($register), $this->draft($register, with: [$field => $value]))
                ->assertStatus(422)
                ->assertJsonValidationErrors($field);
        }

        self::assertSame(0, DB::table($this->tableOf($register))->count());

        $widest = $this->propose($register, '99999999999999.999999');
        self::assertSame('99999999999999.999999', (string) $this->stored($register, $widest)->figure());
    }

    /** The same answers for a caller that is not HTTP, as named problems and never an exception. */
    #[Test]
    #[DataProvider('registers')]
    public function the_register_itself_names_what_is_wrong(string $register): void
    {
        $this->actInTheScopeOf($this->staff('proposer'));

        $figure = $this->figureOf($register);
        $basis = $this->basisOf($register);

        $expected = [
            ['unreadable:'.$figure, [$figure => '1e9']],
            ['unreadable:'.$figure, [$figure => "40000\n1"]],
            ['too_large:'.$figure, [$figure => '100000000000000']],
            ['too_precise:'.$figure, [$figure => '0.0000001']],
            ['unknown:currency_code', ['currency_code' => 'ZZZ']],
            ['unknown:jurisdiction_id', ['jurisdiction_id' => 999_999]],
            ['unknown:tax_type', ['tax_type' => 'window_tax']],
            ['unreadable:period_to', ['period_to' => '2025-02-31']],
            ['period_ends_before_it_begins', ['period_from' => '2025-06-30', 'period_to' => '2025-06-01']],
            ['too_short:'.$basis, [$basis => 'Agreed.']],
            ['missing:'.$basis.'_ar', [$basis.'_ar' => '   ']],
            ['missing:'.$figure, [$figure => ['40000']]],
        ];

        foreach ($expected as [$problem, $with]) {
            [$row, $problems] = $this->engineOf($register)->propose(
                $this->entity,
                $this->draft($register, with: $with),
                $this->staff('proposer'),
            );

            self::assertNull($row);
            self::assertSame([$problem], $problems);
        }
    }

    #[Test]
    public function a_provision_or_a_credit_below_nought_is_refused_and_a_result_is_not(): void
    {
        foreach ([self::PROVISIONS, self::CREDITS] as $register) {
            $this->actingAs($this->staff('proposer'))
                ->postJson($this->registerUrl($register), $this->draft($register, '-1000'))
                ->assertStatus(422)
                ->assertJsonValidationErrors('amount');
        }

        $id = $this->propose(self::RESULTS, '-1000');

        self::assertTrue($this->served(self::RESULTS)['entries'][$id]['is_loss']);
    }

    /** Losses belong to a tax on profit. A quarter with little output tax is not a loss to carry. */
    #[Test]
    public function a_result_is_accepted_only_for_a_tax_that_bears_losses(): void
    {
        $this->actingAs($this->staff('proposer'))
            ->postJson($this->registerUrl(self::RESULTS), $this->draft(self::RESULTS, with: ['tax_type' => TaxType::VAT]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('tax_type');

        $this->actInTheScopeOf($this->staff('proposer'));

        [, $problems] = $this->engineOf(self::RESULTS)->propose(
            $this->entity,
            $this->draft(self::RESULTS, with: ['tax_type' => TaxType::VAT]),
            $this->staff('proposer'),
        );

        self::assertSame(['this_tax_bears_no_losses'], $problems);
    }

    /** What a year is expected to come to is a forecast, and this register holds what happened. */
    #[Test]
    public function a_result_is_not_recorded_before_its_period_has_ended(): void
    {
        $draft = $this->draft(self::RESULTS);

        $this->travelTo('2025-12-30 09:00:00');
        $this->actingAs($this->staff('proposer'))
            ->postJson($this->registerUrl(self::RESULTS), $draft)
            ->assertStatus(422)
            ->assertJsonPath('problems', ['the_period_has_not_ended']);

        // A provision is about a period nobody has settled, which includes the one still running.
        $this->propose(self::PROVISIONS);

        $this->travelTo('2025-12-31 09:00:00');
        $this->postJson($this->registerUrl(self::RESULTS), $draft)->assertCreated();
    }

    // ── Who may do what, and for which business ───────────────────────────────────────────

    #[Test]
    #[DataProvider('registers')]
    public function reading_proposing_and_deciding_are_three_grants(string $register): void
    {
        $id = $this->propose($register);
        $approval = $this->grant($this->askForApproval($register, $id));

        $this->actingAs($this->staff('reader without the exposure grant'))
            ->getJson($this->registerUrl($register))
            ->assertForbidden();

        $this->actingAs($this->staff('reader'))
            ->postJson($this->registerUrl($register), $this->draft($register))
            ->assertForbidden();

        // Granted already, and still not the proposer's to spend.
        $this->actingAs($this->staff('proposer'))
            ->postJson($this->stepUrl($register, $id, 'approve'), ['approval_id' => $approval])
            ->assertForbidden();

        $this->postJson($this->stepUrl($register, $id, 'reject'), ['note' => 'Turned down by the proposer.'])
            ->assertForbidden();

        foreach (['approval', 'withdraw', 'supersede'] as $step) {
            $this->actingAs($this->staff('decider'))
                ->postJson($this->stepUrl($register, $id, $step), [])
                ->assertForbidden();
        }
    }

    /**
     * Two grants separate two people only where a business gives them to two people. So the gate asks
     * who the person is as well: whoever proposed a figure never approves it, not even where a
     * colleague asked for the approval.
     */
    #[Test]
    #[DataProvider('registers')]
    public function somebody_holding_both_grants_never_approves_what_they_proposed(string $register): void
    {
        $colleague = $this->staff('proposer');
        $both = $this->staff('holder of both grants');

        $this->staff['proposer'] = $both;
        $own = $this->propose($register);
        $this->approvalRefusedTo($both, $this->askForApproval($register, $own), ['needs_a_second_person', 'you_prepared_it']);
        $this->close($register, $own, 'withdraw')->assertOk();

        $theirs = $this->propose($register);
        $this->staff['proposer'] = $colleague;
        $asked = $this->askForApproval($register, $theirs);
        $this->approvalRefusedTo($both, $asked, ['you_prepared_it']);
        self::assertFalse($this->stored($register, $theirs)->isCarried());

        // Somebody who had no hand in it may, and then it is carried under both names.
        $this->spend($register, $theirs, $this->grant($asked))->assertOk();
        $entry = $this->stored($register, $theirs);
        self::assertSame(
            ['approved', (int) $both->id, (int) $this->staff('decider')->id],
            [$entry->status, (int) $entry->proposed_by, (int) $entry->decided_by],
        );
    }

    /** It is about a second pair of eyes and not about authority, so the owner is no exception. */
    #[Test]
    #[DataProvider('registers')]
    public function the_owner_does_not_approve_a_figure_they_proposed_either(string $register): void
    {
        $colleague = $this->staff('proposer');
        $owner = $this->userWith([], [(int) $this->company->id], isOwner: true);

        $this->staff['proposer'] = $owner;
        $id = $this->propose($register);
        $this->staff['proposer'] = $colleague;

        $this->approvalRefusedTo($owner, $this->askForApproval($register, $id), ['you_prepared_it']);
        self::assertFalse($this->stored($register, $id)->isCarried());
    }

    /** @param  list<string>  $because */
    private function approvalRefusedTo(User $by, int $approval, array $because): void
    {
        $this->actingAs($by)
            ->postJson('/api/v1/legal/approvals/'.$approval.'/approval', [
                'seen_digest' => (string) Approval::query()->withoutGlobalScopes()->findOrFail($approval)->payload_digest,
                'qualification' => 'chartered accountant',
            ])
            ->assertUnprocessable()
            ->assertJsonPath('problems', $because);
    }

    /** Every grant there is, on another business: there is nothing here to see or to change. */
    #[Test]
    #[DataProvider('registers')]
    public function another_companys_staff_reach_none_of_it(string $register): void
    {
        $id = $this->propose($register);
        $approval = $this->grant($this->askForApproval($register, $id));
        $before = $this->stored($register, $id)->getAttributes();

        /** @var Company $other */
        $other = Company::query()->whereKeyNot($this->company->id)->firstOrFail();
        $this->anEntityOwning($other, 'Another Fixture LLC');
        $stranger = $this->userWithEverything([(int) $other->id]);

        $this->actingAs($stranger)->getJson($this->registerUrl($register))->assertNotFound();
        $this->postJson($this->registerUrl($register), $this->draft($register))->assertNotFound();

        foreach (['approval', 'withdraw', 'supersede', 'approve', 'reject'] as $step) {
            $this->postJson($this->stepUrl($register, $id, $step), [
                ...$this->claim($register),
                'approval_id' => $approval,
                'note' => 'Sent by somebody from another business.',
            ])->assertNotFound();
        }

        self::assertSame($before, $this->stored($register, $id)->getAttributes());
        self::assertSame(1, DB::table($this->tableOf($register))->count());
        self::assertFalse($this->wasSpent($approval));
    }

    /** A period answered for one business is still open for the next. */
    /**
     * Asked by somebody who runs both businesses and has asked to see both. Any other request is
     * scoped to one of them, which would make this pass whether or not the register looked at whose
     * entry it was.
     */
    #[Test]
    #[DataProvider('registers')]
    public function two_businesses_keep_two_registers_even_for_somebody_who_runs_both(string $register): void
    {
        $mine = $this->carried($register);

        /** @var Company $other */
        $other = Company::query()->whereKeyNot($this->company->id)->firstOrFail();
        $second = $this->anEntityOwning($other, 'Second Ledger Fixture LLC');
        $this->actingAs($this->userWithEverything([(int) $this->company->id, (int) $other->id]));

        // One business's carried period does not occupy the other's.
        $theirs = (int) $this
            ->postJson($this->registerUrl($register, $second).'?entities=all', $this->draft($register))
            ->assertCreated()
            ->json('data.id');

        foreach ([[$this->entity, $mine], [$second, $theirs]] as [$entity, $entry]) {
            $data = $this->getJson($this->registerUrl($register, $entity).'?entities=all')->assertOk()->json('data');

            self::assertSame([$entry], array_column($data[$this->listOf($register)], 'id'), $entity->name);
        }
    }

    // ── What holds it all in place ────────────────────────────────────────────────────────

    /**
     * Two claims, and the second is the stronger. Nothing was written to the mirror in a whole
     * propose, approve and revise; and the table cannot hold a mirror row, because it carries no
     * Odoo identity for any writer, careful or careless, to push back.
     */
    #[Test]
    #[DataProvider('registers')]
    public function nothing_here_reaches_what_odoo_owns(string $register): void
    {
        $written = [];

        DB::listen(static function (QueryExecuted $query) use (&$written): void {
            if (preg_match('/^\s*(?:insert into|update|delete from)\s+"?([a-z_]+)"?/i', $query->sql, $match) === 1) {
                $written[$match[1]] = true;
            }
        });

        $original = $this->carried($register);
        $this->carry($register, $this->revise($register, $original));

        $mirrored = [];

        foreach (array_keys($written) as $table) {
            if (Schema::hasColumn($table, 'odoo_id')) {
                $mirrored[] = $table;
            }
        }

        self::assertArrayHasKey($this->tableOf($register), $written, 'The listener heard nothing, so nothing was tested.');
        self::assertSame([], $mirrored);
        self::assertFalse(Schema::hasColumn($this->tableOf($register), 'odoo_id'));
        self::assertFalse(Schema::hasColumn($this->tableOf($register), 'odoo_connection_id'));
    }

    #[Test]
    #[DataProvider('registers')]
    public function an_approved_row_cannot_be_changed_or_deleted_even_in_sql(string $register): void
    {
        $id = $this->carried($register);
        $row = fn () => DB::table($this->tableOf($register))->where('id', $id);
        $somebodyElse = (int) $this->staff('reader')->id;

        $changes = [
            [$this->figureOf($register) => '1'],
            [$this->basisOf($register) => 'Rewritten after it was approved.'],
            ['status' => 'proposed'],
            ['period_to' => '2025-12-30'],
            ['decided_by' => $somebodyElse],
            ['proposed_by' => $somebodyElse],
            ['decision_note' => 'Added afterwards.'],
        ];

        foreach ($changes as $change) {
            $this->assertRefusedByTheDatabase('23514', static fn () => $row()->update($change));
        }

        $this->assertRefusedByTheDatabase('23514', static fn () => $row()->delete());

        // And what replaced it, once written, is written.
        $revision = $this->carry($register, $this->revise($register, $id));
        $this->assertRefusedByTheDatabase('23514', static fn () => $row()->update(['superseded_by_id' => null]));
        self::assertSame($revision, (int) $row()->value('superseded_by_id'));
    }

    /** An attribution is emptied with the person and the figure outlives them both. */
    #[Test]
    #[DataProvider('registers')]
    public function removing_a_person_leaves_the_entry_and_takes_only_their_name(string $register): void
    {
        $id = $this->carried($register);
        $proposer = (int) $this->stored($register, $id)->proposed_by;

        DB::table('users')->where('id', $proposer)->delete();

        $entry = $this->stored($register, $id);

        self::assertNull($entry->proposed_by);
        self::assertNotNull($entry->decided_by);
        self::assertTrue($entry->isCarried());
    }

    /** The guard is against deleting a figure, and not against removing a business entirely. */
    #[Test]
    #[DataProvider('registers')]
    public function an_entity_can_still_be_removed_with_its_whole_history(string $register): void
    {
        $original = $this->carried($register);
        $this->carry($register, $this->revise($register, $original));

        // What was said of its own books keeps a business from being removed, and is no entry of a register.
        DB::table('legal_accounting_imports')->where('legal_entity_id', $this->entity->id)->delete();
        DB::table('legal_entities')->where('id', $this->entity->id)->delete();

        self::assertSame(0, DB::table($this->tableOf($register))->count());
    }

    /**
     * A row of one register handed to another would be approved under the other's operation. No
     * request can do it, so it is an exception for whoever wrote the call.
     */
    #[Test]
    public function a_register_refuses_another_registers_entry(): void
    {
        $result = LegalTaxPeriodResult::query()->withoutGlobalScopes()->findOrFail($this->propose(self::RESULTS));

        $this->expectException(LogicException::class);

        app(TaxCredits::class)->withdraw($result, $this->staff('proposer'), 'Handed to the wrong register.');
    }

    // ------------------------------------------------------------------ helpers

    /**
     * Do something in the moment after the gate has answered and before the register writes.
     *
     * @param  callable(): mixed  $then
     * @return callable(): bool whether it happened
     */
    private function afterTheGateAnswers(callable $then): callable
    {
        $done = false;

        DB::listen(static function (QueryExecuted $query) use (&$done, $then): void {
            if ($done
                || ! str_starts_with($query->sql, 'insert into "approval_events"')
                || ! in_array(ApprovalEvent::CONSUMED, $query->bindings, true)) {
                return;
            }

            // Before and not after: what follows runs queries of its own.
            $done = true;
            $then();
        });

        return static function () use (&$done): bool {
            return $done;
        };
    }

    /** An approved, unreplaced copy of an entry over another period, written past the register. */
    private function carriedInTheDatabase(string $register, int $like, string $from, string $to): void
    {
        $row = (array) DB::table($this->tableOf($register))->where('id', $like)->first();
        unset($row['id']);

        DB::table($this->tableOf($register))->insert([
            ...$row,
            'period_from' => $from,
            'period_to' => $to,
            'status' => 'approved',
            'supersedes_id' => null,
            'superseded_by_id' => null,
            'decided_at' => now(),
        ]);
    }

    /** @param  callable(): mixed  $statement */
    private function assertRefusedByTheDatabase(string $state, callable $statement): void
    {
        try {
            // In a savepoint, so a refusal does not end the transaction the test runs in.
            DB::transaction($statement);
        } catch (QueryException $refused) {
            self::assertSame($state, $refused->errorInfo[0] ?? null, $refused->getMessage());

            return;
        }

        self::fail('The database accepted what it was meant to refuse.');
    }

    private function actInTheScopeOf(User $user): void
    {
        $this->actingAs($user);

        app(CompanyContext::class)->resolve($user);
        app(LegalEntityContext::class)->resolve($user);
    }

    /**
     * @param  array<string, mixed>  $served
     * @return array<string, int>
     */
    private function countsIn(array $served): array
    {
        return array_intersect_key($served['counts'], array_flip(['carried', 'awaiting_decision', 'superseded']));
    }
}
