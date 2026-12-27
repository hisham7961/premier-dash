<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Trust;

use App\Domain\Fabric\Contracts\Covered;
use App\Models\ConnectAccount;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\TrustWorld;
use Tests\TestCase;

/** Ten stores that told a hundred thousand orders each: how far they can be trusted is there within two seconds. */
final class TenSourcesAndAMillionRowsTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use RefreshDatabase;
    use TrustWorld;

    #[Test]
    public function the_pages_answer_within_two_seconds(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-05-21 09:00', 'UTC'));
        $this->openTheTrust();
        $this->sold('store', ['1' => ['2026-05-04', '10']]);
        $account = ConnectAccount::query()->withoutLegalEntityScope()->findOrFail($this->at['store']->connect_account_id);
        $stores = [(int) $this->at['store']->id];

        while (count($stores) < 10) {
            $stores[] = (int) $this->giveSource($account, $this->ours, 'store', 'many-'.count($stores))->id;
        }

        $other = implode(', ', array_diff(Schema::getColumnListing('fabric_orders'), ['id', 'key', 'connect_source_id', 'on_day']));
        // Asking after the key of each of a million would only measure the test.
        DB::statement('set local session_replication_role = replica');
        DB::statement("insert into fabric_orders (key, connect_source_id, on_day, {$other}) select 'm' || n, (?::bigint[])[1 + n % 10], date '2026-05-20' - n % 700, {$other} from fabric_orders, generate_series(1, 1000000) n", ['{'.implode(',', $stores).'}']);
        DB::statement('set local session_replication_role = origin');
        DB::statement('analyze fabric_orders');
        $now = CarbonImmutable::now();
        $this->readings(...array_map(static fn (int $one): Covered => new Covered($one, 'orders', Covered::WHOLE, $now->subYears(3), $now, [], $now, $now, $now, 0, 0, 60), $stores));
        DB::table('fabric_trust_targets')->insert(['legal_entity_id' => $this->ours->id, 'dataset' => 'orders', 'version' => 1, 'whole_from' => '2024-06-01', 'state' => 'stands', 'because' => 'Agreed', 'proposed_by' => $this->insider->id, 'decided_by' => $this->owner->id, 'decided_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($this->insider)->getJson('/api/v1/enterprise/center')->assertOk();

        foreach (['views/data.trust?companies[]='.$this->ours->id, 'companies/'.$this->ours->id.'/trust/conflicts', 'companies/'.$this->ours->id.'/trust/authorities'] as $page) {
            $this->app->forgetScopedInstances();
            $begun = hrtime(true);
            $this->actingAs($this->insider)->getJson('/api/v1/enterprise/'.$page)->assertOk();
            $this->assertLessThan(2.0, (hrtime(true) - $begun) / 1e9, $page);
        }
    }
}
