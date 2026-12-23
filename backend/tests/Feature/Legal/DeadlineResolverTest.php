<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Calendar\HolidayLists;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\LegalRuleRegistry;
use App\Domain\Legal\Obligations\Deadline;
use App\Domain\Legal\Obligations\DeadlineResolver;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Obligations\ObligationPeriod;
use App\Domain\Legal\Packs\PackDryRuns;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Approval;
use App\Models\CountryPack;
use App\Models\CountryPackVersion;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligation;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\LegalSource;
use App\Models\LegalSourceVersion;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\RuleCase;
use Tests\TestCase;

/**
 * When a filing is due, and the many ways that answer must refuse to exist.
 *
 * §9 allows a deadline to come from one place: an approved `due_date` rule that cites a source. This
 * suite is mostly about the refusals, because a wrong date and a missing date fail differently — a
 * missing date is a gap somebody can see and chase, and a wrong date is a filing made late by a
 * platform that sounded certain.
 *
 * What is proven here:
 *
 * - no dating rule, no date, and the reason recorded;
 * - a dating rule that does not apply, or cannot be decided, states no date;
 * - the arithmetic runs in one fixed order, and months do not overflow;
 * - a deadline landing on a weekend stays there — §9 forbids a generic holiday assumption;
 * - no timezone anywhere up the chain means no date, never UTC;
 * - the database refuses a date whose rule version is not named.
 */
final class DeadlineResolverTest extends TestCase
{
    use RefreshDatabase;

    private ?User $curator = null;

    private ?User $approver = null;

    private ?LegalEntity $entity = null;

    private ?CountryPack $pack = null;

    private ?CountryPackVersion $packVersion = null;

    #[Test]
    public function a_filing_that_names_no_dating_rule_has_no_date_and_says_so(): void
    {
        $this->scenario(dueOutcome: null);

        $obligation = $this->filingObligation();

        self::assertNull($obligation->due_on);
        self::assertNull($obligation->due_rule_version_id);
        self::assertSame(
            'the_filing_rule_names_no_dating_rule',
            $obligation->applicability_reason['deadline'] ?? null,
        );
    }

    #[Test]
    public function a_reviewed_dating_rule_puts_a_date_on_the_filing(): void
    {
        $this->scenario(dueOutcome: ['anchor' => 'period_end', 'offset_days' => 28]);

        $obligation = $this->filingObligation();

        // The quarter containing 2026-12-20 ends on 2026-12-31; 28 days later is 2027-01-28.
        self::assertSame('2027-01-28', $obligation->due_on?->toDateString());
        self::assertSame('Asia/Dubai', $obligation->due_timezone);
        self::assertNull($obligation->applicability_reason['deadline'] ?? null);
    }

    #[Test]
    public function the_date_names_the_rule_version_it_came_from(): void
    {
        $due = $this->scenario(dueOutcome: ['anchor' => 'period_end', 'offset_days' => 28]);

        $obligation = $this->filingObligation();

        self::assertSame((int) $due->id, (int) $obligation->due_rule_version_id);
        self::assertStringContainsString('vat.return.due', (string) $obligation->due_basis);
        self::assertStringContainsString('period_end', (string) $obligation->due_basis);
        self::assertStringContainsString('2026-12-31', (string) $obligation->due_basis);
        self::assertSame(
            ['anchor' => ['code' => 'period_end', 'en' => 'The end of the period', 'ar' => 'نهاية الفترة'], 'on' => '2026-12-31'],
            DeadlineResolver::countedFrom($obligation->due_basis),
            'what a reader is told is read back out of the sentence that was stored',
        );
        self::assertNull(DeadlineResolver::countedFrom(null));
    }

    #[Test]
    public function the_basis_says_that_no_weekend_or_holiday_shift_was_applied(): void
    {
        $this->scenario(dueOutcome: ['anchor' => 'period_end', 'offset_days' => 28]);

        self::assertStringContainsString(
            'No weekend or holiday shift applied.',
            (string) $this->filingObligation()->due_basis,
        );
    }

    #[Test]
    public function a_deadline_that_falls_on_a_friday_stays_on_that_friday(): void
    {
        // 2026-12-31 plus 1 day is 2027-01-01, a Friday — the Gulf weekend. §9 forbids adjusting a
        // deadline by a generic holiday assumption, so a shift here would be this platform inventing
        // a legal fact, and the direction of the invention makes a filing look later than it is.
        // Knowing which days are off changes nothing: this rule does not say what follows from it.
        $this->daysOff([5, 6], [2027 => ['2027-01-03']]);
        $this->scenario(dueOutcome: ['anchor' => 'period_end', 'offset_days' => 1]);

        $due = $this->filingObligation()->due_on;

        self::assertSame('2027-01-01', $due?->toDateString());
        self::assertSame('Friday', $due?->format('l'));
    }

