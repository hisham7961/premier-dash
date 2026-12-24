<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Legal\Discovery\ObservedReading;
use App\Domain\Legal\Fetch\SourceFetcher;
use App\Jobs\CheckLegalSource;
use App\Models\LegalSource;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Queue a check for every legal source that is due for one. V4 §8's change monitoring, scheduled.
 *
 * This command contacts nothing. It selects and dispatches; {@see CheckLegalSource} does the looking
 * and {@see SourceFetcher} decides whether anything may leave the building.
 * Splitting it that way is what makes a slow or hostile site one job's problem rather than the
 * scheduler's.
 *
 * ## Which sources are due
 *
 * `fetch_allowed` is the whole authorisation test and nothing narrows it further. In particular the
 * review state is *not* filtered on: a source still `proposed` may legitimately be fetched, because
 * gathering the evidence is how somebody decides whether to accept it, and `fetch_allowed` already
 * costs `legal.manage_settings` plus the password again. Adding a second, quieter condition here
 * would mean a reviewer who granted the fetch found that nothing happened, with nothing to say why.
 *
 * Due means never checked, or checked longer ago than `premier.legal.monitoring.recheck_hours`. A
 * source with no URL cannot be due at all — the database already refuses `fetch_allowed` on a row
 * with no host, so this is belt and braces against a column that gets nulled later.
 *
 * ## The batch, and why the order matters more than the size
 *
 * `premier.legal.monitoring.batch_size` caps one tick. The cap alone would be a quiet way to never
 * look at half a registry, so the order is `last_checked_at` ascending with the never-checked first:
 * a registry larger than one batch rotates through itself, and the source that has gone longest
 * without a look is always the next one taken.
 */
class CheckLegalSources extends Command
{
    protected $signature = 'premier:check-legal-sources
        {--dry-run : List what would be queued without queueing anything}
        {--source= : Check one source by id, due or not}';

    protected $description = 'Queue a read-only check of the legal sources that are due for one';

    public function handle(): int
    {
        $one = $this->option('source');

        if ($one !== null) {
            return $this->queueOne((int) $one);
        }

        $sources = $this->due()->get()->concat($this->observed()->get());

        if ($sources->isEmpty()) {
            $this->info('No legal source is due for a check.');

            return self::SUCCESS;
        }

        foreach ($sources as $source) {
            $this->line(sprintf(
                '%s %s (%s) — last checked %s',
                $this->option('dry-run') ? 'would queue' : 'queued',
                $source->name,
                $source->country_code,
                $source->last_checked_at?->diffForHumans() ?? 'never',
            ));

            if (! $this->option('dry-run')) {
                CheckLegalSource::dispatch((int) $source->id);
            }
        }

        // The count is reported against the batch ceiling, so an operator reading the scheduler log
        // can see that a registry is bigger than one tick rather than inferring it from a round
        // number that happens to repeat.
        $this->info(sprintf(
            '%d source%s %s (batch ceiling %d).',
            $sources->count(),
            $sources->count() === 1 ? '' : 's',
            $this->option('dry-run') ? 'would be queued' : 'queued',
            $this->batchSize(),
        ));

        return self::SUCCESS;
    }

    /**
     * Check one named source whether or not its cadence says so.
     *
     * For an operator who has just fixed a URL or an allowlist and wants to see whether it works,
     * without waiting for the next tick or editing `last_checked_at` by hand. It still cannot fetch
     * anything the fetcher would refuse: `fetch_allowed`, the host allowlist, https and the address
     * checks all still apply, inside the job.
     */
    private function queueOne(int $id): int
    {
        $source = LegalSource::find($id);

        if ($source === null) {
            $this->error('No legal source with id '.$id.'.');

            return self::FAILURE;
        }

        if (! $source->fetch_allowed && ! ObservedReading::watches($source)) {
            // Said here rather than letting the job return quietly, because somebody asked for this
            // one by id and the answer to "why did nothing happen" should be on their screen.
            $this->error(sprintf(
                "'%s' is not authorised for fetching. A reviewer grants that with legal.manage_settings.",
                $source->name,
            ));

            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->line('would queue '.$source->name);

            return self::SUCCESS;
        }

        CheckLegalSource::dispatch($id);
        $this->info('Queued a check of '.$source->name.'.');

        return self::SUCCESS;
    }

    /** @return Builder<LegalSource> */
    private function due(): Builder
    {
        $cutoff = now()->subHours(max(1, (int) config('premier.legal.monitoring.recheck_hours')));

        return LegalSource::query()
            ->where('fetch_allowed', true)
            ->whereNotNull('url')
            ->whereNotNull('fetch_host')
            ->where(fn (Builder $q) => $q
                ->whereNull('last_checked_at')
                ->orWhere('last_checked_at', '<=', $cutoff))
            // Never-checked first, then longest-unchecked. See the class docblock on why the order
            // carries more weight than the ceiling.
            ->orderByRaw('last_checked_at ASC NULLS FIRST')
            ->limit($this->batchSize());
    }

    /** What was found by itself and whose day has come, looked at with the shared reader. */
    private function observed(): Builder
    {
        return LegalSource::query()
            ->where('fetch_allowed', false)
            ->whereIn('review_state', ObservedReading::WATCHED)
            ->whereHas('observation', static fn (Builder $seen) => $seen->where('next_look_at', '<=', now())->whereNull('reading_decided_at'))
            ->orderByRaw('last_checked_at ASC NULLS FIRST')
            ->limit($this->batchSize());
    }

    private function batchSize(): int
    {
        return max(1, (int) config('premier.legal.monitoring.batch_size'));
    }
}
