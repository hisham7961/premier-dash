<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Modules\Controls\ControlVocabulary;
use App\Domain\Legal\Modules\Controls\InternalControls;
use App\Models\Company;
use App\Models\ComplianceControl;
use App\Models\ComplianceControlException;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalObligation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Internal controls, their tests and their exceptions — V4 §24 (R24.26, R24.27).
 *
 * Two rules, and each is enforced twice over because each fails quietly.
 *
 * **R24.26.** A control missing any of its five parts reports itself incomplete and is excluded
 * from every coverage count. The excluding is asserted in both directions: not counted as failing,
 * which would invite somebody to improve the number by deleting the definition, and not counted as
 * passing, which is the reassuring lie §4 exists to forbid.
 *
 * **R24.27.** An exception cannot be closed without recorded remediation evidence, and not by the
 * person whose test raised it. Both are asserted at the service AND at the database, because the
 * service check is the one a later session writes around.
 */
final class InternalControlTest extends TestCase
{
    use RefreshDatabase;

    // -----------------------------------------------------------------------------------
    // R24.26 — five parts, and the honest state of a control missing one
    // -----------------------------------------------------------------------------------

    #[Test]
    public function a_control_missing_a_part_names_which_part_rather_than_only_saying_incomplete(): void
    {
        // "Incomplete" with no detail is a state nobody can act on: whoever has to finish the
        // definition needs to know which part is missing without opening an editor to find out.
        $entity = $this->entity();

        $control = $this->control($entity, complete: false);

        self::assertFalse($control->isComplete());
        self::assertSame(
            ControlVocabulary::REQUIRED_PARTS,
            $control->missingParts(),
            'A control defined with none of the five should report all five.',
        );
    }

    #[Test]
    public function each_of_the_five_parts_is_missed_on_its_own(): void
    {
        // One assertion per part, because a completeness check that read four of five columns
        // would pass a single test written against the fifth and fail silently on the others.
        $entity = $this->entity();
        $owner = $this->userWith([Permissions::LEGAL_MANAGE_OBLIGATIONS]);
        $obligation = $this->obligation($entity);

        $complete = [
            'objective' => 'Every statutory return is reviewed before it is filed.',
            'objective_ar' => 'تُراجَع كل الإقرارات النظامية قبل تقديمها.',
            'legal_obligation_id' => $obligation->id,
            'owner_user_id' => $owner->id,
            'required_evidence' => ['reviewer_signoff'],
            'test_frequency' => ControlVocabulary::QUARTERLY,
        ];

        $drop = [
            'objective' => ['objective', 'objective_ar'],
            'addresses_a_risk_or_obligation' => ['legal_obligation_id'],
            'owner' => ['owner_user_id'],
            'required_evidence' => ['required_evidence'],
            'test_frequency' => ['test_frequency'],
        ];

        $nth = 0;

        foreach ($drop as $part => $columns) {
            $attributes = $complete;

            foreach ($columns as $column) {
                $attributes[$column] = $column === 'required_evidence' ? [] : null;
            }

            $nth++;
            $control = $this->control($entity, complete: false, overrides: $attributes, nth: $nth);

            self::assertSame([$part], $control->missingParts(), 'Dropping '.implode('+', $columns));
        }
    }

    #[Test]
    public function either_a_risk_or_an_obligation_satisfies_the_second_part(): void
    {
        $entity = $this->entity();
        $owner = $this->userWith([]);

        $withObligation = $this->control($entity, complete: true, nth: 1);
        self::assertTrue($withObligation->isComplete());

        // The same control with the obligation swapped for nothing at all is incomplete, which is
        // what makes the branch above a real alternative rather than a redundant one.
        $withNeither = $this->control($entity, complete: true, overrides: [
            'legal_obligation_id' => null,
            'owner_user_id' => $owner->id,
        ], nth: 2);

        self::assertSame(['addresses_a_risk_or_obligation'], $withNeither->missingParts());
    }

