<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Reconcile;

use App\Jobs\Enterprise\TieWhatFollows;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\MoneyOnItsWay;
use Tests\Support\WorkersOfTheirOwn;
use Tests\TestCase;

/** The look that is due and the one somebody asked for go over the same days at the same moment, each on a connection of its own. */
final class TwoAtOnceTieTheSameTest extends TestCase
{
    use EnterpriseWorld;
    use MoneyOnItsWay;
    use WorkersOfTheirOwn;

    #[Test]
    public function three_workers_over_the_same_days_leave_one_tie_and_one_case_of_each(): void
    {
        $this->travelTo('2026-05-25 09:00:00');
        $this->openTheEnterprise();
        $at = $this->sources($this->ours);

        foreach (range(1, 40) as $nth) {
            $this->ordered($at['store'], (string) (1000 + $nth), '10', '2026-05-10');
            $this->charged($at['gateway'], "p-{$nth}", '10', '2026-05-10', ['order_number' => (string) (1000 + $nth)]);
        }

        // The bank is six short, and that is one case.
        $this->paidOut($at['gateway'], 'po-1', '400', '2026-05-14', array_map(static fn (int $nth): array => ['charge', "p-{$nth}", '10', '0'], range(1, 40)), ['reference' => 'PAY202677']);
        $this->moved($at['bank'], 'm-1', '394', '2026-05-16', 'PAY202677');

        $this->atOnce(self::class, array_fill(0, 3, [(string) $this->ours->id]));

        $this->assertSame(81, $this->countTies($this->ours));
        $this->assertSame(81, DB::table('fabric_ties')->where('state', 'tied')->whereNull('valid_to')->count());
        $this->assertSame(1, DB::table('fabric_cases')->where('kind', 'payout_bank')->count());
        $this->assertSame(0, DB::table('fabric_cases')->select('about_key')->groupBy('kind', 'about_kind', 'about_origin', 'about_key', 'currency')->havingRaw('count(*) > 1')->count());
        $this->assertSame(DB::table('fabric_cases')->count(), DB::table('fabric_case_steps')->where('what', 'opened')->count());
    }

    /** @return array<string, mixed> */
    public static function work(string $company): array
    {
        Date::setTestNow('2026-05-25 09:00:00');
        app()->call([new TieWhatFollows((int) $company, 30), 'handle']);

        return ['ties' => DB::table('fabric_ties')->count()];
    }
}
