<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Proof that the per-minute scheduler loop is still turning.
 *
 * `php artisan schedule:work` leaves no trace of itself anywhere: no pid file, no Redis key,
 * no row. So a `scheduler` container whose loop has stopped — the process alive, the minute
 * tick gone — looks exactly like a healthy one from outside, and `restart: unless-stopped`
 * acts on exit rather than on a container that has quietly stopped working.
 *
 * This writes one timestamp per run and reads it back on demand. Scheduled every minute, a
 * stale file is the only evidence a healthcheck can have that the loop has stopped.
 *
 * The write side is deliberately trivial and the read side deliberately strict about what
 * "recent" means: three minutes, which is three missed ticks, so one slow run or one restart
 * does not take the container down.
 *
 * The scheduler entry that drives it belongs in `backend/routes/console.php`:
 *
 *     Schedule::command('premier:heartbeat')->everyMinute();
 *
 * Until that line exists the file is never written and `--check` says so, which is why
 * `infrastructure/docker-compose.prod.yml` does not yet make the scheduler's healthcheck
 * depend on it.
 */
final class SchedulerHeartbeat extends Command
{
    protected $signature = 'premier:heartbeat {--check : Report whether the last heartbeat is recent, and write nothing}';

    protected $description = 'Record that the scheduler ran, or check that it ran recently.';

    /** Three missed ticks. One slow run or one restart must not take the container down. */
    private const STALE_AFTER_SECONDS = 180;

    public function handle(): int
    {
        $path = self::path();

        if (! $this->option('check')) {
            @mkdir(dirname($path), 0o775, true);
            file_put_contents($path, (string) time());

            return self::SUCCESS;
        }

        clearstatcache(true, $path);

        if (! is_file($path)) {
            $this->line('no heartbeat has been written; is premier:heartbeat scheduled?');

            return self::FAILURE;
        }

        $age = time() - (int) filemtime($path);

        if ($age > self::STALE_AFTER_SECONDS) {
            $this->line('the last heartbeat is '.$age.' seconds old');

            return self::FAILURE;
        }

        $this->line('the scheduler ran '.$age.' seconds ago');

        return self::SUCCESS;
    }

    public static function path(): string
    {
        return storage_path('framework/scheduler-heartbeat');
    }
}
