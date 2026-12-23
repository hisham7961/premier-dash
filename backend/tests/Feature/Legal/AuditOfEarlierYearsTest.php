<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Audit\AuditSubject;
use App\Domain\Legal\Audit\ComparedLine;
use App\Domain\Legal\Audit\DutiesOnRecord;
use App\Domain\Legal\Audit\FindingType;
use App\Domain\Legal\CountryPackRegistry;
use App\Domain\Legal\Derived\DealingFigure;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxRelief;
use App\Domain\Legal\Tax\TaxType;
use App\Jobs\CarryLegalAudit;
use App\Models\Approval;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Jurisdiction;
use App\Models\LegalAccountingImport;
use App\Models\LegalDocument;
use App\Models\LegalEntityCompany;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\Partner;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Bus\UniqueLock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\KeepsBooks;
use Tests\Support\LooksForAFigure;
use Tests\Support\NothingSoldBefore;
use Tests\Support\RecordsALegalEntity;
use Tests\Support\RunsATaxLedger;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/**
 * An audit of earlier years: what the law of each year asked for, and the tax on purchases, the tax held
 * back and the tax on profit, each beside what is on record.
 *
 * The place, its law, its authority and every amount are made up. Today is 10 December 2026, and nothing
 * is on file about the law of that place before 2025.
 */
final class AuditOfEarlierYearsTest extends TestCase
{
    use BuildsAnApprovedRule;
    use KeepsBooks;
    use LooksForAFigure;
    use RecordsALegalEntity;
    use RefreshDatabase;
    use RunsATaxLedger;
    use SignsInAfresh;

    private Company $another;

    private User $owner;

