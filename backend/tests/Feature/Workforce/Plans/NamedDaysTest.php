<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Plans;

use App\Domain\Workforce\Plans\WordsOfARequest;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProjectsInAnOffice;
use Tests\TestCase;

/** The time a request names is read as it was said, or asked for. Today is 25 December 2026. */
final class NamedDaysTest extends TestCase
{
    use ProjectsInAnOffice;
    use RefreshDatabase;

    /** @return iterable<string, array{0: string, 1: string, 2: string}> */
    public static function plain(): iterable
    {
        yield 'a month' => ['Monthly review of finance for January 2026', '2026-01-01', '2026-01-31'];
        yield 'a month in Arabic' => ['مراجعة مالية لشهر يناير 2026', '2026-01-01', '2026-01-31'];
        yield 'a month by its other name' => ['مراجعة مالية لشهر كانون الثاني ٢٠٢٦', '2026-01-01', '2026-01-31'];
        yield 'a month with letters before it' => ['مراجعة مالية ليناير 2026', '2026-01-01', '2026-01-31'];
        yield 'a month in short' => ['Finance of Feb 2024', '2024-02-01', '2024-02-29'];
        yield 'a month in figures' => ['مراجعة شهرية لشهر 3/2026', '2026-03-01', '2026-03-31'];
        yield 'a month in figures, the year first' => ['Review of finance 2026-03', '2026-03-01', '2026-03-31'];
        yield 'a year' => ['Monthly review of finance for 2025', '2025-01-01', '2025-12-31'];
        yield 'a year in Arabic' => ['مراجعة مالية لعام 2025', '2025-01-01', '2025-12-31'];
        yield 'a year at the end' => ['Review of finance 2025', '2025-01-01', '2025-12-31'];
        yield 'this year by its number goes to today' => ['Review of finance for 2026', '2026-01-01', '2026-12-25'];
        yield 'half a year' => ['Monthly review of finance for the first half of 2026', '2026-01-01', '2026-06-30'];
        yield 'half a year in Arabic' => ['مراجعة مالية للنصف الثاني من عام 2025', '2025-07-01', '2025-12-31'];
        yield 'a quarter' => ['Review of finance for Q2 2026', '2026-04-01', '2026-06-30'];
        yield 'a quarter in words' => ['Review of finance for the third quarter of 2025', '2025-07-01', '2025-09-30'];
        yield 'a quarter in Arabic' => ['مراجعة مالية للربع الأول 2026', '2026-01-01', '2026-03-31'];
        yield 'from a month to a month' => ['Review of finance from January to March 2026', '2026-01-01', '2026-03-31'];
        yield 'from a month to a month over a new year' => ['مراجعة مالية من نوفمبر إلى فبراير 2026', '2025-11-01', '2026-02-28'];
        yield 'from a day to a day' => ['Review of finance 2026-02-10 to 2026-03-05', '2026-02-10', '2026-03-05'];
        yield 'beside the day it is wanted by' => ['Review of finance for May 2026 by 2027-01-10', '2026-05-01', '2026-05-31'];
    }

    #[DataProvider('plain')]
    public function test_a_time_that_is_named_is_the_time_it_is_about(string $request, string $from, string $to): void
    {
        self::assertSame([['from' => $from, 'to' => $to], null], self::read($request));
    }

    /** @return iterable<string, array{0: string, 1: list<array<string, string>>}> with what is offered for it */
    public static function notPlain(): iterable
    {
        yield 'a month without a year' => ['Review of finance for January', [['from' => '2026-01-01', 'to' => '2026-01-31'], ['from' => '2025-01-01', 'to' => '2025-01-31']]];
        yield 'the same in Arabic' => ['مراجعة مالية لشهر مارس', [['from' => '2026-03-01', 'to' => '2026-03-31'], ['from' => '2025-03-01', 'to' => '2025-03-31']]];
        yield 'a quarter without a year' => ['Review of finance for Q1', [['from' => '2026-01-01', 'to' => '2026-03-31'], ['from' => '2025-01-01', 'to' => '2025-03-31']]];
        yield 'two years' => ['Compare finance 2024 with 2025', [['from' => '2025-01-01', 'to' => '2025-12-31'], ['from' => '2024-01-01', 'to' => '2024-12-31']]];
        yield 'a part of a year' => ['Review of finance for the first three months of 2026', [['from' => '2026-01-01', 'to' => '2026-12-25']]];
        yield 'one day' => ['Review of finance for 15 January 2026', [['from' => '2026-01-01', 'to' => '2026-01-31']]];
        yield 'one day in figures' => ['Review of finance for 15/1/2026', []];
        yield 'a month by its number' => ['مراجعة مالية لشهر 3', []];
        yield 'a named and a relative one' => ['Finance of last month against January 2026', [['from' => '2026-01-01', 'to' => '2026-01-31'], ['range' => 'last_month']]];
    }

    #[DataProvider('notPlain')]
    public function test_a_time_that_is_not_plain_is_asked_for_with_what_may_be_meant(string $request, array $offers): void
    {
        self::assertEquals([null, $offers], self::read($request));
    }

    public function test_words_that_name_no_time_are_not_taken_for_one(): void
    {
        foreach (['Review of finance', 'What may we do about the march of our rivals', 'Review contract no. 2025', 'Launch a brand in March 2027', 'Plan for 2030', 'مقارنة أسعار نيسان مع غيرها', 'ماذا قال أب العميل'] as $request) {
            self::assertSame([null, null], self::read($request), $request);
        }

        self::assertSame([['range' => 'last_quarter'], null], self::read('Review of finance for last quarter'));
        self::assertSame([['range' => 'last_30_days'], null], self::read('مراجعة مالية آخر 30 يوم'));
    }

    public function test_the_plan_says_where_the_time_is_from_and_waits_where_it_has_to_ask(): void
    {
        $this->travelTo('2026-12-25 09:00:00');
        $this->openTheProjects();
        $this->hire($this->rolesOf('month_of_finance'));

        $usual = $this->planned('Monthly review of finance')->understood;
        self::assertSame(['usual', ['range' => 'last_month'], '2026-11-01'], [$usual['from']['period'], $usual['period'], $usual['days']['from']]);
        self::assertSame('said', $this->planned('Monthly review of finance for 2025')->understood['from']['period']);

        $asks = $this->planned('Monthly review of finance for January');
        self::assertSame(['period', false, null], [$asks->questions[0]['key'], $asks->canBegin(), $asks->understood['period']]);
        self::assertSame(['en' => 'January 2026', 'ar' => 'يناير 2026'], $asks->questions[0]['choices'][0]['label']);
        self::assertSame(['range' => 'last_month'], $asks->questions[0]['choices'][2]['value']);

        // An answer goes back as it was offered.
        $told = $this->planned('Monthly review of finance for January', ['period' => $asks->questions[0]['choices'][0]['value']]);
        self::assertSame(['answer', true], [$told->understood['from']['period'], $told->canBegin()]);
        self::assertEquals(['from' => '2026-01-01', 'to' => '2026-01-31'], $told->steps[0]->input['period']);
    }

    /** @return array{0: array<string, string>|null, 1: list<array<string, string>>|null} */
    private static function read(string $request): array
    {
        return (new WordsOfARequest($request))->period(CarbonImmutable::parse('2026-12-25'));
    }
}
