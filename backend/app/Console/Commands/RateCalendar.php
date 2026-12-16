<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Money\RateCalendar as Calendar;
use Illuminate\Console\Command;

/**
 * Build or inspect the exchange rate calendar.
 *
 * The calendar is a derived table: one row per (company, base currency, currency, day)
 * holding the rate `CurrencyConverter` would choose for that day, so the analytics engine
 * can convert inside PostgreSQL instead of cell by cell in PHP. It is rebuilt after each
 * sync cycle; this command exists for the first build and for checking what is there.
 *
 * Nothing depends on it being present. When it is absent or stale the engine converts in
 * PHP, which gives the same figures more slowly, so this command can be run — or not run —
 * without any risk to a figure.
 */
class RateCalendar extends Command
{
    protected $signature = 'premier:rate-calendar {--status : Report what is there without rebuilding}';

    protected $description = 'Build the day-by-day exchange rate calendar used by the SQL conversion path';

    public function handle(): int
    {
        $calendar = Calendar::make();
        $state = $calendar->state();

        if ($this->option('status')) {
            $this->line($state['fresh'] ? 'Fresh.' : 'Stale — the engine is converting in PHP.');

            if ($state['from'] !== null) {
                $this->line("Covers {$state['from']} to {$state['to']}.");
            } else {
                $this->line('Never built.');
            }

            return self::SUCCESS;
        }

        if ($state['fresh']) {
            $this->info("Already fresh, covering {$state['from']} to {$state['to']}. Nothing to do.");

            return self::SUCCESS;
        }

        $built = $calendar->rebuild();

        if ($built['rows'] === 0) {
            $this->warn('No exchange rates to build from. The calendar is empty and the engine will convert in PHP.');

            return self::SUCCESS;
        }

        $this->info("Built {$built['rows']} rows covering {$built['from']} to {$built['to']}.");

        return self::SUCCESS;
    }
}
