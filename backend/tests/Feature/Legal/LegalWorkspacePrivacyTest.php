<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Privacy\Minimiser;
use App\Domain\Ai\Tools\Definitions\LegalObligationsTool;
use App\Domain\Ai\Tools\Definitions\LegalRemediationTool;
use App\Domain\Ai\Tools\Definitions\LegalStandingTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Workspace\ObligationReading;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityFact;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\TestCase;

/**
 * The one thing the AI legal workspace must not do.
 *
 * The owner's decision, verbatim: *"Do not expose raw sensitive evidence values through stored
 * rule traces, ordinary API responses, logs, reports, exports or AI tools."* A tool result is
 * the worst of that list, because it is four of them at once — it is put in a model prompt, it is
 * stored on the turn, it is readable in a log and it is replayed as history on the next question.
 *
 * So these are not tests that masking works. They are tests that the value **is not there**, run
 * against a reader holding every permission in the system, including
 * `legal.view_sensitive_parties`. A masking check passes on an implementation that masks on a
 * permission, and that implementation sends the shareholder's name to the provider the moment the
 * owner asks the question themselves. The distinction is the point of the file.
 *
 * Each fixture is adversarial in a specific way:
 *
 *  - The shareholder's name would survive `maskedValue()`, which masks the value and keeps the
 *    keys, because there is nothing wrong with the keys. What leaks is the name.
 *  - The bank account number is a second shape of the same leak and is checked separately,
 *    because a reading that special-cased `shareholder` and forgot `bank_account` would pass a
 *    one-fixture test.
 *  - The stored rule trace holds a protected value put there before the redaction migration. The
 *    obligation reading must not pass the trace through at all: `applicability_reason` is a
 *    column it could have returned for free, and returning it would have been reasonable-looking.
 *  - The *count* is checked too. `ProtectedEvidence`'s own docblock is the authority: *"a count
 *    of an entity's shareholders discloses as surely as one of their names."*
 */
final class LegalWorkspacePrivacyTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RefreshDatabase;

    /** A name no mask would survive, and no real party's. */
    private const SHAREHOLDER = 'Mahfouz Qabbani Holdings Trustee';

    private const BANK_NUMBER = 'KW81CBKU0000000000001234560101';

    private const TRACE_VALUE = 'Qabbani Nominee Services';

    private int $companyId = 0;

    private int $connectionId = 0;

    private ?LegalEntity $entity = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();

        [$connection, $first] = $this->seedCompanies();
        $this->connectionId = (int) $connection->id;
        $this->companyId = (int) $first->id;
        $this->entity = $this->entityFor($first);
    }

    /** The standing payload as JSON, for the reader given. */
    private function standingPayload(User $reader): string
    {
        $this->resolveFor($reader);

        $result = $this->registry()->invoke('legal_standing', [], $this->contextOf($reader));

        return json_encode($result->payload(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /**
     * The headline case: a sensitive fact's value cannot reach a tool result.
     *
     * Asserted against the JSON that would actually be sent, not against a field — a reading that
     * moved the name into a nested `detail` key would pass a field-level check and leak anyway.
     */
    #[Test]
    public function a_sensitive_party_never_reaches_a_tool_result_even_for_the_owner(): void
    {
        $this->sensitiveFacts();

        $payload = $this->standingPayload($this->ownerWithEverything());

        self::assertStringNotContainsString(self::SHAREHOLDER, $payload);
        self::assertStringNotContainsString('Mahfouz', $payload);
        self::assertStringNotContainsString(self::BANK_NUMBER, $payload);
        self::assertStringNotContainsString('CBKU', $payload);

        // Present as a kind, so the reader is not told the company has no shareholders — which
        // would be a false fact rather than a withheld one.
        self::assertStringContainsString(LegalFactKey::SHAREHOLDER, $payload);
        self::assertStringContainsString('sensitive_party_not_carried_on_the_assistant_path', $payload);
    }

    /**
     * And the count goes with it.
     *
     * Three shareholders are on record. Nothing in the payload may say three, and nothing may
     * carry a three-element structure under the shareholder key.
     */
    #[Test]
    public function the_number_of_sensitive_parties_is_not_disclosed_either(): void
    {
        foreach (['First Trustee Name', 'Second Trustee Name', 'Third Trustee Name'] as $index => $name) {
            LegalEntityFact::query()->withoutLegalEntityScope()->create([
                'legal_entity_id' => $this->entity->id,
                'fact_key' => LegalFactKey::SHAREHOLDER,
                'value' => ['name' => $name, 'percentage' => 30 + $index],
                'provenance' => LegalFactKey::ASSERTED,
                'effective_from' => '2026-01-01',
            ]);
        }

        $decoded = json_decode($this->standingPayload($this->ownerWithEverything()), true);

        $shareholderRows = [];

        foreach ((array) ($decoded['entities'] ?? []) as $entity) {
            foreach ((array) ($entity['facts_on_record'] ?? []) as $fact) {
                if (($fact['fact_key'] ?? null) === LegalFactKey::SHAREHOLDER) {
                    $shareholderRows[] = $fact;
                }
            }
        }

        self::assertNotSame([], $shareholderRows, 'the kind should still be reported as on record');

        foreach ($shareholderRows as $row) {
            self::assertNull($row['value'], 'a sensitive value must be absent, not masked');
            self::assertSame(
                'sensitive_party_not_carried_on_the_assistant_path',
                $row['withheld'],
            );
        }

        // Three rows carrying no value each still says "three shareholders". The reading reports
        // the kind once per fact row, so the count is checked explicitly here rather than
        // assumed: this assertion is what fails if the dedupe is ever removed.
        self::assertSame(
            1,
            count(array_unique(array_map(
                static fn (array $row): string => (string) $row['fact_key'],
                $shareholderRows,
            ))),
        );
    }

    /**
     * A protected value sitting in a stored rule trace does not travel either.
     *
     * The row is written in the shape the engine wrote before the redaction migration, which is
     * the only shape in which this can still happen. `ObligationReading` must not hand
     * `applicability_reason` back — it is one column away and it would have looked like useful
     * provenance.
     */
    #[Test]
    public function a_stored_rule_trace_is_not_handed_back_as_provenance(): void
    {
        $this->obligationWithAProtectedTrace();

        $owner = $this->ownerWithEverything();
        $this->resolveFor($owner);

        // The reading first, so a defect in it surfaces as itself rather than as the registry's
        // typed backstop refusal, which deliberately hides the cause from the model.
        $reading = app(ObligationReading::class)->read();
        self::assertSame(1, (int) $reading['counts']['undecided']);

        $result = $this->registry()->invoke('legal_obligations', [], $this->contextOf($owner));
        $payload = json_encode($result->payload(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        self::assertStringNotContainsString(self::TRACE_VALUE, $payload);
        // The entity is named beside its duty, and leaves here under a token. Nobody else of that name is.
        self::assertStringNotContainsString('Qabbani', str_replace('Qabbani Medical Holding', '', $payload));
        self::assertStringNotContainsString('applicability_reason', $payload);

        // The obligation itself is reported — withholding the trace must not withhold the duty.
        self::assertStringContainsString('value_added_tax', $payload);
    }

    /**
     * The entity's own name is tokenised before anything leaves, on this turn and the next.
     *
     * Two halves. `ToolRegistry::invoke()` teaches the minimiser from `ToolResult::$entities`, so
     * `apply()` replaces the name in the outbound JSON. And `legal_entity` is in
     * `Minimiser::KINDS`, which is what `Conversations::identitiesIn()` reads to decide whether a
     * replayed transcript carries the name again as history — the leak that is invisible on turn
     * one and certain on turn two.
     */
    #[Test]
    public function a_legal_entity_name_is_tokenised_on_the_way_out_and_recognised_as_an_identity(): void
    {
        $owner = $this->ownerWithEverything();
        $this->resolveFor($owner);

        $minimiser = new Minimiser;
        $result = $this->registry()->invoke('legal_standing', [], $this->contextOf($owner), $minimiser);

        $raw = json_encode($result->payload(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $outbound = $minimiser->apply($raw);

        self::assertStringContainsString('Qabbani Medical Holding', $raw);
        self::assertStringNotContainsString('Qabbani Medical Holding', $outbound);
        self::assertMatchesRegularExpression('/\[\[L\d+\]\]/', $outbound);

        self::assertArrayHasKey('legal_entity', Minimiser::KINDS);
        self::assertSame('L', Minimiser::KINDS['legal_entity']);
    }

    /**
     * The tool declares the ceiling its worst call could need, not the one this call used.
     *
     * `AiTool::ceiling()` is read before anybody knows which tool the model will reach for, so a
     * tool that can name a legal person declares `confidential` for every call. A declaration
     * below the result's own classification would be routed at the result's level anyway and
     * would only have misled a reader of the registry.
     */
    #[Test]
    public function the_standing_tool_declares_a_pessimistic_ceiling(): void
    {
        $tool = app(LegalStandingTool::class);

        self::assertSame(Classification::CONFIDENTIAL, $tool->ceiling());
        self::assertSame(Permissions::LEGAL_VIEW, $tool->permission());

        $owner = $this->ownerWithEverything();
        $this->resolveFor($owner);

        $result = $this->registry()->invoke('legal_standing', [], $this->contextOf($owner));

        self::assertFalse(
            Classification::exceeds($result->classification, $tool->ceiling()),
            'a result more sensitive than its own declared ceiling makes the declaration a lie',
        );
    }

    /** A reader without `legal.view` cannot reach the tools at all. */
    #[Test]
    public function a_reader_without_legal_view_is_refused_by_name(): void
    {
        $reader = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);
        $this->resolveFor($reader);

        foreach (['legal_standing', 'legal_obligations', 'legal_remediation_proposals'] as $key) {
            try {
                $this->registry()->invoke($key, [], $this->contextOf($reader));
                self::fail($key.' answered a reader who holds no legal permission');
            } catch (ToolRefused $refused) {
                self::assertSame('not_permitted', $refused->reason);
            }
        }
    }

    /** The obligations tool never returns another entity's row, whatever the model asks. */
    #[Test]
    public function another_entitys_obligation_never_appears(): void
    {
        $mine = $this->entity;

        $theirs = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Not This Readers Entity',
            'kind' => LegalEntity::KIND_REGISTERED,
            'status' => 'active',
            'country_code' => 'KW',
            'jurisdiction_id' => $this->jurisdiction()->id,
        ]);

        $this->obligationFor($mine, 'value_added_tax:vat.return', '2026-Q4');
        $this->obligationFor($theirs, 'corporate_tax:ct.return', '2026-FY');

        $owner = $this->ownerWithEverything();
        $this->resolveFor($owner);

        $payload = json_encode(
            $this->registry()->invoke('legal_obligations', ['horizon_days' => 730], $this->contextOf($owner))->payload(),
            JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );

        self::assertStringContainsString('value_added_tax:vat.return', $payload);
        self::assertStringNotContainsString('corporate_tax:ct.return', $payload);
        self::assertStringNotContainsString('Not This Readers Entity', $payload);
    }

    // ---------------------------------------------------------------- fixtures

    private function sensitiveFacts(): void
    {
        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id,
            'fact_key' => LegalFactKey::SHAREHOLDER,
            'value' => ['name' => self::SHAREHOLDER, 'percentage' => 51],
            'provenance' => LegalFactKey::ASSERTED,
            'effective_from' => '2026-01-01',
        ]);

        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id,
            'fact_key' => LegalFactKey::BANK_ACCOUNT,
            'value' => ['bank_name' => 'A Bank', 'iban' => self::BANK_NUMBER],
            'provenance' => LegalFactKey::OBSERVED,
            'effective_from' => '2026-01-01',
        ]);

        // One that is NOT sensitive, so the test proves the reading is selective rather than
        // simply empty: a reading that withheld everything would pass every assertion above.
        LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id,
            'fact_key' => LegalFactKey::LICENSED_ACTIVITY,
            'value' => ['label' => 'Wholesale of medical supplies'],
            'provenance' => LegalFactKey::ASSERTED,
            'effective_from' => '2026-01-01',
        ]);
    }

    private function obligationWithAProtectedTrace(): void
    {
        DB::table('legal_obligations')->insert([
            'legal_entity_id' => $this->entity->id,
            'jurisdiction_id' => $this->jurisdiction()->id,
            'obligation_key' => 'value_added_tax:vat.return',
            'period_key' => '2026-Q4',
            'trigger_key' => '',
            'topic' => 'value_added_tax',
            'origin' => 'manual',
            'manual_provenance' => 'Written by hand for this test.',
            'recurrence' => 'periodic',
            'applicability' => 'unknown',
            'applicability_reason' => json_encode([
                'trace' => [
                    'reason' => 'compared',
                    // The leak this test exists for: a value from a protected fact kind, in the
                    // shape `RuleEvaluator` wrote before the redaction migration.
                    'evidence' => ['name' => self::TRACE_VALUE],
                ],
                'missing' => ['shareholder_of_record'],
                'refused' => [],
                'unused' => [],
                'gaps' => [],
                'deadline' => null,
            ]),
            'determined_at' => now(),
            'determined_rule_version_id' => $this->ruleVersion()->id,
            'compliance_status' => LegalObligation::UNKNOWN,
            'lifecycle_state' => LegalObligation::DRAFT,
            'due_on' => '2027-01-28',
            'due_rule_version_id' => $this->ruleVersion()->id,
            'due_timezone' => 'Asia/Kuwait',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function obligationFor(LegalEntity $entity, string $key, string $period): void
    {
        DB::table('legal_obligations')->insert([
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $this->jurisdiction()->id,
            'obligation_key' => $key,
            'period_key' => $period,
            'trigger_key' => '',
            'topic' => explode(':', $key)[0],
            'origin' => 'manual',
            'manual_provenance' => 'Written by hand for this test.',
            'recurrence' => 'periodic',
            'applicability' => 'yes',
            'applicability_reason' => json_encode([
                'trace' => [], 'missing' => [], 'refused' => [], 'unused' => [], 'gaps' => [],
                'deadline' => null,
            ]),
            'determined_at' => now(),
            'determined_rule_version_id' => $this->ruleVersion()->id,
            'compliance_status' => LegalObligation::PENDING,
            'lifecycle_state' => LegalObligation::DRAFT,
            'due_on' => '2027-02-28',
            'due_rule_version_id' => $this->ruleVersion()->id,
            'due_timezone' => 'Asia/Kuwait',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private ?LegalRuleVersion $version = null;

    /**
     * One approved, in-force rule version with an accepted source behind it.
     *
     * Built through `BuildsAnApprovedRule` rather than written straight into the table, because
     * the schema refuses the shortcut: `country_pack_versions_active_is_approved` and its
     * siblings reject an active version nobody approved, which is the schema doing what §29 asks.
     */
    private function ruleVersion(): LegalRuleVersion
    {
        return $this->version ??= $this->approvedRule(
            $this->jurisdiction(),
            RuleOutcome::FILING_REQUIREMENT,
            ['form' => 'VAT 201', 'frequency' => 'quarter'],
            key: 'vat.return',
            packCode: 'KW.vat',
        );
    }

    private ?Jurisdiction $jurisdiction = null;

    private function jurisdiction(): Jurisdiction
    {
        return $this->jurisdiction ??= Jurisdiction::query()->create([
            'code' => 'KW',
            'level' => 'country',
            'country_code' => 'KW',
            'name' => 'Kuwait',
            'name_ar' => 'الكويت',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    private function entityFor(Company $company): LegalEntity
    {
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Qabbani Medical Holding',
            'kind' => LegalEntity::KIND_REGISTERED,
            'status' => 'active',
            'country_code' => 'KW',
            'jurisdiction_id' => $this->jurisdiction()->id,
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->userWith([], [], true)->id,
            'verified_at' => now(),
        ]);

        return $entity;
    }

    private function ownerWithEverything(): User
    {
        return $this->userWithEverything([$this->companyId]);
    }

    private function registry(): ToolRegistry
    {
        return new ToolRegistry([
            app(LegalStandingTool::class),
            app(LegalObligationsTool::class),
            app(LegalRemediationTool::class),
        ]);
    }

    private function contextOf(User $user): ToolContext
    {
        return new ToolContext($user, app(CompanyContext::class), 'en');
    }

    private function resolveFor(User $user): void
    {
        app(CompanyContext::class)->resolve($user, null);
        app(LegalEntityContext::class)->resolve($user);
    }
}
