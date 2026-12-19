<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Notification;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * Deletes delivered notifications once their retention window has passed.
 *
 * A notification is not an audit record. It carries an amount, a counterparty's name and a
 * deep link to the record behind them, and until this existed it carried them for ever — the
 * dispatcher decided who could receive one and nothing ever decided when it should stop
 * existing. §44 asks for retention on the tables that hold business detail, and this is one.
 *
 * The audit trail is unaffected: `audit_logs` records what was done, and the detectors can
 * re-raise anything still true. What goes is the copy sitting in a feed.
 *
 * Read and unread are treated differently on purpose. A read notification has done its job.
 * An unread one has not, and an owner back from a month away should still find what happened
 * while they were gone, so it is given four times as long before it goes the same way.
 */
class PruneNotifications extends Command
{
    protected $signature = 'premier:prune-notifications {--dry-run}';

    protected $description = 'Delete delivered notifications past their retention window';

    /** How much longer an unread notification is kept than a read one. */
    private const UNREAD_FACTOR = 4;

    public function handle(): int
    {
        $days = (int) config('premier.notifications.retention_days', 90);

        if ($days <= 0) {
            $this->info('Notification retention is switched off; nothing pruned.');

            return self::SUCCESS;
        }

        $now = CarbonImmutable::now();
        $readCutoff = $now->subDays($days);
        $unreadCutoff = $now->subDays($days * self::UNREAD_FACTOR);

        $query = Notification::query()->where(static function ($scoped) use ($readCutoff, $unreadCutoff): void {
            $scoped
                ->where(static fn ($read) => $read
                    ->whereNotNull('read_at')
                    ->where('created_at', '<', $readCutoff))
                ->orWhere(static fn ($unread) => $unread
                    ->whereNull('read_at')
                    ->where('created_at', '<', $unreadCutoff));
        });

        if ($this->option('dry-run')) {
            $this->info("[dry-run] {$query->count()} notification(s) past retention ({$days}d read, "
                .($days * self::UNREAD_FACTOR).'d unread).');

            return self::SUCCESS;
        }

        // In batches: a feed that has never been pruned can hold a great many rows, and one
        // statement deleting all of them holds a lock for as long as it takes.
        $deleted = 0;

        do {
            $batch = $query->clone()->limit(1000)->pluck('id')->all();

            if ($batch !== []) {
                $deleted += Notification::query()->whereIn('id', $batch)->delete();
            }
        } while ($batch !== []);

        $this->info("{$deleted} notification(s) deleted past retention ({$days}d read, "
            .($days * self::UNREAD_FACTOR).'d unread).');

        return self::SUCCESS;
    }
}
