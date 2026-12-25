<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LimitsTable;
use Tests\TestCase;

/** The published table of ceilings says what the program does, and leaves no setting out. */
final class LimitsTableTest extends TestCase
{
    /** Numbers that hold nothing back. A name with a dot at its end stands for all under it. */
    private const NO_LIMITS = [
        // When an hour that went by counts as missed, how far a look goes back and ahead, and what is worth an alarm.
        'premier.workforce.schedules.grace_minutes',
        'premier.workforce.heard.old_after_days',
        'premier.workforce.heard.days_ahead',
        'premier.workforce.recovery.alarm.',
        // Versions of the interface, and how money is written.
        'premier.api.',
        'premier.currency_decimals.',
        'premier.default_currency_decimals',
        // What counts as soon, as near or as a change worth telling.
        'premier.notifications.expiry_fallback_days',
        'premier.legal.at_risk_days',
        'premier.legal.monitoring.days_to_read_a_change',
        'premier.legal.monitoring.sales_window_days',
        'premier.legal.monitoring.material_sales_change_percent',
        'premier.legal.monitoring.near_a_limit_percent',
        'premier.legal.monitoring.days_to_invoice',
        // How often each kind of record is read, and after how many turns it is called old.
        'odoo.intervals.',
        'odoo.staleness_factor',
    ];

    #[Test]
    public function every_row_agrees_with_what_it_names(): void
    {
        self::assertSame([], LimitsTable::read()->disagreements());
    }

    #[Test]
    public function every_lane_stands_there_with_its_workers(): void
    {
        self::assertSame([], LimitsTable::read()->lanesThatDisagree());
    }

    #[Test]
    public function what_is_set_for_a_container_reaches_it(): void
    {
        self::assertSame([], LimitsTable::read()->variablesThatGoNowhere(), 'a variable is named under x-app-settings in infrastructure/docker-compose.prod.yml as well');
    }

    #[Test]
    public function no_setting_that_is_a_number_is_missing(): void
    {
        self::assertSame([], LimitsTable::read()->settingsNotNamed(self::NO_LIMITS), 'a ceiling belongs in docs/LIMITS.md, anything else in the list above with what it is');
    }
}
