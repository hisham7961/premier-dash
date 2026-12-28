<?php

declare(strict_types=1);

namespace Tests\Unit\Intelligence\Process;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Process\Causes;
use App\Domain\Intelligence\Process\CostPerOutcome;
use App\Domain\Intelligence\Process\DaysOff;
use App\Domain\Intelligence\Process\Event;
use App\Domain\Intelligence\Process\Middle;
use App\Domain\Intelligence\Process\Mined;
use App\Domain\Intelligence\Process\Mining;
use App\Domain\Intelligence\Process\Template;
use App\Domain\Money\Money;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * May 2026 of an invented shop, nine cases, worked out by hand. The moments are UTC, hours in brackets are since the step before.
 *
 * | Case | Steps | Whole |
 * |---|---|---|
 * | A | ordered 2.5. 08:00, paid (0), packed (12), shipped (12), told twice, delivered (48) | 72 |
 * | B | ordered 3.5. 00:00, paid (1), shipped (71), delivered (24); told in another order; never packed | 96 |
 * | C | ordered 10.5. 00:00, packed (12), paid (1), packed again (23), shipped (12), delivered (48) | 96 |
 * | D | ordered 20.5. 00:00, cancelled (24) | ended early |
 * | E | ordered 30.5. 00:00, packed without a time | open for 48 |
 * | F | shipped 1.5. 10:00, paid and delivered (24): nobody saw it ordered | not known |
 * | G | ordered and paid 28.4. 00:00, packed (24), shipped (48), delivered 3.5. (48) | 120 |
 * | H | ordered 10.4., delivered and paid 15.4. | not of May |
 * | I | ordered 25.4. 00:00 and nothing since | open for 888 |
 *
 * Eight are of May: six ended, two are open. The four whole ones took 72, 96, 96, 120, in the middle 96 hours. All time
 * between steps is 72 + 96 + 96 + 24 + 24 + 120 = 432 hours, of which 48 + 24 + 48 + 48 = 168 between shipped and delivered.
 * Shipped within 48 hours was agreed: A (24) and C (48) kept it, B (72) and G (72) did not, I is open past it, E is not past it.
 */
final class WhichWaysCasesReallyTakeTest extends TestCase
{
    #[Test]
    public function every_case_is_counted_once_and_what_is_cut_off_is_told_as_that(): void
    {
        $told = $this->may()->told;

        $this->assertSame(['all' => 8, 'ended' => 6, 'ended_here' => 6, 'exited' => 1, 'open' => 2, 'end_unknown' => 0, 'cut_start' => 1, 'end_alone' => 0, 'began_before' => 2, 'untimed' => 0, 'before' => 1, 'with_cost' => 0], $told['cases']);
        $this->assertSame(['taken' => 29, 'doubled' => 1, 'untimed' => 1, 'reordered' => 2, 'same_moment' => 3, 'of_a_day' => 0], $told['events']);
        $this->assertSame(8, array_sum(array_column($told['variants'], 'number')) + $told['other_variants']['number'], 'The ways add up to all cases.');
        $this->assertSame([['ordered', 'paid', 'packed', 'shipped', 'delivered'], 2, 96 * 3600], [$told['variants'][0]['path'], $told['variants'][0]['number'], $told['variants'][0]['median']]);
    }

    #[Test]
    public function how_long_it_takes_is_told_of_whole_cases_alone_and_the_open_ones_are_not_forgotten(): void
    {
        $mined = $this->may();

        $this->assertSame([4, 96 * 3600, 120 * 3600, 72 * 3600], [$mined->told['time']['number'], $mined->told['time']['median'], $mined->told['time']['most'], $mined->told['time']['shortest']]);
        $this->assertSame(['4.0', 'days', true], [$mined->usual()->decimal(), $mined->usual()->meta['unit'], $mined->usual()->isEstimated()], 'Four cases are no rule.');
        $this->assertFalse($mined->mostlyUnder()->isAvailable());
        $this->assertSame(96 * 3600, $mined->told['time']['with_the_open']);
        $this->assertSame([2, 888 * 3600], [$mined->told['time']['open_number'], $mined->told['time']['open_longest']]);
        // By the month they were done in: G began in April and is of May, H is of April.
        $this->assertSame([['month' => '2026-05-01', 'number' => 4, 'median' => 96 * 3600]], $mined->told['months']);
        $this->assertSame([['month' => '2026-04-01', 'number' => 1, 'median' => 120 * 3600], ['month' => '2026-05-01', 'number' => 4, 'median' => 96 * 3600]], $this->may(from: '04-01 00:00')->told['months']);
        // Three are done after an hour, five are open for ten: the middle one is not known, and an hour would be a lie.
        $this->assertNull(Middle::withTheOpen([1, 1, 1], [10, 10, 10, 10, 10]));
    }