    #[Test]
    public function an_incomplete_control_is_excluded_from_both_halves_of_the_coverage_figure(): void
    {
        $entity = $this->entity();
        $tester = $this->userWith([Permissions::LEGAL_MANAGE_OBLIGATIONS]);

        $complete = $this->control($entity, complete: true, nth: 1);
        $this->control($entity, complete: false, nth: 2);
        $this->control($entity, complete: false, nth: 3);

        app(InternalControls::class)->recordTest(
            $complete,
            (int) $tester->id,
            ControlVocabulary::EFFECTIVE,
            '2026-10-01',
            '2026-12-31',
            ['reviewer_signoff:SYNTH-1'],
        );

        $coverage = app(InternalControls::class)->coverage();

        self::assertSame(
            1,
            $coverage->meta['denominator'],
            'Two incomplete controls were counted into the denominator, which makes an unfinished '
            .'definition read as a failing control.',
        );
        self::assertSame(1, $coverage->meta['numerator']);
        self::assertSame(2, $coverage->meta['controls_incomplete']);
        self::assertSame('100.00', (string) $coverage->value);

        // And badged as partial rather than as the whole picture, because two controls are
        // genuinely unaccounted for.
        self::assertSame(Metric::ESTIMATED, $coverage->state);
        self::assertStringContainsString('missing part of their definition', (string) $coverage->basis);

        // Each one named, so the gap is actionable.
        self::assertCount(2, $coverage->meta['incomplete_controls']);
        self::assertSame(
            ControlVocabulary::REQUIRED_PARTS,
            $coverage->meta['incomplete_controls'][0]['missing'],
        );
    }

    #[Test]
    public function a_scope_whose_controls_are_all_incomplete_reports_unavailable_not_nought(): void
    {
        $entity = $this->entity();
        $this->control($entity, complete: false);

        $coverage = app(InternalControls::class)->coverage();

        self::assertSame(Metric::UNAVAILABLE, $coverage->state);
        self::assertNull($coverage->value, 'Nought per cent effective reads as a framework that fails.');
        self::assertSame(1, $coverage->meta['controls_incomplete']);
    }

    #[Test]
    public function no_defined_control_is_unavailable_rather_than_a_clean_bill(): void
    {
        $this->entity();

        $coverage = app(InternalControls::class)->coverage();

        self::assertSame(Metric::UNAVAILABLE, $coverage->state);
        self::assertNull($coverage->value);
        self::assertStringContainsString('not the same as a framework that is working', (string) $coverage->detail);
    }

    #[Test]
    public function a_control_tested_outside_the_window_is_not_a_tested_control(): void
    {
        // The boundary. A control tested two years ago is not evidence that it works now, and a
        // coverage figure that counted it would say the framework is working when nobody has looked.
        $entity = $this->entity();
        $tester = $this->userWith([]);
        $control = $this->control($entity, complete: true);
        $asOf = CarbonImmutable::parse('2026-12-22T00:00:00Z');

        app(InternalControls::class)->recordTest(
            $control,
            (int) $tester->id,
            ControlVocabulary::EFFECTIVE,
            '2025-01-01',
            '2025-03-31',
            ['reviewer_signoff:SYNTH-OLD'],
            asOf: $asOf->subDays(400),
        );

        $coverage = app(InternalControls::class)->coverage($asOf, withinDays: 365);

        self::assertSame(0, $coverage->meta['numerator']);
        self::assertSame(1, $coverage->meta['controls_not_tested_in_window']);
        self::assertSame(365, $coverage->meta['window_days']);
    }

    #[Test]
    public function a_test_that_could_not_be_evaluated_counts_as_neither_outcome(): void
    {
        // §35: unknown is not compliant. And it is not a failure either — a control nobody could
        // test is not a control that was found wanting.
        $entity = $this->entity();
        $tester = $this->userWith([]);
        $control = $this->control($entity, complete: true);

        $result = app(InternalControls::class)->recordTest(
            $control,
            (int) $tester->id,
            ControlVocabulary::NOT_EVALUATED,
            '2026-10-01',
            '2026-12-31',
            [],
            note: 'The sample could not be drawn: the period is still open.',
        );

        self::assertNull($result['exception'], 'An unevaluated test is not a failure.');
        self::assertFalse($result['test']->wasEvaluated());

        $coverage = app(InternalControls::class)->coverage();

        self::assertSame(0, $coverage->meta['numerator']);
        self::assertSame(0, $coverage->meta['open_exceptions']);
    }

    #[Test]
    public function a_test_that_reached_a_result_examined_something(): void
    {
        $entity = $this->entity();
        $tester = $this->userWith([]);
        $control = $this->control($entity, complete: true);

        $this->expectException(\InvalidArgumentException::class);

        app(InternalControls::class)->recordTest(
            $control,
            (int) $tester->id,
            ControlVocabulary::EFFECTIVE,
            '2026-10-01',
            '2026-12-31',
            [],
        );
    }

    // -----------------------------------------------------------------------------------
    // R24.27 — the exception and what it takes to close one
    // -----------------------------------------------------------------------------------

