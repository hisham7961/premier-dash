<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Center;

use App\Domain\Access\Permissions as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KnocksOnDoors;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** What the specification asks to be allowed one by one is a right of its own, and holding every other one opens none of its addresses. */
final class EachRightOfItsOwnTest extends TestCase
{
    use KnocksOnDoors;
    use RefreshDatabase;
    use StrategyWorld;

    /** As it is named in the specification, and the right it is. */
    private const NAMED = [
        'view center' => [P::STRATEGY_VIEW],
        'manage company profile and digital assets' => [P::STRATEGY_MANAGE_PROFILE, P::STRATEGY_MANAGE_ASSETS],
        'configure watchlists/research' => [P::STRATEGY_MANAGE_WATCHLISTS],
        'view private data sources' => [P::STRATEGY_VIEW_SOURCES],
        'view finance in strategy' => [P::STRATEGY_VIEW_FINANCE],
        'use AI' => [P::STRATEGY_USE_AI],
        'manage provider budget' => [P::STRATEGY_MANAGE_RESEARCH],
        'evaluate sources' => [P::STRATEGY_EVALUATE_SOURCES],
        'create decisions/tasks' => [P::STRATEGY_PREPARE],
        'approve strategy' => [P::STRATEGY_APPROVE],
        'export' => [P::STRATEGY_EXPORT],
        'combined analysis' => [P::STRATEGY_VIEW_PORTFOLIO],
        'admin' => [P::STRATEGY_ADMINISTER],
    ];

    #[Test]
    public function everything_named_has_its_right_and_no_right_stands_for_two(): void
    {
        self::assertSame(1, preg_match('/Add granular permissions to (.+?)\. Server-side/', (string) file_get_contents(base_path('../docs/specifications/MASTER_V5.md')), $said));
        self::assertSame(array_keys(self::NAMED), preg_split('/, | and (?=admin$)/', $said[1]));

        $rights = array_merge(...array_values(self::NAMED));
        self::assertSame($rights, array_values(array_unique($rights)));
        self::assertEqualsCanonicalizing($rights, array_values(preg_grep('/^strategy\./', array_keys(P::catalogue())) ?: []));
    }

    #[Test]
    public function whoever_holds_everything_but_one_right_is_turned_away_wherever_it_is_asked_for(): void
    {
        Http::preventStrayRequests();
        Queue::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->openTheStrategy();
        $doors = [];

        foreach (self::doorsUnder('strategy/') as [$verb, $address, $route]) {
            foreach (self::costsOf($route) as $anyOf) {
                count($anyOf) === 1 && str_starts_with($anyOf[0], 'strategy.') && $doors[$anyOf[0]][] = [$verb, preg_replace('#/companies/\d+#', '/companies/'.$this->ours->id, $address, 1), array_diff($route->parameterNames(), ['entity']) !== []];
            }
        }

        self::assertEqualsCanonicalizing(array_merge(...array_values(self::NAMED)), array_keys($doors));
        [$open, $shut] = [[], []];

        foreach ($doors as $right => $its) {
            $without = $this->letInto($this->userWith(array_values(array_diff(array_keys(P::catalogue()), [$right])), array_map(static fn ($books): int => $books->id, array_values($this->books))), $this->ours);

            foreach ($its as [$verb, $address, $namesARecord]) {
                $status = $this->callAs($without, $verb, str_contains($address, '/strategy/group/') ? $address.'?entities='.$this->ours->id : $address)->status();
                $shut[$right] = ($shut[$right] ?? 0) + (int) ($status === 403);
                // A record that is not there is told as that before anything else, and so to everybody.
                $status === 403 || ($status === 404 && $namesARecord) || $open[] = "{$right} {$verb} {$address} {$status}";
            }
        }

        self::assertCount(count($doors), array_filter($shut), 'Each right has an address that was knocked on.');
        self::assertSame([], $open);
    }
}
