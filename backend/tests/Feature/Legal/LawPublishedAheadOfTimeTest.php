<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Ai\Tools\Definitions\LegalLawTool;
use App\Domain\Ai\Tools\Definitions\LegalObligationsTool;
use App\Domain\Ai\Tools\Definitions\LegalStandingTool;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\ThresholdPosition;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Workspace\GroundingGate;
use App\Domain\Legal\Workspace\StandingReading;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\NothingSoldBefore;
use Tests\Support\SupersedesAnApprovedRule;
use Tests\TestCase;

/**
 * A pack approved in December for January, read in December by everything that reads the law.
 *
 * Approving a successor marks what it replaces `superseded` on the spot, and what replaces it
 * `active`, months before either word describes what applies. Every reader that asked for `active`
 * went quiet on the day next year's pack was published: the filing stopped being owed, its deadline
 * disappeared, the registration limit was gone, and the assistant refused to cite the rule in force.
 * Nothing anywhere said why, because to each of them there was simply no rule.
 *
 * So each reader is asked twice here, on the last day of the old pack and the first of the new.
 *
 * The other half is the opposite defect: two versions that both claim a date. There is no answer to
 * give, and leaving the rule out in silence is an answer.
 */
final class LawPublishedAheadOfTimeTest extends TestCase
{
    use RefreshDatabase, SupersedesAnApprovedRule;

    private const TODAY = '2026-12-22';

    private Jurisdiction $jurisdiction;

