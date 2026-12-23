<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Obligations\ObligationRegistry;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\NothingSoldBefore;
use Tests\TestCase;

/**
 * §9's obligations over HTTP: the boundary, and the three things a presenter must not flatten.
 *
 * `ObligationEngineTest` proves the engine, `LegalEntityIsolationTest` proves the scope at the query
 * layer. This proves what survives the journey to a client:
 *
 * - an obligation belonging to another reader's entity is a 404, not a filtered-out row;
 * - an applicability of `unknown` arrives as the word `unknown`, not as null, not as a dash, and not
 *   by being left out of the list — §9 forbids the implicit conversion and a presenter is where it
 *   would happen invisibly;
 * - a filing with no deadline arrives with the named reason it has none;
 * - nothing but evidence makes an obligation compliant, and the API says so before the trigger does.
 */
final class LegalObligationApiTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_obligation_list_is_refused_without_legal_view(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $reader = $this->userWith([Permissions::DASHBOARD_VIEW], [$first->id]);

        $this->actingAs($reader)->getJson('/api/v1/legal/obligations')->assertForbidden();
    }

    #[Test]
    public function a_reader_sees_only_the_obligations_of_entities_they_reach(): void
    {
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();

        $mine = $this->obligationFor($this->linkedEntity($first, 'Mine Holdings'));
        $theirs = $this->obligationFor($this->linkedEntity($second, 'Theirs Holdings'));

        $reader = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);

        $body = $this->actingAs($reader)->getJson('/api/v1/legal/obligations')->assertOk()->json();

        self::assertSame([(int) $mine->id], array_column($body['data'], 'id'));

        // And the other reader's obligation is a 404, not a 403: §29 treats a refusal that
        // distinguishes "exists but not yours" as itself a disclosure.
        $this->actingAs($reader)->getJson('/api/v1/legal/obligations/'.$theirs->id)->assertNotFound();
    }

    #[Test]
    public function an_unknown_applicability_arrives_as_the_word_unknown(): void
    {
        [$reader, $obligation] = $this->readerWithObligation([
            'applicability' => 'unknown',
            'compliance_status' => LegalObligation::UNKNOWN,
            'applicability_reason' => ['missing' => ['staff'], 'trace' => []],
        ]);

        $row = $this->actingAs($reader)->getJson('/api/v1/legal/obligations')->assertOk()->json('data.0');

        self::assertSame('unknown', $row['applicability']);
        self::assertSame('unknown', $row['compliance_status']);
        self::assertTrue($row['is_unknown']);
        self::assertFalse($row['applies']);

        // The distinction §9 is actually about: `unknown` and `no` must not present alike.
        $this->actingAs($reader)->getJson('/api/v1/legal/obligations/'.$obligation->id)
            ->assertOk()
            ->assertJsonPath('data.applicability', 'unknown')
            ->assertJsonPath('data.compliance_status', 'unknown')
            ->assertJsonPath('data.applicability_reason.missing.0', 'staff');
    }

    #[Test]
    public function an_inapplicable_obligation_does_not_present_like_an_undecidable_one(): void
    {
        [$reader] = $this->readerWithObligation([
            'applicability' => 'no',
            'compliance_status' => LegalObligation::NOT_APPLICABLE,
            'applicability_reason' => ['trace' => ['the entity has fewer than fifty staff']],
        ]);

        $row = $this->actingAs($reader)->getJson('/api/v1/legal/obligations')->assertOk()->json('data.0');

        self::assertSame('no', $row['applicability']);
        self::assertSame('not_applicable', $row['compliance_status']);
        self::assertFalse($row['is_unknown']);
    }

    #[Test]
    public function the_three_axes_are_all_present_and_none_is_blank(): void
    {
        [$reader] = $this->readerWithObligation();

        $row = $this->actingAs($reader)->getJson('/api/v1/legal/obligations')->assertOk()->json('data.0');

        foreach (['applicability', 'compliance_status', 'lifecycle_state'] as $axis) {
            self::assertArrayHasKey($axis, $row);
            self::assertIsString($row[$axis]);
            self::assertNotSame('', $row[$axis], $axis.' arrived blank');
            self::assertNotSame('-', $row[$axis], $axis.' arrived as a dash');
        }
    }

    #[Test]
    public function a_filing_with_no_deadline_arrives_with_the_reason_it_has_none(): void
    {
        [$reader] = $this->readerWithObligation([
            'applicability_reason' => ['deadline' => 'the_filing_rule_names_no_dating_rule'],
        ]);

        $row = $this->actingAs($reader)->getJson('/api/v1/legal/obligations')->assertOk()->json('data.0');

        self::assertNull($row['due_on']);
        self::assertSame('the_filing_rule_names_no_dating_rule', $row['no_due_date_because']);
    }

    #[Test]
    public function an_obligation_with_a_date_carries_no_absence_reason(): void
    {
        [$reader] = $this->readerWithObligation([
            'due_on' => '2027-01-28',
            'due_timezone' => 'Asia/Dubai',
            'due_basis' => 'Rule vat.return.due, version 2026.01 (#1): days 28 from period_end.',
            'applicability_reason' => ['deadline' => null],
        ], withDueVersion: true);

        $row = $this->actingAs($reader)->getJson('/api/v1/legal/obligations')->assertOk()->json('data.0');

        self::assertSame('2027-01-28', $row['due_on']);
        self::assertSame('Asia/Dubai', $row['due_timezone']);
        self::assertNull($row['no_due_date_because']);
    }

    #[Test]
    public function the_list_says_that_an_empty_list_is_not_a_clean_bill(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);

        $body = $this->actingAs($reader)->getJson('/api/v1/legal/obligations')->assertOk()->json();

        self::assertSame([], $body['data']);
        self::assertStringContainsString('not a clean bill', (string) $body['meta']['coverage_note']);
    }

    #[Test]
    public function the_overdue_filter_reads_the_calendar_and_not_a_stored_column(): void
    {
        [$reader, $late] = $this->readerWithObligation([
            'due_on' => '2026-01-15',
            'due_timezone' => 'Asia/Dubai',
            'due_basis' => 'fixture',
        ], withDueVersion: true);

        $body = $this->actingAs($reader)
            ->getJson('/api/v1/legal/obligations?overdue=1')
            ->assertOk()
            ->json();

        self::assertSame([(int) $late->id], array_column($body['data'], 'id'));
        self::assertTrue($body['data'][0]['is_overdue']);
    }

    #[Test]
    public function a_filed_obligation_past_its_date_is_not_overdue(): void
    {
        [$reader] = $this->readerWithObligation([
            'due_on' => '2026-01-15',
            'due_timezone' => 'Asia/Dubai',
            'due_basis' => 'fixture',
            'lifecycle_state' => LegalObligation::SUBMITTED,
        ], withDueVersion: true);

        $this->actingAs($reader)->getJson('/api/v1/legal/obligations?overdue=1')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        $row = $this->actingAs($reader)->getJson('/api/v1/legal/obligations')->assertOk()->json('data.0');

        self::assertFalse($row['is_overdue']);
        self::assertTrue($row['was_filed']);
    }

    #[Test]
    public function the_undecided_filter_returns_the_obligations_nobody_can_yet_answer(): void
    {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $entity = $this->linkedEntity($first, 'Mine Holdings');
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [$first->id]);

        $undecided = $this->obligationFor($entity, [
            'applicability' => 'unknown',
            'compliance_status' => LegalObligation::UNKNOWN,
        ]);

        // A second obligation on the same entity, this one settled. The filter has to separate them
        // rather than just return everything the reader can see.
        $this->obligationFor($entity, [
            'obligation_key' => 'value_added_tax:settled',
            'applicability' => 'no',
            'compliance_status' => LegalObligation::NOT_APPLICABLE,
        ]);

        $body = $this->actingAs($reader)
            ->getJson('/api/v1/legal/obligations?undecided=1')
            ->assertOk()
            ->json();

        self::assertSame([(int) $undecided->id], array_column($body['data'], 'id'));
    }

    #[Test]
    public function recording_evidence_is_refused_without_the_write_permission(): void
    {
        [$reader, $obligation] = $this->readerWithObligation();

        $this->actingAs($reader)
            ->postJson('/api/v1/legal/obligations/'.$obligation->id.'/evidence', [
                'kind' => LegalObligationEvidence::FILING_RECEIPT,
                'reference' => 'VAT-201-2026-Q4',
            ])
            ->assertForbidden();
    }

    #[Test]
    public function recording_evidence_returns_201_and_counts_it_on_the_obligation(): void
    {
        [$writer, $obligation] = $this->readerWithObligation(write: true);

        $this->actingAs($writer)
            ->postJson('/api/v1/legal/obligations/'.$obligation->id.'/evidence', [
                'kind' => LegalObligationEvidence::FILING_RECEIPT,
                'reference' => 'VAT-201-2026-Q4',
                'description' => 'Acknowledgement number from the portal.',
                'occurred_on' => '2027-01-20',
            ])
            ->assertCreated()
            ->assertJsonPath('data.evidence_count', 1);

        self::assertSame(1, LegalObligationEvidence::query()->withoutLegalEntityScope()->count());
    }

    #[Test]
    public function evidence_with_a_blank_reference_is_refused_with_a_reason(): void
    {
        [$writer, $obligation] = $this->readerWithObligation(write: true);

        $this->actingAs($writer)
            ->postJson('/api/v1/legal/obligations/'.$obligation->id.'/evidence', [
                'kind' => LegalObligationEvidence::FILING_RECEIPT,
                'reference' => '   ',
            ])
            ->assertStatus(422);
    }

    #[Test]
    public function source_evidence_naming_no_version_is_refused_by_the_registry_not_the_database(): void
    {
        [$writer, $obligation] = $this->readerWithObligation(write: true);

        $this->actingAs($writer)
            ->postJson('/api/v1/legal/obligations/'.$obligation->id.'/evidence', [
                'kind' => LegalObligationEvidence::SOURCE_VERSION,
                'reference' => 'Article 19(1)',
            ])
            ->assertStatus(422)
            ->assertJsonPath('problems.0', 'source_evidence_cites_no_version');
    }

    #[Test]
    public function marking_compliant_without_evidence_is_refused_before_the_trigger_sees_it(): void
    {
        // The database refuses this too, but a 500 from plpgsql tells a caller that something is
        // wrong and nothing about what. §9's rule should be stated by the API.
        [$writer, $obligation] = $this->readerWithObligation(write: true);

        [$marked, $problems] = app(ObligationRegistry::class)->markCompliant($obligation, $writer);

        self::assertFalse($marked);
        self::assertSame(['compliance_needs_evidence'], $problems);
        self::assertSame(LegalObligation::PENDING, $obligation->fresh()?->compliance_status);
    }

    #[Test]
    public function marking_an_undecidable_obligation_compliant_is_refused(): void
    {
        [$writer, $obligation] = $this->readerWithObligation([
            'applicability' => 'unknown',
            'compliance_status' => LegalObligation::UNKNOWN,
        ], write: true);

        $this->actingAs($writer)
            ->postJson('/api/v1/legal/obligations/'.$obligation->id.'/evidence', [
                'kind' => LegalObligationEvidence::FILING_RECEIPT,
                'reference' => 'VAT-201-2026-Q4',
                'mark_compliant' => true,
            ])
            ->assertStatus(422)
            ->assertJsonPath('problems.0', 'compliance_needs_an_applicable_duty:unknown');

        // The evidence survives the refused status move: it records something that happened.
        self::assertSame(1, LegalObligationEvidence::query()->withoutLegalEntityScope()->count());
        self::assertSame(LegalObligation::UNKNOWN, $obligation->fresh()?->compliance_status);
    }

    #[Test]
    public function evidence_plus_mark_compliant_moves_the_status_in_one_request(): void
    {
        [$writer, $obligation] = $this->readerWithObligation(write: true);

        $this->actingAs($writer)
            ->postJson('/api/v1/legal/obligations/'.$obligation->id.'/evidence', [
                'kind' => LegalObligationEvidence::FILING_RECEIPT,
                'reference' => 'VAT-201-2026-Q4',
                'mark_compliant' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.compliance_status', LegalObligation::COMPLIANT);
    }

    #[Test]
    public function closing_needs_a_reason_and_leaves_the_status_alone(): void
    {
        [$writer, $obligation] = $this->readerWithObligation([
            'applicability' => 'unknown',
            'compliance_status' => LegalObligation::UNKNOWN,
        ], write: true);

        $this->actingAs($writer)
            ->postJson('/api/v1/legal/obligations/'.$obligation->id.'/close', [])
            ->assertStatus(422);

        $body = $this->actingAs($writer)
            ->postJson('/api/v1/legal/obligations/'.$obligation->id.'/close', [
                'reason' => 'The authority confirmed in writing that no return is required.',
            ])
            ->assertOk()
            ->json();

        self::assertSame(LegalObligation::CLOSED, $body['data']['lifecycle_state']);

        // Closed is not compliant, and an obligation closed without an answer still reads unknown.
        self::assertSame(LegalObligation::UNKNOWN, $body['data']['compliance_status']);
        self::assertStringContainsString('not that the duty was met', (string) $body['note']);
    }

    #[Test]
    public function an_obligation_in_another_readers_scope_cannot_be_written_to(): void
    {
        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();

        $theirs = $this->obligationFor($this->linkedEntity($second, 'Theirs Holdings'));

        $writer = $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS],
            [$first->id],
        );

        $this->actingAs($writer)
            ->postJson('/api/v1/legal/obligations/'.$theirs->id.'/evidence', [
                'kind' => LegalObligationEvidence::FILING_RECEIPT,
                'reference' => 'VAT-201-2026-Q4',
            ])
            ->assertNotFound();

        $this->actingAs($writer)
            ->postJson('/api/v1/legal/obligations/'.$theirs->id.'/close', ['reason' => 'because'])
            ->assertNotFound();

        self::assertSame(0, LegalObligationEvidence::query()->withoutLegalEntityScope()->count());
    }

    #[Test]
    public function one_obligation_carries_its_evidence_and_its_trace(): void
    {
        [$writer, $obligation] = $this->readerWithObligation([
            'applicability_reason' => [
                'trace' => ['compare staff >= 50 → yes'],
                'missing' => [],
                'gaps' => [],
            ],
        ], write: true);

        $this->actingAs($writer)->postJson('/api/v1/legal/obligations/'.$obligation->id.'/evidence', [
            'kind' => LegalObligationEvidence::FILING_RECEIPT,
            'reference' => 'VAT-201-2026-Q4',
        ])->assertCreated();

        $body = $this->actingAs($writer)
            ->getJson('/api/v1/legal/obligations/'.$obligation->id)
            ->assertOk()
            ->json('data');

        self::assertCount(1, $body['evidence']);
        self::assertSame('VAT-201-2026-Q4', $body['evidence'][0]['reference']);
        self::assertTrue($body['evidence'][0]['is_independent']);
        self::assertSame('compare staff >= 50 → yes', $body['applicability_reason']['trace'][0]);
    }

    #[Test]
    public function a_merged_obligation_names_every_rule_that_asked_for_it_on_the_wire(): void
    {
        /*
         * R15.10's acceptance: "The obligation detail payload returns a list of contributing rules,
         * each with its rule version, source and activity, for a merged obligation."
         *
         * Two rules asked for this filing: the pack's general rule, which reads no activity, and a
         * cosmetics-sector rule, which reads one. The payload says so line by line — collapsing
         * them into one unattributed row is the thing §15 forbids, and a reader could then not tell
         * a filing two laws agree on from one resting on a single leg.
         */
        [$reader, $obligation] = $this->readerWithObligation(['applicability' => 'yes']);

        $general = $this->aRuleVersion();
        $cosmetics = $this->aRuleVersion('vat.return.cosmetics');

        foreach ([[$general, ''], [$cosmetics, 'cosmetics']] as [$versionId, $activity]) {
            DB::table('legal_obligation_contributions')->insert([
                'legal_obligation_id' => $obligation->id,
                'legal_entity_id' => $obligation->legal_entity_id,
                'legal_rule_id' => (int) DB::table('legal_rule_versions')
                    ->where('id', $versionId)
                    ->value('legal_rule_id'),
                'legal_rule_version_id' => $versionId,
                'activity_code' => $activity,
                'applicability' => 'yes',
                'applicability_reason' => json_encode(['trace' => ['→ yes'], 'gaps' => []]),
                'determined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $response = $this->actingAs($reader)
            ->getJson('/api/v1/legal/obligations/'.$obligation->id)
            ->assertOk();

        $lines = $response->json('data.contributions');

        self::assertCount(2, $lines);
        self::assertSame(['', 'cosmetics'], collect($lines)->pluck('activity_code')->sort()->values()->all());

        foreach ($lines as $line) {
            self::assertSame('yes', $line['applicability']);
            self::assertNotNull($line['rule'], 'a line with no rule names nothing');
            self::assertNotNull($line['rule_version'], 'and a line with no version cites nothing');
            self::assertArrayHasKey('sources', $line);
            self::assertArrayHasKey('trace', $line['applicability_reason']);
        }

        // §15: "the merged obligation records every contributing activity". The general rule read
        // none and is not reported as having contributed an empty one.
        self::assertSame(['cosmetics'], $response->json('meta.contributing_activities'));

        // And the order the lines combine in, so a client can explain the obligation's own answer
        // rather than guessing which line it came from.
        self::assertSame(['yes', 'unknown', 'no'], $response->json('meta.merge_precedence'));
    }

    #[Test]
    public function an_unmerged_obligation_still_answers_with_an_empty_list(): void
    {
        // A manual obligation, or one from a single rule recorded before §15's merge existed. An
        // absent key would make a client guess; an empty list says there is nothing to show.
        [$reader, $obligation] = $this->readerWithObligation();

        $body = $this->actingAs($reader)
            ->getJson('/api/v1/legal/obligations/'.$obligation->id)
            ->assertOk();

        self::assertSame([], $body->json('data.contributions'));
        self::assertSame([], $body->json('meta.contributing_activities'));
    }

    #[Test]
    public function the_matrix_shows_a_reader_only_their_own_entities_rows(): void
    {
        /*
         * R15.13's acceptance, and §35's "strict company and connection isolation everywhere". Two
         * readers, each reaching one entity; each sees their own row and no counterparty row.
         *
         * Scoped by `LegalEntityScope` on the obligation rather than by a clause in the matrix, so
         * an obligation belonging to an entity this reader does not reach was never in the query.
         */
        [$mine, $obligation] = $this->readerWithObligation(['applicability' => 'yes']);
        [$theirs] = $this->readerWithObligation(['applicability' => 'yes']);

        $body = $this->actingAs($mine)
            ->getJson('/api/v1/legal/obligations/matrix')
            ->assertOk();

        $rows = $body->json('data');

        self::assertNotSame([], $rows, 'the reader sees their own entity');
        self::assertSame(
            [(int) $obligation->legal_entity_id],
            collect($rows)->pluck('legal_entity_id')->unique()->values()->all(),
            'and nobody else',
        );

        // The other reader sees their own and not this one's.
        $others = $this->actingAs($theirs)
            ->getJson('/api/v1/legal/obligations/matrix')
            ->assertOk()
            ->json('data');

        self::assertNotContains(
            (int) $obligation->legal_entity_id,
            collect($others)->pluck('legal_entity_id')->all(),
        );
    }

    #[Test]
    public function the_matrix_is_refused_without_legal_view(): void
    {
        [$reader] = $this->readerWithObligation();

        // A real reader with every other legal permission and not this one, rather than a bare
        // factory user: the question is whether the route's own guard holds, not whether an
        // unconfigured account can reach anything.
        $stranger = $this->userWith([Permissions::LEGAL_MANAGE_OBLIGATIONS]);

        $this->actingAs($stranger)->getJson('/api/v1/legal/obligations/matrix')->assertForbidden();
        $this->actingAs($reader)->getJson('/api/v1/legal/obligations/matrix')->assertOk();
    }

    #[Test]
    public function a_row_keeps_its_activity_and_its_unknowns_are_counted_not_rounded(): void
    {
        /*
         * §15's per-(jurisdiction, activity) grid, and §9's rule drawn on it. An unknown is counted
         * under its own name — a matrix that showed a jurisdiction as settled because its unknowns
         * had been rounded away would be §4's false clean bill drawn as a grid.
         */
        [$reader, $obligation] = $this->readerWithObligation(['applicability' => 'unknown']);

        $version = $this->aRuleVersion();

        DB::table('legal_obligation_contributions')->insert([
            'legal_obligation_id' => $obligation->id,
            'legal_entity_id' => $obligation->legal_entity_id,
            'legal_rule_id' => (int) DB::table('legal_rule_versions')->where('id', $version)->value('legal_rule_id'),
            'legal_rule_version_id' => $version,
            'activity_code' => 'cosmetics',
            'applicability' => 'unknown',
            'applicability_reason' => json_encode([]),
            'determined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $body = $this->actingAs($reader)
            ->getJson('/api/v1/legal/obligations/matrix')
            ->assertOk();

        $row = collect($body->json('data'))->firstWhere('activity_code', 'cosmetics');

        self::assertNotNull($row, 'the activity a contributing rule read is on the row');
        self::assertSame(1, $row['counts']['unknown']);
        self::assertSame(0, $row['counts']['no']);
        self::assertFalse($row['applies_regardless_of_activity']);

        // And the order a reader should read the answers in, so a client does not invent one.
        self::assertSame(['yes', 'unknown', 'exempt', 'no'], $body->json('meta.answers'));
    }

    // ---------------------------------------------------------------- fixture

    /**
     * A reader who reaches exactly one entity, and one obligation on it.
     *
     * @param  array<string, mixed>  $overrides
     * @return array{0: User, 1: LegalObligation}
     */
    private function readerWithObligation(
        array $overrides = [],
        bool $write = false,
        bool $withDueVersion = false,
    ): array {
        $this->seedPermissions();
        [, $first] = $this->seedCompanies();

        $entity = $this->linkedEntity($first, 'Mine Holdings');
        $obligation = $this->obligationFor($entity, $overrides, $withDueVersion);

        $permissions = $write
            ? [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS]
            : [Permissions::LEGAL_VIEW];

        return [$this->userWith($permissions, [$first->id]), $obligation];
    }

    /**
     * One obligation, recorded by hand rather than derived.
     *
     * `origin` is `manual` with its provenance, because `legal_obligations_derived_names_its_rule`
     * requires a derived obligation to name the rule it came from, and these tests are about the
     * presenter rather than about the engine.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function obligationFor(
        ?LegalEntity $entity,
        array $overrides = [],
        bool $withDueVersion = false,
    ): LegalObligation {
        self::assertInstanceOf(LegalEntity::class, $entity);

        if ($withDueVersion) {
            // A date needs a rule version behind it: `legal_obligations_due_date_names_its_rule`.
            $overrides['due_rule_version_id'] = $this->aRuleVersion();
        }

        /** @var LegalObligation $obligation */
        $obligation = LegalObligation::query()->withoutLegalEntityScope()->create($overrides + [
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $this->jurisdiction()->id,
            'obligation_key' => 'value_added_tax:vat.return',
            'topic' => 'value_added_tax',
            'recurrence' => 'periodic',
            'period_key' => '2026-Q4',
            'period_start' => '2026-10-01',
            'period_end' => '2026-12-31',
            'trigger_key' => '',
            'origin' => LegalObligation::MANUAL,
            'manual_provenance' => 'Recorded by hand for a presenter test.',
            'applicability' => 'yes',
            'applicability_reason' => [],
            'compliance_status' => LegalObligation::PENDING,
            'lifecycle_state' => LegalObligation::DRAFT,
            'determined_at' => now(),
        ]);

        return $obligation;
    }

    /**
     * A rule version id, for the columns that insist a date names one.
     *
     * Built with raw inserts rather than the registry: these tests are about the presenter, and the
     * registry's whole approval chain is exercised by `DeadlineResolverTest`.
     */
    private function aRuleVersion(string $ruleKey = 'vat.return.due'): int
    {
        /*
         * One pack per (jurisdiction, topic) — `country_packs_one_per_topic` says so — so a second
         * rule goes into the *same* VAT pack rather than a second one. That is also the real shape
         * §15's merge takes: a jurisdiction's VAT pack carrying both a general rule and a
         * sector-specific one, each asking for the same return.
         */
        $packId = (int) (DB::table('country_packs')
            ->where('jurisdiction_id', $this->jurisdiction()->id)
            ->where('topic', 'value_added_tax')
            ->value('id')
            ?? DB::table('country_packs')->insertGetId([
                'jurisdiction_id' => $this->jurisdiction()->id,
                'topic' => 'value_added_tax',
                'code' => 'AE.vat',
                'title' => 'Value added tax',
                'title_ar' => 'ضريبة القيمة المضافة',
                'test_only' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]));

        $packVersionId = (int) (DB::table('country_pack_versions')
            ->where('country_pack_id', $packId)
            ->value('id')
            ?? DB::table('country_pack_versions')->insertGetId([
                'country_pack_id' => $packId,
                'version_label' => '2026.01',
                'status' => 'draft',
                'created_at' => now(),
                'updated_at' => now(),
            ]));

        $ruleId = DB::table('legal_rules')->insertGetId([
            'country_pack_id' => $packId,
            'key' => $ruleKey,
            'kind' => 'due_date',
            'title' => 'When the return is due',
            'title_ar' => 'موعد استحقاق الإقرار',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) DB::table('legal_rule_versions')->insertGetId([
            'legal_rule_id' => $ruleId,
            'country_pack_version_id' => $packVersionId,
            'version_label' => '2026.01',
            'status' => 'draft',
            'expression' => json_encode(['always' => true]),
            'expression_digest' => hash('sha256', 'fixture'),
            'inputs' => json_encode([]),
            'outcome' => json_encode(['anchor' => 'period_end', 'offset_days' => 28]),
            'provenance' => 'human',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function jurisdiction(): Jurisdiction
    {
        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->firstOrCreate(
            ['code' => 'AE'],
            [
                'level' => 'country',
                'country_code' => 'AE',
                'name' => 'United Arab Emirates',
                'name_ar' => 'الإمارات العربية المتحدة',
                'timezone' => 'Asia/Dubai',
                'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
            ],
        );

        return $jurisdiction;
    }

    private function linkedEntity(Company $company, string $name): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name,
            'country_code' => (string) ($company->country_code ?: 'AE'),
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
}
