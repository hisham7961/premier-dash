<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Isolation;

use App\Domain\Access\Permissions as P;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FillsEveryCompany;
use Tests\TestCase;

/**
 * The record of another company by its number, at every address of the center as the router has them.
 *
 * Three companies have a row in every table, with the same keys, names and amounts. One is the reader's own, one belongs
 * to the same owner, one to somebody else. An address that takes a word nobody told the walk makes it red.
 */
final class EveryWayInTest extends TestCase
{
    use FillsEveryCompany;
    use RefreshDatabase;

    /** So much above a number of theirs stands one that never was. */
    private const FURTHER = 50_000;

    /** Pages about something that takes more than a row, and the test that opens them. */
    private const MORE_THAN_A_ROW = [
        'views/what-if/scenarios/{scenario}' => 'a scenario with what it came to: AQuestionIsTriedAndKeptTest',
        'views/what-if/scenarios/{scenario}/board' => 'the same on paper: AQuestionIsTriedAndKeptTest',
        'views/what-if/scenarios/compare' => 'two of them: AQuestionIsTriedAndKeptTest',
        'companies/{entity}/accounts/{account}/versions/{version}' => 'a newer version of its connector: FromOneVersionToTheNextTest',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Queue::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        // The clock stands still: what is looked at once a minute is asked for in no answer and not in another.
        $this->travelTo('2027-06-15 09:00:00');
        $this->openTheEnterpriseToEveryRight();
        array_map($this->fillCompany(...), array_keys(self::FROM));
    }

    /** @return iterable<string, array{0: string}> */
    public static function readers(): iterable
    {
        yield 'a reader of one company' => ['one'];
        yield 'a reader of both who may not see them together' => ['both'];
    }

    #[Test]
    #[DataProvider('readers')]
    public function the_number_of_another_company_is_answered_as_one_that_never_was(string $who): void
    {
        $this->signIn($this->reader($who));
        $before = [self::rowsOf($this->ownBooks), self::rowsOf($this->theirs)];
        [$told, $walked] = [[], 0];

        foreach (self::everyAddress() as [$verb, $uri, $route, $names]) {
            if ($names === []) {
                continue;
            }

            gc_collect_cycles();
            $last = $names[array_key_last($names)];
            $parents = array_slice($names, 0, -1);

            foreach (['ownBooks', 'theirs'] as $which) {
                $from = self::FROM[$which];

                // Below a record of another company there is nothing, and below one's own there is nothing of theirs.
                foreach ($parents === [] ? [[]] : [array_fill_keys($parents, $from + 1), array_fill_keys($parents, self::FROM['ours'] + 1)] as $above) {
                    $never = $this->hereAt($route, $above + [$last => self::NEVER]);
                    [, $body] = $this->askInFull($verb, $never, self::FROM['ours'] + 1);
                    [$missing, $askedNever] = $this->counted($verb, $never, $body);

                    foreach (range($from + 1, $from + self::FEW) as $number) {
                        [$answer, $asked] = $this->counted($verb, $address = $this->hereAt($route, $above + [$last => $number]), $body);
                        $walked++;

                        if (self::isTold($answer, $missing)) {
                            $told[] = $verb.' '.$address.' '.self::says($answer).' and not '.$missing->status();
                        } elseif ($asked !== $askedNever) {
                            // All a clock could tell of a record is that more was read for it.
                            $told[] = $verb.' '.$uri.' asks '.mb_substr(implode(' ; ', array_diff($asked, $askedNever)), 0, 300);
                        }
                    }
                }
            }
        }

        self::assertSame([], array_values(array_unique($told)));
        self::assertGreaterThan(1000, $walked);
        self::assertSame($before, [self::rowsOf($this->ownBooks), self::rowsOf($this->theirs)], 'asking changed something of theirs');
    }

