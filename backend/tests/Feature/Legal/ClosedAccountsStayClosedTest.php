<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Executives\StepAt;
use App\Domain\Ai\Executives\Steps\Profitability;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Simulation\SimulationDisclosure;
use App\Domain\Reporting\Definition\ReportPackages;
use App\Http\Support\ExportContents;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalExecutiveRun;
use App\Models\ReportExport;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\ClosesBooks;
use Tests\Support\KeepsBooksByHand;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * An account that somebody closed in the books a company keeps here is part of what the company turned
 * over. Whoever reads the open accounts could take them from that total, so every page that gives it asks
 * for the right to the closed ones: the company's page, what was traded, its limits, the forecast, a
 * scenario, the review of the executives and a package of a period.
 */
final class ClosedAccountsStayClosedTest extends TestCase
{
    use BuildsAnApprovedRule;
    use ClosesBooks;
    use KeepsBooksByHand;
    use RecordsALegalEntity;
    use RefreshDatabase;

    private LegalEntity $entity;

    private User $sees;

    private User $lacks;

    /** 471,123 on an account that is open and 312,001 on one that is closed: 783,124 together. */
    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-06-20 10:00:00');
        Storage::fake('local');
        $this->seedPermissions();
        $place = Jurisdiction::query()->create(['code' => 'AE', 'level' => 'country', 'country_code' => 'AE', 'name' => 'United Arab Emirates', 'name_ar' => 'الإمارات العربية المتحدة', 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN]);
        $this->entity = $this->entityOf(null, ['name' => 'Example Consulting', 'formation_date' => '2026-01-10', 'jurisdiction_id' => $place->id]);
        $this->approvedRule($place, 'registration_threshold', [
            'amount' => '900000', 'unit' => 'currency:AED', 'measured_over' => 'rolling_12_months', 'measures' => DerivedFigure::TURNOVER,
        ], key: 'vat.registration', packCode: 'AE.vat');

        $writes = $this->bookPerson(P::BOOKS_PREPARE, $this->entity);

        foreach (['Fees' => '471123', 'Licence of the owner' => '312001'] as $account => $amount) {
            $this->counted($this->callAs($writes, 'POST', self::bookAt($this->entity, 'entries'), [
                'entry_date' => '2026-05-03', 'amount' => $amount, 'description' => 'Sold', 'source_note' => 'Receipt',
                'debit_name' => 'Bank', 'debit_type' => 'asset', 'credit_name' => $account, 'credit_type' => 'income',
            ]), $writes);
        }

        $this->callAs($this->userWith([], isOwner: true), 'POST', self::bookAt($this->entity, 'closed-accounts'), ['name' => 'Licence of the owner'])->assertOk();

        $this->sees = $this->allBut();
        $this->lacks = $this->allBut(P::BOOKS_VIEW_SENSITIVE);
    }

    #[Test]
    public function what_was_turned_over_with_a_closed_account_in_it_is_given_to_whoever_may_open_that_account_and_to_nobody_else(): void
    {
        foreach (['twin' => '', 'dealings/traded' => '&from=2026-01-10&to=2026-06-20', 'thresholds' => ''] as $page => $over) {
            $address = $this->entityUrl($this->entity, $page).'?companies=all&entities=all'.$over;
            $this->assertStringContainsString('783124', (string) $this->callAs($this->sees, 'GET', $address)->assertOk()->getContent(), $page);

            $closed = (string) $this->callAs($this->lacks, 'GET', $address)->assertOk()->getContent();
            self::assertFigureNowhere('783124', $closed, $page);
            $this->assertStringContainsString(P::BOOKS_VIEW_SENSITIVE, $closed, $page.' names what is missing');
        }

        // That a limit is passed, and the day it will be, are the same figure in other words.
        $limit = $this->callAs($this->lacks, 'GET', $this->entityUrl($this->entity, 'thresholds').'?companies=all&entities=all');
        $this->assertSame([null, false], [$limit->json('data.thresholds.0.crossed'), $limit->json('meta.may_read_figures')]);
        $forecast = $this->entityUrl($this->entity, 'thresholds/forecast').'?companies=all&entities=all';
        $this->callAs($this->sees, 'GET', $forecast)->assertOk();
        $this->callAs($this->lacks, 'GET', $forecast)->assertForbidden();
    }

    #[Test]
    public function a_scenario_and_the_review_of_the_executives_ask_the_same(): void
    {
        $sold = fn (User $reader): Metric => SimulationDisclosure::visibleTo($reader)->soldBy($this->entity, '2026-06-20', static fn (): Metric => Metric::ok(BigDecimal::of('783124')));
        $this->actingIn($this->sees);
        $this->assertTrue($sold($this->sees)->isAvailable());
        $this->actingIn($this->lacks);
        $this->assertFalse($sold($this->lacks)->isAvailable());

        $run = new LegalExecutiveRun(['period_from' => '2026-05-01', 'period_to' => '2026-05-31', 'days_ahead' => 30]);
        $told = function (User $by) use ($run) {
            $this->actingIn($by);

            return app(Profitability::class)->take(new StepAt($run, $by, $this->entity, CarbonImmutable::parse('2026-06-20'), collect(), 0, collect()));
        };

        // What was worked out for one who may is kept behind the same right for whoever reads it later.
        $open = $told($this->sees);
        $this->assertStringContainsString('783124', (string) json_encode($open->figures()));
        $this->assertContains(P::BOOKS_VIEW_SENSITIVE, $open->permissions);

        $closed = $told($this->lacks);
        self::assertFigureNowhere('783124', $closed->figures());
        $this->assertNotContains(P::BOOKS_VIEW_SENSITIVE, $closed->permissions);
    }

    /** It carries the statements with every account in them, and takes what those take in these books. */
    #[Test]
    public function a_package_of_a_period_is_made_and_taken_only_with_the_rights_in_those_books(): void
    {
        $period = $this->openedPeriod($this->sees, $this->entity, ClosingScope::MONTH, '2026-05-15');
        $packages = "/api/v1/legal/closing/periods/{$period}/packages?companies=all&entities=all";
        $made = $this->callAs($this->sees, 'POST', $packages, ['kind' => ReportPackages::AUDIT])->assertCreated()->json('data');
        $file = "/api/v1/legal/closing/packages/{$made['id']}/download?companies=all&entities=all";
        $export = ReportExport::query()->latest('id')->firstOrFail();
        $this->callAs($this->sees, 'GET', $file)->assertOk();

        foreach ([P::BOOKS_VIEW_SENSITIVE, P::BOOKS_VIEW_STATEMENTS, P::BOOKS_EXPORT] as $missing) {
            $reader = $this->allBut($missing);
            $this->callAs($reader, 'POST', $packages, ['kind' => ReportPackages::AUDIT])->assertForbidden();
            $this->callAs($reader, 'GET', $file)->assertForbidden()->assertJsonPath('permission', $missing);
            $this->actingIn($reader);
            $this->assertFalse(ExportContents::readableBy($export, $reader), $missing);
            $this->assertSame($missing, ExportContents::whatIsMissing($export, $reader));
        }
    }

    /** Every permission there is but these. */
    private function allBut(string ...$missing): User
    {
        return $this->mayOpen($this->entity, $this->userWith(array_values(array_diff(array_keys(P::catalogue()), $missing)), []));
    }
}
