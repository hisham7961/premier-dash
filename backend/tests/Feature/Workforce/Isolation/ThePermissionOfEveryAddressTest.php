<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Isolation;

use App\Domain\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FillsEveryOffice;
use Tests\TestCase;

/** Each permission that an address of the center names, taken from somebody who holds them all: the address is closed to them at the next request. */
final class ThePermissionOfEveryAddressTest extends TestCase
{
    use FillsEveryOffice;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Queue::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo('2027-06-15 09:00:00');
        $this->openTheOffices();
    }

    /**
     * Where an address names one of several permissions, each of them opens it, so all of them are taken.
     */
    #[Test]
    public function every_address_asks_for_the_permission_it_names_and_is_closed_the_moment_that_is_taken_away(): void
    {
        $this->fillOffice($this->oursOffice, 200_000);
        $person = $this->holds('ours', 'gulf', 'riyadh');
        $this->signIn($person);
        $numbers = DB::table('permissions')->pluck('id', 'key');
        $by = [];

        foreach (self::addressesOf('', 'workforce') as [$verb, $uri, $route, $names]) {
            foreach (self::permissionsOf($route) as $permissions) {
                $by[$permissions][] = [$verb, $uri, self::at($route, ['office' => (int) $this->oursOffice->id] + array_fill_keys($names, 200_001))];
            }
        }

        $wrong = [];
        $told = 0;

        foreach ($by as $permissions => $addresses) {
            $its = array_map(static fn (string $one): int => (int) $numbers[$one], explode('|', $permissions));

            foreach ($addresses as [$verb, $uri, $address]) {
                DB::beginTransaction();
                $with = $this->ask($verb, $address);
                DB::rollBack();
                $person->permissionOverrides()->detach($its);
                $without = $this->ask($verb, $address);
                $person->permissionOverrides()->attach($its);

                // A record that is not there, or not there for them, is said to be nowhere before the permission is asked for.
                $closed = $without->status() === 404 || ($without->status() === 403 && $without->json('message') !== $with->json('message'));
                $without->status() === 403 && $told++;

                if (! $closed || $with->status() >= 500) {
                    $wrong[] = $verb.' '.$uri.' '.$permissions.' '.$with->status().' '.$without->status().' '.mb_substr((string) $without->getContent(), 0, 100);
                }
            }
        }

        $this->assertSame([], $wrong);
        $this->assertGreaterThan(400, $told);
    }

    /** @return list<string> as the addresses name them, `a|b` where one of them is enough */
    private static function permissionsOf(Route $route): array
    {
        return array_values(array_filter(array_map(static fn (mixed $one): ?string => is_string($one) && str_starts_with($one, 'permission:') ? substr($one, strlen('permission:')) : null, $route->gatherMiddleware())));
    }
}