    #[Test]
    public function a_number_of_another_company_says_no_more_in_a_form_or_a_filter_than_one_that_never_was(): void
    {
        // Somebody who holds two of the companies, so that nothing but the address keeps those apart.
        $this->signIn($this->insider);
        DB::statement("select setval(pg_get_serial_sequence('users', 'id'), 400000)");
        $elsewhere = $this->letInto($this->userWith(self::everyRight(), [(int) $this->books['theirs']->id]), $this->theirs);
        $theirs = [self::rowsOf($this->ownBooks), self::rowsOf($this->theirs)];
        [$told, $sent, $wrote] = [[], 0, []];
        DB::listen(static function (QueryExecuted $asked) use (&$wrote): void {
            preg_match_all('/\b(?:insert into|update|delete from)\s+(?:only\s+)?"?(\w+)"?/i', $asked->sql, $in);
            $wrote = [...$wrote, ...$in[1]];
        });

        foreach (self::everyAddress() as [$verb, , $route, $names]) {
            foreach (self::fewOf($names, self::FROM['ours']) as $numbers) {
                gc_collect_cycles();
                $address = $this->hereAt($route, $numbers);
                DB::beginTransaction();
                [$answer, $body, $fields] = $this->askInFull($verb, $address, self::FROM['ours'] + 1);
                DB::rollBack();

                if ($answer->status() !== 404) {
                    break;
                }
            }

            $answer->status() < 500 || isset(self::MORE_THAN_A_ROW[substr($route->uri(), strlen('api/v1/enterprise/'))]) || $told[] = $verb.' '.$route->uri().' breaks: '.self::says($answer);

            foreach ($fields as $field) {
                $said = [];

                // Each is asked beside one a little higher that never was, so that what a field takes at most is the same for both.
                foreach ([self::FROM['ownBooks'] + 1, self::FROM['theirs'] + 1, (int) $elsewhere->id] as $number) {
                    foreach ([$number + self::FURTHER, $number] as $given) {
                        $with = $body;
                        str_ends_with($field, '.*') ? Arr::set($with, substr($field, 0, -2), [$given]) : Arr::set($with, str_replace('*', '0', $field), $given);
                        DB::beginTransaction();
                        $wrote = [];
                        $answer = $this->asked($verb, $address, $with);
                        $said[$given] = $answer->status().' '.preg_replace('/\d+/', '#', (string) $answer->getContent());
                        $changed = $given === $number ? array_filter([$this->ownBooks, $this->theirs], static fn (LegalEntity $one, int $at): bool => array_diff_assoc(self::rowsOf($one, array_values(array_unique($wrote))), $theirs[$at]) !== [], ARRAY_FILTER_USE_BOTH) : [];
                        DB::rollBack();
                        $sent++;
                        $changed === [] || $told[] = $verb.' '.$route->uri().' changes something of theirs by '.$field;
                    }

                    $said[$number] === $said[$number + self::FURTHER] || $told[] = $verb.' '.$route->uri().' tells by '.$field.' '.$number.': '.mb_substr($said[$number], 0, 160).' and not '.mb_substr($said[$number + self::FURTHER], 0, 160);
                }
            }
        }

        self::assertSame([], array_values(array_unique($told)));
        self::assertGreaterThan(400, $sent);
    }

    #[Test]
    public function nobody_is_told_anything_before_they_say_who_they_are(): void
    {
        [$told, $said] = [[], []];

        foreach (self::everyAddress() as [$verb, $uri, $route, $names]) {
            foreach ([self::FROM['ours'] + 1, self::NEVER] as $number) {
                $answer = $this->ask($verb, $this->hereAt($route, array_fill_keys($names, $number)));
                $said[] = (string) $answer->getContent();
                $answer->status() === 401 || $told[] = $verb.' '.$uri.' '.$answer->status();
            }
        }

        self::assertSame([], array_values(array_unique($told)));
        self::assertCount(1, array_unique($said));
    }

    /** So that a walk that finds nothing of theirs says something. */
    #[Test]
    public function what_a_company_has_opens_for_whoever_it_is_open_to(): void
    {
        $this->signIn($this->ofOne);
        [$closed, $broken] = [[], []];

        foreach (self::everyAddress() as [$verb, $uri, $route, $names]) {
            if ($verb !== 'GET' || isset(self::MORE_THAN_A_ROW[substr($uri, strlen('/api/v1/enterprise/'))])) {
                continue;
            }

            foreach (self::fewOf($names, self::FROM['ours']) as $numbers) {
                DB::beginTransaction();
                [$answer] = $this->askInFull('GET', $this->hereAt($route, $numbers), self::FROM['ours'] + 1);
                DB::rollBack();
                $answer->status() < 500 || $broken[] = $uri.' '.self::says($answer);

                if ($answer->status() === 200) {
                    break;
                }
            }

            $answer->status() === 200 || $closed[substr($uri, strlen('/api/v1/enterprise/'))] = self::says($answer);
        }

        self::assertSame([], $broken);
        self::assertSame([], $closed);
    }

    private function reader(string $who): User
    {
        if ($who === 'one') {
            return $this->ofOne;
        }

        // Everybody of a test has one role, so whoever lacks a right is made last.
        return $this->letInto($this->userWith(array_values(array_diff(self::everyRight(), [P::REPORTS_VIEW_COMBINED])), [(int) $this->books['ours']->id]), $this->ownBooks);
    }

    private static function says(TestResponse $answer): string
    {
        $debug = $answer->json('debug');

        return $answer->status().' '.mb_substr(is_array($debug) ? implode(' ', array_filter($debug, is_string(...))) : (string) $answer->getContent(), 0, 300);
    }

    private static function isTold(TestResponse $answer, TestResponse $missing): bool
    {
        $headers = static fn (TestResponse $one): array => array_diff_key($one->headers->all(), array_flip(['date', 'x-request-id', 'server-timing']));

        return $answer->status() < 400 || $answer->status() >= 500 || $answer->status() !== $missing->status() || $answer->json() !== $missing->json() || $headers($answer) !== $headers($missing);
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
}
