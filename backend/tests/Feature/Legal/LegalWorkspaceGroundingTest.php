<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Ai\Tools\Definitions\LegalObligationsTool;
use App\Domain\Ai\Tools\Definitions\LegalRemediationTool;
use App\Domain\Ai\Tools\Definitions\LegalStandingTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Workspace\GroundingGate;
use App\Domain\Legal\Workspace\LegalDisclosure;
use App\Domain\Legal\Workspace\StandingReading;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\TestCase;

/**
 * The refusal, which is the feature.
 *
 * *"Never fabricate legal obligations, regulations, deadlines, or financial figures."* The way
 * an AI legal workspace breaks that rule is not by lying — it is by answering. Asked whether a
 * licence is required in a country nobody has researched, a model holding a plausible memory of
 * the answer will give it, with a citation it composed, and the reader has no way to tell that
 * from an answer this platform could actually stand behind.
 *
 * So the decision is taken in PHP, from the rule version's recorded status and its citations,
 * before the question of what to say arises. These tests are about the four ways it says no and
 * the one way it says yes, and about the fact that `unknown` is never dressed as `compliant`.
 *
 * The gate's own limbs are tested directly, because they are pure and each is a different
 * failure a reader must be able to tell apart: no approved version at all, a version that is not
 * in force, a version in force citing nothing, and a version that is fine while this entity's own
 * evidence is not.
 */
final class LegalWorkspaceGroundingTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RefreshDatabase;

    private int $companyId = 0;

    private ?LegalEntity $entity = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();

        [, $first] = $this->seedCompanies();
        $this->companyId = (int) $first->id;
        $this->entity = $this->entityFor($first);
    }

    // ------------------------------------------------------------- the gate itself

    #[Test]
    public function no_rule_version_at_all_refuses_rather_than_answering(): void
    {
        $verdict = GroundingGate::decide(null, [], true);

        self::assertSame(GroundingGate::REFUSED, $verdict['state']);
        self::assertSame(GroundingGate::NO_RULE_VERSION, $verdict['reason']);
        self::assertFalse(GroundingGate::permitsDefiniteClaim($verdict));
        self::assertNotSame('', $verdict['said']['ar'], 'a refusal must be sayable in Arabic too');
    }

    /**
     * `LegalRuleVersion::READABLE` includes `superseded`, because the registry serves a past
     * version so a past period can be answered on the law that governed it. A claim about today
     * made on law that has been replaced is the "outdated law" failure mode, so a caller that does
     * not say whether the version governs gets `active` and nothing else.
     */
    #[Test]
    public function a_version_that_is_not_in_force_refuses_by_its_own_status(): void
    {
        foreach ([LegalRuleVersion::DRAFT, LegalRuleVersion::REVIEWED, LegalRuleVersion::SUPERSEDED] as $status) {
            $version = new LegalRuleVersion;
            $version->id = 7;
            $version->status = $status;

            $verdict = GroundingGate::decide($version, [11], true);

            self::assertSame(GroundingGate::REFUSED, $verdict['state'], $status.' should refuse');
            self::assertSame(GroundingGate::NOT_IN_FORCE, $verdict['reason']);
            self::assertStringContainsString($status, $verdict['said']['en']);
        }
    }

    /**
     * What the rules say about the date outranks the word the registry keeps.
     *
     * A version whose replacement is approved for January is `superseded` in December and still the
     * law; the replacement is `active` and is not yet. Refusing the first is an assistant that will
     * not cite the law in force, and passing the second is one that cites next year's.
     */
    #[Test]
    public function the_law_on_the_date_decides_and_not_the_status(): void
    {
        $version = new LegalRuleVersion;
        $version->id = 7;
        $version->status = LegalRuleVersion::SUPERSEDED;

        self::assertSame(GroundingGate::GROUNDED, GroundingGate::decide($version, [11], true, governs: true)['state']);
        self::assertSame(GroundingGate::NOT_IN_FORCE, GroundingGate::decide($version, [11], true, governs: false)['reason']);

        $version->status = LegalRuleVersion::ACTIVE;
        $early = GroundingGate::decide($version, [11], true, governs: false);

        self::assertSame(GroundingGate::REFUSED, $early['state']);
        self::assertSame(GroundingGate::NOT_IN_FORCE, $early['reason']);
        self::assertStringContainsString('approved and does not apply on this date', $early['said']['en']);
        self::assertStringContainsString('معتمدة ولا تسري في هذا التاريخ', $early['said']['ar']);
    }

    /** A rule in force with nothing cited behind it is the hallucinated-citation case. */
    #[Test]
    public function a_rule_in_force_citing_no_source_refuses(): void
    {
        $version = new LegalRuleVersion;
        $version->id = 9;
        $version->status = LegalRuleVersion::ACTIVE;

        $verdict = GroundingGate::decide($version, [], true);

        self::assertSame(GroundingGate::REFUSED, $verdict['state']);
        self::assertSame(GroundingGate::NO_CITED_SOURCE, $verdict['reason']);
    }

    /**
     * Settled law and unsettled evidence is `uncertain`, and `uncertain` is not a soft yes.
     *
     * This is the case §35's *unknown is not compliant* is about: a reader must be able to tell
     * "you do not owe this" from "we cannot see whether you owe this", and only one of those two
     * sentences may be written from this verdict.
     */
    #[Test]
    public function settled_law_with_incomplete_evidence_is_uncertain_and_not_grounded(): void
    {
        $version = new LegalRuleVersion;
        $version->id = 12;
        $version->status = LegalRuleVersion::ACTIVE;

        $verdict = GroundingGate::decide($version, [3], false);

        self::assertSame(GroundingGate::UNCERTAIN, $verdict['state']);
        self::assertSame(GroundingGate::EVIDENCE_INCOMPLETE, $verdict['reason']);
        self::assertFalse(
            GroundingGate::permitsDefiniteClaim($verdict),
            'uncertain must not permit a definite claim — that is the whole distinction',
        );
    }

    #[Test]
    public function everything_in_place_is_the_only_state_that_permits_a_definite_claim(): void
    {
        $version = new LegalRuleVersion;
        $version->id = 15;
        $version->status = LegalRuleVersion::ACTIVE;

        $verdict = GroundingGate::decide($version, [4], true);

        self::assertSame(GroundingGate::GROUNDED, $verdict['state']);
        self::assertTrue(GroundingGate::permitsDefiniteClaim($verdict));
    }

    /**
     * The order of the four checks is itself a decision.
     *
     * A draft version with no citations is reported as not in force, not as uncitable: that is
     * the fact the curator has to fix first, and the other message would send them to the wrong
     * screen. Fixing a citation on a draft nobody approved changes nothing.
     */
    #[Test]
    public function the_widest_failure_is_the_one_reported(): void
    {
        $version = new LegalRuleVersion;
        $version->id = 21;
        $version->status = LegalRuleVersion::DRAFT;

        self::assertSame(
            GroundingGate::NOT_IN_FORCE,
            GroundingGate::decide($version, [], false)['reason'],
        );
    }

    // ------------------------------------------------------------- through the tool

    /**
     * A jurisdiction nobody has researched is answered as unknown, with the answer refused.
     *
     * The adversarial part is the emptiness. The entity has no lapsed registration and no overdue
     * obligation, so a naive reading finds nothing wrong and would report the company as in
     * order. There is no approved rule pack for its jurisdiction, so "nothing wrong" is a
     * statement about this platform's research and not about the company.
     */
    #[Test]
    public function an_unresearched_jurisdiction_is_unknown_and_never_clear(): void
    {
        $owner = $this->owner();
        $this->resolveFor($owner);

        $payload = $this->registry()->invoke('legal_standing', [], $this->contextOf($owner))->payload();

        self::assertSame(StandingReading::UNKNOWN, $payload['verdict']);
        self::assertSame('no_legal_coverage', $payload['verdict_reason']);
        self::assertSame(GroundingGate::REFUSED, $payload['grounding']['state']);
        self::assertSame(GroundingGate::NO_RULE_VERSION, $payload['grounding']['reason']);
        self::assertNotSame([], $payload['coverage_unknown']);

        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('"verdict":"compliant"', $json);
        self::assertStringNotContainsString('no_open_items_on_record', $json);
    }

    /** With an approved pack and nothing open, the strongest verdict available is still not "compliant". */
    #[Test]
    public function the_strongest_verdict_the_reading_can_reach_is_no_open_items(): void
    {
        $this->approvedRule(
            $this->jurisdiction(),
            RuleOutcome::FILING_REQUIREMENT,
            ['form' => 'VAT 201', 'frequency' => 'quarter'],
            key: 'vat.return',
            packCode: 'KW.vat',
        );

        $owner = $this->owner();
        $this->resolveFor($owner);

        $payload = $this->registry()->invoke('legal_standing', [], $this->contextOf($owner))->payload();

        self::assertSame(StandingReading::NO_OPEN_ITEMS, $payload['verdict']);
        self::assertNotContains('compliant', StandingReading::VERDICTS);
        self::assertSame([], $payload['coverage_unknown']);
    }

    /**
     * An obligation that could not be evaluated makes the obligations answer uncertain, and is
     * counted where the reader can see it.
     */
    #[Test]
    public function an_obligation_that_could_not_be_evaluated_is_counted_and_not_dropped(): void
    {
        $version = $this->approvedRule(
            $this->jurisdiction(),
            RuleOutcome::FILING_REQUIREMENT,
            ['form' => 'VAT 201', 'frequency' => 'quarter'],
            key: 'vat.return',
            packCode: 'KW.vat',
        );

        $this->obligation($version, LegalObligation::PENDING, 'yes', '2027-03-31');
        $this->obligation($version, LegalObligation::UNKNOWN, 'unknown', '2027-03-31');

        $owner = $this->owner();
        $this->resolveFor($owner);

        $payload = $this->registry()->invoke('legal_obligations', ['horizon_days' => 730], $this->contextOf($owner))->payload();

        self::assertSame(1, $payload['totals']['undecided']);
        self::assertSame(GroundingGate::UNCERTAIN, $payload['grounding']['state']);
        self::assertSame(GroundingGate::EVIDENCE_INCOMPLETE, $payload['grounding']['reason']);

        // The undecided row is in the payload by name, not merely in a count: a model given only
        // a number has nothing to say about which duty is unknown.
        $keys = array_column($payload['findings']['could_not_be_evaluated'], 'obligation_key');
        self::assertSame(['value_added_tax:vat.return'], array_values(array_unique($keys)));
    }

    // ------------------------------------------------------------- the envelope

    /** All seven fields, populated by the application, on a real answer. */
    #[Test]
    public function the_disclosure_envelope_carries_all_seven_fields(): void
    {
        $owner = $this->owner();
        $this->resolveFor($owner);

        $payload = $this->registry()->invoke('legal_standing', [], $this->contextOf($owner))->payload();

        foreach (LegalDisclosure::FIELDS as $field) {
            self::assertArrayHasKey($field, $payload['disclosure']);
        }

        self::assertArrayHasKey('complete', $payload['disclosure']);
        self::assertArrayHasKey('incomplete', $payload['disclosure']);

        // Unresearched jurisdiction: the source version could not be established, so the envelope
        // says it is incomplete rather than presenting the remaining six as the whole story.
        self::assertFalse($payload['disclosure']['complete']);
        self::assertContains('source_version', $payload['disclosure']['incomplete']);
        self::assertNotNull($payload['disclosure']['missing_prerequisite']);
    }

    /** An envelope for an answer that could not be grounded names what was missing. */
    #[Test]
    public function a_blocked_envelope_explains_itself_rather_than_being_empty(): void
    {
        $blocked = LegalDisclosure::blocked(['en' => 'No approved pack.', 'ar' => 'لا حزمة معتمدة.']);

        self::assertFalse($blocked->complete());
        self::assertSame('No approved pack.', $blocked->missingPrerequisite['en']);
        self::assertNotNull($blocked->uncertainty);
        self::assertSame([], $blocked->evidence);
    }

    /**
     * The standing statement reaches the reader on every legal answer, in both languages.
     *
     * It travels as `ToolResult::$note`, which is the fact rendered verbatim to the reader —
     * never as `$direction`, which is the imperative written to the model. A disclaimer put in
     * the direction would be addressed to the wrong party and would never reach the reader.
     */
    #[Test]
    public function every_legal_answer_carries_the_bilingual_standing_statement(): void
    {
        $owner = $this->owner();
        $this->resolveFor($owner);

        foreach (['legal_standing', 'legal_obligations', 'legal_remediation_proposals'] as $key) {
            $result = $this->registry()->invoke($key, [], $this->contextOf($owner));

            self::assertSame(LegalDisclosure::STATEMENT_EN, $result->note['en'], $key);
            self::assertSame(LegalDisclosure::STATEMENT_AR, $result->note['ar'], $key);
            self::assertNotSame($result->note['en'], $result->direction, $key);
            self::assertSame(
                ['en' => LegalDisclosure::STATEMENT_EN, 'ar' => LegalDisclosure::STATEMENT_AR],
                $result->data['disclosure']['statement'],
                $key,
            );
        }
    }

    // ------------------------------------------------------------- proposals only

    /**
     * A remediation answer proposes and never acts, and each row names the authority that must
     * decide it.
     */
    #[Test]
    public function every_remediation_row_is_a_proposal_naming_its_approving_permission(): void
    {
        $owner = $this->owner();
        $this->resolveFor($owner);

        $payload = $this->registry()->invoke('legal_remediation_proposals', [], $this->contextOf($owner))->payload();

        self::assertFalse($payload['executed']);
        self::assertSame(3, $payload['autonomy_level']);
        self::assertNotSame([], $payload['findings'], 'the unresearched jurisdiction should produce one proposal');

        foreach ($payload['findings'] as $proposal) {
            self::assertTrue($proposal['is_proposal_only']);
            self::assertFalse($proposal['scheduled']);
            self::assertFalse($proposal['submitted']);
            self::assertStringStartsWith('legal.', (string) $proposal['approving_permission']);
            self::assertNotSame([], $proposal['evidence_that_would_close_it']);
        }
    }

    // ---------------------------------------------------------------- fixtures

    private function obligation(
        LegalRuleVersion $version,
        string $status,
        string $applicability,
        string $dueOn,
    ): void {
        static $n = 0;
        $n++;

        DB::table('legal_obligations')->insert([
            'legal_entity_id' => $this->entity->id,
            'jurisdiction_id' => $this->jurisdiction()->id,
            'obligation_key' => 'value_added_tax:vat.return',
            'period_key' => '2027-Q'.$n,
            'trigger_key' => '',
            'topic' => 'value_added_tax',
            'origin' => 'manual',
            'manual_provenance' => 'Written by hand for this test.',
            'recurrence' => 'periodic',
            'applicability' => $applicability,
            'applicability_reason' => json_encode([
                'trace' => [], 'missing' => [], 'refused' => [], 'unused' => [], 'gaps' => [],
                'deadline' => null,
            ]),
            'determined_at' => now(),
            'determined_rule_version_id' => $version->id,
            'compliance_status' => $status,
            'lifecycle_state' => LegalObligation::DRAFT,
            'due_on' => $dueOn,
            'due_rule_version_id' => $version->id,
            'due_timezone' => 'Asia/Kuwait',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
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
            'name' => 'Northline Trading Company',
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

    private function owner(): User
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