    #[Test]
    public function where_time_passes_and_what_waits_there_now(): void
    {
        $told = $this->may();
        $ways = array_column(array_map(static fn (array $one): array => ['key' => $one['from'].'>'.$one['to'].($one['is_back'] ? ' back' : ''), ...$one], $told->mostTimePasses()), null, 'key');

        $this->assertSame(432 * 3600, array_sum(array_column($ways, 'total')));
        $this->assertSame('shipped>delivered', array_key_first($ways));
        $this->assertSame([4, 168 * 3600, 48 * 3600, '38.9'], [$ways['shipped>delivered']['number'], $ways['shipped>delivered']['total'], $ways['shipped>delivered']['median'], $ways['shipped>delivered']['share']->decimal()]);
        $this->assertSame([3, 72 * 3600, 12 * 3600, 'work'], [$ways['packed>shipped']['number'], $ways['packed>shipped']['total'], $ways['packed>shipped']['median'], $ways['packed>shipped']['is']]);
        $this->assertSame([1, 23 * 3600, false], [$ways['paid>packed back']['number'], $ways['paid>packed back']['total'], $ways['paid>packed back']['is_planned']]);
        $this->assertNull($ways['shipped>delivered']['is'], 'Nobody said whether this is work or waiting.');
        $this->assertSame([2, 468 * 3600, 888 * 3600], array_values(array_intersect_key(array_column($told->told['activities'], null, 'key')['ordered'], ['waiting' => 0, 'waiting_median' => 0, 'waiting_longest' => 0])));
    }

    #[Test]
    public function an_agreed_time_is_measured_and_no_other_one_is_thought_up(): void
    {
        $mined = $this->may();

        $this->assertSame(['from' => 'ordered', 'to' => 'shipped', 'hours' => '48', 'in' => 'hours', 'kept' => 2, 'late' => 2, 'open_late' => 1, 'open' => 1, 'not_known' => 0, 'median' => 60 * 3600], $mined->told['agreed'][0]);
        $this->assertSame('40.0', $mined->inTime()->decimal());
        $this->assertSame(Unavailable::NO_TARGET_SET, $this->may(new Template('order_to_cash', ['ordered', 'paid', 'packed', 'shipped', 'delivered', 'cancelled'], ['ordered'], [['delivered', 'paid']], ['cancelled']))->inTime()->reason);
    }

    #[Test]
    public function what_went_another_way_and_what_was_done_again(): void
    {
        $mined = $this->may();

        $this->assertSame(['is_known' => true, 'judged' => 5, 'as_meant' => 4, 'skipped' => ['packed' => 1], 'strange' => [], 'out_of_place' => []], $mined->told['meant']);
        $this->assertSame('80.0', $mined->asMeant()->decimal());
        $this->assertSame([1, '12.5'], [$mined->told['back'], $mined->doneAgain()->decimal()]);
        // Where no source tells of packing, nobody can say that it was left out.
        $this->assertSame([5, 5], array_values(array_intersect_key($this->may($this->template(unseen: ['packed']))->told['meant'], ['judged' => 0, 'as_meant' => 0])));
    }

    #[Test]
    public function without_a_word_on_how_it_ends_no_case_is_done(): void
    {
        $mined = Mining::of([self::step('1', 'asked', '05-02 08:00'), self::step('1', 'looked', '05-04 08:00')], new Template('anything'), new DaysOff('UTC'), self::at('05-01 00:00'), self::at('06-01 00:00'));

        $this->assertSame([1, 0, 1], [$mined->cases(), $mined->cases('ended'), $mined->cases('end_unknown')]);
        $this->assertSame(Unavailable::NO_SOURCE_TELLS_IT, $mined->usual()->reason);
        $this->assertSame(Unavailable::NO_TARGET_SET, $mined->asMeant()->reason);
    }

    /** One took 48 hours. Of the other only the end was told: it took nobody knows how long, and not no time. */
    #[Test]
    public function a_case_of_which_only_the_end_is_told_is_done_and_says_nothing_of_how_long_it_took(): void
    {
        $mined = Mining::of([
            self::step('1', 'in', '05-06 08:00'), self::step('1', 'out', '05-08 08:00', isEnd: true), self::step('2', 'out', '05-09 08:00', isEnd: true),
        ], new Template('anything'), new DaysOff('UTC'), self::at('05-01 00:00'), self::at('06-01 00:00'));

        $this->assertSame([2, 2, 1, 0], [$mined->cases(), $mined->cases('ended'), $mined->cases('end_alone'), $mined->cases('cut_start')]);
        $this->assertSame('48.0', $mined->usual()->decimal());
    }

