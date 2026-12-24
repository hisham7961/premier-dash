<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Isolation;

use App\Domain\Access\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FillsTheCenter;
use Tests\TestCase;

/**
 * Who comes in at the addresses of the center, asked at every one of them as the router has them, and that
 * what other companies have moves nothing on the pages of whoever does.
 */
final class TheDoorOfEveryAddressTest extends TestCase
{
    use FillsTheCenter;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Queue::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo('2027-06-15 09:00:00');
        $this->openTheStrategy();
    }

    /** @return iterable<string, array{0: string, 1: int, 2: string}> who, the answer, and what stands in it */
    public static function whoeverDoesNotComeIn(): iterable
    {
        yield 'somebody who holds other companies is told that it is not there' => ['stranger', 404, 'not_found'];
        yield 'an adviser it engaged is told that it is not part of the engagement' => ['adviser', 403, 'outside_engagement'];
        yield 'who holds one of its two sets of books is told that' => ['half', 403, 'part_of_the_books'];
        yield 'who may read everything but the center' => ['without', 403, 'View the strategic center'];
        yield 'its owner, while the center is off for it' => ['off', 403, 'strategy_is_off'];
    }

    #[Test]
    #[DataProvider('whoeverDoesNotComeIn')]
    public function every_address_about_a_company_has_the_same_answer_for(string $who, int $status, string $says): void
    {
        $this->fill($this->twoBooks, 200_000);
        $everything = array_keys(Permissions::catalogue());
        $this->signIn(match ($who) {
            'stranger' => $this->letInto($this->userWith($everything, [$this->books['ours']->id]), $this->planned),
            'adviser' => $this->engaged(),
            'half' => $this->userWith($everything, [$this->books['gulf']->id]),
            'without' => $this->userWith(array_values(array_filter($everything, static fn (string $one): bool => ! str_starts_with($one, 'strategy.'))), [$this->books['gulf']->id, $this->books['riyadh']->id]),
            'off' => $this->owner,
        });
        $who === 'off' && $this->turnFor($this->twoBooks, false);
        $before = self::rowsOf($this->twoBooks);
        $other = [];
        $asked = 0;

        foreach (self::addressesOf('companies/{entity}/') as [$verb, $uri, $route, $names]) {
            if ($who === 'off' && in_array('while_off', array_map(static fn (string $one): string => Arr::last(explode(':', $one)), array_filter($route->gatherMiddleware(), is_string(...))), true)) {
                continue;
            }

            $answer = $this->ask($verb, self::at($route, array_fill_keys($names, 200_001) + ['entity' => (int) $this->twoBooks->id]));
            $asked++;

            if ($answer->status() !== $status || ! str_contains((string) $answer->getContent(), $says)) {
                $other[] = $verb.' '.$uri.' '.$answer->status().' '.mb_substr((string) $answer->getContent(), 0, 120);
            }
        }

        $this->assertSame([], $other);
        $this->assertGreaterThan(300, $asked);
        $this->assertSame([], array_diff_assoc(self::rowsOf($this->twoBooks), $before));
    }

    /**
     * Companies with the same name, the same brand, the same offers, the same addresses and the same numbers in
     * Odoo, one of them held in part: nothing any of them has moves an answer about another, a list over several,
     * an order or a count.
     */
    #[Test]
    public function what_other_companies_have_moves_no_answer_about_this_one_and_none_over_several(): void
    {
        $this->signIn($this->letInto(
            $this->userWith(array_keys(Permissions::catalogue()), [$this->books['ours']->id, $this->books['gulf']->id]),
            $this->ownBooks,
            $this->planned,
        ));
        $of = ['ours' => 100_000, 'ownBooks' => 400_000, 'planned' => 500_000];

        foreach ($of as $which => $from) {
            $this->fill($this->{$which}, $from);
        }

        $this->everyPageOf($of);
        $before = $this->everyPageOf($of);
        $this->fill($this->twoBooks, 200_000);
        $this->fill($this->theirs, 300_000);
        $after = $this->everyPageOf($of);
        $moved = [];

        foreach ($before as $page => $was) {
            if ($was === $after[$page]) {
                continue;
            }

            [$was, $is] = array_map(static fn (array $one): array => Arr::dot([$one[0], json_decode($one[1], true)]), [$was, $after[$page]]);

            foreach ($was + $is as $place => $_) {
                if (($was[$place] ?? null) !== ($is[$place] ?? null)) {
                    $moved[] = $page.' '.$place.': '.mb_substr((string) json_encode([$was[$place] ?? null, $is[$place] ?? null], JSON_UNESCAPED_UNICODE), 0, 160);
                }
            }
        }

        $this->assertSame([], $moved);
        $this->assertGreaterThan(400, count(array_filter($before, static fn (array $answer): bool => $answer[0] === 200)));
    }

    /**
     * @param  array<string, int>  $companies  and from where their records are counted
     * @return array<string, array{0: int, 1: string}>
     */
    private function everyPageOf(array $companies): array
    {
        $answers = [];

        foreach ($companies as $which => $from) {
            foreach ($this->answersOf($this->{$which}, $from) as $page => $answer) {
                $answers[$which.' '.$page] = $answer;
            }
        }

        foreach (['group/', 'center/'] as $part) {
            foreach (self::addressesOf($part) as [$verb, $uri, $route, $names]) {
                if ($verb === 'GET') {
                    [$answer] = $this->askInFull($verb, self::at($route, array_fill_keys($names, 100_001)), 100_001);
                    $this->assertLessThan(500, $answer->status(), $uri);
                    $answers[$uri] = [$answer->status(), str_contains((string) $answer->headers->get('Content-Type'), 'json') ? (string) $answer->getContent() : ''];
                }
            }
        }

        return $answers;
    }
}
