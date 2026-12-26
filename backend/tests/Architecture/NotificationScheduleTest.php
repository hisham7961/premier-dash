<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Notifications\NotificationTypes;
use Illuminate\Console\Scheduling\Schedule;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Every alert there is, is looked for.
 *
 * `budget_overspent` had a detector, an entry in the catalogue, a switch on the settings screen and
 * a paragraph in the documentation, and nothing ever ran it. Nothing failed either: an alert that is
 * never evaluated looks exactly like an alert with nothing to say.
 */
final class NotificationScheduleTest extends TestCase
{
    /**
     * The types a command of their own raises, instead of an evaluation pass.
     *
     * @var array<string, string>
     */
    private const RAISED_BY_A_COMMAND = [
        NotificationTypes::ODOO_KEY_EXPIRING => 'odoo:key-reminders',
        NotificationTypes::ODOO_KEY_EXPIRED => 'odoo:key-reminders',
        // Told as each step is taken. The one step nobody takes is a recovery running out.
        NotificationTypes::ACCOUNT_RECOVERY => 'premier:expire-account-recoveries',
        // Told by the turn that finds an incident, that sees it wait, or that sees a remedy late.
        NotificationTypes::STRATEGY_INCIDENT => 'premier:strategy-turns',
        NotificationTypes::STRATEGY_REMINDER => 'premier:strategy-turns',
        NotificationTypes::STRATEGY_BRIEF => 'premier:strategy-turns',
        NotificationTypes::STRATEGY_BRIEF_CRITICAL => 'premier:strategy-turns',
        NotificationTypes::SCHEDULED_REPORT => 'premier:deliver-scheduled-reports',
        // Told by the turn that read the pages of the competitor.
        NotificationTypes::RIVAL_CHANGE => 'premier:strategy-turns',
        // Told as the work is given or stops, and by the look over every office for what is overdue.
        NotificationTypes::WORKFORCE_GIVEN => 'premier:workforce-orders',
        NotificationTypes::WORKFORCE_WAITS => 'premier:workforce-orders',
        NotificationTypes::WORKFORCE_TROUBLE => 'premier:workforce-orders',
        NotificationTypes::WORKFORCE_DAY => 'premier:workforce-turns',
        // Told as somebody writes or calls a meeting, and by the look over the open ones when one went quiet.
        NotificationTypes::WORKFORCE_MESSAGE => 'premier:workforce-talk',
        NotificationTypes::WORKFORCE_MEETING => 'premier:workforce-talk',
        // Told as the provider says so to a reading, and those are put into the line by the minute.
        NotificationTypes::ENTERPRISE_SOURCE => 'premier:connect-due',
    ];

    #[Test]
    public function every_alert_type_is_named_by_something_that_runs(): void
    {
        $commands = array_map(
            static fn ($event): string => (string) $event->command,
            app(Schedule::class)->events(),
        );

        $silent = [];

        foreach (NotificationTypes::keys() as $type) {
            $named = array_filter($commands, static fn (string $command): bool => isset(self::RAISED_BY_A_COMMAND[$type])
                ? str_contains($command, self::RAISED_BY_A_COMMAND[$type])
                : preg_match('/--type=[\'"]?'.preg_quote($type, '/').'\b/', $command) === 1);

            if ($named === []) {
                $silent[] = $type;
            }
        }

        self::assertSame([], $silent, 'These alerts are declared and never evaluated: '.implode(', ', $silent));
    }

    #[Test]
    public function no_schedule_names_a_type_that_does_not_exist(): void
    {
        $unknown = [];

        foreach (app(Schedule::class)->events() as $event) {
            preg_match_all('/--type=[\'"]?([a-z_]+)/', (string) $event->command, $matches);
            $unknown = [...$unknown, ...array_diff($matches[1], NotificationTypes::keys())];
        }

        self::assertSame([], $unknown);
    }

    /**
     * A legal deadline is a local date. An entry with no timezone of its own runs on the server's
     * clock, which for this business is three hours early and, twice a year elsewhere, an hour out.
     */
    #[Test]
    public function every_compliance_entry_is_named_described_guarded_and_on_the_business_clock(): void
    {
        $legal = array_filter(
            app(Schedule::class)->events(),
            static fn ($event): bool => preg_match('/legal|obligation|notifications:escalate/', (string) $event->command) === 1,
        );

        self::assertNotEmpty($legal);

        foreach ($legal as $event) {
            $which = (string) $event->command;

            self::assertSame(config('premier.business_timezone'), (string) $event->timezone, $which.' has no timezone');
            self::assertNotSame('', (string) $event->description, $which.' has no name');
            self::assertTrue($event->withoutOverlapping, $which.' may run beside itself');
            self::assertTrue($event->onOneServer, $which.' may run on two servers');
        }
    }
}
