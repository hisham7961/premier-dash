<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Identity;

use App\Domain\Fabric\Keep\Forget;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\ThingsOfTheWorld;
use Tests\Support\WorkersOfTheirOwn;
use Tests\TestCase;

/** While the rules look at the customers of a company nobody is forgotten there, so no link is made of what was forgotten meanwhile. */
final class WhoIsForgottenWaitsForTheRulesTest extends TestCase
{
    use EnterpriseWorld;
    use ThingsOfTheWorld;
    use WorkersOfTheirOwn;

    #[Test]
    public function somebody_forgotten_while_the_rules_look_is_forgotten_once_they_are_done_and_stands_in_no_link(): void
    {
        $this->openTheEnterprise();
        $of = $this->sources($this->ours);
        $noor = $this->customerOf($this->ours, 'noor@customer.example');
        $this->sells($of['store'], '1', ['customer' => $noor]);
        $forget = fn (): int => $this->inCompany($this->ours, $this->owner, fn (): int => $this->app->make(Forget::class)->person($this->ours, 'email', 'noor@customer.example', $this->owner));
        $first = DB::getDefaultConnection();
        config(['database.connections.beside' => config('database.connections.'.$first)]);
        $came = null;

        DB::listen(function ($query) use (&$came, $first, $forget): void {
            // Everybody was gathered, and no link is written yet.
            if ($came !== null || ! str_contains($query->sql, 'create index on things_told (code)')) {
                return;
            }

            $came = 'done';
            DB::setDefaultConnection('beside');
            DB::statement("set lock_timeout = '300ms'");

            try {
                $forget();
            } catch (QueryException $waits) {
                $came = (string) $waits->getCode();
            } finally {
                DB::setDefaultConnection($first);
                DB::purge('beside');
            }
        });
        $this->look($this->ours, 'customer');

        $this->assertSame('55P03', $came, 'it waits for the rules');
        $this->assertCount(1, $this->hanging($this->ours, 'customer'));
        $this->assertGreaterThan(0, $forget());
        $this->look($this->ours, 'customer');
        $this->assertSame([0, 0], [DB::table('fabric_orders')->where('customer', $noor)->count(), DB::table('fabric_entity_links')->where('key', $noor)->count()]);
    }
}
