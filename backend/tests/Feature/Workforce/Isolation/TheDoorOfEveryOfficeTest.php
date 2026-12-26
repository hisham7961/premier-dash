<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Isolation;

use App\Domain\Access\Permissions;
use App\Models\User;
use App\Models\WorkforceOffice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FillsEveryOffice;
use Tests\TestCase;

/** Who comes in at the addresses of the center, asked at every one of them as the router has them. */
final class TheDoorOfEveryOfficeTest extends TestCase
{
    use FillsEveryOffice;
    use RefreshDatabase;

    /** What is for whoever may view an office and touches nothing but what is their own. */
    private const THEIR_OWN = [
        'POST offices/{office}/views' => 'a view they saved', 'DELETE offices/{office}/views/{view}' => 'a view they saved',
        'POST offices/{office}/orders/{order}/feedback' => 'what they think of a result, which changes nothing until somebody takes it up',
        'POST offices/{office}/knowledge' => 'what they propose to remember, which holds once somebody who may decides',
    ];

    /** The whole platform in numbers, without a name, for whoever administers it and could stop all of it. */
    private const OF_THE_PLATFORM = [
        'GET center/running' => Permissions::WORKFORCE_ADMINISTER, 'GET center/emergency/foreseen' => Permissions::WORKFORCE_ADMINISTER,
    ];

