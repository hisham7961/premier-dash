<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Discovery\ObservedReading;
use App\Domain\Legal\Fetch\FetchOutcome;
use App\Domain\Legal\Fetch\SourceFetcher;
use App\Domain\Legal\SourceRegistry;
use App\Domain\Support\HostNames;
use App\Domain\Support\Reading\SourceDigest;
use App\Jobs\CheckLegalSource;
use App\Models\LegalSource;
use App\Models\LegalSourceCheck;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KnowsItsSites;
use Tests\TestCase;

/**
 * §8's change monitoring: what a look at a source records, and what it must never conclude.
 *
 * The promise is narrow. A check says **what came back and whether the text differs from the version
 * in force**. It does not say the law changed, it does not record a version, and it does not accept
 * anything — §1 forbids fabricating a legal obligation, and a monitor that turned "these two texts
 * differ" into "the law was amended on the 3rd" would be doing exactly that, politely.
 *
 * Three things below are load-bearing and would each be easy to lose in a later refactor:
 *
 * 1. **`changed` is three-valued.** NULL is "this check could not answer", never "no change". §1
 *    forbids converting an unknown into a no, and the database holds the same rule.
 * 2. **A difference raises a review task and nothing else.** No version row appears, no text is
 *    accepted, and the only thing that moves is a `reviewed_at` somebody has to set.
 * 3. **"Nobody authorised this" is not an outage.** A revoked fetch permission must not be recorded
 *    as the authority's site being unreachable.
 */
