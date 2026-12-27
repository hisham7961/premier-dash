<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Calendar\WorkingDay;
use App\Domain\Legal\Calendar\WorkingDays;
use App\Domain\Legal\Capabilities\CapabilitySwitches;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Work\TaskBoard;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalCase;
use App\Models\LegalEntity;
use App\Models\LegalHoliday;
use App\Models\LegalHolidayYear;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalRisk;
use App\Models\LegalRuleVersion;
use App\Models\Task;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\LinksALegalEntity;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/**
 * One calendar over dates that already stand somewhere: whose they are, how far to trust them, and
 * what has none.
 */
final class LegalCalendarTest extends TestCase
{
    use BuildsAnApprovedRule;
    use EngagesAnAdviser;
    use LinksALegalEntity;
    use RefreshDatabase;
    use WritesDatedLegalRecords;

    private Jurisdiction $place;

    private Company $company;

    private LegalEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-20 09:00:00');
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->place = $this->jurisdictionNamed('KW', 'Kuwait', 'الكويت', 'Asia/Kuwait');
        $this->entity = $this->legalEntity($this->company, ['jurisdiction_id' => $this->place->id]);
    }

    private function jurisdictionNamed(string $code, string $name, string $nameAr, ?string $zone, ?int $parent = null): Jurisdiction
    {
        return Jurisdiction::query()->create([
            'code' => $code, 'level' => $parent === null ? 'country' : 'emirate', 'country_code' => substr($code, 0, 2),
            'name' => $name, 'name_ar' => $nameAr, 'timezone' => $zone, 'parent_id' => $parent,
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    /** @param  list<string>  $permissions */
    private function reader(array $permissions = [Permissions::LEGAL_VIEW], ?LegalEntity $entity = null): User
    {
        $reader = $this->userWith($permissions, [$this->company->id]);
        UserLegalEntityAccess::query()->create(['user_id' => $reader->id, 'legal_entity_id' => ($entity ?? $this->entity)->id]);

        return $reader;
    }

    /** @param  bool  $isLast  publishing a pack closes it, so the last rule of a test publishes */
    private function rule(bool $isLast = true): LegalRuleVersion
    {
        return $this->approvedRule($this->place, RuleOutcome::DUE_DATE, ['anchor' => 'period_end', 'offset_days' => 30], key: 'vat.due', packCode: 'KW.vat', publish: $isLast);
    }

    /** An accepted text cannot be rewritten through the front door, which is not what these tests ask. */
    private function everyTextIs(string $checked): void
    {
        DB::statement('alter table legal_source_versions disable trigger all');
        DB::table('legal_source_versions')->update(['verification_state' => $checked]);
        DB::statement('alter table legal_source_versions enable trigger all');
    }

    /** @return array<string, mixed> */
    private function calendar(User $reader, string $query = ''): array
    {
        return $this->actingAs($reader)->getJson('/api/v1/legal/calendar'.$query)->assertOk()->json();
    }

    /**
     * @param  list<array<string, mixed>>  $entries
     * @return array<string, array<string, mixed>>
     */
    private static function keyed(array $entries): array
    {
        return array_combine(
            array_map(static fn (array $e): string => $e['kind']['code'].' '.$e['moment']['code'], $entries),
            $entries,
        );
    }

    // ── what is on it ────────────────────────────────────────────────────────────────────────────

    #[Test]
    public function every_kind_of_record_that_carries_a_date_is_read_where_it_is_kept(): void
    {
        $by = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS], [$this->company->id]);
        UserLegalEntityAccess::query()->create(['user_id' => $by->id, 'legal_entity_id' => $this->entity->id]);
        $rule = $this->rule(isLast: false);
        // A rule that is approved now and starts later is on the calendar before it applies.
        $this->approvedRule($this->place, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => 'vat'], key: 'vat.standard', packCode: 'KW.vat', effectiveFrom: '2027-02-01');
        $duty = $this->duty($this->entity, $this->place, $rule, '2027-01-10');
        $this->risk($this->entity, '2027-01-11');
        $this->matter($this->entity, ['action_deadline' => '2027-01-12', 'hearing_on' => '2027-01-13']);
        $this->letter($this->entity, [
            'response_due_state' => CorrespondenceVocabulary::DEADLINE_STATED, 'response_due_at' => '2027-01-14 09:00:00', 'response_due_zone' => 'Asia/Kuwait',
        ]);
        $this->registration($this->entity, '2027-01-15');
        $this->paper($this->entity, '2027-01-16');
        LegalObligationEvidence::query()->withoutLegalEntityScope()->create([
            'legal_obligation_id' => $duty->id, 'legal_entity_id' => $this->entity->id, 'kind' => LegalObligationEvidence::DOCUMENT,
            'reference' => 'Fixture', 'recorded_at' => now(), 'recorded_by' => $by->id, 'review_state' => LegalObligationEvidence::ACCEPTED,
            'reviewed_at' => now(), 'reviewed_by' => $by->id, 'shows' => LegalObligationEvidence::FULFILMENT, 'valid_until' => '2027-01-17',
        ]);
        $this->companyDecision($this->entity, '2027-01-18', '2027-01-19', $by);
        $this->accountingPeriod($this->company, '2027-01-01', '2027-01-31');
        app(TaskBoard::class)->openFor($duty, Task::OBLIGATION_FILING, ['title' => 'Prepare it', 'target_on' => '2027-01-05'], $by, $by);
        // Given and not used yet. One still waiting for an answer has no day to lapse on.
        foreach ([[Approval::APPROVED, '2027-01-20 10:00:00'], [Approval::PENDING, null]] as [$status, $lapses]) {
            DB::table('approvals')->insert([
                'operation' => ApprovalOperation::STATUS_OVERRIDE, 'scope_kind' => 'legal_entity', 'legal_entity_id' => $this->entity->id,
                'status' => $status, 'payload' => '{"why":"fixture"}', 'payload_digest' => str_repeat('a', 64), 'requested_by' => $by->id, 'requested_at' => now(),
                'decided_by' => $lapses === null ? null : $by->id, 'decided_at' => $lapses === null ? null : now(), 'expires_at' => $lapses,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $answer = $this->calendar($this->reader());
        $found = self::keyed($answer['data']['entries']);

        foreach ([
            'duty falls_due' => '2027-01-10', 'risk act_by' => '2027-01-11', 'case act_by' => '2027-01-12', 'case hearing' => '2027-01-13',
            'letter answer_by' => '2027-01-14', 'registration runs_out' => '2027-01-15', 'document runs_out' => '2027-01-16',
            'evidence runs_out' => '2027-01-17', 'act begins' => '2027-01-18', 'act ends' => '2027-01-19',
            'closing period_ends' => '2027-01-31', 'task aimed_for' => '2027-01-05', 'rule takes_effect' => '2027-02-01',
            'approval lapses' => '2027-01-20',
        ] as $key => $on) {
            self::assertSame($on, $found[$key]['on'] ?? null, $key);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $found[$key]['moment']['ar'].$found[$key]['because']['ar'], $key);
        }

        self::assertSame([
            'duty', 'risk', 'case', 'letter', 'registration', 'product', 'register', 'requirement', 'document', 'evidence', 'act',
            'rule', 'change', 'closing', 'control', 'workflow', 'task', 'approval', 'agreement', 'dividend', 'agreed_term',
        ], array_column($answer['meta']['kinds'], 'code'));
        // Only its holder has a piece of work on their list, so whoever reads it here is led to the duty.
        self::assertSame('/legal/status/'.$duty->id.'?entity='.$this->entity->id, $found['task aimed_for']['link']);
        self::assertSame(array_column($answer['data']['entries'], 'on'), collect($answer['data']['entries'])->pluck('on')->sort()->values()->all());

        // Corrected on the record, and nowhere else.
        DB::table('legal_entity_registrations')->update(['effective_to' => '2027-03-01']);
        self::assertSame('2027-03-01', self::keyed($this->calendar($this->reader())['data']['entries'])['registration runs_out']['on']);
    }

    #[Test]
    public function the_calendar_keeps_no_table_of_dates_of_its_own(): void
    {
        $tables = DB::table('information_schema.tables')->where('table_schema', 'public')
            ->where('table_name', 'like', 'legal%')
            ->where(fn ($q) => $q->where('table_name', 'like', '%calendar%')->orWhere('table_name', 'like', '%deadline%')->orWhere('table_name', 'like', '%reminder%'))
            ->pluck('table_name')->all();

        self::assertSame([], $tables);
    }

    // ── whose it is ──────────────────────────────────────────────────────────────────────────────

    #[Test]
    public function an_entity_out_of_reach_is_neither_listed_nor_counted(): void
    {
        $theirs = $this->legalEntity(null, ['jurisdiction_id' => $this->place->id]);
        $rule = $this->rule();
        $this->duty($theirs, $this->place, $rule, '2027-01-10');
        $this->duty($theirs, $this->place, null, null);
        $this->registration($theirs, '2026-12-01');
        $mine = $this->duty($this->entity, $this->place, $rule, '2027-01-11');

        $answer = $this->calendar($this->reader());

        self::assertSame(['duty:'.$mine->id.':falls_due'], array_column($answer['data']['entries'], 'key'));
        self::assertSame(['missed' => 0, 'entries' => 1, 'undated' => 0], array_diff_key($answer['meta']['counts'], ['uncertain' => 1]));

        $this->actingAs($this->reader())->getJson('/api/v1/legal/calendar?entity='.$theirs->id)->assertNotFound();
        $this->actingAs($this->userWith([Permissions::DASHBOARD_VIEW]))->getJson('/api/v1/legal/calendar')->assertForbidden();
    }

    /** Somebody from outside is told of the days of what was opened to them, and not that there are others. */
    #[Test]
    public function an_adviser_is_given_the_days_of_what_their_engagement_opens(): void
    {
        $this->matter($this->entity, ['action_deadline' => '2027-01-12', 'hearing_on' => '2027-01-13']);
        $this->registration($this->entity, '2027-01-15');
        $given = $this->paper($this->entity, '2027-01-16');
        $this->paper($this->entity, '2027-01-17', ['title' => 'Another paper']);
        $adviser = $this->adviserFromOutside();
        $engagement = $this->engage($adviser, $this->entity, ['areas' => ['obligations', 'documents']]);
        self::assertSame([], $this->calendar($adviser)['data']['entries']);
        $this->assign($engagement, 'document', (int) $given->id);

        $seen = $this->calendar($adviser);

        self::assertSame(['document'], array_values(array_unique(array_map(static fn (array $e): string => $e['kind']['code'], $seen['data']['entries']))));
        self::assertStringNotContainsString('Another paper', (string) json_encode($seen));
        self::assertSame(count($seen['data']['entries']), $seen['meta']['counts']['entries']);
        self::assertSame(['duty', 'evidence', 'document', 'letter'], array_column($seen['meta']['kinds'], 'code'));

        // Asking for one of the others by its name says no more of it.
        self::assertSame([], $this->calendar($adviser, '?kinds[]=case')['data']['entries']);
    }

    #[Test]
    public function it_can_be_narrowed_to_one_entity_one_company_and_some_kinds(): void
    {
        $second = Company::query()->whereKeyNot($this->company->id)->firstOrFail();
        $other = $this->legalEntity(null, ['jurisdiction_id' => $this->place->id]);
        $this->linkCompany($other, $second);
        $reader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::REPORTS_VIEW, Permissions::REPORTS_VIEW_COMBINED], [$this->company->id, $second->id]);

        foreach ([$this->entity, $other] as $entity) {
            UserLegalEntityAccess::query()->create(['user_id' => $reader->id, 'legal_entity_id' => $entity->id]);
            $this->registration($entity, '2027-01-15');
            $this->paper($entity, '2027-01-16');
        }

        $entities = "entities={$this->entity->id},{$other->id}&companies={$this->company->id},{$second->id}";
        $all = $this->calendar($reader, "?{$entities}")['data']['entries'];
        self::assertCount(4, $all);

        $one = $this->calendar($reader, "?{$entities}&entity={$other->id}")['data']['entries'];
        self::assertSame([(int) $other->id], array_values(array_unique(array_column(array_column($one, 'entity'), 'id'))));

        $ofACompany = $this->calendar($reader, "?{$entities}&company={$second->id}")['data']['entries'];
        self::assertSame([(int) $other->id], array_values(array_unique(array_column(array_column($ofACompany, 'entity'), 'id'))));

        $papers = $this->calendar($reader, "?{$entities}&kinds[]=document")['data']['entries'];
        self::assertSame(['document', 'document'], array_column(array_column($papers, 'kind'), 'code'));

        $this->actingAs($reader)->getJson('/api/v1/legal/calendar?company=999999')->assertNotFound();
        $this->actingAs($reader)->getJson('/api/v1/legal/calendar?kinds[]=party')->assertStatus(422);
    }

    /** Turning a part off makes no day go away, and nothing leads to a page that is not there. */
    #[Test]
    public function a_day_of_a_part_that_is_turned_off_stays_and_leads_nowhere(): void
    {
        $risk = $this->risk($this->entity, '2027-01-11');
        $matter = $this->matter($this->entity, ['action_deadline' => '2027-01-12']);
        $page = fn (LegalRisk|LegalCase $of): ?string => RecordPage::of(RecordPage::about($of), (int) $this->entity->id);
        $links = fn (): array => array_map(
            static fn (array $entry): ?string => $entry['link'],
            self::keyed($this->calendar($this->reader())['data']['entries']),
        );
        self::assertSame(['risk act_by' => $page($risk), 'case act_by' => $page($matter)], $links());

        self::assertSame([], app(CapabilitySwitches::class)->decide('risks', false, $this->userWith([], isOwner: true), (int) $this->entity->id));
        self::assertSame(['risk act_by' => null, 'case act_by' => $page($matter)], $links());
    }

    #[Test]
    public function a_title_that_can_name_somebody_is_withheld_and_says_so(): void
    {
        $this->matter($this->entity, ['action_deadline' => '2027-01-12']);
        $this->letter($this->entity);
        $this->registration($this->entity, '2027-01-15');

        $answer = $this->calendar($this->reader());
        $found = self::keyed([...$answer['data']['entries'], ...$answer['data']['undated']]);

        self::assertNull($found['case act_by']['title']);
        self::assertTrue($found['case act_by']['is_title_withheld']);
        self::assertTrue($found['letter answer_by']['is_title_withheld']);
        self::assertSame('Commercial licence', $found['registration runs_out']['title']['en']);
        self::assertStringNotContainsString('Saffron', (string) json_encode($answer));

        $trusted = self::keyed($this->calendar($this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]))['data']['entries']);
        self::assertStringContainsString('Saffron', $trusted['case act_by']['title']['en']);
    }

    #[Test]
    public function a_registration_for_a_tax_keeps_its_day_and_names_the_tax_only_to_whoever_may_see_those(): void
    {
        $this->registration($this->entity, '2027-01-15', ['kind' => 'vat']);

        $shown = self::keyed($this->calendar($this->reader())['data']['entries'])['registration runs_out'];
        self::assertSame(['2027-01-15', ['en' => 'Tax registration', 'ar' => 'تسجيل ضريبي']], [$shown['on'], $shown['title']]);
        self::assertStringContainsString('View tax registrations and settings', $shown['withheld_because']['en']);
        self::assertStringContainsString('عرض التسجيلات والإعدادات الضريبية', $shown['withheld_because']['ar']);

        $named = self::keyed($this->calendar($this->reader([Permissions::LEGAL_VIEW, Permissions::TAX_VIEW_REGISTRATIONS]))['data']['entries'])['registration runs_out'];
        self::assertSame(['VAT registration', null], [$named['title']['en'], $named['withheld_because']]);
    }

    // ── how far to trust a date ──────────────────────────────────────────────────────────────────

    #[Test]
    public function a_date_whose_source_moved_or_was_not_read_in_time_is_not_shown_as_certain(): void
    {
        $rule = $this->rule();
        $this->duty($this->entity, $this->place, $rule, '2027-01-10');
        $standing = fn (): array => self::keyed($this->calendar($this->reader())['data']['entries'])['duty falls_due'];
        $source = DB::table('legal_source_versions')->value('legal_source_id');

        $this->everyTextIs('human_verified');
        self::assertSame('confirmed', $standing()['standing']['code']);
        self::assertSame((int) $rule->id, $standing()['rule_version_id']);

        $this->everyTextIs('unverified');
        self::assertSame(['uncertain', 'nobody_checked_its_text'], [$standing()['standing']['code'], $standing()['because']['code']]);

        // The day is still shown. What changes is what is said of it.
        DB::table('legal_sources')->where('id', $source)->update([
            'fetch_allowed' => true, 'fetch_host' => 'tax.example.gov', 'monitoring_state' => 'healthy', 'staleness_days' => 7,
            'last_succeeded_at' => now()->subDays(30), 'last_checked_at' => now()->subDays(30),
        ]);
        $this->everyTextIs('human_verified');
        $late = $standing();
        self::assertSame(['2027-01-10', 'uncertain', 'its_source_was_not_read_in_time'], [$late['on'], $late['standing']['code'], $late['because']['code']]);
        self::assertSame(1, $this->calendar($this->reader())['meta']['counts']['uncertain']);
    }

    #[Test]
    public function what_should_have_a_date_and_has_none_is_listed_with_the_reason(): void
    {
        $this->duty($this->entity, $this->place, null, null, ['applicability_reason' => ['deadline' => 'the_anchor_date_is_not_on_record:filing']]);
        $this->letter($this->entity);
        $this->registration($this->entity, null);
        // One nobody has established is not a duty without a date. It is a duty nobody is sure of.
        $this->duty($this->entity, $this->place, null, null, ['applicability' => 'unknown', 'compliance_status' => LegalObligation::UNKNOWN]);

        $answer = $this->calendar($this->reader());
        $undated = self::keyed($answer['data']['undated']);

        self::assertSame([], $answer['data']['entries']);
        self::assertSame(3, $answer['meta']['counts']['undated']);
        self::assertSame('the_anchor_date_is_not_on_record', $undated['duty falls_due']['because']['code']);
        self::assertSame('nobody_read_the_letter_for_a_date', $undated['letter answer_by']['because']['code']);
        self::assertSame('no_last_day_is_on_record', $undated['registration runs_out']['because']['code']);

        foreach ($undated as $row) {
            self::assertNull($row['on']);
            self::assertNull($row['days_left']);
            self::assertSame('not_worked_out', $row['standing']['code']);
            self::assertStringNotContainsString('monitoring.', $row['because']['en'].$row['because']['ar']);
        }
    }

    #[Test]
    public function a_day_that_passed_unmet_stays_until_somebody_deals_with_it(): void
    {
        $rule = $this->rule();
        $late = $this->duty($this->entity, $this->place, $rule, '2026-12-01');
        $this->duty($this->entity, $this->place, $rule, '2026-11-01', ['lifecycle_state' => LegalObligation::CLOSED, 'closure_reason' => 'Dealt with.']);
        // A hearing that was held leaves nothing undone by itself.
        $this->matter($this->entity, ['hearing_on' => '2026-12-02']);

        // Two years unmet is not forgiven by the calendar either.
        $old = $this->duty($this->entity, $this->place, $rule, '2024-11-30');

        $answer = $this->calendar($this->reader());
        self::assertSame(['duty:'.$old->id.':falls_due', 'duty:'.$late->id.':falls_due'], array_column($answer['data']['missed'], 'key'));
        self::assertSame(-19, $answer['data']['missed'][1]['days_left']);
        self::assertTrue($answer['data']['missed'][1]['is_missed']);
        self::assertSame([], $answer['data']['entries'], 'what passed is not among what is coming');

        // Asked about a month, it answers about that month.
        $month = $this->calendar($this->reader(), '?from=2026-12-01&to=2026-12-31');
        self::assertSame(['duty:'.$late->id.':falls_due', 'case:'.LegalCase::query()->withoutLegalEntityScope()->sole()->id.':hearing'], array_column($month['data']['entries'], 'key'));
    }

    #[Test]
    public function a_day_is_late_by_the_day_it_is_where_it_falls(): void
    {
        $far = $this->jurisdictionNamed('US', 'Pacific place', 'موقع على الهادئ', 'America/Los_Angeles');
        $entity = $this->legalEntity(null, ['jurisdiction_id' => $far->id]);
        $this->registration($entity, '2026-12-20');
        $this->registration($this->entity, '2026-12-20');

        // Midnight has passed in Kuwait and it is still the 20th on the Pacific.
        $this->travelTo('2026-12-20 22:00:00');
        $reader = $this->reader();
        UserLegalEntityAccess::query()->create(['user_id' => $reader->id, 'legal_entity_id' => $entity->id]);

        $answer = $this->calendar($reader, '?from=2026-12-20&to=2026-12-31');
        $byEntity = array_column(array_map(static fn (array $e): array => ['id' => $e['entity']['id'], 'row' => $e], $answer['data']['entries']), 'row', 'id');

        self::assertTrue($byEntity[$this->entity->id]['is_missed']);
        self::assertFalse($byEntity[$entity->id]['is_missed']);
        self::assertSame(0, $byEntity[$entity->id]['days_left']);
    }

    // ── working days ─────────────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_next_working_day_passes_over_that_places_own_weekend_and_holidays(): void
    {
        $curator = $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS]);
        $city = $this->jurisdictionNamed('KW-CITY', 'City', 'المدينة', null, (int) $this->place->id);
        $on = '/api/v1/legal/jurisdictions/'.$this->place->id;

        // Friday 1 January 2027: nobody has recorded anything, so nobody can say.
        $unknown = (new WorkingDays)->nextWorkingDay($this->place, '2027-01-01');
        self::assertSame(['on' => null, 'coverage' => 'unknown', 'passed_over' => []], $unknown);

        $this->actingAs($curator)->putJson($on.'/weekend', ['days' => [5, 6], 'source_reference' => 'Fixture decree on the working week'])->assertOk();
        $this->actingAs($curator)->putJson($on.'/holidays/2027', [
            'is_complete' => true, 'source_reference' => 'Fixture decree on holidays',
            'days' => [['on' => '2027-01-03', 'name' => 'Fixture day', 'name_ar' => 'يوم اختباري'], ['on' => '2027-02-25', 'name' => 'Other day', 'name_ar' => 'يوم آخر', 'source_reference' => 'Fixture announcement']],
        ])->assertOk()->assertJsonPath('data.is_complete', true)->assertJsonPath('data.days.1.source_reference', 'Fixture announcement');

        // Friday and Saturday are its weekend and Sunday is a holiday. The city below answers alike.
        foreach ([$this->place, $city] as $where) {
            $next = (new WorkingDays)->nextWorkingDay($where->fresh(), '2027-01-01');
            self::assertSame(['2027-01-04', 'known'], [$next['on'], $next['coverage']]);
            self::assertSame([WorkingDay::WEEKEND, WorkingDay::WEEKEND, WorkingDay::HOLIDAY], array_map(static fn (WorkingDay $d): string => $d->state, $next['passed_over']));
        }

        // The year after has no list, so a day in it is unknown and not a working day.
        self::assertSame(WorkingDay::UNKNOWN, (new WorkingDays)->dayIn($this->place->fresh(), '2028-01-03')->state);
        self::assertSame(2, LegalHoliday::query()->whereNotNull('source_reference')->count());
    }

    /** A list known not to hold every holiday leaves the year open, whether it is the emirate's or the country's. */
    #[Test]
    public function a_year_is_whole_only_where_no_list_of_it_is_known_not_to_be(): void
    {
        $reader = $this->reader();
        $below = $this->jurisdictionNamed('KW-CITY', 'Fixture city', 'مدينة اختبارية', null, (int) $this->place->id);
        $this->place->forceFill(['weekend_days' => [5, 6], 'weekend_reference' => 'Fixture decree'])->save();
        $this->entity->forceFill(['jurisdiction_id' => $below->id])->save();
        $listed = static fn (Jurisdiction $place, bool $isWhole) => LegalHolidayYear::query()->updateOrCreate(['jurisdiction_id' => $place->id, 'year' => 2027], ['is_complete' => $isWhole, 'source_reference' => 'Fixture decree']);
        $said = fn (): array => array_intersect_key(collect($this->calendar($reader)['meta']['working_days'])->firstWhere('year', 2027), ['is_complete' => 0, 'not_whole' => 0]);
        $day = static fn (): string => (new WorkingDays)->dayIn($below, '2027-06-30')->state;
        $named = static fn (Jurisdiction $place): array => [['id' => (int) $place->id, 'name' => $place->name, 'name_ar' => $place->name_ar]];

        $listed($this->place, true);
        self::assertSame(WorkingDay::WORKING, $day());

        $listed($below, false);
        self::assertSame([WorkingDay::UNKNOWN, ['is_complete' => false, 'not_whole' => $named($below)]], [$day(), $said()]);
        self::assertSame($named($below), (new WorkingDays)->after($below, '2027-06-30', 3)['not_whole']);

        $listed($below, true);
        $listed($this->place, false);
        self::assertSame([WorkingDay::UNKNOWN, ['is_complete' => false, 'not_whole' => $named($this->place)]], [$day(), $said()]);

        $listed($this->place, true);
        self::assertSame([WorkingDay::WORKING, ['is_complete' => true, 'not_whole' => []]], [$day(), $said()]);
    }

    #[Test]
    public function a_date_on_a_holiday_is_marked_and_not_moved(): void
    {
        $curator = $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS]);
        $rule = $this->rule();
        $duty = $this->duty($this->entity, $this->place, $rule, '2027-01-03');
        $on = '/api/v1/legal/jurisdictions/'.$this->place->id;

        $before = $this->calendar($this->reader());
        self::assertSame('unknown', $before['data']['entries'][0]['day']['code']);
        self::assertNull($before['meta']['working_days'][0]['is_complete']);

        $this->actingAs($curator)->putJson($on.'/holidays/2027', [
            'is_complete' => false, 'source_reference' => 'Fixture decree', 'days' => [['on' => '2027-01-03', 'name' => 'Fixture day', 'name_ar' => 'يوم اختباري']],
        ])->assertOk();

        $after = $this->calendar($this->reader());
        self::assertSame(['2027-01-03', 'holiday', 'Fixture day'], [$after['data']['entries'][0]['on'], $after['data']['entries'][0]['day']['code'], $after['data']['entries'][0]['day']['holiday']['name']]);
        self::assertSame('2027-01-03', $after['data']['holidays'][0]['on']);
        self::assertSame('2027-01-03', $duty->refresh()->due_on->toDateString());
        self::assertFalse(collect($after['meta']['working_days'])->firstWhere('year', 2027)['is_complete']);
    }

    #[Test]
    public function a_date_kept_on_a_day_off_asks_for_a_look_and_a_moved_one_names_the_version_that_moved_it(): void
    {
        $curator = $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS]);
        $says_nothing = $this->rule(isLast: false);
        $moves_it = $this->approvedRule(
            $this->place, RuleOutcome::DUE_DATE, ['anchor' => 'period_end', 'offset_days' => 30, 'on_a_day_off' => RuleOutcome::NEXT_WORKING_DAY],
            key: 'vat.due.moved', packCode: 'KW.vat',
        );
        $this->everyTextIs('human_verified');
        $kept = $this->duty($this->entity, $this->place, $says_nothing, '2027-01-03');
        $moved = $this->duty($this->entity, $this->place, $moves_it, '2027-01-04', ['due_moved_from' => '2027-01-03']);
        $open = $this->duty($this->entity, $this->place, $moves_it, '2027-02-10');
        $byDuty = fn (): array => array_column($this->calendar($this->reader())['data']['entries'], null, 'id');

        // Nobody has recorded the days off: a date the rule would move may still move, and says so.
        $before = $byDuty();
        self::assertSame(['may_move', false], [$before[$open->id]['day_off']['code'], $before[$open->id]['day_off']['needs_a_look']]);
        self::assertSame(['uncertain', 'it_may_move_off_a_day_off'], [$before[$open->id]['standing']['code'], $before[$open->id]['because']['code']]);
        self::assertNull($before[$kept->id]['day_off'], 'nothing is known of the day, and nothing in the rule depends on it');

        $on = '/api/v1/legal/jurisdictions/'.$this->place->id;
        $this->actingAs($curator)->putJson($on.'/weekend', ['days' => [5, 6], 'source_reference' => 'Fixture decree'])->assertOk();
        $this->actingAs($curator)->putJson($on.'/holidays/2027', [
            'is_complete' => true, 'source_reference' => 'Fixture decree', 'days' => [['on' => '2027-01-03', 'name' => 'Fixture day', 'name_ar' => 'يوم اختباري']],
        ])->assertOk();

        $after = $byDuty();
        self::assertSame(['2027-01-03', 'stays', true, null], [$after[$kept->id]['on'], $after[$kept->id]['day_off']['code'], $after[$kept->id]['day_off']['needs_a_look'], $after[$kept->id]['moved_from']]);
        self::assertSame((int) $says_nothing->id, $after[$kept->id]['rule_version_id']);
        self::assertSame(['2027-01-04', 'moved_on', false, '2027-01-03'], [$after[$moved->id]['on'], $after[$moved->id]['day_off']['code'], $after[$moved->id]['day_off']['needs_a_look'], $after[$moved->id]['moved_from']]);
        self::assertSame((int) $moves_it->id, $after[$moved->id]['rule_version_id']);
        self::assertNull($after[$open->id]['day_off'], 'a working day needs no word about days off');

        // The duty's own page says the same, and names the day it was moved from.
        $this->actingAs($this->reader())->getJson("/api/v1/legal/obligations/{$moved->id}")->assertOk()
            ->assertJsonPath('data.due_day.says.code', 'moved_on')->assertJsonPath('data.due_day.moved_from.on', '2027-01-03')
            ->assertJsonPath('data.due_day.moved_from.day.holiday.name', 'Fixture day')->assertJsonPath('data.due_by_version.id', (int) $moves_it->id);
        $this->actingAs($this->reader())->getJson("/api/v1/legal/obligations/{$kept->id}")->assertOk()
            ->assertJsonPath('data.due_day.day.code', 'holiday')->assertJsonPath('data.due_day.says.code', 'stays')->assertJsonPath('data.due_day.moved_from', null);
    }

    #[Test]
    public function a_holiday_nobody_can_trace_is_not_recorded(): void
    {
        $curator = $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS]);
        $on = '/api/v1/legal/jurisdictions/'.$this->place->id;
        $day = ['on' => '2027-01-03', 'name' => 'Fixture day', 'name_ar' => 'يوم اختباري'];

        $this->actingAs($curator)->putJson($on.'/holidays/2027', ['is_complete' => true, 'source_reference' => ' ', 'days' => [$day]])->assertStatus(422);
        $this->actingAs($curator)->putJson($on.'/holidays/2027', ['is_complete' => true, 'source_reference' => 'x', 'days' => []])
            ->assertStatus(422)->assertJsonPath('problems', ['an_empty_list_is_not_a_whole_one']);
        $this->actingAs($curator)->putJson($on.'/holidays/2028', ['is_complete' => true, 'source_reference' => 'x', 'days' => [$day]])
            ->assertStatus(422)->assertJsonPath('problems', ['a_day_belongs_to_another_year']);
        $this->actingAs($curator)->putJson($on.'/weekend', ['days' => [5]])->assertStatus(422)->assertJsonPath('problems', ['a_weekend_says_where_it_was_read']);
        $this->actingAs($this->reader())->putJson($on.'/weekend', ['days' => [5], 'source_reference' => 'x'])->assertForbidden();
        self::assertSame(0, LegalHoliday::query()->count());

        $this->actingAs($curator)->putJson($on.'/holidays/2027', ['is_complete' => true, 'source_reference' => 'Fixture decree', 'days' => [$day]])->assertOk();
        $kept = AuditLog::query()->where('action', 'legal.holidays_recorded')->sole();
        self::assertSame((int) $curator->id, (int) $kept->user_id);
        self::assertSame(['source_reference'], $kept->context['fields'] ?? null);

        // Where it was read is with the list, and the trail does not repeat what somebody typed.
        self::assertSame('Fixture decree', LegalHolidayYear::query()->sole()->source_reference);
        self::assertStringNotContainsString('Fixture decree', json_encode([$kept->changes, $kept->context], JSON_THROW_ON_ERROR));

        $this->actingAs($curator)->putJson($on.'/weekend', ['days' => [5], 'source_reference' => 'Fixture order on the week'])->assertOk();
        $week = AuditLog::query()->where('action', 'legal.weekend_recorded')->sole();
        self::assertSame([5], $week->changes['weekend_days']['after'] ?? null);
        self::assertSame(['weekend_reference'], $week->context['fields'] ?? null);
        self::assertSame('Fixture order on the week', $this->place->fresh()?->weekend_reference);
        self::assertStringNotContainsString('Fixture order on the week', json_encode([$week->changes, $week->context], JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function more_than_a_year_at_once_is_refused(): void
    {
        $this->actingAs($this->reader())->getJson('/api/v1/legal/calendar?from=2026-01-01&to=2028-01-01')->assertStatus(422);
        $this->actingAs($this->reader())->getJson('/api/v1/legal/calendar?from=2026-02-01&to=2026-01-01')->assertStatus(422);
    }
}