    /** Nothing of these is work: what stops is there to be used at any time, and what is known to everybody is of no office. */
    private const WHILE_OFF = ['POST center/emergency', 'PUT center/emergency/switches', 'POST center/public-knowledge', 'POST center/skills/{skill}/off'];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Queue::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo('2027-06-15 09:00:00');
        $this->openTheOffices();
    }

    /** @return iterable<string, array{0: string, 1: string, 2: int, 3: string}> who, the office, the answer, and what stands in it */
    public static function whoeverDoesNotComeIn(): iterable
    {
        yield 'somebody who holds every right in another company is told that it is not there' => ['stranger', 'twoBooksOffice', 404, 'not_found'];
        yield 'an adviser it engaged is told that it is not part of the engagement' => ['adviser', 'oursOffice', 403, 'outside_engagement'];
        yield 'who holds one of its two sets of books is told that' => ['half', 'twoBooksOffice', 403, 'part_of_the_books'];
        yield 'who holds one of its two sets of books is told that of the group as well' => ['half', 'groupOffice', 403, 'part_of_the_books'];
        yield 'who holds one company of a group is told that there is none' => ['oneOfTwo', 'groupOffice', 404, 'not_found'];
        yield 'who may read everything but the center' => ['without', 'oursOffice', 403, 'View the workforce center'];
        yield 'who may read the center but no group' => ['withoutGroup', 'groupOffice', 403, 'View the office of a group'];
        yield 'its owner, while the office is off' => ['officeOff', 'oursOffice', 403, 'workforce_is_off'];
        yield 'its owner, while the center is off' => ['centerOff', 'oursOffice', 403, 'workforce_is_off'];
    }

    #[Test]
    #[DataProvider('whoeverDoesNotComeIn')]
    public function every_address_of_an_office_has_the_same_answer_for(string $who, string $which, int $status, string $says): void
    {
        $office = $this->{$which};
        $this->fillOffice($office, 200_000);
        $this->signIn($this->someone($who));
        $who === 'officeOff' && $this->putOffice($office, WorkforceOffice::OFF);
        $before = self::rowsOfOffice($office);
        $other = [];
        $asked = 0;

        foreach (self::addressesOf('offices/{office}/', 'workforce') as [$verb, $uri, $route, $names]) {
            if (str_ends_with($who, 'Off') && in_array('while_off', array_map(static fn (string $one): string => Arr::last(explode(':', $one)), array_filter($route->gatherMiddleware(), is_string(...))), true)) {
                continue;
            }

            $answer = $this->ask($verb, self::at($route, ['office' => (int) $office->id] + array_fill_keys($names, 200_001)));
            $asked++;

            if ($answer->status() !== $status || ! str_contains((string) $answer->getContent(), $says)) {
                $other[] = $verb.' '.$uri.' '.$answer->status().' '.mb_substr((string) $answer->getContent(), 0, 120);
            }
        }

        $this->assertSame([], $other);
        $this->assertGreaterThan(250, $asked);
        $this->assertSame([], array_diff_assoc(self::rowsOfOffice($office), $before));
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

    /** What an address does not say by its middleware it asks inside: nobody who may only look changes anything. */
    #[Test]
    public function whoever_may_only_look_at_an_office_changes_nothing_of_it_at_any_address(): void
    {
        $this->fillOffice($this->oursOffice, 100_000, $this->owner);
        $this->signIn($this->userWith([Permissions::WORKFORCE_VIEW], [$this->books['ours']->id]));
        $changed = [];
        $tried = 0;

        foreach (self::addressesOf('offices/{office}/', 'workforce') as [$verb, $uri, $route, $names]) {
            $key = $verb.' '.substr($uri, strlen('/api/v1/workforce/'));

            if ($verb === 'GET' || isset(self::THEIR_OWN[$key])) {
                continue;
            }

            foreach (self::fewOf(array_values(array_diff($names, ['office'])), 100_000) as $numbers) {
                DB::beginTransaction();
                $before = self::rowsOfOffice($this->oursOffice);
                [$answer] = $this->askInFull($verb, self::at($route, $numbers + ['office' => (int) $this->oursOffice->id]), 100_001);
                $moved = array_keys(array_diff_assoc(self::rowsOfOffice($this->oursOffice), $before));
                DB::rollBack();
                $tried++;

                if ($moved !== [] || $answer->status() < 400 || $answer->status() >= 500) {
                    $changed[] = $key.' '.$answer->status().' '.implode(', ', $moved);
                }
            }
        }

        $this->assertSame([], array_values(array_unique($changed)));
        $this->assertGreaterThan(200, $tried);
    }

    /**
     * What is about the installation or about one person has no office in its address. Its settings stay open, so that
     * it can be turned on; what they say while it is off is the same whatever stands in the offices.
     */
    #[Test]
    public function off_the_center_tells_nothing_of_any_office_at_its_other_addresses_and_takes_no_work(): void
    {
        $this->fillOffice($this->oursOffice, 100_000, $this->owner);
        $this->turnTheWorkforce(false);
        $this->signIn($this->owner);
        [$before] = $this->elsewhere();
        $this->fillOffice($this->twoBooksOffice, 200_000, $this->owner);
        $this->fillOffice($this->groupOffice, 300_000, $this->owner);
        [$after, $done] = $this->elsewhere();

        $moved = array_keys(array_filter($after, static fn (mixed $answer, string $page): bool => $answer !== $before[$page], ARRAY_FILTER_USE_BOTH));
        $this->assertSame([], array_values(array_diff($moved, array_keys(self::OF_THE_PLATFORM))));
        $this->assertGreaterThan(15, count($after));
        $this->assertSame(self::WHILE_OFF, $done);

        // Nobody else is told those numbers.
        $this->turnTheWorkforce(true);
        $this->signIn($this->userWith([Permissions::WORKFORCE_VIEW, Permissions::WORKFORCE_STOP, Permissions::WORKFORCE_GOVERN], [$this->books['ours']->id]));

        foreach (array_keys(self::OF_THE_PLATFORM) as $page) {
            $this->ask('GET', '/api/v1/workforce/'.substr($page, 4).'?scope=everything')->assertForbidden();
        }
    }

    /** @return array{0: array<string, mixed>, 1: list<string>} what the pages say, and what was done at the addresses that do something */
    private function elsewhere(): array
    {
        [$said, $done] = [[], []];

        foreach (['center/', 'mine/'] as $door) {
            foreach (self::addressesOf($door, 'workforce') as [$verb, $uri, $route, $names]) {
                // What turns it on is the one thing there is to do.
                if (str_ends_with($uri, 'center/switch')) {
                    continue;
                }

                DB::beginTransaction();
                [$answer] = $this->askInFull($verb, self::at($route, array_fill_keys($names, 100_001)), 100_001);
                DB::rollBack();
                $this->assertLessThan(500, $answer->status(), $uri.' '.$answer->json('debug.message').$answer->json('debug.at'));
                $key = $verb.' '.substr($uri, strlen('/api/v1/workforce/'));
                $verb === 'GET' && $said[$key] = [$answer->status(), $answer->json()];
                $verb !== 'GET' && $answer->status() < 300 && $done[] = $key;
            }
        }

        return [$said, $done];
    }

    /** @return list<string> as the addresses name them, `a|b` where one of them is enough */
    private static function permissionsOf(Route $route): array
    {
        return array_values(array_filter(array_map(static fn (mixed $one): ?string => is_string($one) && str_starts_with($one, 'permission:') ? substr($one, strlen('permission:')) : null, $route->gatherMiddleware())));
    }

    private function someone(string $who): User
    {
        $everything = array_keys(Permissions::catalogue());
        $but = static fn (string $begins): array => array_values(array_filter($everything, static fn (string $one): bool => ! str_starts_with($one, $begins)));

        return match ($who) {
            'stranger' => $this->letInto($this->userWith($everything, [$this->books['theirs']->id]), $this->planned),
            'adviser' => $this->adviserOf(),
            'half' => $this->userWith($everything, [$this->books['ours']->id, $this->books['gulf']->id]),
            'oneOfTwo' => $this->userWith($everything, [$this->books['ours']->id]),
            'without' => $this->userWith($but('workforce.'), [$this->books['ours']->id]),
            'withoutGroup' => $this->userWith($but(Permissions::WORKFORCE_VIEW_GROUP), [$this->books['ours']->id, $this->books['gulf']->id, $this->books['riyadh']->id]),
            'officeOff' => $this->owner,
            'centerOff' => tap($this->owner, fn () => $this->turnTheWorkforce(false)),
        };
    }

    private function adviserOf(): User
    {
        $this->vouchedFor($this->adviser);

        return $this->adviser->refresh();
    }
}
