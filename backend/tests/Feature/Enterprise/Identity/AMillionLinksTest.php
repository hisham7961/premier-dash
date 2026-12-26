<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Identity;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\TestCase;

/** The queue of a company with a million links, of which two hundred thousand are questions: each page of it in less than 700 ms. */
final class AMillionLinksTest extends TestCase
{
    use EnterpriseWorld;
    use RefreshDatabase;

    private const int MOST_MS = 700;

    #[Test]
    public function a_page_of_the_queue_does_not_wait_for_a_million_links(): void
    {
        $this->openTheEnterprise();
        $of = $this->sources($this->ours);
        [$company, $store, $two] = [(int) $this->ours->id, (int) $of['store']->id, (int) $of['storeTwo']->id];
        // The keys of others are given by hand and right. Asking after each of a million would only measure the test.
        DB::statement('set local session_replication_role = replica');
        DB::statement(<<<'SQL'
            insert into fabric_entities (id, legal_entity_id, kind, name, state, lock_version, created_at, updated_at)
            select 5000000 + n, ?, (array['product', 'customer', 'order', 'campaign'])[1 + n % 4], case when n % 4 = 1 then null else 'Thing ' || n end, 'stands', 1, now(), now() from generate_series(1, 400000) n
            SQL, [$company]);

        foreach ([[$store, 'linked', 1, 400000], [$two, 'linked', 1, 400000], [$store, 'proposed', 1, 200000]] as $turn => [$source, $state, $from, $to]) {
            DB::statement(<<<'SQL'
                insert into fabric_entity_links (legal_entity_id, kind, fabric_entity_id, origin, connect_source_id, key, state, way, rule, rule_version, sureness, evidence, against, mark, worth, currency, valid_from)
                select ?, (array['product', 'customer', 'order', 'campaign'])[1 + n % 4], 5000000 + n, 'source:' || ?::bigint, ?::bigint, ? || n, ?, 'rule', case when ? = 'linked' then 'first_told' else 'same_name' end, 1, case when ? = 'linked' then 'certain' else 'likely' end,
                    '[]', '[]', md5(n::text), case when ? = 'proposed' then (n * 7919 % 100000)::numeric else null end, case when ? = 'proposed' then 'KWD' else null end, now()
                from generate_series(?::int, ?::int) n
                SQL, [$company, $source, $source, ['a', 'b', 'q'][$turn], $state, $state, $state, $state, $state, $from, $to]);
        }

        DB::statement('set local session_replication_role = origin');
        DB::statement('analyze fabric_entities');
        DB::statement('analyze fabric_entity_links');
        $this->assertSame(1_000_000, DB::table('fabric_entity_links')->count());
        $this->actingAs($this->owner);
        $at = "/api/v1/enterprise/companies/{$company}/matches";
        $this->getJson($at.'?size=1')->assertOk();

        foreach (['', '?kind=product', '?kind=order&sureness=likely&page=40', '?currency=KWD&page=200'] as $asked) {
            $told = $this->withinTime($at.$asked);
            $this->assertCount(25, $told['data'], $asked);
            $worth = array_map(static fn (array $one): float => (float) $one['worth']['value'], $told['data']);
            $this->assertSame($worth, [...collect($worth)->sortDesc()->values()], $asked);
        }

        $this->withinTime("{$at}/{$told['data'][0]['id']}");
    }

    /** @return array<string, mixed> the best of three: what else the machine does is not what is measured */
    private function withinTime(string $address): array
    {
        $took = [];

        for ($turn = 0; $turn < 3; $turn++) {
            $since = hrtime(true);
            $told = $this->getJson($address)->assertOk();
            $took[] = intdiv(hrtime(true) - $since, 1_000_000);
        }

        $this->assertLessThan(self::MOST_MS, min($took), $address.' took '.implode(', ', $took).' ms');

        return $told->json();
    }
}
