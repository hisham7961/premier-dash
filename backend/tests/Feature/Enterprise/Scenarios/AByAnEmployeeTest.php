<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Scenarios;

use App\Models\LegalEntity;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PlaysAScene;
use Tests\Support\TheOneWay;
use Tests\TestCase;

/**
 * Scenario A, the part of the employees: two companies are paid out under one number, and one specialist works in the
 * office of each. In dinars, worked out by hand:
 *
 *                            here                          there
 *   payout P-1, PAYOUT-0001  900.000 - 26.750 = 873.250    630.000 - 19.000 = 611.000
 */
final class AByAnEmployeeTest extends TestCase
{
    use PlaysAScene;
    use RefreshDatabase;
    use TheOneWay;

    private const array PAID = ['ours' => ['873.250', '900.000', '26.750'], 'theirs' => ['611.000', '630.000', '19.000']];

    #[Test]
    public function one_employee_in_two_offices_reads_in_each_what_is_of_its_company(): void
    {
        $this->openTheWay();
        $this->turnTheEnterprise(true);
        $this->theProvidersAnswer();

        foreach (['ours' => $this->ours, 'theirs' => $this->theirs] as $at => $company) {
            $this->turnTheEnterprise(true, $company);
            $this->isPaidOut($company, ...self::PAID[$at]);
        }

        $this->anHourGoesBy();
        $this->theHouseWorks();
        $here = $this->isAtWorkAlready('cash_flow_analyst', isShared: true);
        $there = $this->in('theirs', fn (): array => $this->isAtWorkAlready('cash_flow_analyst', isShared: true, asIn: $here['id']));
        self::assertSame(1, DB::table('workforce_deployments')->whereIn('id', [$here['id'], $there['id']])->distinct()->count('employee_id'), 'one specialist, in two offices');

        $ours = $this->given($here['id']);
        $theirs = $this->in('theirs', fn (): int => $this->given($there['id']));
        $this->theClockComesBy();

        foreach (['ours' => [$ours, '611'], 'theirs' => [$theirs, '873.25']] as $at => [$order, $ofTheOther]) {
            $told = $this->in($at, fn (): string => $this->told($order));
            self::assertStringContainsString(self::PAID[$at][0], $told);
            self::assertStringNotContainsString($ofTheOther, $told);
        }

        // Whoever is there cannot open the work of here by its number, nor give any to who sits here, nor name this company.
        $this->in('theirs', function () use ($ours, $here): void {
            $this->asks('gives', 'GET', 'orders/'.$ours)->assertNotFound();
            $this->asks('gives', 'GET', 'deployments/'.$here['id'])->assertNotFound();
            self::assertContains($this->asks('gives', 'POST', 'orders', self::work($here['id']))->status(), [404, 422]);
            $gives = $this->who('gives');
            $this->at = 'ours';
            $this->asks($gives, 'GET', 'orders/'.$ours)->assertNotFound();
            $this->asks($gives, 'POST', 'orders', self::work($here['id']))->assertNotFound();
        });
        self::assertSame(2, DB::table('workforce_orders')->count());
    }

    private function isPaidOut(LegalEntity $company, string $came, string $of, string $fee): void
    {
        $this->at($company, 'invented_pay', 'pay-1', ['payouts' => [['key' => 'P-1', 'state' => 'paid', 'reference' => 'PAYOUT-0001', 'currency' => 'KWD', 'amount' => $came, 'gross' => $of, 'fees' => $fee, 'made_on' => '2026-05-10', 'expected_on' => '2026-05-12', 'changed_at' => '2026-05-10T09:00:00Z']]]);
        // A payer of the same name is read already; that this is another one, a person says.
        $this->connects($this->owner, $company, 'invented_pay', isAnother: $company->is($this->theirs));
    }

    private function given(int|string $employee): int
    {
        return $this->does('gives', 'POST', 'orders', self::work($employee))['id'];
    }

    /** @return array<string, mixed> */
    private static function work(int|string $employee): array
    {
        return ['title' => 'The payouts', 'purpose' => 'To know what was paid out', 'to' => 'd'.$employee, 'expects' => ['result' => 'What did not agree'], 'input' => ['method' => 'settlement_review', 'period' => ['from' => '2026-05-01', 'to' => '2026-05-31']], 'begins' => true];
    }

    /** The result as whoever asked for it reads it, and all that is kept of the way there. */
    private function told(int $order): string
    {
        self::assertSame('in_review', $this->stands($order));

        return json_encode([$this->does('gives', 'GET', 'orders/'.$order), DB::table('workforce_run_steps')->whereIn('run_id', DB::table('workforce_runs')->where('order_id', $order)->select('id'))->pluck('result'), DB::table('workforce_deliverables')->where('order_id', $order)->pluck('content')], JSON_THROW_ON_ERROR);
    }
}
