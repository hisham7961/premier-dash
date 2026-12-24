<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Legal\Discovery\ObservedReading;
use App\Domain\Legal\Fetch\FetchOutcome;
use App\Domain\Legal\Fetch\SourceFetcher;
use App\Domain\Legal\SourceRegistry;
use App\Jobs\Contracts\LegalWork;
use App\Models\LegalSource;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Look at one legal source and write down what came back. V4 §8's change monitoring.
 *
 * The whole job is: fetch, hash, compare, record. It is deliberately the smallest thing that can be
 * said about a source, because the three decisions that matter are all made elsewhere —
 * {@see SourceFetcher} decides whether this platform may leave the building at all,
 * {@see SourceRegistry::recordFetch()} decides what the observation amounts to, and a *person*
 * decides whether a difference is an amendment.
 *
 * ## What this job must never learn to do
 *
 * It does not accept anything, record a version, or write a rule. A fetched text is evidence; §8
 * puts acceptance behind `legal.approve_rules` plus an approval plus re-authentication, and a
 * scheduled job holds none of those and has no `User` to hold them. A difference detected here
 * raises a candidate for review and nothing more: deciding that two texts differ *meaningfully* is
 * §8's normalised-hash comparison, and deciding that the difference is an amendment is a reading.
 *
 * ## One try, and why
 *
 * `$tries = 1`. A fetch that failed is a fact about the source worth recording, not a transient to
 * paper over, and a retrying job would hit an authority's site three times for one scheduled check
 * and then record one row describing the third attempt. The scan brings the source back round on its
 * own cadence, and `consecutive_failures` is what turns repeated failure into `unreachable`.
 *
 * On the legal queue, which has workers of its own: the sync lanes belong to one Odoo connection each,
 * and a gazette belongs to a country.
 */
class CheckLegalSource implements LegalWork, ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    /** @var list<int> Not tried again by the queue: the next hourly look asks for the page anew. */
    public array $backoff = [];

    /** Generous beside the fetcher's own per-request timeout, because a chain of redirects pays it per hop. */
    public int $timeout = 180;

    public function __construct(public readonly int $sourceId)
    {
        $this->onQueue('legal');
    }

    /** One check in flight per source. A second scheduled scan must not double-fetch an authority. */
    public function uniqueId(): string
    {
        return 'legal-source-check:'.$this->sourceId;
    }

    /**
     * Hold the lock no longer than the job may run.
     *
     * Without this, `Illuminate\Bus\UniqueLock::acquire()` resolves the duration to 0 and
     * `RedisLock::acquire()` writes the key with NO EXPIRY, so a worker killed without running
     * `failed()` would block this source's monitoring for good — silently, because a dropped unique
     * job logs nothing.
     */
    public function uniqueFor(): int
    {
        return 180;
    }

    public function handle(SourceFetcher $fetcher, SourceRegistry $registry, ObservedReading $observed): void
    {
        $source = LegalSource::find($this->sourceId);

        if ($source === null) {
            // Registered by mistake and removed while this sat in the queue.
            return;
        }

        if (ObservedReading::watches($source)) {
            $observed->again($source);

            return;
        }

        if (! $source->fetch_allowed) {
            /*
             * The permission was revoked between the scan and this job, so nothing is fetched.
             *
             * Nothing is *recorded* either, and that is the deliberate part: `recordFetch()` would
             * write a refused check and increment `consecutive_failures`, and three of those would
             * move the source to `unreachable` — which is a claim about the authority's site made
             * because of a decision taken in this building. "Nobody has authorised a fetch" is not
             * an outage, and §8's monitoring must not report it as one.
             *
             * Logged on the security channel rather than passed over in silence: a revocation that
             * caught a queued job is exactly the sort of thing an operator should be able to find.
             */
            Log::channel('security')->info('legal.fetch_not_authorised', [
                'source_id' => $source->id,
                'reason' => 'fetch_allowed was revoked after this check was queued',
            ]);

            return;
        }

        $outcome = $fetcher->fetch($source);

        if ($outcome->wasPutOff()) {
            // Nobody was asked, so there is no look to write down. The source stays due and the next pass asks again.
            Log::channel('security')->info('legal.fetch_put_off', ['source_id' => $source->id, 'reason' => $outcome->detail]);

            return;
        }

        [$check] = $registry->recordFetch($source, $outcome);

        if ($check !== null && $check->needsReview()) {
            /*
             * A candidate amendment. Said plainly in the log, in the words the platform will keep
             * using: a *difference*, not an amendment, and a review task rather than a finding.
             *
             * No notice is sent from here. The registry has opened the change and given somebody the
             * task of reading it; the alert pass tells them, and says so again if nobody acts.
             */
            Log::channel('security')->info('legal.source_text_differs', [
                'source_id' => $source->id,
                'check_id' => $check->id,
                'compared_to_version_id' => $check->compared_to_version_id,
            ]);
        }
    }

    /**
     * A look that was cut off is a look that did not complete, and is recorded as one.
     *
     * Otherwise the source would keep the health it had before, and a night on which nothing could be
     * read would look like a night on which nothing changed.
     */
    public function failed(?Throwable $e): void
    {
        $source = LegalSource::find($this->sourceId);

        if ($source !== null) {
            app(SourceRegistry::class)->recordFetch(
                $source,
                FetchOutcome::refused('did_not_complete', null, $source->url, 0, 'the check was cut off'),
            );
        }
    }
}