    #[Test]
    public function a_process_with_one_case_says_what_it_took_and_that_it_is_one(): void
    {
        $mined = Mining::of([self::step('1', 'asked', '05-02 08:00'), self::step('1', 'said', '05-02 20:00', isEnd: true)], new Template('anything'), new DaysOff('UTC'), self::at('05-01 00:00'), self::at('06-01 00:00'));

        $this->assertSame(['12.0', true, '100'], [$mined->usual()->decimal(), $mined->usual()->isEstimated(), (string) (int) Mined::share(1, 1)->decimal()]);
    }

    #[Test]
    public function a_friday_and_a_feast_are_not_slowness(): void
    {
        // Thursday noon to Sunday noon with the Friday and a feast on the Saturday: 72 hours by the clock, 24 on days people work.
        $kuwait = new DaysOff('Asia/Kuwait', ['2026-05-08', '2026-05-09']);
        [$thursday, $sunday] = [CarbonImmutable::parse('2026-05-07 12:00', 'Asia/Kuwait')->getTimestamp(), CarbonImmutable::parse('2026-05-10 12:00', 'Asia/Kuwait')->getTimestamp()];

        $this->assertSame(24 * 3600, $kuwait->working($thursday, $sunday));
        $this->assertSame(0, $kuwait->working($thursday + 86_400, $thursday + 90_000));
        $this->assertNull(DaysOff::notKnown('Asia/Kuwait')->working($thursday, $sunday));

        $agreed = new Template('approval', ['asked', 'said'], ['asked'], [['said']], agreed: [['from' => 'asked', 'to' => 'said', 'hours' => '24', 'in' => Template::WORKING_HOURS]]);
        $events = [new Event('1', 'asked', $thursday), new Event('1', 'said', $sunday)];
        $this->assertSame('100.0', Mining::of($events, $agreed, $kuwait, self::at('05-01 00:00'), self::at('06-01 00:00'))->inTime()->decimal());
        $this->assertSame(1, Mining::of($events, $agreed, DaysOff::notKnown('Asia/Kuwait'), self::at('05-01 00:00'), self::at('06-01 00:00'))->told['agreed'][0]['not_known']);
    }

    #[Test]
    public function a_step_of_which_only_the_day_is_known_stands_where_it_usually_does_and_makes_no_hours(): void
    {
        $day = new Event('1', 'billed', self::at('05-04 00:00'), isOfADay: true);
        $mined = Mining::of([self::step('1', 'ordered', '05-04 09:00'), self::step('1', 'sent', '05-04 15:00'), $day], new Template('t', ['ordered', 'sent', 'billed'], ['ordered'], [['billed']]), new DaysOff('UTC'), self::at('05-01 00:00'), self::at('06-01 00:00'));

        $this->assertSame(['ordered', 'sent', 'billed'], $mined->told['variants'][0]['path']);
        $this->assertSame([1, 0], [$mined->cases('ended'), $mined->told['time']['median']]);
        $this->assertTrue($mined->usual()->isEstimated());
    }

    #[Test]
    public function a_small_team_is_not_shown_and_what_one_costs_is_split_in_two(): void
    {
        $events = [];

        foreach (['1' => 'three', '2' => 'eight', '3' => 'nobody_said'] as $case => $team) {
            $events[] = self::step((string) $case, 'asked', '05-02 08:00');
            $events[] = new Event((string) $case, 'said', self::at('05-02 10:00'), team: $team);
        }

        $told = Mining::of($events, new Template('t', ['asked', 'said'], ['asked'], [['said']], teams: ['three' => 3, 'eight' => 8]), new DaysOff('UTC'), self::at('05-01 00:00'), self::at('06-01 00:00'))->told;
        $this->assertSame([[['key' => 'eight', 'number' => 1, 'median' => 7200]], 2], [$told['teams'], $told['teams_not_shown']]);

        // 120 for a hundred of them and 300 whatever is done: 1.200 + 3.000, and at two hundred 1.200 + 1.500.
        $cost = CostPerOutcome::of([['kind' => 'variable', 'amount' => self::kwd('120')], ['kind' => 'fixed', 'amount' => self::kwd('300')]], 100);
        $this->assertSame(['1.200', '3.000', '4.200', '2.700'], array_map(static fn (Metric $one): ?string => $one->money()?->toResponseString(), [$cost->each, $cost->fixedEach, $cost->whole, $cost->at(200)]));
        $this->assertFalse(CostPerOutcome::of([['kind' => 'variable', 'amount' => self::kwd('120')], ['kind' => null, 'amount' => self::kwd('300')]], 100)->whole->isAvailable());
        $this->assertFalse(CostPerOutcome::of([['kind' => 'variable', 'amount' => self::kwd('120')]], 0)->each->isAvailable());
    }

