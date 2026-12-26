<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Isolation;

use App\Models\WorkforceEmployee;
use App\Models\WorkforceOffice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FillsEveryOffice;
use Tests\TestCase;

/**
 * Offices with the same names, brands, addresses, employees, looks, titles and results, whose books have the same
 * numbers in Odoo: what one of them has moves no answer about another, no list, search, total or count, on any page
 * of the center and of the whole application.
 */
final class NothingOfOneOfficeInAnotherTest extends TestCase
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

    /** @return iterable<string, array{0: list<string>, 1: string, 2: string|null}> what the reader holds, the other office, and who works in both */
    public static function others(): iterable
    {
        // Omar and Sara have their namesakes there; Layla is one person in both.
        yield 'the twin of another owner, with an employee who is lent to both' => [['ours'], 'theirsOffice', WorkforceEmployee::SHARED];
        yield 'another company of the same reader, with an employee who works in both' => [['ours', 'gulf', 'riyadh'], 'twoBooksOffice', WorkforceEmployee::SHARED];
        yield 'the group the company is in' => [['ours', 'gulf', 'riyadh'], 'groupOffice', null];
    }

    /** @param  list<string>  $books */
    #[Test]
    #[DataProvider('others')]
    public function what_another_office_has_moves_no_page_of_this_one(array $books, string $other, ?string $kind): void
    {
        $both = $kind === null ? null : $this->pastTheDoors(fn (): WorkforceEmployee => WorkforceEmployee::query()->create([
            'kind' => $kind, 'name_en' => 'Layla', 'name_ar' => 'ليلى', 'title_en' => 'Financial Analyst', 'title_ar' => 'محللة مالية',
            'look' => ['cast' => 'w01', 'cloth' => 'navy', 'accent' => 'teal'], 'created_by' => $this->owner->id,
        ]));
        $reader = $this->holds(...$books);
        $this->fillOffice($this->oursOffice, 100_000, $reader, shared: $both);
        $this->signIn($reader);
        $before = $this->pagesOf($this->oursOffice, 100_000, $other === 'theirsOffice');
        $by = $other === 'theirsOffice' ? $this->stranger : $this->insider;
        $this->fillOffice($this->{$other}, 200_000, $by, shared: $both);
        $after = $this->pagesOf($this->oursOffice, 100_000, $other === 'theirsOffice');

        $this->assertSame([], self::movedIn($before, $after));
        $this->assertGreaterThan(120, count(array_filter($before, static fn (array $answer): bool => $answer[0] === 200)));
    }

    /** @return array<string, array{0: int, 1: mixed}> every page of an office, and those of the center about no office */
    private function pagesOf(WorkforceOffice $office, int $from, bool $withTheirOwn): array
    {
        $answers = [];

        // What is about a person is of all their offices, so it says something only where the other one is closed to them.
        foreach (['offices/{office}/', 'center/', ...($withTheirOwn ? ['mine/'] : [])] as $door) {
            foreach (self::addressesOf($door, 'workforce') as [$verb, $uri, $route, $names]) {
                if ($verb !== 'GET' || isset(self::SAYS_ANOTHER_THING[$uri])) {
                    continue;
                }

                foreach (self::fewOf(array_values(array_diff($names, ['office'])), $from) as $numbers) {
                    $numbers = array_replace($numbers, array_intersect_key(['user' => (int) $this->insider->id, 'number' => isset(self::wordsIn($route)['what']) ? $from + 1 : 1], $numbers));
                    [$answer] = $this->askInFull('GET', self::at($route, $numbers + ['office' => (int) $office->id, 'who' => 'd'.($from + 1)]), $from + 1);
                    $this->assertLessThan(500, $answer->status(), $uri.' '.$answer->json('debug.message').$answer->json('debug.at'));

                    if ($answer->status() === 200) {
                        break;
                    }
                }

                $answers[$uri] = [$answer->status(), $answer->json()];
            }
        }

        return $answers;
    }

    private const SAYS_ANOTHER_THING = [
        '/api/v1/workforce/center/running' => 'the whole platform in numbers, for whoever administers it: `TheDoorOfEveryOfficeTest` holds to whom',
        '/api/v1/workforce/center/emergency/foreseen' => 'the same',
        '/api/v1/workforce/offices/{office}/knowledge/reads' => 'every look at what is remembered adds a line',
    ];
}
