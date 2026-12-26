<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Isolation;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FillsEveryOffice;
use Tests\TestCase;

/**
 * A record of another office by its number, at every address of the center as the router has them.
 *
 * The other office is one the reader holds as well, so nothing but the address keeps the two apart.
 */
final class EveryAddressOfAnOfficeTest extends TestCase
{
    use FillsEveryOffice;
    use RefreshDatabase;

    /** Counted from one in each office, or under its parent, so the same number is a record of both. */
    private const COUNTED_IN_EACH = ['number'];

    /** Pages about something no office here has: it takes more than a row to come to it. */
    private const NOTHING_OF_IT = [
        'deployments/{deployment}/officer' => 'an employee who stands behind an officer of the law or of strategy',
        'events' => 'a picture that was asked for before, as `WhatIsKeptAndRepeatedTest` does',
        'quality/advice/{advice}' => 'an advice, which is worked out of a month of work and has a name of its own in each office: AdviceTest',
        'layout/compare' => 'two versions of the house that were published',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Queue::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        // The clock stands still: what is looked at once a second or once a minute is asked for in no answer and not in another.
        $this->travelTo('2027-06-15 09:00:00');
        $this->openTheOffices();
    }

    #[Test]
    public function the_record_of_another_office_is_answered_as_one_that_never_was_at_every_address(): void
    {
        $this->fillOffice($this->oursOffice, 100_000);
        $this->fillOffice($this->theirsOffice, 200_000, $this->stranger);
        $this->fillOffice($this->groupOffice, 300_000);
        $this->signIn($this->holds('ours', 'theirs', 'gulf', 'riyadh'));
        $before = [self::rowsOfOffice($this->theirsOffice), self::rowsOfOffice($this->groupOffice)];
        $told = [];
        $walked = 0;

        foreach ($this->addressesWithNumbers() as [$verb, $uri, $route, $names]) {
            // An answer that was refused holds on to its request until somebody clears up.
            gc_collect_cycles();
            $last = Arr::last($names);
            $parents = array_slice($names, 0, -1);

            foreach ([200_000 => $this->stranger, 300_000 => $this->insider] as $from => $theirs) {
                foreach ($parents === [] ? [[]] : [array_fill_keys($parents, $from + 1), array_fill_keys($parents, 100_001)] as $above) {
                    $above += ['office' => (int) $this->oursOffice->id];
                    // With the parent of another office there is nothing below it either, whatever its number.
                    $isBelow = in_array($last, self::COUNTED_IN_EACH, true) && ($above[$parents[0] ?? ''] ?? 0) === 100_001;

                    if ($isBelow || ($from === 300_000 && $last === 'user')) {
                        continue;
                    }

                    [$never, $body] = $this->askInFull($verb, self::at($route, $above + [$last => $last === 'who' ? 'd990000' : self::NEVER]), 100_001);
                    [$never, $askedNever] = $this->counted($verb, self::at($route, $above + [$last => $last === 'who' ? 'd990000' : self::NEVER]), $body);

                    foreach ($this->numbersOf($last, $from, $theirs) as $number) {
                        [$answer, $asked] = $this->counted($verb, $address = self::at($route, $above + [$last => $number]), $body);
                        $walked++;

                        if ($answer->status() < 400 || $answer->status() >= 500 || $answer->status() !== $never->status() || $answer->json() !== $never->json() || self::headers($answer) !== self::headers($never)) {
                            $told[] = $verb.' '.$address.' '.$answer->status().' and not '.$never->status().' '.mb_substr((string) $answer->getContent(), 0, 160);
                        } elseif ($asked !== $askedNever && $last !== 'user') {
                            // All a clock could tell of a record is that more was read. A person is one of the platform: they are
                            // looked up, and then whether they reach this office.
                            $told[] = $verb.' '.$uri.' asks '.mb_substr(implode(' ; ', array_diff($asked, $askedNever)), 0, 300);
                        }
                    }
                }
            }
        }

        $this->assertSame([], $told);
        $this->assertGreaterThan(500, $walked);
        $this->assertSame($before, [self::rowsOfOffice($this->theirsOffice), self::rowsOfOffice($this->groupOffice)], 'asking changed something of theirs');
    }

    /** So that a walk that finds nothing of theirs says something. */
    #[Test]
    public function what_an_office_has_opens_for_whoever_it_is_open_to(): void
    {
        $this->fillOffice($this->oursOffice, 100_000, $this->owner);
        $this->signIn($this->owner);
        [$closed, $broken] = [[], []];

        foreach (self::addressesOf('offices/{office}/', 'workforce') as [$verb, $uri, $route, $names]) {
            if ($verb !== 'GET') {
                continue;
            }

            foreach (self::fewOf(array_values(array_diff($names, ['office'])), 100_000) as $numbers) {
                $numbers = array_replace($numbers, array_intersect_key(['user' => (int) $this->insider->id, 'number' => isset(self::wordsIn($route)['what']) ? 100_001 : 1], $numbers));
                [$answer] = $this->askInFull('GET', self::at($route, $numbers + ['office' => (int) $this->oursOffice->id, 'who' => 'd100001']), 100_001);
                $answer->status() < 500 || $broken[] = $uri.' '.mb_substr((string) $answer->getContent(), 0, 600);

                if ($answer->status() === 200) {
                    break;
                }
            }

            $answer->status() === 200 || $closed[substr($uri, strlen('/api/v1/workforce/offices/{office}/'))] = $answer->status().' '.mb_substr((string) $answer->getContent(), 0, 200);
        }

        $this->assertSame([], $broken);
        $this->assertSame([], array_diff_key($closed, self::NOTHING_OF_IT));
        $this->assertCount(count(self::NOTHING_OF_IT), $closed);
    }

    /** @return list<array{0: string, 1: string, 2: Route, 3: list<string>}> */
    private function addressesWithNumbers(): array
    {
        $found = [];

        foreach (self::addressesOf('offices/{office}/', 'workforce') as [$verb, $uri, $route, $names]) {
            $names = array_values(array_diff($names, ['office']));
            in_array('who', $route->parameterNames(), true) && $names = ['who'];
            $names === [] || $found[] = [$verb, $uri, $route, $names];
        }

        return $found;
    }

    /** @return list<int|string> */
    private function numbersOf(string $name, int $from, User $theirs): array
    {
        return match ($name) {
            'user' => [(int) $theirs->id],
            'who' => ['d'.($from + 1), 'd'.($from + 2), ...($from === 200_000 ? ['u'.$theirs->id] : [])],
            default => [$from + 1, $from + 2],
        };
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{0: TestResponse, 1: list<string>} the answer, and what the database was asked for it
     */
    private function counted(string $verb, string $address, array $body): array
    {
        DB::enableQueryLog();
        $answer = $this->asked($verb, $address, $body);
        DB::disableQueryLog();

        $asked = array_column(DB::getQueryLog(), 'query');
        DB::flushQueryLog();

        return [$answer, $asked];
    }

    /** @return array<string, list<string|null>> */
    private static function headers(TestResponse $answer): array
    {
        return array_diff_key($answer->headers->all(), array_flip(['date', 'x-request-id', 'server-timing']));
    }
}
