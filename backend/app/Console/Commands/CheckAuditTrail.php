<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\AuditTrail;
use App\Domain\Access\AuditTrailCheck;
use Illuminate\Console\Command;

/**
 * Read the whole audit log and say whether anything in it was changed, removed or put there by
 * something other than this application.
 *
 * What it finds is written to the log it read, so the page that shows the log can say when it was
 * last checked, and a bad answer raises an alert.
 */
final class CheckAuditTrail extends Command
{
    public const FOUND_WHOLE = 'audit.checked';

    public const FOUND_CHANGED = 'audit.integrity_failed';

    protected $signature = 'premier:check-audit-trail
        {--last-seal= : The newest `last_seal` in the security log. Without it, a log cut short together with its seals reads as whole}';

    protected $description = 'Say whether anything in the audit log was changed or removed after it was written';

    public function handle(AuditTrail $trail, AuditLogger $audit): int
    {
        $found = $trail->check($this->option('last-seal') ?: null);
        $verdict = $found->verdict();

        $audit->log(
            $verdict === AuditTrailCheck::CHANGED ? self::FOUND_CHANGED : self::FOUND_WHOLE,
            context: $found->toArray(),
        );

        // After the reading and not before it: an entry nothing covered was reported as waiting.
        $trail->seal(everywhere: true);

        $this->table(['Found', 'Number'], [
            ['Entries read', $found->entries],
            ['Changed since they were written', $found->altered],
            ['Sealed and no longer there', $found->missing],
            ['Not written by this application', $found->foreign],
            ['Seals that do not add up', $found->brokenSeals],
            ['Marked with a key no longer held', $found->unreadable],
            ['From before entries were marked', $found->unmarked],
            ['Not sealed yet', $found->waiting],
        ]);

        if ($found->entriesToLookAt !== [] || $found->sealsToLookAt !== []) {
            $this->warn('Entries: '.(implode(', ', $found->entriesToLookAt) ?: 'none').'. Seals: '.(implode(', ', $found->sealsToLookAt) ?: 'none').'.');
        }

        match ($verdict) {
            AuditTrailCheck::CHANGED => $this->error($found->cutShort
                ? 'The log is shorter than it was: the seal named by the security log is not in it.'
                : 'The audit log no longer says what was written in it.'),
            AuditTrailCheck::CANNOT_SAY => $this->warn('Part of the log was marked with a key this application no longer holds, so nothing can be said about it.'),
            default => $this->info('Nothing in the audit log was changed or removed.'),
        };

        return $verdict === AuditTrailCheck::WHOLE ? self::SUCCESS : self::FAILURE;
    }
}