    #[Test]
    public function what_goes_together_is_a_question_and_names_what_comes_with_it(): void
    {
        // Twenty by one way took ten hours, twenty by another five. All of the first went on a Friday as well.
        $cases = [...array_fill(0, 20, [36_000, 0b011]), ...array_fill(0, 20, [18_000, 0b100])];
        $found = Causes::among($cases, ['way:one', 'friday', 'way:two']);

        $this->assertSame(['friday', 'way:one'], array_column($found, 'trait'));
        $this->assertSame([20, 20, 36_000, 18_000, ['way:one'], 100], [$found[0]['with'], $found[0]['without'], $found[0]['median_with'], $found[0]['median_without'], $found[0]['comes_with'], $found[0]['share_of_long']]);
        $this->assertSame([], Causes::among(array_slice($cases, 1), ['way:one', 'friday', 'way:two']), 'Nineteen are too few.');
    }

    private function may(?Template $template = null, string $from = '05-01 00:00'): Mined
    {
        return Mining::of([
            self::step('A', 'ordered', '05-02 08:00'), self::step('A', 'paid', '05-02 08:00'), self::step('A', 'packed', '05-02 20:00'), self::step('A', 'shipped', '05-03 08:00'), self::step('A', 'shipped', '05-03 08:00'), self::step('A', 'delivered', '05-05 08:00'),
            self::step('B', 'shipped', '05-06 00:00'), self::step('B', 'ordered', '05-03 00:00'), self::step('B', 'paid', '05-03 01:00'), self::step('B', 'delivered', '05-07 00:00'),
            self::step('C', 'ordered', '05-10 00:00'), self::step('C', 'packed', '05-10 12:00'), self::step('C', 'paid', '05-10 13:00'), self::step('C', 'packed', '05-11 12:00'), self::step('C', 'shipped', '05-12 00:00'), self::step('C', 'delivered', '05-14 00:00'),
            self::step('D', 'ordered', '05-20 00:00'), self::step('D', 'cancelled', '05-21 00:00'),
            self::step('E', 'ordered', '05-30 00:00'), new Event('E', 'packed', null),
            self::step('F', 'shipped', '05-01 10:00'), self::step('F', 'paid', '05-02 10:00'), self::step('F', 'delivered', '05-02 10:00'),
            self::step('G', 'ordered', '04-28 00:00'), self::step('G', 'paid', '04-28 00:00'), self::step('G', 'packed', '04-29 00:00'), self::step('G', 'shipped', '05-01 00:00'), self::step('G', 'delivered', '05-03 00:00'),
            self::step('H', 'ordered', '04-10 00:00'), self::step('H', 'delivered', '04-15 00:00'), self::step('H', 'paid', '04-15 00:00'),
            self::step('I', 'ordered', '04-25 00:00'),
        ], $template ?? $this->template(), new DaysOff('UTC'), self::at($from), self::at('06-01 00:00'));
    }

    /** @param  list<string>  $unseen */
    private function template(array $unseen = []): Template
    {
        return new Template('order_to_cash', ['ordered', 'paid', 'packed', 'shipped', 'delivered', 'cancelled'], ['ordered'], [['delivered', 'paid']], ['cancelled'], loose: ['paid'], unseen: $unseen,
            is: ['packed>shipped' => Template::WORK], agreed: [['from' => 'ordered', 'to' => 'shipped', 'hours' => '48', 'in' => Template::HOURS]]);
    }

    private static function step(string $case, string $activity, string $at, ?bool $isEnd = null): Event
    {
        return new Event($case, $activity, self::at($at), isEnd: $isEnd);
    }

    private static function at(string $at): int
    {
        return CarbonImmutable::parse('2026-'.$at, 'UTC')->getTimestamp();
    }

    private static function kwd(string $amount): Metric
    {
        return Metric::ok(Money::of($amount, 'KWD'));
    }
}
