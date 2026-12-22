<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\TestCase;

/**
 * The redaction of traces that were already stored.
 *
 * The owner's decision says the policy applies to *existing* traces as well as future ones, and the
 * code change only covers the future: `RuleEvaluator` no longer writes a protected value, but every
 * `applicability_reason` written before it still holds one, and those rows are served by ordinary
 * API responses. So there is a migration, and these tests drive it the way it will actually run —
 * against rows inserted in the old shape, re-running its `up()` by hand.
 */
final class ObligationTraceRedactionTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RefreshDatabase;

    private ?Jurisdiction $jurisdiction = null;

    private ?LegalEntity $entity = null;

    private function jurisdictionForRedaction(): Jurisdiction
    {
        return $this->jurisdiction ??= Jurisdiction::query()->create([
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    private function entityForRedaction(): LegalEntity
    {
        return $this->entity ??= LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Cedarline Medical Supplies',
            'kind' => LegalEntity::KIND_REGISTERED,
            'status' => 'active',
            'country_code' => 'AE',
            'jurisdiction_id' => $this->jurisdictionForRedaction()->id,
        ]);
    }

    /** Run the migration's `up()` against whatever is in the database now. */
    private function redact(): void
    {
        $path = database_path('migrations/2027_01_03_090000_redact_protected_evidence_from_stored_rule_traces.php');

        self::assertFileExists($path);

        /** @var object{up: callable} $migration */
        $migration = require $path;
        $migration->up();
    }

    /**
     * An obligation row in the shape the engine wrote before the policy, with a trace carrying a
     * value from a protected kind.
     *
     * @param  array<string, mixed>  $inputs  what the rule version declares
     * @param  array<string, mixed>  $trace
     */
    private function storedObligation(
        LegalEntity $entity,
        array $inputs,
        array $trace,
        string $lifecycle = 'draft',
    ): int {
        $version = $this->approvedRule(
            $this->jurisdictionForRedaction(),
            RuleOutcome::FILING_REQUIREMENT,
            ['form' => 'VAT 201', 'frequency' => 'quarter'],
            key: 'vat.return',
            packCode: 'AE.vat',
            inputs: $inputs,
            expression: ['all' => array_map(static fn (string $input): array => ['known' => ['input' => $input]], array_keys($inputs))],
        );

        return (int) DB::table('legal_obligations')->insertGetId([
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $this->jurisdictionForRedaction()->id,
            'obligation_key' => 'value_added_tax:vat.return',
            'period_key' => '2026-Q4',
            'trigger_key' => '',
            'topic' => 'value_added_tax',
            'origin' => 'derived',
            'recurrence' => 'periodic',
            // `legal_obligations_derived_names_its_rule` refuses a derived obligation that names no
            // rule, and rightly: "the law decided this" with no law behind it is the claim §9's
            // provenance exists to stop. The fixture satisfies it rather than working around it.
            'legal_rule_id' => $version->legal_rule_id,
            'applicability' => 'yes',
            'applicability_reason' => json_encode([
                'trace' => $trace,
                'missing' => [],
                'refused' => [],
                'unused' => [],
                'gaps' => [],
                'deadline' => null,
            ]),
            'determined_rule_version_id' => $version->id,
            'determined_at' => now(),
            'compliance_status' => 'pending',
            'lifecycle_state' => $lifecycle,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function oldLeaf(string $input, string $value): array
    {
        // The shape `runCompare()` wrote before the policy: the held value, in full, with no flag.
        return [
            'op' => '=',
            'path' => 'expression',
            'answer' => 'yes',
            'reason' => 'compared',
            'input' => $input,
            'value' => 'a literal the statute names',
            'evidence' => $value,
            'children' => [],
        ];
    }

    /** @return array<string, mixed> */
    private function storedReason(int $id): array
    {
        $raw = DB::table('legal_obligations')->where('id', $id)->value('applicability_reason');

        /** @var array<string, mixed> $reason */
        $reason = json_decode(is_string($raw) ? $raw : '{}', true) ?: [];

        return $reason;
    }

    #[Test]
    public function a_stored_value_from_a_protected_kind_is_masked(): void
    {
        $entity = $this->entityForRedaction();

        $id = $this->storedObligation(
            $entity,
            ['holder' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::SHAREHOLDER,
            ]],
            $this->oldLeaf('holder', 'A real shareholder'),
        );

        // Present before, which is what makes the assertion after it mean anything.
        self::assertSame('A real shareholder', $this->storedReason($id)['trace']['evidence']);

        $this->redact();

        $trace = $this->storedReason($id)['trace'];

        self::assertSame(LegalFactKey::MASK, $trace['evidence']);
        self::assertTrue($trace['evidence_is_protected']);

        // And the rest of the leaf is untouched: the reader still learns what the step did and what
        // the rule compared against.
        self::assertSame('compared', $trace['reason']);
        self::assertSame('a literal the statute names', $trace['value']);
        self::assertSame('yes', $trace['answer']);
    }

    #[Test]
    public function a_stored_value_from_an_open_kind_is_left_alone(): void
    {
        // Without this the migration could pass by masking everything, and a trace that explains
        // nothing to anybody defeats §7.
        $entity = $this->entityForRedaction();

        $id = $this->storedObligation(
            $entity,
            ['activity' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::LICENSED_ACTIVITY,
            ]],
            $this->oldLeaf('activity', 'General trading'),
        );

        $this->redact();

        $trace = $this->storedReason($id)['trace'];

        self::assertSame('General trading', $trace['evidence']);
        self::assertFalse($trace['evidence_is_protected']);
    }

    #[Test]
    public function an_input_the_declarations_no_longer_describe_is_masked(): void
    {
        // Fails closed. A leaf whose input was renamed, or whose rule version is gone, cannot be
        // classified — and leaving a value nobody can vouch for in a served payload is the worse of
        // the two mistakes. The cost is that one historical trace explains less than it could.
        $entity = $this->entityForRedaction();

        $id = $this->storedObligation(
            $entity,
            ['holder' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::SHAREHOLDER,
            ]],
            $this->oldLeaf('an_input_nobody_declares_any_more', 'Something nobody can classify'),
        );

        $this->redact();

        $trace = $this->storedReason($id)['trace'];

        self::assertSame(LegalFactKey::MASK, $trace['evidence']);
        self::assertTrue($trace['evidence_is_protected']);
    }

    #[Test]
    public function a_submitted_obligation_is_redacted_too(): void
    {
        // A filing is a statement about what was owed, and nothing about it needs the shareholder's
        // name that proved the duty applied. An exemption for submitted or closed rows would leave
        // exactly the oldest and most-read traces carrying values.
        $entity = $this->entityForRedaction();

        $id = $this->storedObligation(
            $entity,
            ['holder' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::SHAREHOLDER,
            ]],
            $this->oldLeaf('holder', 'A real shareholder'),
            lifecycle: LegalObligation::SUBMITTED,
        );

        $this->redact();

        self::assertSame(LegalFactKey::MASK, $this->storedReason($id)['trace']['evidence']);
        self::assertSame(
            LegalObligation::SUBMITTED,
            DB::table('legal_obligations')->where('id', $id)->value('lifecycle_state'),
        );
    }

    #[Test]
    public function a_nested_leaf_is_reached(): void
    {
        // Real traces are trees. A redaction that only looked at the root would mask the one leaf a
        // single-condition rule has and miss every branch of a real one.
        $entity = $this->entityForRedaction();

        $id = $this->storedObligation(
            $entity,
            ['holder' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::SHAREHOLDER,
            ]],
            [
                'op' => 'all',
                'path' => 'expression',
                'answer' => 'yes',
                'reason' => 'every_child_agrees',
                'children' => [
                    ['op' => 'not', 'path' => 'expression.not', 'answer' => 'yes', 'reason' => 'negated', 'children' => [
                        $this->oldLeaf('holder', 'A deeply nested shareholder'),
                    ]],
                ],
            ],
        );

        $this->redact();

        $trace = $this->storedReason($id)['trace'];

        self::assertSame(
            LegalFactKey::MASK,
            $trace['children'][0]['children'][0]['evidence'],
        );
        self::assertStringNotContainsString(
            'A deeply nested shareholder',
            (string) json_encode($trace),
        );
    }

    #[Test]
    public function the_redaction_moves_no_date_and_no_status(): void
    {
        // A redaction, not a re-evaluation. A migration that touched `determined_at` would make
        // every obligation on the installation look newly decided, and one that touched
        // `compliance_status` would be deciding the law in a migration.
        $entity = $this->entityForRedaction();

        $id = $this->storedObligation(
            $entity,
            ['holder' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::SHAREHOLDER,
            ]],
            $this->oldLeaf('holder', 'A real shareholder'),
        );

        $before = (array) DB::table('legal_obligations')->where('id', $id)->first();

        $this->redact();

        $after = (array) DB::table('legal_obligations')->where('id', $id)->first();

        foreach ($before as $column => $value) {
            if ($column === 'applicability_reason') {
                continue;
            }

            self::assertSame($value, $after[$column] ?? null, $column.' moved');
        }
    }

    /** What the books came to stood in every trace that compared it, for anybody who may open a duty. */
    #[Test]
    public function a_stored_figure_out_of_the_books_is_masked_in_the_duty_and_in_every_line_behind_it(): void
    {
        $entity = $this->entityForRedaction();
        $inputs = [
            'sold' => ['type' => RuleInputs::DECIMAL, 'source' => RuleInputs::FROM_DERIVED, 'derived_key' => DerivedFigure::TURNOVER, 'period' => 'rolling_12_months', 'unit' => 'currency:AED'],
            'planned' => ['type' => RuleInputs::DECIMAL, 'source' => RuleInputs::FROM_SUPPLIED, 'unit' => 'currency:AED'],
        ];
        $trace = [
            'op' => 'all', 'path' => 'expression', 'answer' => 'yes', 'reason' => 'every_child_agrees',
            'children' => [$this->oldLeaf('sold', '412345.67'), $this->oldLeaf('planned', '500000')],
        ];
        $id = $this->storedObligation($entity, $inputs, $trace);
        $row = (array) DB::table('legal_obligations')->where('id', $id)->first();
        $line = (int) DB::table('legal_obligation_contributions')->insertGetId([
            'legal_obligation_id' => $id, 'legal_entity_id' => $entity->id, 'legal_rule_id' => $row['legal_rule_id'],
            'legal_rule_version_id' => $row['determined_rule_version_id'], 'applicability' => 'yes',
            'applicability_reason' => $row['applicability_reason'], 'determined_at' => now(),
        ]);

        /** @var object{up: callable} $migration */
        $migration = require database_path('migrations/2027_02_18_090000_a_stored_rule_trace_masks_what_the_books_add_up_to.php');
        $migration->up();
        $once = DB::table('legal_obligations')->where('id', $id)->value('applicability_reason');
        $migration->up();

        $duty = (array) DB::table('legal_obligations')->where('id', $id)->first();
        self::assertSame($once, $duty['applicability_reason'], 'a second run finds nothing left to do');

        foreach ([$duty['applicability_reason'], DB::table('legal_obligation_contributions')->where('id', $line)->value('applicability_reason')] as $stored) {
            self::assertStringNotContainsString('412345', (string) $stored);
            [$sold, $planned] = json_decode((string) $stored, true)['trace']['children'];
            self::assertSame([LegalFactKey::MASK, true, 'yes', 'a literal the statute names'], [$sold['evidence'], $sold['evidence_is_protected'], $sold['answer'], $sold['value']]);
            // What somebody supplied for the question is theirs, and still says what it was.
            self::assertSame(['500000', false], [$planned['evidence'], $planned['evidence_is_protected']]);
        }

        unset($row['applicability_reason'], $duty['applicability_reason']);
        self::assertSame($row, $duty, 'nothing else about the duty moved');
    }

    #[Test]
    public function running_it_twice_changes_nothing_the_second_time(): void
    {
        // It will be run by `migrate` once, but a restored database and a re-run are ordinary, and a
        // redaction that masked a mask would be harmless while one that failed on an
        // already-redacted row would stop a deployment.
        $entity = $this->entityForRedaction();

        $id = $this->storedObligation(
            $entity,
            ['holder' => [
                'type' => RuleInputs::STRING,
                'source' => RuleInputs::FROM_FACT,
                'fact_key' => LegalFactKey::SHAREHOLDER,
            ]],
            $this->oldLeaf('holder', 'A real shareholder'),
        );

        $this->redact();
        $once = $this->storedReason($id);

        $this->redact();

        self::assertSame($once, $this->storedReason($id));
    }
}
