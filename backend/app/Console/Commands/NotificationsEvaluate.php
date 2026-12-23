<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Notifications\NotificationEngine;
use App\Domain\Notifications\NotificationTypes;
use Illuminate\Console\Command;

/**
 * Run one evaluation pass over the mirror and raise whatever it finds.
 *
 * Normally called by the scheduler. Run by hand with --dry-run to see what *would* be
 * raised without writing anything — useful for checking a new threshold before it starts
 * sending real alerts to a real phone.
 */
class NotificationsEvaluate extends Command
{
    protected $signature = 'notifications:evaluate
        {--type=* : Limit the pass to these notification types}
        {--dry-run : Report what would be raised without writing or sending anything}';

    protected $description = 'Evaluate the alert rules and raise any notifications that are due';

    public function handle(NotificationEngine $engine): int
    {
        /** @var list<string> $types */
        $types = (array) $this->option('type');

        foreach ($types as $type) {
            if (! in_array($type, NotificationTypes::keys(), true)) {
                $this->error("Unknown notification type '{$type}'.");
                $this->line('Known types: '.implode(', ', NotificationTypes::keys()));

                return self::FAILURE;
            }
        }

        $summary = $engine->run($types === [] ? null : $types, (bool) $this->option('dry-run'));

        if ($summary['waiting_for_initial_sync'] ?? false) {
            $this->warn('Some books have not arrived in full from Odoo yet.');
            $this->line('Alerts worked out from those books wait. Every other alert was evaluated.');
            $this->line('What is still missing, account by account: php artisan odoo:status --all');
        }

        $rows = [];

        foreach ($summary['detectors'] as $class => $result) {
            $rows[] = [
                class_basename(strtok($class, ':') ?: $class).' ('.$result['type'].')',
                // Each type keeps its own watermark, so each has its own window: the ten
                // minute schedule and the morning one must not move each other on.
                $summary['since'][$result['type']] ?? 'the beginning (first run)',
                (string) $result['candidates'],
                (string) $result['held'],
                ($result['truncated'] ?? false) ? 'read only '.$result['candidates'].', more waiting' : '',
                $result['error'] ?? '',
            ];
        }

        if ($rows !== []) {
            $this->table(['Detector', 'Window since', 'Found', 'Waiting', 'Truncated', 'Error'], $rows);
        }

        foreach ($summary['outcomes'] as $outcome => $count) {
            if ($count > 0) {
                $this->line(sprintf('  %-16s %d', $outcome, $count));
            }
        }

        if ($summary['dry_run']) {
            $this->comment('Dry run: nothing was written and nothing was sent.');
        }

        $failed = array_filter(
            $summary['detectors'],
            static fn (array $result): bool => isset($result['error']),
        );

        // A detector that threw is reported as a failure so the scheduler's own monitoring
        // notices, even though the rest of the pass completed.
        return $failed === [] ? self::SUCCESS : self::FAILURE;
    }
}
