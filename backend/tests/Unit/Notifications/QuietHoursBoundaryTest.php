<?php

declare(strict_types=1);

namespace Tests\Unit\Notifications;

use App\Domain\Notifications\EffectiveRule;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Quiet hours, at both edges and in both shapes.
 *
 * `EffectiveRule::isQuietAt()` is correct and was correct before this file existed. What did not
 * exist was any test that entered it other than through `NotificationDispatcher`, which only ever
 * builds the default 22:00–07:00 window and only ever asks about 02:30 and 13:00 — the middle of
 * the night and the middle of the afternoon. So:
 *
 *  - no boundary minute was ever asked about, on either side of either bound;
 *  - the `$start < $end` branch — a window that does not wrap midnight — was never entered at
 *    all, although `NotificationRuleController` validates any `H:i` pair and will store one.
 *
 * A regression in either would have shipped green. Nothing an owner can see is wrong today; what
 * would go wrong is pushes arriving all day for a reader who asked for silence, or silence at
 * 07:00 for one who asked to be woken.
 *
 * ## Why a daytime window is a case and not a validation error
 *
 * It would have been possible to close the gap the other way, by refusing a window whose end is
 * after its start. The method is written against that reading: the wrapping comparison is the
 * `else`, and the `$start < $end` arm exists for no other purpose than a window inside one day.
 * An owner who sleeps during the day and wants to be woken at night is asking for exactly that,
 * and the API already stores it. So the shape is supported and is tested here, rather than
 * forbidden. It remains API-only — no web or handset screen offers quiet hours at all — which is
 * a gap in the clients, not in this method.
 */
final class QuietHoursBoundaryTest extends TestCase
{
    /**
     * @return iterable<string, array{?string, ?string, string, bool}>
     */
    public static function windows(): iterable
    {
        // Wrapping 22:00 → 07:00, the default, which is the only window the dispatcher builds.
        yield 'wrapping: the minute it starts is quiet' => ['22:00', '07:00', '22:00', true];
        yield 'wrapping: the minute before it starts is awake' => ['22:00', '07:00', '21:59', false];
        yield 'wrapping: the middle of the night is quiet' => ['22:00', '07:00', '02:30', true];
        yield 'wrapping: the last minute is quiet' => ['22:00', '07:00', '06:59', true];
        yield 'wrapping: the minute it ends is awake' => ['22:00', '07:00', '07:00', false];
        yield 'wrapping: the middle of the afternoon is awake' => ['22:00', '07:00', '13:00', false];

        // A window inside one day: the `$start < $end` arm, which no test entered.
        yield 'daytime: the minute it starts is quiet' => ['09:00', '17:00', '09:00', true];
        yield 'daytime: the minute before it starts is awake' => ['09:00', '17:00', '08:59', false];
        yield 'daytime: the middle is quiet' => ['09:00', '17:00', '13:00', true];
        yield 'daytime: the last minute is quiet' => ['09:00', '17:00', '16:59', true];
        yield 'daytime: the minute it ends is awake' => ['09:00', '17:00', '17:00', false];
        yield 'daytime: the night outside it is awake' => ['09:00', '17:00', '02:30', false];

        // Degenerate and absent windows silence nothing: a rule that silenced the whole day
        // would be a notification system that is off without saying so.
        yield 'equal bounds silence nothing' => ['09:00', '09:00', '09:00', false];
        yield 'equal bounds silence nothing at any hour' => ['09:00', '09:00', '02:30', false];
        yield 'no window silences nothing' => [null, null, '02:30', false];
        yield 'a start with no end silences nothing' => ['22:00', null, '02:30', false];
        yield 'an end with no start silences nothing' => [null, '07:00', '02:30', false];

        // Stored with seconds, as a `time` column hands them back. `isQuietAt` cuts to H:i; a
        // comparison against the full string would make 22:00:00 later than 22:00 and lose the
        // first minute of every night.
        yield 'seconds on the bounds change nothing' => ['22:00:00', '07:00:00', '22:00', true];
    }

    #[Test]
    #[DataProvider('windows')]
    public function the_window_is_right_at_both_edges(
        ?string $start,
        ?string $end,
        string $at,
        bool $quiet,
    ): void {
        $rule = self::ruleWith($start, $end);

        self::assertSame(
            $quiet,
            $rule->isQuietAt(CarbonImmutable::parse('2026-06-15 '.$at, 'Asia/Kuwait')),
            "{$start}–{$end} at {$at}",
        );
    }

    #[Test]
    public function the_window_is_read_in_the_readers_own_day_not_in_utc(): void
    {
        /*
         * The dispatcher hands this method a time already in the reader's zone, and the method
         * reads the clock face it is given. 03:00 in Kuwait is midnight in UTC; both are inside
         * the default window, so this case cannot tell them apart. 23:00 UTC is 02:00 the next
         * morning in Kuwait — the same instant, both quiet — while 21:30 in Kuwait is 18:30 UTC,
         * and only the Kuwait reading is awake.
         */
        $rule = self::ruleWith('22:00', '07:00');

        self::assertFalse($rule->isQuietAt(CarbonImmutable::parse('2026-06-15 21:30', 'Asia/Kuwait')));
        self::assertTrue($rule->isQuietAt(CarbonImmutable::parse('2026-06-15 21:30', 'UTC')->setTimezone('Asia/Kuwait')));
    }

    private static function ruleWith(?string $start, ?string $end): EffectiveRule
    {
        return new EffectiveRule(
            enabled: true,
            channels: ['push', 'in_app'],
            thresholdAmount: null,
            thresholdCurrency: null,
            thresholdQty: null,
            thresholdDays: null,
            quietHoursStart: $start,
            quietHoursEnd: $end,
            maxPerDay: 50,
        );
    }
}