final class LegalSourceMonitoringTest extends TestCase
{
    use KnowsItsSites;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['premier.legal.fetch.allowed_hosts' => ['tax.example.gov']]);
        $this->hasNoRobotsFile('tax.example.gov');
        $this->resolvesTo(['93.184.216.34']);
    }

    // ── What a recorded check says ───────────────────────────────────────────────────

    #[Test]
    public function a_source_with_nothing_in_force_records_a_fetch_and_answers_nothing(): void
    {
        $source = $this->source();

        [$check] = $this->registry()->recordFetch($source, $this->fetched('Article 1. VAT is five per cent.'));

        self::assertInstanceOf(LegalSourceCheck::class, $check);
        self::assertTrue($check->succeeded());
        self::assertSame(200, $check->http_status);
        self::assertSame(SourceDigest::content('Article 1. VAT is five per cent.'), $check->content_digest);
        self::assertSame(SourceDigest::normalised('Article 1. VAT is five per cent.'), $check->normalised_digest);

        // THE THREE-VALUED ANSWER. There is no accepted version, so there is nothing to compare
        // against and the question is unanswered. A source that has never been read has not "stayed
        // the same", and recording `false` here would be a claim nobody is in a position to make.
        self::assertNull($check->changed);
        self::assertFalse($check->answeredTheQuestion());
        self::assertNull($check->compared_to_version_id);
        self::assertFalse($check->needsReview());
    }

    #[Test]
    public function an_unchanged_text_is_compared_against_the_version_in_force_and_says_so(): void
    {
        $source = $this->source();
        $version = $this->acceptedVersion($source, 'Article 1. VAT is five per cent.');

        [$check] = $this->registry()->recordFetch($source, $this->fetched('Article 1. VAT is five per cent.'));

        self::assertInstanceOf(LegalSourceCheck::class, $check);
        self::assertFalse($check->changed);
        self::assertTrue($check->answeredTheQuestion());
        self::assertSame($version->id, $check->compared_to_version_id);
        self::assertFalse($check->needsReview());
    }

    #[Test]
    public function a_text_kept_by_an_earlier_reader_is_not_reported_as_changed_until_its_page_changes(): void
    {
        $page = static fn (string $hidden, string $form): string => '<main><p>Article 1. VAT is five per cent.</p><p hidden>'.$hidden.'</p><form><p>'.$form.'</p></form></main>';
        $source = $this->source();
        // As it was kept then: with what the page hides and without what stands in its form.
        $this->acceptedVersion($source, "Article 1. VAT is five per cent.\nAn old remark.");
        $look = fn (string $body): bool => (bool) $this->registry()->recordFetch($source, FetchOutcome::fetched(200, $body, 'text/html', 'https://tax.example.gov/vat', 0))[0]?->changed;

        self::assertFalse($look($page('An old remark.', 'Article 2. Returns are quarterly.')));
        self::assertFalse($look($page('An old remark.', 'Article 2. Returns are quarterly.')));
        // From the first copy on, the form is compared as well.
        self::assertTrue($look($page('An old remark.', 'Article 2. Returns are monthly.')));
    }

    #[Test]
    public function a_reformatted_page_is_not_reported_as_an_amendment(): void
    {
        $source = $this->source();
        $this->acceptedVersion($source, 'المادة ١. ضريبة القيمة المضافة ٥٪.');

        // The same sentence, reprinted: ASCII digits, a reflowed line, Latin punctuation. Every byte
        // differs and not one obligation does — and a monitor that raised a review task for each of
        // these would raise one a week until somebody stopped reading them.
        [$check] = $this->registry()->recordFetch(
            $source,
            $this->fetched("المادة 1.\n\n  ضريبة القيمة المضافة 5%. "),
        );

        self::assertInstanceOf(LegalSourceCheck::class, $check);
        self::assertFalse($check->changed, 'typography is not law');

        // The content digest does move, and must: it answers the auditor's question — "is this still
        // the text we accepted?" — where the normalised one answers the monitor's.
        self::assertNotSame($this->acceptedDigestOf($source), $check->content_digest);
    }

    #[Test]
    public function a_text_that_differs_in_what_it_says_raises_a_review_task_and_no_more(): void
    {
        $source = $this->source();
        $this->acceptedVersion($source, 'Article 1. VAT is five per cent.');

        $versionsBefore = LegalSourceVersion::query()->count();

        [$check] = $this->registry()->recordFetch($source, $this->fetched('Article 1. VAT is nine per cent.'));

        self::assertInstanceOf(LegalSourceCheck::class, $check);
        self::assertTrue($check->changed);
        self::assertTrue($check->needsReview());

        // AND NOTHING ELSE HAPPENED. No version was recorded, nothing was accepted, and the source's
        // own review state is untouched. Deciding that a difference is an amendment is a reading, and
        // §§7 and 29 put a reading in front of a person: recording the text costs
        // `legal.manage_settings` and accepting it costs `legal.approve_rules` plus an approval plus
        // re-authentication. A scheduled check holds none of those and has no `User` at all.
        self::assertSame($versionsBefore, LegalSourceVersion::query()->count());
        self::assertSame(LegalSource::ACCEPTED, $source->fresh()?->review_state);
        self::assertSame(1, LegalSourceCheck::query()->awaitingReview()->count());
    }

    #[Test]
    public function a_refusal_records_the_reason_and_answers_nothing_about_the_text(): void
    {
        $source = $this->source();
        $this->acceptedVersion($source, 'Article 1.');

        [$check] = $this->registry()->recordFetch(
            $source,
            FetchOutcome::refused('did_not_complete', null, 'https://tax.example.gov/vat', 0, 'timed out'),
        );

        self::assertInstanceOf(LegalSourceCheck::class, $check);
        self::assertFalse($check->succeeded());
        self::assertSame('did_not_complete', $check->outcome);
        self::assertSame('timed out', $check->detail);
        self::assertNull($check->content_digest);
        self::assertNull($check->normalised_digest);

        // Unanswered even though there IS a version in force: nothing was fetched, so there was
        // nothing to compare. This is the case a NOT NULL boolean would have forced into a "no".
        self::assertNull($check->changed);
        self::assertNull($check->compared_to_version_id);
    }

    // ── What a check does to the source's health ─────────────────────────────────────

    #[Test]
    public function the_history_and_the_health_columns_cannot_disagree(): void
    {
        $source = $this->source();

        [$check] = $this->registry()->recordFetch($source, $this->fetched('Article 1.'));
        self::assertInstanceOf(LegalSourceCheck::class, $check);

        $fresh = $source->fresh();
        self::assertInstanceOf(LegalSource::class, $fresh);
        self::assertSame('healthy', $fresh->monitoring_state);
        self::assertNotNull($fresh->last_checked_at);
        self::assertNotNull($fresh->last_succeeded_at);
        self::assertSame(0, (int) $fresh->consecutive_failures);
        self::assertNull($fresh->last_failure_reason);

        // One row, one reading, written in one transaction — so there is no state in which the
        // source says it was checked and nothing says what came back.
        self::assertSame(1, LegalSourceCheck::query()->where('legal_source_id', $source->id)->count());
    }

    #[Test]
    public function a_run_of_failures_reads_unreachable_rather_than_merely_not_fresh(): void
    {
        $source = $this->source();

        foreach (['server_error', 'server_error', 'did_not_complete'] as $i => $reason) {
            [$check] = $this->registry()->recordFetch($source->fresh(), FetchOutcome::refused($reason));
            self::assertInstanceOf(LegalSourceCheck::class, $check);

            $state = $source->fresh()?->monitoring_state;

            // Two failures is not yet an outage — a site can have a bad afternoon. The third is.
            self::assertSame($i < 2 ? 'not_monitored' : 'unreachable', $state, 'after failure '.($i + 1));
        }

        self::assertSame(3, (int) $source->fresh()?->consecutive_failures);
        self::assertSame(3, LegalSourceCheck::query()->count());
    }

    #[Test]
    public function a_source_that_has_not_answered_inside_its_window_reads_stale_before_it_reads_unreachable(): void
    {
        $source = $this->source(['staleness_days' => 7]);

        Carbon::setTestNow('2026-01-01 09:00:00');
        $this->registry()->recordFetch($source->fresh(), $this->fetched('Article 1.'));
        self::assertSame('healthy', $source->fresh()?->monitoring_state);

        // One failure, a month later. `last_succeeded_at` stays where it was — staleness is measured
        // from the last time the source actually answered — so the window has now passed.
        Carbon::setTestNow('2026-02-01 09:00:00');
        $this->registry()->recordFetch($source->fresh(), FetchOutcome::refused('server_error'));

        // Before this branch existed, a source in exactly this position read `healthy` right up to
        // its third consecutive failure: the state was only ever re-evaluated after a SUCCESS, where
        // `last_succeeded_at` has just been set to now and `isStale()` therefore cannot be true.
        self::assertSame('stale', $source->fresh()?->monitoring_state);
        self::assertTrue($source->fresh()?->isStale());

        Carbon::setTestNow();
    }

    #[Test]
    public function a_withdrawn_publication_is_not_talked_back_into_health_by_a_200(): void
    {
        $source = $this->source();
        $source->forceFill(['monitoring_state' => 'withdrawn'])->save();

        [$check] = $this->registry()->recordFetch($source->fresh(), $this->fetched('Article 1.'));

        // The check is recorded, because the fetch happened and that is a fact.
        self::assertInstanceOf(LegalSourceCheck::class, $check);
        self::assertTrue($check->succeeded());

        // But `withdrawn` is a statement about the publication — the authority pulled it — and a 200
        // from a URL does not undo that. A monitor that overwrote it would quietly re-admit a
        // withdrawn text to the set a reviewer reads as current.
        self::assertSame('withdrawn', $source->fresh()?->monitoring_state);
    }

    // ── The rules the database holds, not just the code ──────────────────────────────

    #[Test]
    public function the_database_refuses_a_change_answered_without_anything_to_compare(): void
    {
        $source = $this->source();

        // The three-valued rule, enforced rather than trusted. Without this constraint a later
        // caller could write `changed = false` onto a refused check, which would report a source
        // nobody could reach as a source that had not changed.
        self::assertTrue($this->refused([
            'legal_source_id' => $source->id,
            'checked_at' => now(),
            'outcome' => 'server_error',
            'changed' => false,
        ]), 'a refused check may not answer the change question');

        self::assertTrue($this->refused([
            'legal_source_id' => $source->id,
            'checked_at' => now(),
            'outcome' => 'fetched',
            'http_status' => 200,
            'content_digest' => str_repeat('a', 64),
            'normalised_digest' => str_repeat('b', 64),
            'changed' => true,
        ]), 'a fetch compared against no version may not answer either');

        // And a fetch with no digest proves nothing, so it is refused outright.
        self::assertTrue($this->refused([
            'legal_source_id' => $source->id,
            'checked_at' => now(),
            'outcome' => 'fetched',
            'http_status' => 200,
        ]), 'a fetch with no digest is a check that proves nothing');
    }

    #[Test]
    public function the_database_holds_the_same_closed_vocabulary_the_fetcher_does(): void
    {
        $source = $this->source();

        // Every reason the fetcher can give is accepted...
        foreach (FetchOutcome::REASONS as $reason) {
            self::assertFalse($this->refused([
                'legal_source_id' => $source->id,
                'checked_at' => now(),
                'outcome' => $reason,
            ]), $reason.' should be a storable outcome');
        }

        // ...and nothing else is. A reason invented in a later session would otherwise become a
        // twelfth category in a column reviewers read by grouping.
        self::assertTrue($this->refused([
            'legal_source_id' => $source->id,
            'checked_at' => now(),
            'outcome' => 'probably_fine',
        ]));
    }

    #[Test]
    public function only_a_detected_difference_can_be_acknowledged_and_only_once(): void
    {
        $source = $this->source();
        $this->acceptedVersion($source, 'Article 1. VAT is five per cent.');

        [$unchanged] = $this->registry()->recordFetch($source, $this->fetched('Article 1. VAT is five per cent.'));
        self::assertInstanceOf(LegalSourceCheck::class, $unchanged);

        [$row, $problems] = $this->registry()->markChangeReviewed($unchanged);
        self::assertNull($row);
        self::assertSame(['no_change_was_detected'], $problems);

        [$changed] = $this->registry()->recordFetch($source, $this->fetched('Article 1. VAT is nine per cent.'));
        self::assertInstanceOf(LegalSourceCheck::class, $changed);

        [$reviewed, $none] = $this->registry()->markChangeReviewed($changed);
        self::assertSame([], $none);
        self::assertInstanceOf(LegalSourceCheck::class, $reviewed);
        self::assertNotNull($reviewed->reviewed_at);
        self::assertFalse($reviewed->needsReview());

        // Acknowledging is not accepting: the text is still not a version and still not in force.
        self::assertSame(1, LegalSourceVersion::query()->where('legal_source_id', $source->id)->count());

        [$again, $second] = $this->registry()->markChangeReviewed($reviewed);
        self::assertNull($again);
        self::assertSame(['already_reviewed'], $second);
    }

    // ── The job ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_job_fetches_once_and_records_what_came_back(): void
    {
        Http::fake(['*' => Http::response('Article 1. VAT is nine per cent.', 200, ['Content-Type' => 'text/html'])]);

        $source = $this->source();
        $this->acceptedVersion($source, 'Article 1. VAT is five per cent.');

        (new CheckLegalSource((int) $source->id))->handle(
            $this->app->make(SourceFetcher::class),
            $this->registry(), app(ObservedReading::class)
        );

        $check = LegalSourceCheck::query()->where('legal_source_id', $source->id)->first();
        self::assertInstanceOf(LegalSourceCheck::class, $check);
        self::assertTrue($check->changed);
        Http::assertSentCount(1);
    }

    #[Test]
    public function a_permission_revoked_after_queueing_records_nothing_at_all(): void
    {
        Http::fake();
        $source = $this->source();

        // The scan selected it while `fetch_allowed` was true; a reviewer revoked it before the
        // worker got there.
        $source->forceFill(['fetch_allowed' => false])->save();

        (new CheckLegalSource((int) $source->id))->handle(
            $this->app->make(SourceFetcher::class),
            $this->registry(), app(ObservedReading::class)
        );

        Http::assertNothingSent();

        // AND NO CHECK ROW. `recordFetch()` would have written a refusal and incremented
        // `consecutive_failures`, and three of those would move the source to `unreachable` — a
        // claim about the authority's site caused by a decision taken in this building. "Nobody has
        // authorised a fetch" is not an outage, and §8's monitoring must not report it as one.
        self::assertSame(0, LegalSourceCheck::query()->count());
        self::assertSame(0, (int) $source->fresh()?->consecutive_failures);
        self::assertSame('not_monitored', $source->fresh()?->monitoring_state);
    }

    #[Test]
    public function a_source_removed_while_the_job_waited_is_not_an_error(): void
    {
        Http::fake();

        (new CheckLegalSource(99_999))->handle(
            $this->app->make(SourceFetcher::class),
            $this->registry(), app(ObservedReading::class)
        );

        Http::assertNothingSent();
        self::assertSame(0, LegalSourceCheck::query()->count());
    }

    // ── The scan ─────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_scan_queues_only_sources_a_reviewer_authorised(): void
    {
        Queue::fake();

        $authorised = $this->source();
        $this->source(fetchAllowed: false);

        $this->artisan('premier:check-legal-sources')->assertExitCode(0);

        Queue::assertPushed(CheckLegalSource::class, 1);
        Queue::assertPushed(
            CheckLegalSource::class,
            fn (CheckLegalSource $job): bool => $job->sourceId === (int) $authorised->id,
        );
    }

    #[Test]
    public function the_scan_takes_the_longest_unchecked_first_so_a_big_registry_rotates(): void
    {
        Queue::fake();
        config(['premier.legal.monitoring.batch_size' => 2]);

        $never = $this->source(['name' => 'Never checked']);
        $old = $this->source(['name' => 'Checked long ago']);
        $recent = $this->source(['name' => 'Checked yesterday']);

        $old->forceFill(['last_checked_at' => now()->subDays(30)])->save();
        $recent->forceFill(['last_checked_at' => now()->subHours(30)])->save();

        $this->artisan('premier:check-legal-sources')->assertExitCode(0);

        // The ceiling alone would be a quiet way to never look at half a registry. The order is what
        // makes it rotate: never-checked first, then longest-unchecked.
        Queue::assertPushed(CheckLegalSource::class, 2);
        foreach ([$never, $old] as $expected) {
            Queue::assertPushed(
                CheckLegalSource::class,
                fn (CheckLegalSource $job): bool => $job->sourceId === (int) $expected->id,
            );
        }
        Queue::assertNotPushed(
            CheckLegalSource::class,
            fn (CheckLegalSource $job): bool => $job->sourceId === (int) $recent->id,
        );
    }

    #[Test]
    public function a_source_checked_inside_its_cadence_is_not_checked_again(): void
    {
        Queue::fake();
        config(['premier.legal.monitoring.recheck_hours' => 24]);

        $source = $this->source();
        $source->forceFill(['last_checked_at' => now()->subHours(2)])->save();

        $this->artisan('premier:check-legal-sources')
            ->expectsOutputToContain('No legal source is due for a check.')
            ->assertExitCode(0);

        Queue::assertNothingPushed();
    }

    #[Test]
    public function two_scans_started_together_look_at_each_source_once(): void
    {
        Queue::fake();
        $this->source();
        $this->source();

        $this->artisan('premier:check-legal-sources')->assertExitCode(0);
        $this->artisan('premier:check-legal-sources')->assertExitCode(0);

        Queue::assertPushed(CheckLegalSource::class, 2);
    }

    #[Test]
    public function the_scan_is_one_entry_that_runs_on_one_server_and_never_beside_itself(): void
    {
        $entries = array_values(array_filter(
            app(Schedule::class)->events(),
            static fn ($event): bool => str_contains((string) $event->command, 'premier:check-legal-sources'),
        ));

        self::assertCount(1, $entries);
        self::assertSame('0 * * * *', $entries[0]->expression);
        self::assertSame(config('premier.business_timezone'), $entries[0]->timezone);
        self::assertTrue($entries[0]->onOneServer);
        self::assertTrue($entries[0]->withoutOverlapping);
    }

    #[Test]
    public function a_dry_run_says_what_it_would_do_and_does_none_of_it(): void
    {
        Queue::fake();
        $this->source();

        $this->artisan('premier:check-legal-sources --dry-run')->assertExitCode(0);

        Queue::assertNothingPushed();
    }

    #[Test]
    public function one_source_can_be_checked_on_demand_but_not_past_the_authorisation(): void
    {
        Queue::fake();

        // Just checked, so not due — and queued anyway, which is the point of the option: an
        // operator who has fixed a URL should not have to edit `last_checked_at` by hand.
        $source = $this->source();
        $source->forceFill(['last_checked_at' => now()])->save();

        $this->artisan('premier:check-legal-sources --source='.$source->id)->assertExitCode(0);
        Queue::assertPushed(CheckLegalSource::class, 1);

        $unauthorised = $this->source(fetchAllowed: false);
        $this->artisan('premier:check-legal-sources --source='.$unauthorised->id)->assertExitCode(1);

        $this->artisan('premier:check-legal-sources --source=99999')->assertExitCode(1);

        // Still one: neither of the last two queued anything.
        Queue::assertPushed(CheckLegalSource::class, 1);
    }

    #[Test]
    public function the_job_is_unique_per_source_and_on_a_queue_a_worker_reads(): void
    {
        $job = new CheckLegalSource(7);

        // A second scheduled scan must not double-fetch an authority.
        self::assertSame('legal-source-check:7', $job->uniqueId());

        // And the lock must expire: `ShouldBeUnique` without `uniqueFor()` writes a Redis key with
        // no TTL, so a worker killed outright blocks this source's monitoring for good.
        self::assertGreaterThanOrEqual($job->timeout, $job->uniqueFor());

        self::assertSame('legal', $job->queue);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────────────

    private function registry(): SourceRegistry
    {
        return $this->app->make(SourceRegistry::class);
    }

    private function fetched(string $body): FetchOutcome
    {
        return FetchOutcome::fetched(200, $body, 'text/html', 'https://tax.example.gov/vat', 0);
    }

    /** Whether the database refused this row. Each attempt in its own savepoint. */
    private function refused(array $attributes): bool
    {
        // PostgreSQL aborts the whole transaction at the first refused statement, and
        // `RefreshDatabase` has one open, so every later statement would fail with 25P02 regardless
        // of what it said. A nested transaction is a savepoint and contains the damage.
        DB::beginTransaction();

        try {
            DB::table('legal_source_checks')->insert($attributes + ['created_at' => now(), 'updated_at' => now()]);
            DB::rollBack();

            return false;
        } catch (QueryException) {
            DB::rollBack();

            return true;
        }
    }

    private function acceptedDigestOf(LegalSource $source): ?string
    {
        return LegalSourceVersion::query()
            ->where('legal_source_id', $source->id)
            ->where('status', LegalSourceVersion::ACCEPTED)
            ->value('content_digest');
    }

    /** Bind a resolver that answers with exactly these addresses, for any host. */
    private function resolvesTo(array $addresses): void
    {
        $this->app->instance(HostNames::class, new class($addresses) extends HostNames
        {
            public function __construct(private readonly array $addresses) {}

            public function resolve(string $host): array
            {
                return $this->addresses;
            }
        });
    }

    private function source(array $overrides = [], bool $fetchAllowed = true): LegalSource
    {
        $registry = $this->registry();
        $curator = $this->userWithEverything();

        [$source] = $registry->register($overrides + [
            'country_code' => 'AE',
            'kind' => 'tax_authority',
            'name' => 'Federal Tax Authority',
            'url' => 'https://tax.example.gov/vat',
            'original_language' => 'ar',
            'trust_tier' => 'official',
            'text_is_permitted' => true,
        ], $curator);

        self::assertInstanceOf(LegalSource::class, $source);

        [$accepted] = $registry->review($source, $curator, LegalSource::ACCEPTED);
        self::assertInstanceOf(LegalSource::class, $accepted);

        if (! $fetchAllowed) {
            return $accepted;
        }

        [$allowed] = $registry->allowFetch($accepted, $curator, true);
        self::assertInstanceOf(LegalSource::class, $allowed);

        return $allowed;
    }

    /** A version in force, taken through the approval gate the way §8 requires. */
    private function acceptedVersion(LegalSource $source, string $text): LegalSourceVersion
    {
        $curator = $this->userWithEverything();
        $registry = $this->registry();

        [$version] = $registry->recordVersion($source, [
            'version_label' => 'v'.(LegalSourceVersion::query()->where('legal_source_id', $source->id)->count() + 1),
            'original_text' => $text,
            'effective_from' => '2026-01-01',
        ], $curator);

        self::assertInstanceOf(LegalSourceVersion::class, $version);

        [$submitted] = $registry->submitForReview($version);
        self::assertInstanceOf(LegalSourceVersion::class, $submitted);

        [$approval] = $registry->requestAcceptance($submitted, $curator);
        self::assertNotNull($approval);

        $gate = $this->app->make(ApprovalGate::class);
        [$granted] = $gate->approve(
            (int) $approval->id,
            $curator,
            (string) $approval->payload_digest,
            null,
            'Reviewed as a licensed adviser',
        );
        self::assertNotNull($granted);

        [$accepted] = $registry->accept($submitted->fresh(), $curator, (int) $approval->id);
        self::assertInstanceOf(LegalSourceVersion::class, $accepted);

        return $accepted;
    }
}