    private LegalEntity $entity;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(self::TODAY.' 09:00:00');
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $this->companyId = (int) $company->id;

        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
            'timezone' => 'Asia/Dubai',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);

        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Ahead of Time Fixture FZ-LLC',
            'kind' => LegalEntity::KIND_REGISTERED,
            'status' => 'active',
            'country_code' => 'AE',
            'jurisdiction_id' => $this->jurisdiction->id,
            'functional_currency' => 'KWD',
        ]);
        $this->entity = $entity;

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->userWithEverything()->id,
            'verified_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);
    }

    // ── Published early ───────────────────────────────────────────────────────────────

    /**
     * The return is owed under this year's rule and dated by this year's rule, in December, with
     * both of them superseded. From January the new ones decide both.
     */
    #[Test]
    public function the_filing_and_its_deadline_stay_with_the_rules_that_govern_the_date(): void
    {
        [$filing, $due] = $this->thisYearsPack();
        [$nextFiling, $nextDue] = $this->nextYearsPack($filing, $due);

        self::assertSame(LegalRuleVersion::SUPERSEDED, $filing->fresh()?->status);
        self::assertSame(LegalRuleVersion::SUPERSEDED, $due->fresh()?->status);

        $summary = $this->evaluateOn(self::TODAY);

        self::assertSame([], $summary['declined']);
        self::assertSame(1, $summary['recorded']);

        $december = $this->obligations()->sole();
        self::assertSame('2026-Q4', $december->period_key);
        self::assertSame((int) $filing->id, (int) $december->determined_rule_version_id);
        self::assertSame((int) $due->id, (int) $december->due_rule_version_id);
        self::assertSame('2027-01-28', $december->due_on?->toDateString());

        $this->travelTo('2027-01-04 09:00:00');
        $this->evaluateOn('2027-01-04');

        $january = $this->obligations()->firstWhere('period_key', '2027-Q1');
        self::assertInstanceOf(LegalObligation::class, $january);
        self::assertSame((int) $nextFiling->id, (int) $january->determined_rule_version_id);
        self::assertSame((int) $nextDue->id, (int) $january->due_rule_version_id);
        self::assertSame('2027-04-15', $january->due_on?->toDateString());
    }

    /** The limit is 375,000 until the last day of the year and 500,000 from the next morning. */
    #[Test]
    public function a_registration_limit_holds_until_the_day_it_changes(): void
    {
        $now = $this->limit('375000');
        $next = $this->supersedeApprovedRule($now, self::limitOf('500000'), effectiveFrom: '2027-01-01');

        self::assertSame([['375000', (int) $now->id, '2026.01']], $this->limitsOn('2026-12-31'));
        self::assertSame([['500000', (int) $next->id, '2026.12']], $this->limitsOn('2027-01-01'));
    }

    /**
     * A version replaced from January has no end written on it. Told by its own dates, this year's
     * limit would read as the limit from then on, on the last day it is the law.
     */
    #[Test]
    public function the_law_is_told_with_the_day_it_ends(): void
    {
        $now = $this->limit('375000');
        $this->supersedeApprovedRule($now, self::limitOf('500000'), effectiveFrom: '2027-01-01');
        self::assertNull($now->fresh()?->effective_to);

        foreach ([
            ['2026-12-31', '2026-01-01 – 2026-12-31', '2026-12-31'],
            ['2027-01-01', '2027-01-01 onwards', null],
        ] as [$day, $inForce, $until]) {
            $law = $this->asked('legal_law', ['place' => 'AE', 'as_of' => $day]);

            self::assertSame($inForce, $law['rows'][0]['group']['in_force']);
            self::assertSame($until, $law['findings']['the_law'][0]['in_force_to']);
            self::assertSame($until, $law['disclosure']['source_version']['in_force_to']);
        }
    }

    /**
     * The jurisdiction is researched and the duty is open, whatever the registry calls the version
     * behind it. The two answers this replaced were "no legal coverage" and "recorded as superseded
     * rather than in force", and an assistant that gives either has told the owner nobody knows the
     * law here.
     */
    #[Test]
    public function the_assistant_goes_on_standing_on_the_rule_in_force(): void
    {
        [$filing, $due] = $this->thisYearsPack();
        $this->nextYearsPack($filing, $due);
        $this->evaluateOn(self::TODAY);

        $standing = $this->asked('legal_standing');

        self::assertSame([], $standing['coverage_unknown']);
        self::assertNotSame(StandingReading::UNKNOWN, $standing['verdict']);
        self::assertNotSame(GroundingGate::NOT_IN_FORCE, $standing['grounding']['reason']);

        $obligations = $this->asked('legal_obligations', ['horizon_days' => 90]);

        self::assertNotSame(GroundingGate::REFUSED, $obligations['grounding']['state']);
        self::assertSame('in_force', $obligations['disclosure']['source_version']['status']);
        self::assertSame((int) $filing->id, $obligations['disclosure']['source_version']['version_id']);
        self::assertSame('in_force', $obligations['findings']['upcoming'][0]['rule_version']['status']);
    }

    /** Asked in January about a duty still resting on the rule that has gone. */
    #[Test]
    public function a_claim_resting_on_the_version_that_has_gone_is_refused(): void
    {
        [$filing, $due] = $this->thisYearsPack();
        $this->nextYearsPack($filing, $due);
        $this->evaluateOn(self::TODAY);

        $this->travelTo('2027-01-04 09:00:00');
        $obligations = $this->asked('legal_obligations', ['horizon_days' => 90]);

        self::assertSame(GroundingGate::REFUSED, $obligations['grounding']['state']);
        self::assertSame(GroundingGate::NOT_IN_FORCE, $obligations['grounding']['reason']);
        self::assertSame(LegalRuleVersion::SUPERSEDED, $obligations['disclosure']['source_version']['status']);
        self::assertSame(LegalRuleVersion::SUPERSEDED, $obligations['findings']['upcoming'][0]['rule_version']['status']);
    }

    /**
     * A pack withdrawn with nothing behind it leaves the jurisdiction unresearched from that day.
     * Not covered is an answer a person can act on; an empty list of duties is not.
     */
    #[Test]
    public function a_withdrawn_pack_leaves_the_jurisdiction_uncovered(): void
    {
        [$filing] = $this->thisYearsPack();

        /** @var CountryPackVersion $published */
        $published = CountryPackVersion::query()->findOrFail($filing->country_pack_version_id);
        app(CountryPackRegistry::class)->withdrawVersion($published, $this->ruleCurator(), 'Recorded against the wrong decree.');

        self::assertSame(0, $this->evaluateOn(self::TODAY)['considered']);

        $standing = $this->asked('legal_standing');

        self::assertSame(StandingReading::UNKNOWN, $standing['verdict']);
        self::assertNotSame([], $standing['coverage_unknown']);
    }

    // ── Claimed twice ─────────────────────────────────────────────────────────────────

    #[Test]
    public function a_filing_rule_two_versions_of_which_claim_today_is_declined_by_name(): void
    {
        [$filing] = $this->thisYearsPack();
        $this->contestedBy($filing, ['form' => 'VAT-201', 'frequency' => 'month', 'dated_by' => 'vat.return.due']);

        $summary = $this->evaluateOn(self::TODAY);

        self::assertSame([[
            'rule' => 'vat.return',
            'jurisdiction_id' => (int) $this->jurisdiction->id,
            'reason' => 'two_versions_of_the_rule_claim_the_date',
        ]], $summary['declined']);
        self::assertFalse($summary['complete'], 'a walk that left a rule out is not the whole of it');
        self::assertCount(0, $this->obligations());
    }

    #[Test]
    public function a_dating_rule_two_versions_of_which_claim_today_dates_nothing_and_says_why(): void
    {
        [$filing, $due] = $this->thisYearsPack();
        $this->contestedBy($due, ['anchor' => 'period_end', 'offset_days' => 15], publish: false);

        // Carried over unchanged, or the pack version replacing its own would have dropped it.
        $this->supersedeApprovedRule($filing, (array) $filing->outcome, ruleVersionLabel: '2026.12.2', effectiveFrom: '2026-01-01');

        $this->evaluateOn(self::TODAY);
        $obligation = $this->obligations()->sole();

        self::assertNull($obligation->due_on);
        self::assertNull($obligation->due_rule_version_id);
        self::assertSame(
            'two_versions_of_the_dating_rule_claim_the_date',
            $obligation->applicability_reason['deadline'] ?? null,
        );
    }

    /** "No approved rule states a limit" would be false: two do. */
    #[Test]
    public function a_registration_limit_two_versions_disagree_about_is_named_and_not_missing(): void
    {
        $this->contestedBy($this->limit('375000'), self::limitOf('500000'));

        $position = (new ThresholdPosition)->for($this->entity, CarbonImmutable::parse(self::TODAY));

        self::assertSame([], $position['thresholds']);
        self::assertSame(['vat.registration'], array_column($position['rules_ambiguous'], 'rule_key'));
        self::assertStringContainsString('Two approved versions of '.$this->ruleNamed('vat.registration').' claim the same dates', (string) $position['problem']);
        self::assertStringContainsString($this->ruleNamed('vat.registration', 'ar'), (string) $position['problem_ar']);
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    /**
     * A quarterly return due 28 days after the quarter.
     *
     * @return array{0: LegalRuleVersion, 1: LegalRuleVersion} the filing rule and the one that dates it
     */
    private function thisYearsPack(): array
    {
        $due = $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::DUE_DATE,
            ['anchor' => 'period_end', 'offset_days' => 28],
            key: 'vat.return.due',
            packCode: 'AE.vat',
            publish: false,
        );
        $filing = $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::FILING_REQUIREMENT,
            ['form' => 'VAT-201', 'frequency' => 'quarter', 'dated_by' => 'vat.return.due'],
            key: 'vat.return',
            packCode: 'AE.vat',
        );

        return [$filing, $due];
    }

    /**
     * The same return, due 15 days after the quarter from the first of January.
     *
     * @return array{0: LegalRuleVersion, 1: LegalRuleVersion}
     */
    private function nextYearsPack(LegalRuleVersion $filing, LegalRuleVersion $due): array
    {
        $nextDue = $this->supersedeApprovedRule(
            $due,
            ['anchor' => 'period_end', 'offset_days' => 15],
            effectiveFrom: '2027-01-01',
            publish: false,
        );
        $nextFiling = $this->supersedeApprovedRule(
            $filing,
            ['form' => 'VAT-201', 'frequency' => 'quarter', 'dated_by' => 'vat.return.due'],
            ruleVersionLabel: '2026.12.2',
            effectiveFrom: '2027-01-01',
        );

        return [$nextFiling, $nextDue];
    }

    private function limit(string $amount): LegalRuleVersion
    {
        return $this->approvedRule(
            $this->jurisdiction,
            RuleOutcome::REGISTRATION_THRESHOLD,
            self::limitOf($amount),
            key: 'vat.registration',
            packCode: 'AE.vat',
        );
    }

    /** @return array<string, string> */
    private static function limitOf(string $amount): array
    {
        return [
            'amount' => $amount,
            'unit' => 'currency:KWD',
            'measured_over' => 'rolling_12_months',
            'measures' => DerivedFigure::TURNOVER,
        ];
    }

    /** @return list<array{0: string, 1: int, 2: string}> */
    private function limitsOn(string $date): array
    {
        $position = (new ThresholdPosition)->for($this->entity, CarbonImmutable::parse($date));

        return array_map(
            static fn (array $row): array => [$row['amount'], $row['rule_version_id'], $row['pack_version']],
            $position['thresholds'],
        );
    }

    /** @return array<string, mixed> */
    private function evaluateOn(string $date): array
    {
        app(LegalEntityContext::class)->resolve($this->userWithEverything([$this->companyId]));

        return app(ObligationEngine::class)->evaluateEntity($this->entity, CarbonImmutable::parse($date));
    }

    /** @return Collection<int, LegalObligation> */
    private function obligations(): Collection
    {
        return LegalObligation::query()->withoutLegalEntityScope()
            ->where('legal_entity_id', $this->entity->id)->orderBy('id')->get();
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function asked(string $tool, array $arguments = []): array
    {
        $owner = $this->userWithEverything([$this->companyId]);
        app(CompanyContext::class)->resolve($owner, null);
        app(LegalEntityContext::class)->resolve($owner);

        $registry = new ToolRegistry([app(LegalStandingTool::class), app(LegalObligationsTool::class), app(LegalLawTool::class)]);

        return $registry->invoke($tool, $arguments, new ToolContext($owner, app(CompanyContext::class), 'en'))->payload();
    }
}