    private User $second;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company, $this->another] = $this->seedCompanies();
        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'ZZ', 'level' => 'country', 'country_code' => 'ZZ', 'name' => 'Fixtureland', 'name_ar' => 'بلاد التجربة',
            'timezone' => 'Asia/Kuwait', 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
        $this->entity = $this->anEntityOwning($this->company);
        $this->owner = $this->userWithEverything([(int) $this->company->id]);
        $this->second = $this->userWithEverything([(int) $this->company->id]);

        foreach ([$this->company, $this->another] as $company) {
            $this->openBook($company);
            $this->booksRead($company, '2026-12-09 22:00:00');
        }
    }

    #[Test]
    public function what_the_law_of_a_year_asked_for_stands_beside_what_is_recorded(): void
    {
        $this->formedOn('2024-01-01');
        $this->lawOnDuties();
        $this->recordOfDuties();
        $run = $this->audited(AuditSubject::DUTIES, '2025');

        // The law of 2024 is on file nowhere, and the year says so. The one that runs is not judged.
        self::assertSame(['2024' => 'not_checked', '2025' => 'examined', '2026' => 'not_checked'], array_column($run['periods'], 'state', 'key'));
        self::assertNotSame('', (string) $run['periods'][0]['reason']);
        self::assertSame(1, $run['periods'][0]['compared']['gaps']);

        $rules = array_column($run['opened']['rules'], null, 'kind');
        $says = static fn (string $kind): array => array_map(
            static fn (array $duty): array => [$duty['due_on'], $duty['shown_on'], $duty['stands']], $rules[$kind]['duties'],
        );

        // The limit was passed on 10 January and gives thirty days. The company registered on 1 March.
        self::assertSame([['2025-02-09', '2025-03-01', ComparedLine::AFTER_ITS_DAY]], $says(RuleOutcome::REGISTRATION_THRESHOLD));
        // The licence ended on 31 January, and the next one was given two weeks later.
        self::assertSame([['2025-01-31', '2025-02-15', ComparedLine::AFTER_ITS_DAY]], $says(RuleOutcome::RENEWAL_CYCLE));
        self::assertSame(DutiesOnRecord::WHAT_FOLLOWED, $rules[RuleOutcome::RENEWAL_CYCLE]['duties'][0]['shown_by']);
        self::assertSame([
            ['2025-04-28', '2025-05-15', ComparedLine::AFTER_ITS_DAY],
            ['2025-07-28', '2025-07-20', ComparedLine::ON_RECORD],
            ['2025-10-28', null, ComparedLine::NOTHING_ON_RECORD],
            ['2026-01-28', null, ComparedLine::NOTHING_ON_RECORD],
        ], $says(RuleOutcome::FILING_REQUIREMENT));

        // Nothing on record is told as that, with every duty it is about, and never as a breach.
        $silent = $this->found($run, FindingType::NOTHING_SHOWS_A_DUTY_WAS_MET);
        self::assertCount(1, $silent);
        self::assertSame(['2025'], $silent[0]['affected_periods']);
        self::assertContains($silent[0]['id'], $rules[RuleOutcome::FILING_REQUIREMENT]['finding_ids']);
        self::assertCount(3, $this->found($run, FindingType::DUTY_MET_AFTER_ITS_LAST_DAY));
    }

    #[Test]
    public function whoever_may_not_see_the_sales_is_not_told_that_a_limit_was_passed(): void
    {
        $this->formedOn('2024-01-01');
        $this->lawOnDuties();
        $this->recordOfDuties();
        $whole = $this->audited(AuditSubject::DUTIES, '2025');
        $seen = $this->opened((int) $whole['id'], '2025', $this->userWith([Permissions::LEGAL_VIEW], [(int) $this->company->id]));

        self::assertSame(['registration_limits', Permissions::FINANCE_VIEW], [$seen['withheld'][0]['what'], $seen['withheld'][0]['needs']]);
        self::assertNotContains(RuleOutcome::REGISTRATION_THRESHOLD, array_column($seen['opened']['rules'], 'kind'));
        self::assertCount(count($whole['findings']) - 1, $seen['findings']);
        self::assertSame($whole['periods'][1]['findings_count'] - 1, $seen['periods'][1]['findings_count']);
        self::assertSame(array_sum($whole['periods'][1]['compared']['counts']) - 1, array_sum($seen['periods'][1]['compared']['counts']));
        // The day it was passed and the day of the registration stand in nothing that is sent.
        self::assertStringNotContainsString('2025-01-10', (string) json_encode($seen));
    }

    /** The company is ten years old and on Odoo since May 2025. What it sold from January to April is in the books it kept before. */
    #[Test]
    public function a_year_its_books_begin_in_is_settled_by_neither_a_limit_nor_a_tax_until_somebody_speaks_for_its_first_months(): void
    {
        $this->formedOn('2015-01-01');
        LegalAccountingImport::query()->withoutLegalEntityScope()->delete();
        $this->lawOnDuties();
        $this->pack('FIX.profit', 'corporate_tax');
        $this->rule(RuleOutcome::RATE, ['rate' => '9', 'unit' => 'percent', 'tax' => TaxType::CORPORATE_INCOME], 'profit.standard', 'FIX.profit', 'corporate_tax', isLast: true);
        $this->sold('2025-05-10', '10000.000');
        $this->journalEntry($this->company, '2025-06-30', [['5000', '3000', '0'], ['1200', '0', '3000']]);
        $limit = function (): ?string {
            $rules = array_column($this->audited(AuditSubject::DUTIES, '2025')['opened']['rules'], null, 'kind');

            return $rules[RuleOutcome::REGISTRATION_THRESHOLD]['duties'][0]['stands'] ?? null;
        };
        $profit = fn (): array => array_column($this->audited(AuditSubject::PROFIT_TAX)['periods'], null, 'key')['FY2025'];

        self::assertSame(ComparedLine::NOT_SETTLED, $limit());
        self::assertSame('not_checked', $profit()['state']);
        self::assertStringContainsString('10 May 2025', (string) json_encode($profit()['reason']));

        // Under the limit, and that is now an answer: nothing was to be registered for.
        NothingSoldBefore::of((int) $this->entity->id);
        self::assertSame(ComparedLine::NOT_REACHED, $limit());
        // The books no longer hold the tax up. What is asked next is what the year before came to.
        self::assertSame('taxable_result_not_recorded', $profit()['unavailable_reason']);
    }

    /** The look back and the walk of the night answer the same question with one function. */
    #[Test]
    public function a_limit_passed_twice_in_a_year_is_dated_alike_by_the_look_back_and_by_the_night(): void
    {
        $this->formedOn('2024-01-01');
        $this->lawOnDuties();
        $this->sold('2025-03-10', '30000.000');
        $this->with($this->document($this->company, '2025-06-15', '10000.000', '0.000', 'out_refund'), 'ZZ', ['amount_untaxed_signed' => '-10000.000']);
        $this->sold('2025-11-20', '9000.000');

        $limits = array_values(array_filter($this->audited(AuditSubject::DUTIES, '2025')['opened']['rules'], static fn (array $rule): bool => $rule['kind'] === RuleOutcome::REGISTRATION_THRESHOLD));
        $night = app(LegalEntityContext::class)->runOnly((int) $this->entity->id, function (): LegalObligation {
            app(ObligationEngine::class)->evaluateEntity($this->entity->refresh(), CarbonImmutable::parse('2025-12-22'));

            return LegalObligation::query()->where('obligation_key', 'like', '%vat.registration%')->firstOrFail();
        });

        self::assertSame([['2025-03-10', '2025-04-09', ComparedLine::NOTHING_ON_RECORD]], array_map(static fn (array $duty): array => [$duty['happened_on'], $duty['due_on'], $duty['stands']], $limits[0]['duties']));
        self::assertSame(['2025-03-10', '2025-04-09'], [$night->applicability_reason['event']['on'], $night->due_on?->toDateString()]);
    }

    /** Beside a limit, and beside a registration that ended, stands the day the company registered. */
    #[Test]
    public function whoever_may_not_see_tax_registrations_is_not_told_whether_the_company_registered(): void
    {
        $this->formedOn('2024-01-01');
        $this->lawOnDuties();
        $this->recordOfDuties();
        $this->pack('FIX.customs', 'customs_and_trade');
        $this->rule(RuleOutcome::RENEWAL_CYCLE, ['renews' => 'registration', 'every_months' => 12, 'notice_days' => 60], 'registration.renewal', 'FIX.customs', 'customs_and_trade', isLast: true);
        // The number of an importer ran out at the end of June, and the next was given eight days later.
        $this->registered('customs', '2024-07-01', '2024-07-01', '2025-06-30');
        $this->registered('customs', '2025-07-01', '2025-07-08');

        $whole = $this->audited(AuditSubject::DUTIES, '2025');
        $reader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::LEGAL_MANAGE_OBLIGATIONS], [(int) $this->company->id]);
        $seen = $this->opened((int) $whole['id'], '2025', $reader);
        $about = static fn (array $run, string $day): array => array_values(array_filter($run['findings'], static fn (array $one): bool => str_contains((string) json_encode($one['evidence']), $day)));

        self::assertSame([[], [], [['tax_registrations', Permissions::TAX_VIEW_REGISTRATIONS]]], [
            $whole['withheld'], array_intersect(array_column($seen['opened']['rules'], 'kind'), [RuleOutcome::REGISTRATION_THRESHOLD]),
            array_map(static fn (array $one): array => [$one['what'], $one['needs']], $seen['withheld']),
        ]);
        // The renewal of the licence is nobody's tax and stays.
        self::assertSame([2, 1], array_map(static fn (array $run): int => count(array_keys(array_column($run['opened']['rules'], 'kind'), RuleOutcome::RENEWAL_CYCLE, true)), [$whole, $seen]));

        foreach (['2025-03-01', '2025-07-08'] as $registeredOn) {
            self::assertCount(1, $about($whole, $registeredOn));
            self::assertStringNotContainsString($registeredOn, (string) json_encode($seen));
            // Nor is there anything to ask about for whoever guesses at its number.
            $this->callAs($reader, 'POST', $this->requestsAbout($about($whole, $registeredOn)[0]), ['note' => 'Look for the certificate'])->assertNotFound();
        }

        self::assertCount(count($whole['findings']) - 2, $seen['findings']);
        self::assertSame($whole['periods'][1]['findings_count'] - 2, $seen['periods'][1]['findings_count']);
        $this->callAs($reader, 'POST', $this->requestsAbout($seen['findings'][0]), ['note' => 'Look for the receipt'])->assertCreated();
    }

    #[Test]
    public function tax_on_purchases_is_held_against_the_rate_of_its_own_day(): void
    {
        $this->formedOn('2024-01-01');
        $this->pack('FIX.vat', 'value_added_tax');
        $this->rule(RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => TaxType::VAT], 'vat.first', until: '2025-06-30');
        $this->rule(RuleOutcome::RATE, ['rate' => '10', 'unit' => 'percent', 'tax' => TaxType::VAT], 'vat.later', from: '2025-07-01', isLast: true);
        $this->bought('2025-03-12', '2000.000', '100.000');
        $this->bought('2025-08-12', '3000.000', '300.000');
        // The rate of before, in a month in which it was the law no more.
        $this->bought('2025-09-12', '1000.000', '50.000');
        // The books of a company this entity does not own.
        $this->bought('2025-09-13', '7000.000', '350.000', of: $this->another);

        $run = $this->audited(AuditSubject::PURCHASE_TAX, by: 'year');
        $found = $this->found($run, FindingType::PURCHASE_TAX_AT_NO_RATE_IN_FORCE);

        self::assertCount(1, $found);
        self::assertSame(['2025'], $found[0]['affected_periods']);
        self::assertSame(['1000.000', '50.000'], [self::figure($found[0], 'purchases_base'), self::figure($found[0], 'tax_recorded')]);
        // 2024 ends before the first document that is held. It is not called clean.
        self::assertSame(['not_checked', 'before_coverage'], [$run['periods'][0]['state'], $run['periods'][0]['unavailable_reason']]);
    }

    #[Test]
    public function tax_held_back_and_tax_on_profit_are_set_beside_what_the_authority_set_them_at(): void
    {
        $this->aYearOfProfit();
        // Fifteen in every hundred of 600, and what the letter says is less than one dinar from it.
        $this->assessed(TaxType::WITHHOLDING, '90.400');
        // Nine in every hundred of 30,000 less 4,000, less 3,000, less 600.
        $this->assessed(TaxType::CORPORATE_INCOME, '1000.000');

        $held = $this->audited(AuditSubject::WITHHOLDING_TAX, by: 'year');
        self::assertSame([ComparedLine::ON_RECORD, 'returns'], self::line($held));
        self::assertSame([], [...$this->found($held, FindingType::TAX_ON_RECORD_DIFFERS_FROM_THE_RULES_OF_THEN), ...$this->found($held, FindingType::NOTHING_ON_RECORD_OF_A_TAX)]);

        $profit = $this->audited(AuditSubject::PROFIT_TAX);
        self::assertSame([ComparedLine::DIFFERS, 'returns'], self::line($profit));
        [$found] = $this->found($profit, FindingType::TAX_ON_RECORD_DIFFERS_FROM_THE_RULES_OF_THEN);
        self::assertSame(['1000.000', '2016.000'], [self::figure($found, 'tax_recorded'), self::figure($found, 'tax_estimated')]);
    }

    #[Test]
    public function a_tax_nobody_recorded_anything_about_is_told_as_that(): void
    {
        $this->aYearOfProfit();
        $run = $this->audited(AuditSubject::PROFIT_TAX);

        self::assertSame([ComparedLine::NOTHING_ON_RECORD, null], self::line($run));
        [$found] = $this->found($run, FindingType::NOTHING_ON_RECORD_OF_A_TAX);
        self::assertSame('2016.000', self::figure($found, 'tax_estimated'));
        self::assertArrayNotHasKey('tax_recorded', $found['figures']);
    }

    /** Nobody handed anything in for it, so it is not on record because the rules gave no tax. */
    #[Test]
    public function a_year_whose_tax_came_to_nothing_is_not_said_to_be_on_record(): void
    {
        $this->aYearUnderARelief('2025-01-01');
        $run = $this->audited(AuditSubject::PROFIT_TAX);

        self::assertSame([[ComparedLine::NO_TAX_CAME_OUT, null], []], [self::line($run), $run['findings']]);
    }

    #[Test]
    public function a_relief_that_began_two_weeks_before_a_year_ended_does_not_settle_the_year(): void
    {
        $this->aYearUnderARelief('2025-12-15');

        self::assertSame(ComparedLine::NOT_SETTLED, self::line($this->audited(AuditSubject::PROFIT_TAX))[0]);
    }

    private function aYearUnderARelief(string $since): void
    {
        $this->formedOn('2025-01-01');
        $this->pack('FIX.profit', 'corporate_tax');
        $this->rule(RuleOutcome::EXEMPTION, [
            'scope' => 'Small businesses', 'full' => true, 'treatment' => TaxRelief::EXEMPT, 'tax' => TaxType::CORPORATE_INCOME,
        ], 'profit.small', 'FIX.profit', 'corporate_tax', from: $since);
        $this->rule(RuleOutcome::RATE, ['rate' => '9', 'unit' => 'percent', 'tax' => TaxType::CORPORATE_INCOME], 'profit.standard', 'FIX.profit', 'corporate_tax', isLast: true);
        $this->sold('2025-03-05', '30000.000');
        $this->journalEntry($this->company, '2025-04-30', [['5000', '3000', '0'], ['1200', '0', '3000']]);
    }

    #[Test]
    public function what_was_recorded_before_a_company_came_to_odoo_is_not_said_to_be_missing(): void
    {
        LegalEntityCompany::query()->withoutLegalEntityScope()->where('legal_entity_id', $this->entity->id)->delete();

        foreach ([$this->owner, $this->second] as $person) {
            $this->let($person, $this->entity);
        }

        $this->aYearOfProfit();
        $this->assessed(TaxType::WITHHOLDING, '90.000', isOnOdoo: false);
        $this->assessed(TaxType::CORPORATE_INCOME, '2016.000', isOnOdoo: false);
        $this->link($this->entity, $this->company);

        self::assertSame([ComparedLine::ON_RECORD, 'returns'], self::line($this->audited(AuditSubject::WITHHOLDING_TAX, by: 'year')));
        self::assertSame([ComparedLine::ON_RECORD, 'returns'], self::line($this->audited(AuditSubject::PROFIT_TAX)));
    }

    #[Test]
    public function how_a_tax_on_profit_came_out_costs_what_the_report_about_it_costs(): void
    {
        $this->aYearOfProfit();
        $run = $this->audited(AuditSubject::PROFIT_TAX);
        // Everything the figures of a tax cost, and not what a profit costs.
        $seen = $this->opened((int) $run['id'], null, $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
        ], [(int) $this->company->id]));

        self::assertSame('finding_figures', $seen['withheld'][0]['what']);
        self::assertSame([null, 'not_permitted'], [$seen['findings'][0]['figures'], $seen['findings'][0]['figures_state']]);
        self::assertSame([null], array_unique(array_column($seen['periods'], 'compared')));
        self::assertFigureNowhere('2016', [$seen['findings'], $seen['periods']]);
    }

    #[Test]
    public function one_whose_job_was_lost_goes_on_and_no_second_one_runs_beside_it(): void
    {
        $this->formedOn('2024-01-01');
        $this->lawOnDuties();
        Queue::fake();
        $asked = ['subject' => AuditSubject::DUTIES, 'to' => '2026-12-09'];
        $run = $this->callAs($this->owner, 'POST', $this->address(), $asked)->assertCreated()->json('data');

        self::assertSame(['open', false, 3], [$run['state'], $run['waits_for_somebody'], $run['period_counts']['not_attempted']]);
        $this->callAs($this->owner, 'POST', $this->address(), $asked)->assertUnprocessable()->assertJsonPath('problems', ['the_same_is_under_way']);

        // While it works, asking it to go on starts nothing.
        $this->callAs($this->owner, 'POST', $this->address().'/'.$run['id'].'/passes')->assertOk();
        Queue::assertPushed(CarryLegalAudit::class, 1);

        // A worker lets go of the place it held in the queue as soon as it begins, and then it was cut off.
        $job = new CarryLegalAudit((int) $this->entity->id, (int) $run['id']);
        (new UniqueLock(Cache::store()))->release($job);
        $job->failed(null);
        self::assertTrue($this->opened((int) $run['id'])['waits_for_somebody']);
        $this->callAs($this->owner, 'POST', $this->address().'/'.$run['id'].'/passes')->assertOk()->assertJsonPath('data.waits_for_somebody', false);
        Queue::assertPushed(CarryLegalAudit::class, 2);

        // Nothing was heard of it for half an hour, and nobody said that it stopped.
        $this->travel(30)->minutes();
        self::assertTrue($this->opened((int) $run['id'])['waits_for_somebody']);
    }

    // ------------------------------------------------------------------ what is made up

    private function formedOn(string $day): void
    {
        $this->entity->forceFill(['country_code' => 'ZZ', 'formation_date' => $day])->save();
        $this->fact(LegalFactKey::FISCAL_PERIOD, ['start_month' => 1, 'start_day' => 1], $day);
    }

    /** @param  array<string, mixed>  $value */
    private function fact(string $key, array $value, string $from, ?string $to = null, ?LegalEntityFact $followedBy = null): LegalEntityFact
    {
        return LegalEntityFact::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'fact_key' => $key, 'value' => $value, 'provenance' => 'asserted', 'recorded_at' => now(),
            'effective_from' => $from, 'effective_to' => $to, 'superseded_by_id' => $followedBy?->id,
        ]);
    }

    /** What may be known of the law of a year begins with 2025. */
    private function pack(string $code, string $topic): void
    {
        $packs = app(CountryPackRegistry::class);
        [$pack, $problems] = $packs->createPack([
            'jurisdiction_id' => $this->jurisdiction->id, 'topic' => $topic, 'code' => $code, 'title' => 'Fixture pack', 'title_ar' => 'حزمة اختبارية',
        ], $this->ruleCurator());
        $this->assertNoProblems($problems, 'createPack');
        [, $problems] = $packs->recordVersion($pack, ['version_label' => '2026.01', 'effective_from' => '2025-01-01'], $this->ruleCurator());
        $this->assertNoProblems($problems, 'recordVersion');
    }

    /** @param  array<string, mixed>  $outcome */
    private function rule(string $kind, array $outcome, string $key, string $pack = 'FIX.vat', string $topic = 'value_added_tax', string $from = '2025-01-01', ?string $until = null, bool $isLast = false): void
    {
        $this->approvedRule($this->jurisdiction, $kind, $outcome, key: $key, packCode: $pack, topic: $topic, effectiveFrom: $from, publish: $isLast, effectiveTo: $until);
    }

    private function lawOnDuties(): void
    {
        $this->pack('FIX.vat', 'value_added_tax');
        $this->rule(RuleOutcome::DUE_DATE, ['anchor' => 'period_end', 'offset_days' => 28], 'vat.return.due');
        $this->rule(RuleOutcome::FILING_REQUIREMENT, ['form' => 'Synthetic return', 'frequency' => 'quarter', 'dated_by' => 'vat.return.due'], 'vat.return');
        $this->rule(RuleOutcome::DUE_DATE, ['anchor' => 'event_date', 'offset_days' => 30], 'registration.due');
        $this->rule(RuleOutcome::RENEWAL_CYCLE, ['renews' => 'licence', 'every_months' => 12, 'notice_days' => 60], 'licence.renewal');
        $this->rule(RuleOutcome::REGISTRATION_THRESHOLD, [
            'amount' => '25000', 'unit' => 'currency:KWD', 'measured_over' => 'rolling_12_months', 'measures' => DealingFigure::SALES_TO_COUNTRY,
            'dated_by' => 'registration.due', 'tax' => TaxType::VAT,
        ], 'vat.registration', isLast: true);
    }

    /** One limit passed, one licence renewed late, one return late, one in time, and no word about the rest. */
    private function recordOfDuties(): void
    {
        $this->sold('2024-03-01', '10.000');
        $this->sold('2025-01-10', '30000.000');
        $next = $this->fact(LegalFactKey::LICENCE, ['label' => 'Trade licence', 'issued_on' => '2025-02-15', 'expires_on' => '2026-02-14'], '2025-02-15');
        $this->fact(LegalFactKey::LICENCE, ['label' => 'Trade licence', 'issued_on' => '2024-02-01', 'expires_on' => '2025-01-31'], '2024-02-01', '2025-02-14', $next);
        $this->registered('vat', '2025-03-01', '2025-03-01');
        $this->handedIn('2025-Q1', '2025-01-01', '2025-03-31', '2025-05-15');
        $this->handedIn('2025-Q2', '2025-04-01', '2025-06-30', '2025-07-20');
    }

    private function registered(string $tax, string $from, string $on, ?string $to = null): void
    {
        LegalEntityRegistration::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $this->jurisdiction->id, 'kind' => $tax, 'tax_domain' => $tax, 'number' => 'EXAMPLE-1',
            'status' => 'active', 'provenance' => 'asserted', 'effective_from' => $from, 'effective_to' => $to, 'registered_on' => $on,
        ]);
    }

    /** A return with a receipt that a second person accepted. */
    private function handedIn(string $period, string $from, string $to, string $on): void
    {
        $duty = LegalObligation::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $this->jurisdiction->id, 'obligation_key' => 'value_added_tax:vat.return', 'topic' => 'value_added_tax',
            'origin' => LegalObligation::MANUAL, 'manual_provenance' => 'Written for this test.', 'applicability_reason' => [],
            'period_key' => $period, 'trigger_key' => '', 'period_start' => $from, 'period_end' => $to, 'recurrence' => 'periodic',
            'applicability' => 'yes', 'lifecycle_state' => LegalObligation::DRAFT, 'compliance_status' => LegalObligation::PENDING, 'determined_at' => now(),
        ]);
        LegalObligationEvidence::query()->withoutLegalEntityScope()->create([
            'legal_obligation_id' => $duty->id, 'legal_entity_id' => $this->entity->id, 'kind' => 'filing_receipt', 'shows' => LegalObligationEvidence::FULFILMENT, 'reference' => 'Receipt',
            'occurred_on' => $on, 'recorded_at' => now(), 'recorded_by' => $this->owner->id, 'review_state' => 'accepted', 'reviewed_by' => $this->second->id, 'reviewed_at' => now(),
            'provenance' => 'asserted',
        ]);
    }

    private function sold(string $on, string $amount, string $tax = '0.000'): void
    {
        $this->with($this->document($this->company, $on, $amount, $tax), 'ZZ');
    }

    /** With the sign Odoo gives what was bought. */
    private function bought(string $on, string $amount, string $tax, string $from = 'ZZ', ?Company $of = null): void
    {
        $this->with($this->document($of ?? $this->company, $on, $amount, $tax, 'in_invoice'), $from, ['amount_untaxed_signed' => '-'.$amount]);
    }

    /** @param  array<string, string>  $more */
    private function with(Invoice $document, string $country, array $more = []): void
    {
        $party = Partner::query()->withoutCompanyScope()->create([
            'odoo_connection_id' => $document->odoo_connection_id, 'odoo_id' => ++$this->bookOdooId, 'company_id' => $document->company_id,
            'name' => 'Fixture party', 'display_name' => 'Fixture party', 'is_company' => true, 'country_code' => $country, 'active' => true, 'synced_at' => now(),
        ]);
        $document->forceFill(['partner_id' => $party->id, 'partner_odoo_id' => $party->odoo_id, ...$more])->save();
    }

    /** 30,000 sold, 4,000 and 3,000 of cost, and 600 to a supplier abroad, by a company formed at the start of the year. */
    private function aYearOfProfit(): void
    {
        $this->formedOn('2025-01-01');
        $this->pack('FIX.profit', 'corporate_tax');
        $this->pack('FIX.held', 'withholding_tax');
        $this->rule(RuleOutcome::RATE, ['rate' => '9', 'unit' => 'percent', 'tax' => TaxType::CORPORATE_INCOME], 'profit.standard', 'FIX.profit', 'corporate_tax', isLast: true);
        $this->rule(RuleOutcome::RATE, ['rate' => '15', 'unit' => 'percent', 'tax' => TaxType::WITHHOLDING], 'held.services', 'FIX.held', 'withholding_tax', isLast: true);
        $this->sold('2025-03-05', '30000.000');
        $this->bought('2025-04-12', '4000.000', '0.000');
        $this->bought('2025-06-12', '600.000', '0.000', from: 'IN');
        $this->journalEntry($this->company, '2025-04-30', [['5000', '3000', '0'], ['1200', '0', '3000']]);
    }

    /** Set by a letter of the authority, which one person wrote down and a second agreed to. */
    private function assessed(string $tax, string $amount, bool $isOnOdoo = true): void
    {
        $letter = LegalDocument::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'classification' => 'tax_certificate', 'title' => 'Fixture letter', 'title_ar' => 'خطاب تجريبي', 'state' => LegalDocument::ACTIVE,
        ]);
        $asked = $this->callAs($this->owner, 'POST', '/api/v1/legal/entities/'.$this->entity->id.'/tax-liability-events', [
            ...($isOnOdoo ? ['company_id' => $this->company->id] : []),
            'jurisdiction_id' => $this->jurisdiction->id, 'tax' => $tax, 'period_from' => '2025-01-01', 'period_to' => '2025-12-31',
            'kind' => 'assessed', 'amount' => $amount, 'currency' => 'KWD', 'happened_on' => '2026-05-08', 'reason' => 'Written in the letter of the invented authority.', 'document_id' => $letter->id,
        ])->assertCreated();
        $waiting = Approval::query()->withoutGlobalScopes()->findOrFail($asked->json('data.approval.id'));
        $this->callAs($this->second, 'POST', '/api/v1/legal/approvals/'.$waiting->id.'/approval', ['seen_digest' => $waiting->payload_digest, 'qualification' => 'Tax agent'])->assertOk();
    }

    // ------------------------------------------------------------------ what is asked

    private function address(): string
    {
        return '/api/v1/legal/entities/'.$this->entity->id.'/audit-runs';
    }

    /** @param  array<string, mixed>  $finding */
    private function requestsAbout(array $finding): string
    {
        return '/api/v1/legal/entities/'.$this->entity->id.'/audit-findings/'.$finding['id'].'/remediation-requests';
    }

    /**
     * Asked for and carried to its end, which the queue of a test does at once.
     *
     * @return array<string, mixed>
     */
    private function audited(string $subject, ?string $period = null, ?string $by = null): array
    {
        $run = $this->callAs($this->owner, 'POST', $this->address(), array_filter(['subject' => $subject, 'frequency' => $by, 'to' => '2026-12-09']))->assertCreated()->json('data');
        self::assertSame(['complete', true], [$run['state'], $run['is_carried']]);

        return $this->opened((int) $run['id'], $period);
    }

    /** @return array<string, mixed> */
    private function opened(int $run, ?string $period = null, ?User $by = null): array
    {
        return $this->callAs($by ?? $this->owner, 'GET', $this->address().'/'.$run.($period === null ? '' : '?period='.$period))->assertOk()->json('data');
    }

    /**
     * @param  array<string, mixed>  $run
     * @return list<array<string, mixed>>
     */
    private function found(array $run, string $type): array
    {
        return array_values(array_filter($run['findings'], static fn (array $finding): bool => $finding['finding_type'] === $type));
    }

    /**
     * How the one line of 2025 stands and what it was set beside.
     *
     * @param  array<string, mixed>  $run
     * @return array{0: string, 1: string|null}
     */
    private static function line(array $run): array
    {
        $year = array_values(array_filter($run['periods'], static fn (array $period): bool => str_contains((string) $period['key'], '2025')));
        self::assertCount(1, $year[0]['compared']['taxes']);

        return [$year[0]['compared']['taxes'][0]['stands'], $year[0]['compared']['taxes'][0]['beside']];
    }

    /** @param  array<string, mixed>  $finding */
    private static function figure(array $finding, string $name): string
    {
        return (string) BigDecimal::of($finding['figures'][$name])->toScale(3);
    }
}
