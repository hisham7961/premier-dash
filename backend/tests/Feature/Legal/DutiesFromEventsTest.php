<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Calendar\HolidayLists;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Obligations\DueDatesAhead;
use App\Domain\Legal\Obligations\Happenings;
use App\Domain\Legal\Obligations\LicenceRenewals;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Rules\DutyEvent;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Status\EvaluationReplay;
use App\Jobs\EvaluateLegalObligations;
use App\Jobs\RenewLicences;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalAccountingImport;
use App\Models\LegalEntity;
use App\Models\LegalMonitoringRun;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvaluation;
use App\Models\Partner;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\NothingSoldBefore;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * A duty that begins with something that happened: once for each thing, dated by the rule that was
 * the law then, and taken back when the record it began with is. Every rule here is invented.
 */
final class DutiesFromEventsTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RecordsALegalEntity;
    use RefreshDatabase;

    private Company $company;

    private Jurisdiction $place;

    private LegalEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-22 09:00:00');
        $this->seedPermissions();
        [, $this->company] = $this->seedCompanies();
        $this->place = $this->placeOnTheMap('AE');
        $this->place->forceFill(['timezone' => 'Asia/Dubai'])->save();
        $this->entity = $this->entityOf($this->company, ['jurisdiction_id' => $this->place->id]);
    }

    #[Test]
    public function a_licence_near_its_end_is_renewed_once_under_the_rule_and_writing_it_down_again_adds_nothing(): void
    {
        $this->rule('duty.renewal', RuleOutcome::RENEWAL_CYCLE, ['renews' => 'licence', 'every_months' => 12, 'notice_days' => 60, 'days_before_end' => 30], publish: true);
        $licence = ['label' => 'Trade licence', 'issued_on' => '2026-02-01', 'expires_on' => '2027-02-01'];
        $this->factOn($this->entity, LegalFactKey::LICENCE, $licence);
        $this->factOn($this->entity, LegalFactKey::LICENCE, ['label' => 'Far from its end', 'expires_on' => '2027-09-30']);

        $this->walk();
        // The same licence, typed a second time and spaced differently.
        $this->factOn($this->entity, LegalFactKey::LICENCE, [...$licence, 'label' => 'Trade  LICENCE']);
        $this->walk();

        $duty = $this->under('duty.renewal')->sole();
        $this->assertSame(
            ['2027-02-01', '2027-01-02', 'yes', LegalObligation::DERIVED, 'event_driven'],
            [$duty->period_key, $duty->due_on->toDateString(), $duty->applicability, $duty->origin, $duty->recurrence],
        );
        $this->assertNotNull($duty->due_rule_version_id);

        // The plain reminder every licence has steps aside, so that one licence is one duty.
        app()->call([new RenewLicences((int) $this->entity->id), 'handle']);
        $this->assertCount(0, $this->all()->where('obligation_key', LicenceRenewals::DUTY)->where('lifecycle_state', '!=', LegalObligation::CLOSED));
    }

    #[Test]
    public function the_time_allowed_runs_from_the_day_it_happened_and_the_duty_goes_when_the_record_does(): void
    {
        $this->rule('duty.date', RuleOutcome::DUE_DATE, ['anchor' => 'event_date', 'offset_days' => 30]);
        $this->rule('duty.notice', RuleOutcome::EVENT_DUTY, ['form' => 'EXAMPLE-7', 'on_event' => DutyEvent::LICENCE, 'dated_by' => 'duty.date'], publish: true);
        $licence = $this->factOn($this->entity, LegalFactKey::LICENCE, ['label' => 'Example permit', 'issued_on' => '2026-12-01']);
        $this->factOn($this->entity, LegalFactKey::LICENCE, ['label' => 'Given years ago', 'issued_on' => '2021-03-01']);

        $told = $this->walk();
        $duty = $this->under('duty.notice')->sole();
        $this->assertSame(['2026-12-31', 1], [$duty->due_on->toDateString(), $told['too_long_ago']], 'one is counted and left to a look back');
        $this->assertEquals(['table' => 'legal_entity_facts', 'id' => (int) $licence->id], $duty->applicability_reason['event']['record']);
        $this->assertStringNotContainsString('Example permit', (string) json_encode($duty->getAttributes()), 'what the licence is called stays on the record');

        $licence->forceFill(['withdrawn_at' => now(), 'closing_note' => 'A mistake'])->save();
        $this->walk();
        $duty->refresh();
        $this->assertSame([LegalObligation::CLOSED, 'The record it began with was replaced or taken back.'], [$duty->lifecycle_state, $duty->closure_reason]);
    }

    #[Test]
    public function a_first_sale_is_read_from_this_companys_books_alone_and_left_open_where_they_do_not_say(): void
    {
        $abroad = $this->placeOnTheMap('KW', 'KW');
        $this->rule('duty.abroad', RuleOutcome::EVENT_DUTY, ['form' => 'EXAMPLE-9', 'on_event' => DutyEvent::FIRST_SALE_INTO_A_MARKET], publish: true);
        // Another company of the same account sold there first. It is nobody's first sale here.
        $other = Company::query()->withoutGlobalScopes()->whereKeyNot($this->company->id)->firstOrFail();
        $this->sale($other, 'KW', '2026-01-05');
        $first = $this->sale($this->company, 'KW', '2026-11-20');
        $this->sale($this->company, 'KW', '2026-12-10');
        $this->sale($this->company, 'AE', '2026-10-01');

        $this->walk();
        $duty = $this->under('duty.abroad')->sole();
        $event = $duty->applicability_reason['event'];
        $this->assertSame(['2026-11-20', 'KW', $first], [$event['on'], $event['country'], $event['record']['id']]);
        $this->assertSame((int) $this->place->id, (int) $duty->jurisdiction_id, 'the law at home asked, and not the law of '.$abroad->code);

        // The books begin on Odoo with these sales. Until somebody speaks for the months before, there may be an older one.
        LegalAccountingImport::query()->withoutLegalEntityScope()->delete();
        $this->walk();
        $duty->refresh();
        $this->assertSame(['unknown', Happenings::BOOKS_DO_NOT_GO_BACK], [$duty->applicability, $duty->applicability_reason['event']['doubt']]);
        NothingSoldBefore::of((int) $this->entity->id);

        // An earlier sale to somebody whose country nobody wrote down may have been there.
        $this->sale($this->company, null, '2026-11-02');
        $this->walk();
        $duty->refresh();
        $this->assertSame(['unknown', Happenings::A_SALE_WITH_NO_COUNTRY], [$duty->applicability, $duty->applicability_reason['event']['doubt']]);

        // And each answer that was kept comes out the same when it is worked out again.
        foreach (LegalObligationEvaluation::query()->withoutGlobalScopes()->where('legal_obligation_id', $duty->id)->get() as $kept) {
            $this->assertSame(EvaluationReplay::SAME, app(EvaluationReplay::class)->replay($kept)['verdict']);
        }
    }

    #[Test]
    public function the_next_dates_of_a_quarterly_return_move_off_a_day_off_and_a_renewal_has_one_a_year_on(): void
    {
        $this->rule('return.date', RuleOutcome::DUE_DATE, ['anchor' => 'period_end', 'offset_days' => 28, 'on_a_day_off' => 'next_working_day']);
        $this->rule('return.quarterly', RuleOutcome::FILING_REQUIREMENT, ['form' => 'EXAMPLE-1', 'frequency' => 'quarter', 'dated_by' => 'return.date']);
        $this->rule('duty.renewal', RuleOutcome::RENEWAL_CYCLE, ['renews' => 'certificate', 'every_months' => 12, 'notice_days' => 60], publish: true);
        // 28 April 2027 is a Wednesday, and an invented holiday.
        $this->place->forceFill(['weekend_days' => [6, 7], 'weekend_reference' => 'Example decree on the week'])->save();
        [, $problems] = app(HolidayLists::class)->record($this->place, 2027, true, 'Example decree on holidays', null, [
            ['on' => '2027-04-28', 'name' => 'Example day', 'name_ar' => 'يوم مثال'],
        ], $this->ruleCurator());
        $this->assertSame([], $problems);
        $this->factOn($this->entity, LegalFactKey::CERTIFICATE, ['label' => 'Example certificate', 'expires_on' => '2027-01-31']);
        $this->walk();

        $quarterly = $this->under('return.quarterly')->sole();
        $ahead = $this->inScope(fn (): array => app(DueDatesAhead::class)->of($quarterly, $this->entity));
        $this->assertSame('2026-Q4', $quarterly->period_key);
        $this->assertSame(
            [['2027-Q1', '2027-04-29', '2027-04-28'], ['2027-Q2', '2027-07-28', null], ['2027-Q3', '2027-10-28', null]],
            array_map(static fn (array $one): array => [$one['period_key'], $one['due_on'], $one['moved_from']], $ahead),
        );

        $renewal = $this->under('duty.renewal')->sole();
        $this->assertSame('2028-01-31', $this->inScope(fn (): array => app(DueDatesAhead::class)->of($renewal, $this->entity, 1))[0]['due_on']);
    }

    /** The night takes its turn in the database, so a schedule that fires twice works once. */
    #[Test]
    public function a_second_pass_in_the_same_slot_does_no_work_and_one_that_is_asked_for_does(): void
    {
        $this->rule('duty.renewal', RuleOutcome::RENEWAL_CYCLE, ['renews' => 'licence', 'every_months' => 12, 'notice_days' => 60], publish: true);
        $this->artisan('premier:evaluate-obligations')->assertSuccessful();
        $turn = $this->passes()->sole();
        $this->assertSame([LegalMonitoringRun::FINISHED, LegalMonitoringRun::BY_SCHEDULE, 'day:2026-12-22'], [$turn->state, $turn->cause, $turn->slot]);

        // Something a pass that worked would find.
        $this->factOn($this->entity, LegalFactKey::LICENCE, ['label' => 'Trade licence', 'expires_on' => '2027-02-01']);
        $this->travel(2)->hours();
        $this->artisan('premier:evaluate-obligations')->assertSuccessful();
        $this->assertCount(0, $this->under('duty.renewal'));
        $this->assertEquals($turn->getAttributes(), $this->passes()->sole()->getAttributes());

        $this->artisan('premier:evaluate-obligations', ['--again' => true])->assertSuccessful();
        $this->assertCount(1, $this->under('duty.renewal'));

        $this->travelTo('2026-12-23 09:00:00');
        $this->artisan('premier:evaluate-obligations')->assertSuccessful();
        $this->assertSame(['day:2026-12-22', 'day:2026-12-23'], $this->passes()->pluck('slot')->all());
        $this->assertCount(1, $this->under('duty.renewal'));
    }

    /** Held to one legal person from its first question to its last, and to the companies behind it. */
    #[Test]
    public function a_queued_pass_reads_one_entity_and_only_the_books_behind_it(): void
    {
        $this->placeOnTheMap('KW', 'KW');
        $this->rule('duty.abroad', RuleOutcome::EVENT_DUTY, ['form' => 'EXAMPLE-9', 'on_event' => DutyEvent::FIRST_SALE_INTO_A_MARKET], publish: true);
        $theirs = Company::query()->withoutGlobalScopes()->whereKeyNot($this->company->id)->firstOrFail();
        $other = $this->entityOf($theirs, ['name' => 'Another legal person', 'jurisdiction_id' => $this->place->id]);
        $this->sale($theirs, 'KW', '2026-11-20');

        $context = app(LegalEntityContext::class);
        $strayed = [];
        DB::listen(function (QueryExecuted $query) use ($context, &$strayed): void {
            if (str_contains($query->sql, '"legal_') && ($context->isUnscoped() || $context->ids() !== [(int) $this->entity->id])) {
                $strayed[] = $query->sql;
            }
        });
        app()->call([new EvaluateLegalObligations((int) $this->entity->id, null, true), 'handle']);

        $this->assertSame([], $strayed);
        $this->assertCount(0, $this->under('duty.abroad'), 'the other company sold there and this one did not');
        $this->assertSame([(int) $this->entity->id], $this->passes()->pluck('legal_entity_id')->map(intval(...))->all());
        $this->assertSame(0, LegalObligation::query()->withoutGlobalScopes()->where('legal_entity_id', $other->id)->count());
    }

    /** @param  array<string, mixed>  $outcome */
    private function rule(string $key, string $kind, array $outcome, bool $publish = false): void
    {
        $this->approvedRule($this->place, $kind, $outcome, key: $key, packCode: 'FIX.licensing', topic: 'licensing', effectiveFrom: '2020-01-01', publish: $publish);
    }

    private function sale(Company $by, ?string $country, string $on): int
    {
        $id = 900_000 + (int) DB::table('invoices')->count();
        $stamps = ['synced_at' => now(), 'created_at' => now(), 'updated_at' => now()];
        $to = Partner::query()->withoutCompanyScope()->create([
            'odoo_connection_id' => $by->odoo_connection_id, 'odoo_id' => $id, 'commercial_partner_odoo_id' => $id, 'company_id' => $by->id,
            'name' => 'Synthetic Counterparty', 'display_name' => 'Synthetic Counterparty', 'is_company' => true, 'country_code' => $country,
            'is_customer' => true, 'active' => true,
        ]);

        return (int) DB::table('invoices')->insertGetId([
            'odoo_connection_id' => $by->odoo_connection_id, 'odoo_id' => $id, 'company_id' => $by->id, 'name' => 'SYN/'.$id,
            'move_type' => 'out_invoice', 'state' => 'posted', 'payment_state' => 'not_paid', 'partner_id' => $to->id, 'partner_odoo_id' => $id,
            'commercial_partner_odoo_id' => $id, 'partner_name' => $to->name, 'invoice_date' => $on, 'date' => $on,
            'currency_code' => $by->currency_code, 'amount_untaxed' => '100', 'amount_tax' => '0', 'amount_total' => '100', 'amount_residual' => '100',
            'company_currency_code' => $by->currency_code, ...$stamps,
        ]);
    }

    /** @return array<string, mixed> */
    private function walk(): array
    {
        return $this->inScope(fn (): array => app(ObligationEngine::class)->evaluateEntity($this->entity->refresh()));
    }

    private function inScope(callable $what): mixed
    {
        return app(LegalEntityContext::class)->runOnly((int) $this->entity->id, $what(...));
    }

    /** @return Collection<int, LegalMonitoringRun> */
    private function passes(): Collection
    {
        return LegalMonitoringRun::query()->withoutLegalEntityScope()->where('subject', LegalMonitoringRun::RE_EVALUATION)->orderBy('id')->get();
    }

    /** @return Collection<int, LegalObligation> */
    private function all(): Collection
    {
        return LegalObligation::query()->withoutGlobalScopes()->where('legal_entity_id', $this->entity->id)->orderBy('id')->get();
    }

    /** @return Collection<int, LegalObligation> */
    private function under(string $rule): Collection
    {
        return $this->all()->where('obligation_key', 'licensing:'.$rule);
    }
}