    /** @return array<string, array{0: string, 1: int, 2: string, 3: ?string, 4: string}> */
    public static function whereADayOffLeads(): array
    {
        return [
            'on, past a weekend and the holiday after it' => [RuleOutcome::NEXT_WORKING_DAY, 1, '2027-01-04', '2027-01-01', 'Moved from 2027-01-01, a day off there, to the next working day, as this version states.'],
            'back, past a holiday in the year before' => [RuleOutcome::PREVIOUS_WORKING_DAY, 1, '2026-12-30', '2027-01-01', 'Moved from 2027-01-01, a day off there, to the previous working day, as this version states.'],
            'nowhere, where people work that day' => [RuleOutcome::NEXT_WORKING_DAY, 5, '2027-01-05', null, 'This version moves it off a day off to the next working day, and it is a working day there.'],
        ];
    }

    #[Test]
    #[DataProvider('whereADayOffLeads')]
    public function a_date_moves_off_a_day_off_where_its_own_rule_moves_it_and_names_that_version(string $move, int $offset, string $due, ?string $from, string $because): void
    {
        // Friday and Saturday are off, and so are the Thursday before them and the Sunday after.
        $this->daysOff([5, 6], [2026 => ['2026-12-31'], 2027 => ['2027-01-03']]);
        $version = $this->scenario(dueOutcome: ['anchor' => 'period_end', 'offset_days' => $offset, 'on_a_day_off' => $move]);

        $duty = $this->filingObligation();

        self::assertSame([$due, $from], [$duty->due_on?->toDateString(), $duty->due_moved_from?->toDateString()]);
        self::assertSame((int) $version->id, (int) $duty->due_rule_version_id);
        self::assertStringEndsWith($because, (string) $duty->due_basis);
        self::assertSame('2026-12-31', DeadlineResolver::countedFrom($duty->due_basis)['on'] ?? null, 'the day it is counted from is still read out of the sentence');
    }

    #[Test]
    public function a_date_its_rule_would_move_stays_where_it_is_while_nobody_can_say_which_days_are_off(): void
    {
        // The weekend is on record and the holidays are not, so the Sunday after it could be one.
        $this->daysOff([5, 6], []);
        $this->scenario(dueOutcome: ['anchor' => 'period_end', 'offset_days' => 1, 'on_a_day_off' => RuleOutcome::NEXT_WORKING_DAY]);

        $duty = $this->filingObligation();

        self::assertSame(['2027-01-01', null], [$duty->due_on?->toDateString(), $duty->due_moved_from]);
        self::assertStringEndsWith('the days off there are not on record, so it was left.', (string) $duty->due_basis);
    }

    #[Test]
    public function the_database_refuses_a_moved_date_that_no_rule_version_moved(): void
    {
        $this->scenario(dueOutcome: null);
        $duty = $this->filingObligation();

        $this->assertRefused(fn (): int => DB::table('legal_obligations')->where('id', $duty->id)
            ->update(['due_moved_from' => '2027-01-01']), 'legal_obligations_moved_date_is_dated');
    }

