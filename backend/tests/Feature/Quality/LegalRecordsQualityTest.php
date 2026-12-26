<?php

declare(strict_types=1);

namespace Tests\Feature\Quality;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Legal\Capabilities\CapabilitySwitches;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Quality\Checks\LegalEvidenceCoverage;
use App\Domain\Quality\Checks\LegalRecordsReady;
use App\Domain\Quality\Checks\LegalSourceCoverage;
use App\Domain\Quality\Finding;
use App\Domain\Quality\LegalReadiness;
use App\Domain\Quality\QualityCheck;
use App\Domain\Quality\QualityScope;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\LinksALegalEntity;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/**
 * What the legal records lack, on the one page that says how good the data is.
 *
 * Three things could go wrong here. A gap could be told to somebody the legal records are closed to,
 * or about a company they were not given. It could be worded as a breach. And a gap could be missing
 * from the page without a word, which a reader would take for a clean record.
 */
final class LegalRecordsQualityTest extends TestCase
{
    use BuildsAnApprovedRule, LinksALegalEntity, RefreshDatabase, WritesDatedLegalRecords;

    private Company $first;

    private Company $second;

    private Jurisdiction $covered;

    private Jurisdiction $bare;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-22 09:00:00');
        $this->seedPermissions();
        [, $this->first, $this->second] = $this->seedCompanies();
        [$this->covered, $this->bare] = array_map(static fn (string $code): Jurisdiction => Jurisdiction::query()->create([
            'code' => $code, 'level' => 'country', 'country_code' => $code,
            'name' => 'Place '.$code, 'name_ar' => 'مكان '.$code, 'timezone' => 'Asia/Kuwait',
        ]), ['ZZ', 'QM']);
    }

    #[Test]
    public function a_duty_past_its_day_with_no_evidence_is_a_warning_that_opens_the_duties(): void
    {
        $entity = $this->entityAt($this->first, $this->covered);
        $rule = $this->approvedRule($this->covered, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent']);
        // One past its day, one whose day is still to come, and one nobody could decide.
        $this->duty($entity, $this->covered, $rule, '2026-12-10');
        $this->duty($entity, $this->covered, $rule, '2026-12-31');
        $this->duty($entity, $this->covered, null, null, ['applicability' => 'unknown', 'compliance_status' => LegalObligation::UNKNOWN]);

        [$late, $undecided] = $this->found(new LegalEvidenceCoverage, $this->reader([$this->first]), [$this->first]);

        self::assertSame(Finding::WARNING, $late->state, 'a duty nobody has shown to be met is not a confirmed breach');
        self::assertSame(['duties' => 3, 'past_their_day' => 1, 'could_not_be_decided' => 1], $late->evidence);
        self::assertStringStartsWith((string) $entity->name, $late->title['en']);
        self::assertStringStartsWith((string) $entity->name_ar, $late->title['ar']);
        self::assertSame('/legal/status?due=overdue&entity='.$entity->id, $late->link);
        self::assertSame([Finding::UNKNOWN, '/legal/status?status=unknown&entity='.$entity->id], [$undecided->state, $undecided->link]);
    }

    #[Test]
    public function no_duty_on_record_is_not_a_clean_record(): void
    {
        $this->entityAt($this->first, $this->covered);

        $found = $this->found(new LegalEvidenceCoverage, $this->reader([$this->first]), [$this->first]);

        self::assertSame([Finding::UNKNOWN], array_column($found, 'state'));
    }

    #[Test]
    public function a_place_without_approved_rules_is_named_and_one_with_them_is_not(): void
    {
        $without = $this->entityAt($this->first, $this->bare);
        $this->entityAt($this->second, $this->covered);
        $this->approvedRule($this->covered, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent']);

        $found = $this->found(new LegalSourceCoverage, $this->reader([$this->first, $this->second]), [$this->first, $this->second]);
        $gaps = array_values(array_filter($found, static fn (Finding $one): bool => $one->state === Finding::WARNING));

        self::assertCount(1, $gaps);
        self::assertSame(['places' => 1, 'places_without_rules' => 1], $gaps[0]->evidence);
        self::assertStringContainsString('Place QM', $gaps[0]->detail['en']);
        self::assertStringContainsString('مكان QM', $gaps[0]->detail['ar']);
        self::assertStringEndsWith('entity='.$without->id, (string) $gaps[0]->link);
    }

    #[Test]
    public function what_a_company_s_own_record_lacks_is_counted_and_named(): void
    {
        $entity = $this->entityAt($this->first, $this->covered);

        [$details] = $this->found(new LegalRecordsReady, $this->reader([$this->first]), [$this->first]);

        self::assertSame(Finding::WARNING, $details->state);
        self::assertGreaterThan(0, $details->evidence['details_missing']);
        self::assertGreaterThanOrEqual($details->evidence['details_missing'], $details->evidence['details_asked']);
        self::assertStringContainsString((string) $details->evidence['details_missing'], $details->title['en']);
        self::assertStringEndsWith('entity='.$entity->id, (string) $details->link);
    }

    #[Test]
    public function a_company_the_reader_was_not_given_is_in_none_of_it(): void
    {
        $this->entityAt($this->first, $this->bare);
        $other = $this->entityAt($this->second, $this->bare);
        $reader = $this->reader([$this->first]);

        foreach ([new LegalEvidenceCoverage, new LegalSourceCoverage, new LegalRecordsReady] as $check) {
            foreach ($this->found($check, $reader, [$this->first]) as $finding) {
                self::assertStringNotContainsString((string) $other->name, json_encode($finding, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            }
        }
    }

    #[Test]
    public function a_reader_without_the_legal_permission_is_told_nothing_of_it(): void
    {
        $this->entityAt($this->first, $this->bare);
        $may = $this->reader([$this->first]);
        $mayNot = $this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH], [(int) $this->first->id]);

        $legal = fn (User $user): array => array_values(array_filter(
            array_merge(...array_values(array_intersect_key(
                $this->actingAs($user)->getJson('/api/v1/admin/data-quality')->assertOk()->json('data'),
                array_flip(['confirmed', 'warnings', 'unknowns', 'healthy']),
            ))),
            static fn (array $row): bool => str_starts_with($row['check'], 'legal_'),
        ));

        self::assertNotSame([], $legal($may));
        self::assertSame([], $legal($mayNot));
    }

    #[Test]
    public function the_assistant_s_tool_for_imported_data_says_nothing_of_the_legal_records(): void
    {
        $this->entityAt($this->first, $this->bare);
        $reader = $this->reader([$this->first]);

        $told = app(ToolRegistry::class)->invoke('data_quality', [], new ToolContext(
            $reader, app(CompanyContext::class)->resolve($reader), 'en', 'KWD',
        ));

        self::assertStringNotContainsString('legal_', json_encode($told->data, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function an_answer_kept_in_the_cache_goes_when_a_legal_record_changes(): void
    {
        $entity = $this->entityAt($this->first, $this->covered);
        $this->inScope($this->reader([$this->first]), [$this->first]);
        $before = app(LegalReadiness::class)->fingerprint();

        // An employee of its AI office leaves an entry with every step, and changes no record with it.
        AuditLog::query()->create([
            'action' => 'workforce.order.given', 'legal_entity_id' => $entity->id, 'created_at' => now(),
        ]);

        self::assertSame($before, app(LegalReadiness::class)->fingerprint());

        AuditLog::query()->create([
            'action' => 'legal.fixture.written', 'legal_entity_id' => $entity->id, 'created_at' => now(),
        ]);

        self::assertNotSame($before, app(LegalReadiness::class)->fingerprint());
    }

    /** Neither names a company on the trail, and both decide what a company's tax is compared with. */
    #[Test]
    public function it_goes_as_well_when_a_rule_is_approved_or_a_part_is_turned_off_for_everybody(): void
    {
        $this->entityAt($this->first, $this->covered);
        $owner = $this->userWith([], [], true);
        $this->inScope($owner, [$this->first]);
        $before = app(LegalReadiness::class)->fingerprint();

        $this->approvedRule($this->covered, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent']);
        $this->inScope($owner, [$this->first]);
        $ruled = app(LegalReadiness::class)->fingerprint();
        self::assertNotSame($before, $ruled);

        self::assertSame([], app(CapabilitySwitches::class)->decide('taxPosition', false, $owner));
        self::assertNotSame($ruled, app(LegalReadiness::class)->fingerprint());
    }

    #[Test]
    public function the_permission_this_module_cannot_import_is_the_legal_centre_s_own(): void
    {
        self::assertSame(Permissions::LEGAL_VIEW, LegalReadiness::PERMISSION);
    }

    private function entityAt(Company $company, Jurisdiction $place): LegalEntity
    {
        return $this->legalEntity($company, ['country_code' => $place->country_code, 'jurisdiction_id' => $place->id]);
    }

    /** @param list<Company> $companies */
    private function reader(array $companies): User
    {
        return $this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH, Permissions::LEGAL_VIEW, Permissions::REPORTS_VIEW_COMBINED],
            array_map(static fn (Company $one): int => (int) $one->id, $companies),
        );
    }

    /** @param list<Company> $companies */
    private function inScope(User $reader, array $companies): void
    {
        $ids = array_map(static fn (Company $one): int => (int) $one->id, $companies);
        app(CompanyContext::class)->resolve($reader, $ids);
        app(LegalEntityContext::class)->resolveAll($reader);
    }

    /**
     * @param  list<Company>  $companies
     * @return list<Finding>
     */
    private function found(QualityCheck $check, User $reader, array $companies): array
    {
        $this->inScope($reader, $companies);

        return $check->run(QualityScope::of($reader, array_map(static fn (Company $one): int => (int) $one->id, $companies)));
    }
}