    #[Test]
    public function a_failed_test_opens_an_exception_in_the_same_transaction(): void
    {
        $entity = $this->entity();
        $tester = $this->userWith([]);
        $control = $this->control($entity, complete: true);

        $result = app(InternalControls::class)->recordTest(
            $control,
            (int) $tester->id,
            ControlVocabulary::INEFFECTIVE,
            '2026-10-01',
            '2026-12-31',
            ['sample:SYNTH-12'],
        );

        self::assertInstanceOf(ComplianceControlException::class, $result['exception']);
        self::assertTrue($result['exception']->isOpen());
        self::assertSame((int) $tester->id, (int) $result['exception']->tested_by);
        self::assertSame((int) $control->owner_user_id, (int) $result['exception']->owner_user_id);
        self::assertNotSame('', trim((string) $result['exception']->description_ar));
    }

    #[Test]
    public function an_exception_cannot_be_closed_without_remediation_evidence(): void
    {
        [$exception, $tester] = $this->anException();
        unset($tester);
        $closer = $this->userWith([Permissions::LEGAL_APPROVE_ACTIONS]);

        try {
            app(InternalControls::class)->closeException($exception, (int) $closer->id, '   ');

            self::fail('A closure with no remediation evidence was accepted.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('remediation evidence', $e->getMessage());
        }

        self::assertTrue($exception->fresh()?->isOpen());
    }

    #[Test]
    public function the_person_whose_test_raised_an_exception_may_not_close_it(): void
    {
        [$exception, $tester] = $this->anException();

        try {
            app(InternalControls::class)->closeException(
                $exception,
                (int) $tester->id,
                'remediation:SYNTH-FIX-1',
            );

            self::fail('The tester closed their own exception.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('distinct from the tester', $e->getMessage());
        }

        self::assertTrue($exception->fresh()?->isOpen());
    }

    #[Test]
    public function the_database_refuses_the_tester_as_closer_even_if_the_service_is_bypassed(): void
    {
        // The CHECK exists because the service check is the one a later session writes around. It
        // can see the tester's id only because the composite foreign key carries it onto this row.
        [$exception, $tester] = $this->anException();

        $this->expectException(QueryException::class);

        ComplianceControlException::query()->whereKey($exception->id)->update([
            'state' => ControlVocabulary::EXCEPTION_CLOSED,
            'closed_by' => $tester->id,
            'closed_at' => now(),
            'remediation_evidence_reference' => 'remediation:SYNTH-FIX-1',
        ]);
    }

    #[Test]
    public function the_database_refuses_a_closure_with_no_evidence_reference(): void
    {
        [$exception] = $this->anException();
        $closer = $this->userWith([]);

        $this->expectException(QueryException::class);

        ComplianceControlException::query()->whereKey($exception->id)->update([
            'state' => ControlVocabulary::EXCEPTION_CLOSED,
            'closed_by' => $closer->id,
            'closed_at' => now(),
            'remediation_evidence_reference' => null,
        ]);
    }

    #[Test]
    public function a_closure_by_a_second_person_against_evidence_is_accepted(): void
    {
        [$exception, $tester] = $this->anException();
        $closer = $this->userWith([Permissions::LEGAL_APPROVE_ACTIONS]);

        $closed = app(InternalControls::class)->closeException(
            $exception,
            (int) $closer->id,
            'remediation:SYNTH-FIX-1',
        );

        self::assertFalse($closed->isOpen());
        self::assertSame((int) $closer->id, (int) $closed->closed_by);
        self::assertNotSame((int) $tester->id, (int) $closed->closed_by);
        self::assertNotNull($closed->closed_at);

        // And closing twice is refused: an already-closed exception reopened by a second closure
        // would overwrite who closed it and when.
        $this->expectException(\InvalidArgumentException::class);
        app(InternalControls::class)->closeException($closed, (int) $closer->id, 'remediation:SYNTH-FIX-2');
    }

    #[Test]
    public function an_open_exception_past_its_target_date_is_overdue_and_a_closed_one_is_not(): void
    {
        [$exception] = $this->anException();
        $closer = $this->userWith([]);
        $asOf = CarbonImmutable::parse('2026-12-22T00:00:00Z');

        $exception->forceFill(['target_date' => $asOf->subDay()->toDateString()])->save();

        self::assertTrue($exception->isOverdue($asOf));
        // The boundary: due today is not yet overdue.
        $exception->forceFill(['target_date' => $asOf->toDateString()])->save();
        self::assertFalse($exception->isOverdue($asOf));

        $exception->forceFill(['target_date' => $asOf->subDay()->toDateString()])->save();
        app(InternalControls::class)->closeException($exception, (int) $closer->id, 'remediation:SYNTH-FIX-3');

        self::assertFalse($exception->fresh()?->isOverdue($asOf));
    }

    // -----------------------------------------------------------------------------------
    // Isolation
    // -----------------------------------------------------------------------------------

    #[Test]
    public function another_entitys_controls_are_not_in_this_readers_coverage(): void
    {
        [, $first, $second] = $this->seedCompanies();
        $jurisdiction = $this->jurisdiction();

        $mine = $this->linkedEntity($first, 'Mine', $jurisdiction);
        $theirs = $this->linkedEntity($second, 'Theirs', $jurisdiction);

        $this->scopeWith($second);
        $this->control($theirs, complete: true);

        // Proving the fixture: under its own reader the control is counted.
        self::assertSame(1, app(InternalControls::class)->coverage()->meta['denominator']);

        $this->scopeWith($first);
        unset($mine);

        $coverage = app(InternalControls::class)->coverage();

        self::assertSame(
            Metric::UNAVAILABLE,
            $coverage->state,
            'Another legal person\'s control framework appeared in this reader\'s coverage.',
        );
        self::assertSame(0, $coverage->meta['controls_defined']);
    }

    // -----------------------------------------------------------------------------------
    // Fixtures
    // -----------------------------------------------------------------------------------

    /** @return array{0: ComplianceControlException, 1: User} */
    private function anException(): array
    {
        $entity = $this->entity();
        $tester = $this->userWith([]);
        $control = $this->control($entity, complete: true);

        $result = app(InternalControls::class)->recordTest(
            $control,
            (int) $tester->id,
            ControlVocabulary::INEFFECTIVE,
            '2026-10-01',
            '2026-12-31',
            ['sample:SYNTH-12'],
        );

        /** @var ComplianceControlException $exception */
        $exception = $result['exception'];

        return [$exception, $tester];
    }

    /** @param array<string, mixed> $overrides */
    private function control(
        LegalEntity $entity,
        bool $complete,
        array $overrides = [],
        int $nth = 0,
    ): ComplianceControl {
        $attributes = $complete
            ? [
                'objective' => 'Every statutory return is reviewed before it is filed.',
                'objective_ar' => 'تُراجَع كل الإقرارات النظامية قبل تقديمها.',
                'legal_obligation_id' => $this->obligation($entity, $nth)->id,
                'owner_user_id' => $this->userWith([])->id,
                'required_evidence' => ['reviewer_signoff'],
                'test_frequency' => ControlVocabulary::QUARTERLY,
            ]
            : [];

        /** @var ComplianceControl $control */
        $control = ComplianceControl::query()->withoutLegalEntityScope()->create($overrides + $attributes + [
            'legal_entity_id' => $entity->id,
            'control_key' => 'filing.review.'.$nth,
            'title' => 'Pre-filing review',
            'title_ar' => 'مراجعة ما قبل التقديم',
            'status' => ControlVocabulary::ACTIVE,
            'recorded_at' => now(),
        ]);

        return $control;
    }

    private function obligation(LegalEntity $entity, int $nth = 0): LegalObligation
    {
        /** @var LegalObligation $obligation */
        $obligation = LegalObligation::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'jurisdiction_id' => $entity->jurisdiction_id,
            'obligation_key' => 'value_added_tax:vat.return',
            'topic' => 'value_added_tax',
            'recurrence' => 'periodic',
            'period_key' => '2026-Q4-'.$nth,
            'period_start' => '2026-10-01',
            'period_end' => '2026-12-31',
            'trigger_key' => '',
            'origin' => LegalObligation::MANUAL,
            'manual_provenance' => 'Recorded by hand for an internal-control test.',
            'applicability' => 'yes',
            'applicability_reason' => [],
            'compliance_status' => LegalObligation::PENDING,
            'lifecycle_state' => LegalObligation::DRAFT,
            'determined_at' => now(),
        ]);

        return $obligation;
    }

    private function jurisdiction(): Jurisdiction
    {
        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->firstOrCreate(
            ['code' => 'AE'],
            [
                'level' => 'country',
                'country_code' => 'AE',
                'name' => 'AE Country',
                'name_ar' => 'دولة الإمارات',
                'timezone' => 'Asia/Dubai',
                'coverage_status' => 'active',
            ],
        );

        return $jurisdiction;
    }

    private function entity(): LegalEntity
    {
        [, $company] = $this->seedCompanies();

        $entity = $this->linkedEntity($company, 'Premier Synthetic Holding', $this->jurisdiction());

        $this->scopeWith($company);

        return $entity;
    }

    private function linkedEntity(Company $company, string $name, Jurisdiction $jurisdiction): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name,
            'country_code' => (string) $jurisdiction->country_code,
            'jurisdiction_id' => $jurisdiction->id,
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

    private function scopeWith(Company $company): void
    {
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $company->id]);
        app(CompanyContext::class)->resolve($reader, [(int) $company->id]);
        app(LegalEntityContext::class)->resolve($reader);
    }
}