    #[Test]
    public function a_dating_rule_that_does_not_cover_the_entity_states_no_date(): void
    {
        // A real `no`: the rule covers employers of fifty or more and this entity has two on record.
        // `['always' => false]` is refused by the grammar — a rule that never applies is one nobody
        // should write — so the condition has to be false rather than the rule being empty.
        $this->fact(LegalFactKey::EMPLOYEE_COUNT, ['count' => 2]);

        $this->scenario(
            dueOutcome: ['anchor' => 'period_end', 'offset_days' => 28],
            dueExpression: ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 50]],
            dueInputs: $this->staffInput(),
        );

        $obligation = $this->filingObligation();

        self::assertNull($obligation->due_on);
        self::assertSame(
            'the_dating_rule_does_not_cover_this_entity',
            $obligation->applicability_reason['deadline'] ?? null,
        );
    }

    #[Test]
    public function a_dating_rule_nobody_has_the_facts_to_decide_states_no_date(): void
    {
        // The rule asks for a headcount and no headcount fact is recorded, so the condition is
        // unknown. Taking the outcome anyway would publish the default branch of a rule whose
        // condition was never established — which is how a deadline comes to rest on an assumption.
        $this->scenario(
            dueOutcome: ['anchor' => 'period_end', 'offset_days' => 28],
            dueExpression: ['compare' => ['input' => 'staff', 'op' => '>=', 'value' => 5]],
            dueInputs: $this->staffInput(),
        );

        $obligation = $this->filingObligation();

        self::assertNull($obligation->due_on);
        self::assertStringStartsWith(
            'the_dating_rule_is_undecidable',
            (string) ($obligation->applicability_reason['deadline'] ?? ''),
        );
    }

    #[Test]
    public function an_anchor_this_platform_holds_no_record_of_states_no_date(): void
    {
        $this->scenario(dueOutcome: ['anchor' => 'notice_date', 'offset_days' => 30]);

        $obligation = $this->filingObligation();

        self::assertNull($obligation->due_on);
        self::assertSame(
            'the_anchor_is_not_one_this_platform_can_place:notice_date',
            $obligation->applicability_reason['deadline'] ?? null,
        );
    }

    #[Test]
    public function every_unresolvable_anchor_is_one_the_outcome_vocabulary_actually_has(): void
    {
        // Guards against the list drifting: an anchor added to `RuleOutcome::ANCHORS` and not
        // considered here would silently become unresolvable, and a pack using it would produce
        // filings with no deadline and nobody would know which anchor caused it.
        foreach (DeadlineResolver::RESOLVABLE_ANCHORS as $anchor) {
            self::assertContains($anchor, RuleOutcome::ANCHORS, $anchor.' is not an anchor a rule can state');
        }

        $unresolvable = array_values(array_diff(RuleOutcome::ANCHORS, DeadlineResolver::RESOLVABLE_ANCHORS));

        self::assertSame(['event_date', 'notice_date', 'invoice_date'], $unresolvable);
    }

    #[Test]
    public function a_date_counted_from_incorporation_uses_the_entity_formation_date(): void
    {
        $this->entity()->forceFill(['formation_date' => '2026-03-15'])->save();

        $this->scenario(dueOutcome: ['anchor' => 'incorporation_date', 'offset_months' => 9]);

        self::assertSame('2026-12-15', $this->filingObligation()->due_on?->toDateString());
    }

    #[Test]
    public function an_entity_with_no_formation_date_gets_no_date_from_incorporation(): void
    {
        $this->scenario(dueOutcome: ['anchor' => 'incorporation_date', 'offset_months' => 9]);

        $obligation = $this->filingObligation();

        self::assertNull($obligation->due_on);
        self::assertSame(
            'the_entity_has_no_recorded_formation_date',
            $obligation->applicability_reason['deadline'] ?? null,
        );
    }

    #[Test]
    public function adding_months_clamps_to_the_end_of_the_month_rather_than_rolling_over(): void
    {
        // One month after 31 January is 28 February, not 3 March. The convention is stated in the
        // resolver and carried in §9's limitations, because a jurisdiction that rolls forward needs
        // its own reviewed rule rather than a different default here.
        $this->entity()->forceFill(['formation_date' => '2026-01-31'])->save();

        $this->scenario(dueOutcome: ['anchor' => 'incorporation_date', 'offset_months' => 1]);

        self::assertSame('2026-02-28', $this->filingObligation()->due_on?->toDateString());
    }

    #[Test]
    public function a_fixed_date_takes_its_day_from_the_rule_and_its_year_from_the_period(): void
    {
        $this->scenario(dueOutcome: ['anchor' => 'fixed_date', 'day_of_month' => 15, 'month_of_year' => 6]);

        // The quarter containing 2026-12-20 ends in 2026, so the fixed date is the 15th of June 2026.
        self::assertSame('2026-06-15', $this->filingObligation()->due_on?->toDateString());
    }

    #[Test]
    public function the_offsets_run_in_the_order_the_resolver_documents(): void
    {
        // Month, then day, then months, then days. From 2026-12-31: month 6 gives 2026-06-30, day 15
        // gives 2026-06-15, plus 1 month gives 2026-07-15, plus 2 days gives 2026-07-17. Any other
        // order lands elsewhere, which is why the order is fixed rather than incidental.
        $this->scenario(dueOutcome: [
            'anchor' => 'period_end',
            'month_of_year' => 6,
            'day_of_month' => 15,
            'offset_months' => 1,
            'offset_days' => 2,
        ]);

        self::assertSame('2026-07-17', $this->filingObligation()->due_on?->toDateString());
    }

    #[Test]
    public function a_date_counted_from_registration_uses_the_registration_in_that_jurisdiction(): void
    {
        $this->registration('2026-02-10');

        $this->scenario(dueOutcome: ['anchor' => 'registration_date', 'offset_months' => 3]);

        self::assertSame('2026-05-10', $this->filingObligation()->due_on?->toDateString());
    }

    #[Test]
    public function two_registrations_stating_different_dates_produce_no_date(): void
    {
        // Not a tie to break here. Picking the earlier one would put a statutory deadline on screen
        // that rests on a guess about which registration the filing belongs to.
        $this->registration('2026-02-10');
        $this->registration('2026-05-01', 'TRN-SECOND');

        $this->scenario(dueOutcome: ['anchor' => 'registration_date', 'offset_months' => 3]);

        $obligation = $this->filingObligation();

        self::assertNull($obligation->due_on);
        self::assertSame(
            'no_registration_in_this_jurisdiction_states_a_date',
            $obligation->applicability_reason['deadline'] ?? null,
        );
    }

    #[Test]
    public function a_jurisdiction_with_no_timezone_anywhere_up_the_chain_gets_no_date(): void
    {
        $this->jurisdiction()->forceFill(['timezone' => null])->save();

        $this->scenario(dueOutcome: ['anchor' => 'period_end', 'offset_days' => 28]);

        $obligation = $this->filingObligation();

        self::assertNull($obligation->due_on);
        self::assertSame(
            'no_jurisdiction_in_the_chain_states_a_timezone',
            $obligation->applicability_reason['deadline'] ?? null,
        );
    }

    #[Test]
    public function a_free_zone_inherits_the_timezone_of_the_jurisdiction_above_it(): void
    {
        // Geography, not law: a free zone sits physically inside its emirate. The alternative is
        // every free-zone deadline having no date until somebody copies a zone onto each row.
        $this->scenario(dueOutcome: ['anchor' => 'period_end', 'offset_days' => 28]);

        $zone = $this->freeZone();
        self::assertNull($zone->timezone, 'the fixture free zone must state no zone of its own');

        $period = ObligationPeriod::containing('quarter', $this->asOf(), $this->entity());
        self::assertInstanceOf(ObligationPeriod::class, $period);

        $resolved = app(DeadlineResolver::class)->resolve(
            $this->entity(),
            $zone,
            $this->filingRule(),
            ['form' => 'VAT-201', 'frequency' => 'quarter', 'dated_by' => 'vat.return.due'],
            $period,
            $this->asOf(),
        );

        self::assertTrue($resolved->exists());
        self::assertSame('Asia/Dubai', $resolved->timezone);
        self::assertSame('2027-01-28', $resolved->on?->toDateString());
    }

    #[Test]
    public function the_database_refuses_a_date_whose_rule_version_is_not_named(): void
    {
        $this->scenario(dueOutcome: null);

        $obligation = $this->filingObligation();

        $this->assertRefused(function () use ($obligation): void {
            DB::table('legal_obligations')
                ->where('id', $obligation->id)
                ->update(['due_on' => '2027-01-28', 'due_timezone' => 'Asia/Dubai']);
        }, 'legal_obligations_due_date_names_its_rule');
    }

    #[Test]
    public function the_database_still_refuses_a_date_with_no_timezone(): void
    {
        $due = $this->scenario(dueOutcome: ['anchor' => 'period_end', 'offset_days' => 28]);

        $obligation = $this->filingObligation();

        $this->assertRefused(function () use ($obligation, $due): void {
            DB::table('legal_obligations')
                ->where('id', $obligation->id)
                ->update([
                    'due_on' => '2027-01-28',
                    'due_timezone' => null,
                    'due_rule_version_id' => $due->id,
                ]);
        }, 'legal_obligations_due_date_carries_its_zone');
    }

    #[Test]
    public function a_record_keeping_duty_never_gets_a_deadline(): void
    {
        // A retention period runs for a span; it does not fall due on a day. §9's limitation is that
        // giving one a date would show a deadline no rule stated.
        $this->scenario(
            dueOutcome: ['anchor' => 'period_end', 'offset_days' => 28],
            filingKind: RuleOutcome::RECORD_KEEPING,
            filingOutcome: ['years' => 5, 'from' => 'period_end'],
        );

        $obligation = LegalObligation::query()->withoutLegalEntityScope()->firstOrFail();

        self::assertNull($obligation->due_on);
        self::assertSame(
            'this_kind_of_obligation_does_not_fall_due_on_a_date',
            $obligation->applicability_reason['deadline'] ?? null,
        );
    }

    #[Test]
    public function a_second_run_does_not_rewrite_a_deadline_it_already_computed(): void
    {
        $this->scenario(dueOutcome: ['anchor' => 'period_end', 'offset_days' => 28]);

        $first = $this->filingObligation();
        $stamp = $first->updated_at?->toDateTimeString();

        $summary = $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        self::assertSame(0, $summary['refreshed']);
        self::assertSame($stamp, $this->filingObligation()->updated_at?->toDateTimeString());
    }

    #[Test]
    public function the_registry_refuses_a_dating_key_that_names_nothing(): void
    {
        $this->packVersion();

        [$rule] = app(LegalRuleRegistry::class)->createRule($this->pack(), [
            'key' => 'vat.return',
            'kind' => RuleOutcome::FILING_REQUIREMENT,
            'title' => 'Quarterly return',
            'title_ar' => 'الإقرار الربع سنوي',
        ], $this->curator());

        self::assertInstanceOf(LegalRule::class, $rule);

        [$version, $problems] = app(LegalRuleRegistry::class)->recordVersion($rule, $this->packVersion(), [
            'version_label' => '2026.01',
            'expression' => ['always' => true],
            'inputs' => [],
            'outcome' => ['form' => 'VAT-201', 'frequency' => 'quarter', 'dated_by' => 'vat.nothing_by_this_name'],
            'effective_from' => '2026-01-01',
        ], $this->curator());

        self::assertNull($version);
        self::assertContains('dating_rule_not_in_this_pack:vat.nothing_by_this_name', $problems);
    }

    #[Test]
    public function the_registry_refuses_a_dating_key_that_names_the_wrong_kind_of_rule(): void
    {
        // A filing dated by a rate rule would resolve to a version whose outcome states no anchor,
        // and the failure would surface as "no deadline" long after the pack was approved.
        $this->packVersion();

        [$rate] = app(LegalRuleRegistry::class)->createRule($this->pack(), [
            'key' => 'vat.standard_rate',
            'kind' => RuleOutcome::RATE,
            'title' => 'Standard rate',
            'title_ar' => 'النسبة القياسية',
        ], $this->curator());

        self::assertInstanceOf(LegalRule::class, $rate);

        [$rule] = app(LegalRuleRegistry::class)->createRule($this->pack(), [
            'key' => 'vat.return',
            'kind' => RuleOutcome::FILING_REQUIREMENT,
            'title' => 'Quarterly return',
            'title_ar' => 'الإقرار الربع سنوي',
        ], $this->curator());

        self::assertInstanceOf(LegalRule::class, $rule);

        [$version, $problems] = app(LegalRuleRegistry::class)->recordVersion($rule, $this->packVersion(), [
            'version_label' => '2026.01',
            'expression' => ['always' => true],
            'inputs' => [],
            'outcome' => ['form' => 'VAT-201', 'frequency' => 'quarter', 'dated_by' => 'vat.standard_rate'],
            'effective_from' => '2026-01-01',
        ], $this->curator());

        self::assertNull($version);
        self::assertContains('dating_rule_is_not_a_due_date_rule:vat.standard_rate', $problems);
    }

    #[Test]
    public function a_dated_by_key_is_refused_on_a_kind_that_does_not_declare_the_field(): void
    {
        self::assertContains(
            'unknown_field:dated_by',
            RuleOutcome::problemsWith(RuleOutcome::RECORD_KEEPING, ['years' => 5, 'dated_by' => 'vat.return.due']),
        );
    }

    #[Test]
    public function a_malformed_dating_key_is_refused_on_shape_alone(): void
    {
        foreach (['Vat.Return.Due', 'vat return due', '', 'nodots', 'a.'.str_repeat('b', 96)] as $key) {
            self::assertContains(
                'malformed:dated_by',
                RuleOutcome::problemsWith(RuleOutcome::FILING_REQUIREMENT, [
                    'form' => 'VAT-201',
                    'frequency' => 'quarter',
                    'dated_by' => $key,
                ]),
                'expected '.var_export($key, true).' to be refused',
            );
        }
    }

    #[Test]
    public function the_deadline_columns_travel_together_or_not_at_all(): void
    {
        $absent = Deadline::none('because')->columns();

        self::assertSame(
            ['due_on' => null, 'due_moved_from' => null, 'due_timezone' => null, 'due_basis' => null, 'due_rule_version_id' => null],
            $absent,
        );

        $present = Deadline::on(CarbonImmutable::parse('2027-01-28'), 'Asia/Dubai', 'because', 7)->columns();

        self::assertSame('2027-01-28', $present['due_on']);
        self::assertSame('Asia/Dubai', $present['due_timezone']);
        self::assertSame(7, $present['due_rule_version_id']);
    }

    // ---------------------------------------------------------------- fixture

    /**
     * A published pack holding a filing requirement, optionally dated by a `due_date` rule.
     *
     * The dating rule is created first because the registry refuses a `dated_by` key that names
     * nothing — which is the point of that check, and means the fixture has to build the pack in the
     * order a curator would.
     *
     * @param  array<string, mixed>|null  $dueOutcome  null for a filing that names no dating rule
     * @param  array<string, mixed>  $dueExpression
     * @param  array<string, mixed>  $dueInputs
     * @param  array<string, mixed>|null  $filingOutcome
     */
    private function scenario(
        ?array $dueOutcome,
        array $dueExpression = ['always' => true],
        array $dueInputs = [],
        string $filingKind = RuleOutcome::FILING_REQUIREMENT,
        ?array $filingOutcome = null,
    ): LegalRuleVersion {
        $this->entity();

        $due = null;

        if ($dueOutcome !== null) {
            $due = $this->activeRule(
                'vat.return.due',
                RuleOutcome::DUE_DATE,
                $dueExpression,
                $dueOutcome,
                $dueInputs,
            );
        }

        $outcome = $filingOutcome ?? ['form' => 'VAT-201', 'frequency' => 'quarter'];

        if ($dueOutcome !== null && $filingKind === RuleOutcome::FILING_REQUIREMENT) {
            $outcome['dated_by'] = 'vat.return.due';
        }

        $filing = $this->activeRule('vat.return', $filingKind, ['always' => true], $outcome);

        $this->publish($this->packVersion());

        $this->engine()->evaluateEntity($this->entity(), $this->asOf());

        return $due ?? $filing;
    }

    /**
     * The days nobody works in the fixture's country: its weekend, and the whole of some years.
     *
     * @param  list<int>  $weekend
     * @param  array<int, list<string>>  $holidays
     */
    private function daysOff(array $weekend, array $holidays): void
    {
        $place = $this->jurisdiction();
        $place->forceFill(['weekend_days' => $weekend, 'weekend_reference' => 'Fixture decree on the working week'])->save();

        foreach ($holidays as $year => $days) {
            [$list, $problems] = app(HolidayLists::class)->record($place, $year, true, 'Fixture decree on holidays', null, array_map(
                static fn (string $on): array => ['on' => $on, 'name' => 'Fixture day', 'name_ar' => 'يوم اختباري'],
                $days,
            ), $this->curator());

            self::assertSame([], $problems);
            self::assertNotNull($list);
        }
    }

    private function engine(): ObligationEngine
    {
        return app(ObligationEngine::class);
    }

    private function asOf(): CarbonImmutable
    {
        return CarbonImmutable::parse('2026-12-20');
    }

    private function filingObligation(): LegalObligation
    {
        /** @var LegalObligation $obligation */
        $obligation = LegalObligation::query()
            ->withoutLegalEntityScope()
            ->where('obligation_key', 'value_added_tax:vat.return')
            ->firstOrFail();

        return $obligation;
    }

    private function filingRule(): LegalRule
    {
        /** @var LegalRule $rule */
        $rule = LegalRule::query()->where('key', 'vat.return')->firstOrFail();

        return $rule;
    }

    /** @return array<string, array<string, string>> */
    private function staffInput(): array
    {
        return [
            'staff' => [
                'type' => 'integer',
                'source' => 'fact',
                'fact_key' => LegalFactKey::EMPLOYEE_COUNT,
            ],
        ];
    }

    /**
     * One rule, taken all the way to active: reviewed, citing an accepted text, approved, activated.
     *
     * @param  array<string, mixed>  $expression
     * @param  array<string, mixed>  $outcome
     * @param  array<string, mixed>  $inputs
     */
    private function activeRule(
        string $key,
        string $kind,
        array $expression,
        array $outcome,
        array $inputs = [],
    ): LegalRuleVersion {
        $rules = app(LegalRuleRegistry::class);

        [$rule, $ruleProblems] = $rules->createRule($this->pack(), [
            'key' => $key,
            'kind' => $kind,
            'title' => 'Fixture '.$key,
            'title_ar' => 'قاعدة '.$key,
        ], $this->curator());

        self::assertSame([], $ruleProblems);
        self::assertInstanceOf(LegalRule::class, $rule);

        [$version, $recordProblems] = $rules->recordVersion($rule, $this->packVersion(), [
            'version_label' => '2026.01',
            'expression' => $expression,
            'inputs' => $inputs,
            'outcome' => $outcome,
            'cases' => RuleCase::withNothingOnRecord($expression, $inputs),
            'effective_from' => '2026-01-01',
        ], $this->curator());

        self::assertSame([], $recordProblems);
        self::assertInstanceOf(LegalRuleVersion::class, $version);

        $rules->markVersion($version, LegalRuleVersion::REVIEWED, $this->curator());
        $version = $version->fresh() ?? $version;

        $rules->cite($version, (int) $this->acceptedText()->id, 'Article 19(1)');
        $version = $version->fresh() ?? $version;

        [$approval] = $rules->requestActivation($version, $this->curator());
        self::assertInstanceOf(Approval::class, $approval);

        [$active, $problems] = $rules->activate($version, $this->approver(), (int) $this->decide($approval)->id);

        self::assertSame([], $problems);
        self::assertInstanceOf(LegalRuleVersion::class, $active);

        return $active;
    }

    private function pack(): CountryPack
    {
        if ($this->pack instanceof CountryPack) {
            return $this->pack;
        }

        [$pack, $problems] = app(CountryPackRegistry::class)->createPack([
            'jurisdiction_id' => $this->jurisdiction()->id,
            'topic' => 'value_added_tax',
            'code' => 'AE.vat',
            'title' => 'Value added tax',
            'title_ar' => 'ضريبة القيمة المضافة',
        ], $this->curator());

        self::assertSame([], $problems);
        self::assertInstanceOf(CountryPack::class, $pack);

        return $this->pack = $pack;
    }

    private function packVersion(): CountryPackVersion
    {
        if ($this->packVersion instanceof CountryPackVersion) {
            return $this->packVersion;
        }

        [$version, $problems] = app(CountryPackRegistry::class)->recordVersion($this->pack(), [
            'version_label' => '2026.01',
            'effective_from' => '2026-01-01',
        ], $this->curator());

        self::assertSame([], $problems);
        self::assertInstanceOf(CountryPackVersion::class, $version);

        return $this->packVersion = $version;
    }

    private function publish(CountryPackVersion $version): void
    {
        $packs = app(CountryPackRegistry::class);

        $packs->markVersion($version, CountryPackVersion::REVIEWED, $this->curator());
        $version = $version->fresh() ?? $version;

        self::assertSame([], app(PackDryRuns::class)->run($version, $this->curator())[1]);

        [$approval, $problems] = $packs->requestPublication($version, $this->curator());

        self::assertSame([], $problems);
        self::assertInstanceOf(Approval::class, $approval);

        [$published, $publishProblems] = $packs->publish(
            $version,
            $this->approver(),
            (int) $this->decide($approval)->id,
        );

        self::assertSame([], $publishProblems);
        self::assertInstanceOf(CountryPackVersion::class, $published);
    }

    private function decide(Approval $approval): Approval
    {
        app(LegalEntityContext::class)->resolve($this->approver());

        [$decided, $problems] = app(ApprovalGate::class)->approve(
            (int) $approval->id,
            $this->approver(),
            (string) $approval->payload_digest,
            null,
            'tax agent',
        );

        self::assertSame([], $problems);
        self::assertInstanceOf(Approval::class, $decided);

        $this->resolveForCurator();

        return $decided;
    }

    /**
     * One recorded fact, observed rather than proposed, so a rule may read it.
     *
     * @param  array<string, mixed>  $value
     */
    private function fact(string $key, array $value, string $from = '2026-01-01'): LegalEntityFact
    {
        /** @var LegalEntityFact $fact */
        $fact = LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity()->id,
            'fact_key' => $key,
            'value' => $value,
            'provenance' => LegalFactKey::OBSERVED,
            'effective_from' => $from,
            'recorded_at' => now(),
        ]);

        return $fact;
    }

    private function registration(string $registeredOn, string $number = 'TRN-FIRST'): LegalEntityRegistration
    {
        /** @var LegalEntityRegistration $registration */
        $registration = LegalEntityRegistration::query()->create([
            'legal_entity_id' => $this->entity()->id,
            'jurisdiction_id' => $this->jurisdiction()->id,
            'kind' => 'tax',
            'number' => $number,
            'status' => 'active',
            'registered_on' => $registeredOn,
            'effective_from' => $registeredOn,
        ]);

        return $registration;
    }

    private function freeZone(): Jurisdiction
    {
        /** @var Jurisdiction $zone */
        $zone = Jurisdiction::query()->create([
            'parent_id' => $this->jurisdiction()->id,
            'code' => 'AE-DU-DMCC',
            'level' => 'free_zone',
            'country_code' => 'AE',
            'name' => 'DMCC',
            'timezone' => null,
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
            'created_by' => $this->curator()->id,
        ]);

        return $zone;
    }

    private function entity(): LegalEntity
    {
        if ($this->entity instanceof LegalEntity) {
            return $this->entity;
        }

        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Deadline Fixture FZ-LLC',
            'country_code' => 'AE',
            'jurisdiction_id' => $this->jurisdiction()->id,
        ]);

        UserLegalEntityAccess::query()->create([
            'user_id' => $this->curator()->id,
            'legal_entity_id' => $entity->id,
        ]);

        $this->entity = $entity;
        $this->resolveForCurator();

        return $entity;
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
                'created_by' => $this->curator()->id,
            ],
        );

        return $jurisdiction;
    }

    private function acceptedText(): LegalSourceVersion
    {
        /** @var LegalSource $source */
        $source = LegalSource::query()->create([
            'country_code' => 'AE',
            'kind' => 'tax_authority',
            'name' => 'Fixture authority publication',
            'url' => 'https://tax.example.gov/fixture/'.bin2hex(random_bytes(4)),
            'original_language' => 'ar',
            'trust_tier' => 'official',
            'created_by' => $this->curator()->id,
        ]);

        $body = 'Fixture text '.bin2hex(random_bytes(8));

        /** @var LegalSourceVersion $version */
        $version = LegalSourceVersion::query()->create([
            'legal_source_id' => $source->id,
            'version_label' => '2026.01',
            'status' => LegalSourceVersion::ACCEPTED,
            'content_digest' => hash('sha256', $body),
            'normalised_digest' => hash('sha256', trim($body)),
            'original_text' => $body,
            'original_language' => 'ar',
            'effective_from' => '2026-01-01',
            // A rule enters into force only on a text somebody compared with the original.
            'verification_state' => LegalSourceVersion::HUMAN_VERIFIED,
            'reviewed_by' => $this->curator()->id,
            'reviewed_at' => now(),
            'recorded_by' => $this->curator()->id,
            'recorded_at' => now(),
        ]);

        return $version;
    }

    private function curator(): User
    {
        if ($this->curator === null) {
            $this->seedPermissions();
            $this->curator = $this->userWith([
                Permissions::LEGAL_VIEW,
                Permissions::LEGAL_MANAGE_JURISDICTIONS,
            ]);
        }

        return $this->curator;
    }

    private function approver(): User
    {
        if ($this->approver === null) {
            $this->seedPermissions();
            $this->approver = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES]);
        }

        return $this->approver;
    }

    private function resolveForCurator(): void
    {
        app(CompanyContext::class)->resolve($this->curator());
        app(LegalEntityContext::class)->resolve($this->curator());
    }

    /**
     * A statement PostgreSQL must refuse, checked inside a savepoint.
     *
     * Without the savepoint the first refusal aborts the whole `RefreshDatabase` transaction and
     * every later statement in the test fails with `25P02` instead of the constraint being tested.
     *
     * The failure is raised *after* the catch, not inside the `try`. A `self::fail()` in there is
     * itself a `Throwable`, so the catch swallows it and then asserts that its own message — which
     * names the constraint — contains the constraint's name. That assertion can never fail, and the
     * first draft of this helper had exactly that shape: every refusal test passed with the
     * constraint dropped. Found by dropping it and watching nothing notice.
     */
    private function assertRefused(callable $attempt, string $constraint): void
    {
        DB::beginTransaction();
        $message = null;

        try {
            $attempt();
        } catch (\Throwable $e) {
            $message = $e->getMessage();
        } finally {
            DB::rollBack();
        }

        self::assertNotNull($message, 'Expected '.$constraint.' to refuse this, but it was accepted.');
        self::assertStringContainsString($constraint, $message);
    }
}
