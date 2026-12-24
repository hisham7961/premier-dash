<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\SourceRegistry;
use App\Domain\Support\Reading\SourceDigest;
use App\Models\Approval;
use App\Models\LegalSource;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §8's source registry, held against the sentences that shaped it.
 *
 * The promise this has to keep is narrow and mechanical: **a rule can always name the version of the
 * text it came from, and that version cannot have changed since.** §1 forbids fabricating a legal
 * obligation and §30 forbids "silent retroactive rewriting of prior filings or decisions", and both
 * reduce to that one promise. Most of the tests below are the ways it could be broken — an accepted
 * text edited, a version deleted, a digest supplied by the caller, two texts claiming to be the law
 * on the same day, a version accepted with no approval behind it.
 */
final class SourceRegistryTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function registering_a_source_is_not_accepting_it(): void
    {
        [$source] = $this->registry()->register($this->sourceAttributes(), $this->curator());

        self::assertInstanceOf(LegalSource::class, $source);
        self::assertSame(LegalSource::PROPOSED, $source->review_state);
        self::assertFalse($source->isCitable(), 'nothing may cite a source nobody has accepted');

        // And registering is certainly not authorising a fetch. §8 asks for the fetch to be
        // separately authorised, and a caller able to set this while registering would have given
        // itself the permission in the same breath as the claim that a law exists.
        self::assertFalse((bool) $source->fetch_allowed);
    }

    #[Test]
    public function the_fetch_flag_cannot_be_set_through_the_registration_payload(): void
    {
        [$source] = $this->registry()->register(
            $this->sourceAttributes(['fetch_allowed' => true]),
            $this->curator(),
        );

        self::assertInstanceOf(LegalSource::class, $source);
        self::assertFalse((bool) $source->fetch_allowed, 'the payload does not decide this');
    }

    #[Test]
    public function an_official_source_must_say_where_it_publishes(): void
    {
        [$row, $problems] = $this->registry()->register(
            $this->sourceAttributes(['kind' => 'tax_authority', 'url' => null]),
            $this->curator(),
        );

        self::assertNull($row);
        self::assertContains('missing:url', $problems);

        // An uploaded document legitimately has no URL, which is why its trust tier is lower rather
        // than its registration refused.
        [$pdf, $none] = $this->registry()->register(
            $this->sourceAttributes(['kind' => 'legal_pdf', 'url' => null, 'trust_tier' => 'user_supplied']),
            $this->curator(),
        );

        self::assertSame([], $none);
        self::assertInstanceOf(LegalSource::class, $pdf);
    }

    #[Test]
    public function a_url_nobody_could_follow_is_refused_and_so_is_one_hiding_a_second_host(): void
    {
        foreach ([
            'not a url at all' => 'the tax authority website',
            'no scheme' => 'tax.example.gov/vat',
            'a scheme this platform would never fetch' => 'file:///etc/passwd',
            'a bare host with no dot' => 'https://localhost/vat',
            'a literal address' => 'https://169.254.169.254/latest/meta-data/',
            // Parsers disagree about which host this names, which is the beginning of an SSRF.
            'credentials in the authority' => 'https://real.example.gov:pass@evil.example.net/vat',
        ] as $what => $url) {
            [$row, $problems] = $this->registry()->register(
                $this->sourceAttributes(['url' => $url]),
                $this->curator(),
            );

            self::assertNull($row, $what.' should not have been accepted');
            self::assertContains('not_a_url:url', $problems, $what);
        }
    }

    #[Test]
    public function moving_a_source_to_a_new_host_withdraws_permission_to_read_it(): void
    {
        $source = $this->acceptedSource();
        $registry = $this->registry();

        [$allowed] = $registry->allowFetch($source, $this->curator(), true);
        self::assertInstanceOf(LegalSource::class, $allowed);
        self::assertTrue((bool) $allowed->fetch_allowed);

        [$moved] = $registry->update($allowed, ['url' => 'https://elsewhere.example.gov/vat']);

        self::assertInstanceOf(LegalSource::class, $moved);
        self::assertSame('elsewhere.example.gov', $moved->fetch_host);
        self::assertFalse(
            (bool) $moved->fetch_allowed,
            'the allowlist is a permission for a host, so a new host is a new decision',
        );
    }

    #[Test]
    public function a_fetch_is_not_permitted_from_a_source_nobody_has_accepted(): void
    {
        [$source] = $this->registry()->register($this->sourceAttributes(), $this->curator());
        self::assertInstanceOf(LegalSource::class, $source);

        [$row, $problems] = $this->registry()->allowFetch($source, $this->curator(), true);

        self::assertNull($row);
        self::assertSame(['source_not_accepted'], $problems);
    }

    #[Test]
    public function a_monitoring_failure_does_not_reset_how_long_the_source_has_been_quiet(): void
    {
        $source = $this->acceptedSource();
        $registry = $this->registry();

        Carbon::setTestNow('2026-01-01 09:00:00');
        [$source] = $registry->recordCheck($source, true);
        self::assertInstanceOf(LegalSource::class, $source);
        $answered = $source->last_succeeded_at;

        Carbon::setTestNow('2026-02-01 09:00:00');
        [$source] = $registry->recordCheck($source, false, 'timed out');
        self::assertInstanceOf(LegalSource::class, $source);

        // Staleness is measured from the last time the source actually answered. Resetting it on a
        // failure would report a source as current for as long as it kept failing — which is the
        // outage §8 asks to monitor, reported as health.
        self::assertSame($answered?->toIso8601String(), $source->last_succeeded_at?->toIso8601String());
        self::assertSame(1, (int) $source->consecutive_failures);
        self::assertSame('timed out', $source->last_failure_reason);

        Carbon::setTestNow();
    }

    #[Test]
    public function a_source_that_has_gone_quiet_for_longer_than_it_was_given_reads_stale(): void
    {
        $source = $this->acceptedSource(['staleness_days' => 30]);

        Carbon::setTestNow('2026-01-01 09:00:00');
        [$source] = $this->registry()->recordCheck($source, true);
        self::assertInstanceOf(LegalSource::class, $source);
        self::assertFalse($source->isStale());

        Carbon::setTestNow('2026-03-01 09:00:00');
        self::assertTrue($source->fresh()?->isStale());

        Carbon::setTestNow();
    }

    #[Test]
    public function a_source_with_no_staleness_window_is_not_reported_as_current(): void
    {
        // "Nobody decided how often this should be checked" is not "this is current". Reporting the
        // second would be a claim nobody made.
        $source = $this->acceptedSource(['staleness_days' => null]);

        Carbon::setTestNow('2020-01-01 09:00:00');
        [$source] = $this->registry()->recordCheck($source, true);
        Carbon::setTestNow('2026-01-01 09:00:00');

        self::assertInstanceOf(LegalSource::class, $source);
        self::assertFalse($source->fresh()?->isStale(), 'no window means no answer, not a clean bill');
        self::assertNull($source->fresh()?->staleness_days);

        Carbon::setTestNow();
    }

    // ── Versions ─────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_version_cites_the_text_or_says_where_the_evidence_is(): void
    {
        $source = $this->acceptedSource();

        [$row, $problems] = $this->registry()->recordVersion($source, [
            'version_label' => 'v1',
        ], $this->curator());

        self::assertNull($row);
        self::assertContains('cites_nothing', $problems);

        // A source whose licence forbids reproduction gets a reference, not the words.
        [$referenced, $none] = $this->registry()->recordVersion($source, [
            'version_label' => 'v1',
            'evidence_reference' => 'evidence/ae/vat-decree-47-2022.pdf',
        ], $this->curator());

        self::assertSame([], $none);
        self::assertInstanceOf(LegalSourceVersion::class, $referenced);
        self::assertNull($referenced->original_text);
    }

    #[Test]
    public function the_text_is_refused_where_the_licence_does_not_permit_storing_it(): void
    {
        $source = $this->acceptedSource(['text_is_permitted' => false]);

        [$row, $problems] = $this->registry()->recordVersion($source, [
            'version_label' => 'v1',
            'original_text' => 'Article 3. The rate is 5%.',
        ], $this->curator());

        self::assertNull($row);
        self::assertContains('text_not_permitted_for_this_source', $problems);
    }

    #[Test]
    public function both_digests_are_computed_here_and_never_taken_from_the_caller(): void
    {
        $source = $this->acceptedSource();
        $text = 'Article 3. The rate is 5%.';

        [$version] = $this->registry()->recordVersion($source, [
            'version_label' => 'v1',
            'original_text' => $text,
            // A caller claiming a digest. §8 asks for a checksum; a checksum somebody else
            // calculated is a claim about a checksum.
            'content_digest' => str_repeat('f', 64),
            'normalised_digest' => str_repeat('f', 64),
        ], $this->curator());

        self::assertInstanceOf(LegalSourceVersion::class, $version);
        self::assertSame(SourceDigest::content($text), $version->content_digest);
        self::assertSame(SourceDigest::normalised($text), $version->normalised_digest);
    }

    #[Test]
    public function a_translation_and_its_language_arrive_together_or_not_at_all(): void
    {
        $source = $this->acceptedSource();

        foreach ([
            'a translation with no language' => ['translation' => 'The rate is 5%.'],
            'a language with no translation' => ['translation_language' => 'en'],
        ] as $what => $extra) {
            [$row, $problems] = $this->registry()->recordVersion(
                $source,
                ['version_label' => 'v1', 'original_text' => 'المادة 3'] + $extra,
                $this->curator(),
            );

            self::assertNull($row, $what);
            self::assertContains('translation_and_its_language_go_together', $problems, $what);
        }
    }

    #[Test]
    public function a_confidence_figure_may_not_sit_beside_a_person_s_verification(): void
    {
        $source = $this->acceptedSource();

        [$row, $problems] = $this->registry()->recordVersion($source, [
            'version_label' => 'v1',
            'original_text' => 'Article 3.',
            'verification_state' => 'human_verified',
            'confidence' => '0.820',
        ], $this->curator());

        self::assertNull($row);
        self::assertContains('confidence_is_only_for_a_machine_reading', $problems);

        // §7 keeps AI readings and human verification apart. A hedge beside a machine reading is
        // honest; the same hedge beside a person's check invites a reader to discount it.
        [$machine, $none] = $this->registry()->recordVersion($source, [
            'version_label' => 'v1',
            'original_text' => 'Article 3.',
            'verification_state' => 'machine_checked',
            'confidence' => '0.820',
        ], $this->curator());

        self::assertSame([], $none);
        self::assertInstanceOf(LegalSourceVersion::class, $machine);
    }

    #[Test]
    public function a_law_effective_before_it_was_published_has_to_say_so(): void
    {
        $source = $this->acceptedSource();

        [$row, $problems] = $this->registry()->recordVersion($source, [
            'version_label' => 'v1',
            'original_text' => 'Article 3.',
            'published_on' => '2026-06-01',
            'effective_from' => '2026-01-01',
        ], $this->curator());

        self::assertNull($row);
        self::assertContains('effective_before_publication_must_be_declared_a_correction', $problems);

        // Retroactive decrees are real. An undeclared one is usually a typed date, and declaring it
        // is how the genuine case gets recorded without the typo passing with it.
        [$declared, $none] = $this->registry()->recordVersion($source, [
            'version_label' => 'v1',
            'original_text' => 'Article 3.',
            'published_on' => '2026-06-01',
            'effective_from' => '2026-01-01',
            'change_kind' => 'correction',
        ], $this->curator());

        self::assertSame([], $none);
        self::assertInstanceOf(LegalSourceVersion::class, $declared);
    }

    #[Test]
    public function a_version_may_not_supersede_one_from_another_source(): void
    {
        $first = $this->acceptedSource();
        $second = $this->acceptedSource(['name' => 'Another authority']);

        [$theirs] = $this->registry()->recordVersion($first, [
            'version_label' => 'v1', 'original_text' => 'Article 3.',
        ], $this->curator());
        self::assertInstanceOf(LegalSourceVersion::class, $theirs);

        [$row, $problems] = $this->registry()->recordVersion($second, [
            'version_label' => 'v1',
            'original_text' => 'Article 3.',
            'supersedes_id' => $theirs->id,
        ], $this->curator());

        self::assertNull($row);
        // Chaining across sources would be two authorities' texts in one history, and the history
        // would stop being a history of anything.
        self::assertContains('supersedes_another_source', $problems);
    }

    // ── Acceptance ───────────────────────────────────────────────────────────────────

    #[Test]
    public function acceptance_needs_an_approval_granted_for_exactly_this_text(): void
    {
        [$version, $approver] = $this->versionAwaitingAcceptance();

        // With no approval at all.
        [$row, $problems] = $this->registry()->accept($version, $approver, 999999);
        self::assertNull($row);
        self::assertContains('unknown:approval', $problems);

        $approval = $this->approvalFor($version, $approver);
        self::assertSame(ApprovalOperation::SOURCE_ACCEPT, $approval->operation);
        self::assertSame('legal_source_version', $approval->subject_type);
        self::assertSame((int) $version->id, (int) $approval->subject_id);

        [$accepted, $none] = $this->registry()->accept($version->fresh(), $approver, (int) $approval->id);
        self::assertSame([], $none);
        self::assertInstanceOf(LegalSourceVersion::class, $accepted);
        self::assertSame(LegalSourceVersion::ACCEPTED, $accepted->status);
        self::assertSame((int) $approval->id, (int) $accepted->approval_id);
        self::assertSame((int) $approver->id, (int) $accepted->reviewed_by);
    }

    #[Test]
    public function an_approval_stops_matching_when_the_text_changes_under_it(): void
    {
        [$version, $approver] = $this->versionAwaitingAcceptance();
        $approval = $this->approvalFor($version, $approver);

        // The draft is edited after the approval was granted. A draft is editable on purpose — it is
        // the accepted row that is frozen — and that is exactly why the approval is bound to the
        // digest rather than to the row.
        $version->forceFill([
            'original_text' => 'Article 3. The rate is 9%.',
            'content_digest' => SourceDigest::content('Article 3. The rate is 9%.'),
            'normalised_digest' => SourceDigest::normalised('Article 3. The rate is 9%.'),
        ])->save();

        [$row, $problems] = $this->registry()->accept($version->fresh(), $approver, (int) $approval->id);

        self::assertNull($row);
        self::assertContains('digest_mismatch', $problems, '§4: changes invalidate approval');
        self::assertSame(
            LegalSourceVersion::DRAFT,
            $version->fresh()?->status,
            'and nothing was put in force',
        );
    }

    #[Test]
    public function a_version_with_no_date_it_speaks_from_is_refused_rather_than_defaulted(): void
    {
        [$version, $approver] = $this->versionAwaitingAcceptance(['effective_from' => null]);
        $approval = $this->approvalFor($version, $approver);

        [$row, $problems] = $this->registry()->accept($version, $approver, (int) $approval->id);

        self::assertNull($row);
        // §1 forbids inventing a deadline, and §9 dates every obligation from the version that
        // created it. A version in force from no particular day makes every date it feeds a guess.
        self::assertSame(['missing:effective_from'], $problems);
    }

    #[Test]
    public function two_texts_may_not_claim_to_be_the_law_on_the_same_day(): void
    {
        [$first, $approver] = $this->versionAwaitingAcceptance();
        $source = $first->source;
        self::assertInstanceOf(LegalSource::class, $source);

        [$inForce, $none] = $this->registry()->accept($first, $approver, (int) $this->approvalFor($first, $approver)->id);
        self::assertSame([], $none);
        self::assertInstanceOf(LegalSourceVersion::class, $inForce);

        [$second] = $this->registry()->recordVersion($source, [
            'version_label' => 'v1 again',
            'original_text' => 'Article 3. Something else.',
            'effective_from' => '2026-01-01',
        ], $this->curator());
        self::assertInstanceOf(LegalSourceVersion::class, $second);

        [$row, $problems] = $this->registry()->accept(
            $second,
            $approver,
            (int) $this->approvalFor($second, $approver)->id,
        );

        self::assertNull($row);
        self::assertSame(['another_version_is_already_in_force_from_that_date'], $problems);
    }

    #[Test]
    public function accepting_a_successor_closes_its_predecessor_in_the_same_breath(): void
    {
        [$first, $approver] = $this->versionAwaitingAcceptance();
        $source = $first->source;
        self::assertInstanceOf(LegalSource::class, $source);

        $this->registry()->accept($first, $approver, (int) $this->approvalFor($first, $approver)->id);

        [$second] = $this->registry()->recordVersion($source, [
            'version_label' => 'as amended 2027',
            'original_text' => 'Article 3. The rate is 9%.',
            'effective_from' => '2027-01-01',
            'change_kind' => 'amendment',
            'supersedes_id' => $first->id,
        ], $this->curator());
        self::assertInstanceOf(LegalSourceVersion::class, $second);

        [$accepted] = $this->registry()->accept(
            $second,
            $approver,
            (int) $this->approvalFor($second, $approver)->id,
        );

        self::assertInstanceOf(LegalSourceVersion::class, $accepted);

        $predecessor = $first->fresh();
        self::assertInstanceOf(LegalSourceVersion::class, $predecessor);
        self::assertSame(LegalSourceVersion::SUPERSEDED, $predecessor->status);
        self::assertSame((int) $accepted->id, (int) $predecessor->superseded_by_id);

        // Still citable. §9 requires obligations "already filed under historical versions" be
        // preserved, which is impossible if the version they named stops being quotable.
        self::assertTrue($predecessor->isCitable());
        self::assertSame('Article 3. The rate is 5%.', $predecessor->original_text);
    }

    // ── Immutability, which the database enforces ────────────────────────────────────

    #[Test]
    public function an_accepted_version_refuses_every_change_to_what_it_says(): void
    {
        $accepted = $this->acceptedVersion();
        $source = $accepted->source;
        self::assertInstanceOf(LegalSource::class, $source);

        // A real row to point the chain at, so that patch is a change the database sees rather than
        // a null overwritten with a null, which Eloquent would not even send.
        [$sibling] = $this->registry()->recordVersion($source, [
            'version_label' => 'an unrelated draft', 'original_text' => 'Article 4.',
        ], $this->curator());
        self::assertInstanceOf(LegalSourceVersion::class, $sibling);

        foreach ([
            'the text' => ['original_text' => 'Article 3. The rate is 9%.'],
            'the content digest' => ['content_digest' => str_repeat('c', 64)],
            'the normalised digest' => ['normalised_digest' => str_repeat('c', 64)],
            'the date it speaks from' => ['effective_from' => '2025-01-01'],
            'the date it was published' => ['published_on' => '2025-01-01'],
            'the translation' => ['translation' => 'Anything', 'translation_language' => 'en'],
            'the interpretation' => ['interpretation' => 'My reading of it.'],
            'the applicability note' => ['applicability_note' => 'Applies to everyone.'],
            'who verified it' => ['reviewed_by' => null],
            'what kind of change it was' => ['change_kind' => 'repeal'],
            'the approval behind it' => ['approval_id' => null],
            'which version it supersedes' => ['supersedes_id' => $sibling->id],
        ] as $what => $patch) {
            $fresh = $accepted->fresh();
            self::assertInstanceOf(LegalSourceVersion::class, $fresh);

            self::assertStringContainsString(
                'cannot be changed',
                $this->refused(static fn () => $fresh->forceFill($patch)->save(), $what),
                $what,
            );
        }
    }

    #[Test]
    public function an_accepted_version_may_still_take_its_place_in_the_chain(): void
    {
        $accepted = $this->acceptedVersion();

        // A frozen text is still superseded after the fact, by definition. The trigger permits
        // exactly these columns, and nothing else.
        $accepted->forceFill(['status' => LegalSourceVersion::SUPERSEDED])->save();
        self::assertSame(LegalSourceVersion::SUPERSEDED, $accepted->fresh()?->status);

        $accepted->forceFill(['status' => LegalSourceVersion::ACCEPTED])->save();
        $accepted->forceFill(['status' => LegalSourceVersion::WITHDRAWN])->save();
        self::assertSame(LegalSourceVersion::WITHDRAWN, $accepted->fresh()?->status);
    }

    #[Test]
    public function an_accepted_version_cannot_be_deleted_only_withdrawn(): void
    {
        $accepted = $this->acceptedVersion();

        self::assertStringContainsString(
            'cannot be deleted',
            $this->refused(static fn () => $accepted->delete()),
        );

        self::assertDatabaseHas('legal_source_versions', ['id' => $accepted->id]);

        [$withdrawn] = $this->registry()->withdraw($accepted->fresh(), $this->curator(), 'Accepted in error.');
        self::assertInstanceOf(LegalSourceVersion::class, $withdrawn);
        self::assertSame(LegalSourceVersion::WITHDRAWN, $withdrawn->status);
        self::assertSame('Article 3. The rate is 5%.', $withdrawn->original_text, 'the words stay readable');
    }

    #[Test]
    public function a_source_registered_by_mistake_can_still_be_removed_whole(): void
    {
        // The undeletable trigger is about editing history in place, not about retiring a source. A
        // source added by accident, with a version already accepted, must still be removable — and
        // the cascade is how. `pg_trigger_depth()` is what tells the two apart.
        $accepted = $this->acceptedVersion();
        $source = $accepted->source;
        self::assertInstanceOf(LegalSource::class, $source);

        $source->delete();

        self::assertDatabaseMissing('legal_sources', ['id' => $source->id]);
        self::assertDatabaseMissing('legal_source_versions', ['id' => $accepted->id]);
    }

    #[Test]
    public function a_draft_is_editable_which_is_why_the_approval_is_bound_to_the_digest(): void
    {
        $source = $this->acceptedSource();

        [$draft] = $this->registry()->recordVersion($source, [
            'version_label' => 'v1', 'original_text' => 'Article 3.',
        ], $this->curator());
        self::assertInstanceOf(LegalSourceVersion::class, $draft);

        $draft->forceFill(['original_text' => 'Article 3, as corrected.'])->save();

        self::assertSame('Article 3, as corrected.', $draft->fresh()?->original_text);
    }

    // ── Change detection ─────────────────────────────────────────────────────────────

    #[Test]
    public function a_source_with_nothing_in_force_has_not_stayed_the_same(): void
    {
        $source = $this->acceptedSource();

        // null, not false. "Never read" and "unchanged" are different answers and collapsing them
        // would report a source nobody has ever accepted as current.
        self::assertNull($this->registry()->hasMeaningfullyChanged($source, 'Anything.'));
    }

    #[Test]
    public function a_reformatted_page_is_not_reported_as_an_amendment(): void
    {
        $accepted = $this->acceptedVersion();
        $source = $accepted->source;
        self::assertInstanceOf(LegalSource::class, $source);

        self::assertFalse(
            $this->registry()->hasMeaningfullyChanged($source, "Article  3.\n\nThe rate is 5%."),
            'a reflowed page would otherwise raise a review task a week until nobody read them',
        );
        self::assertTrue(
            $this->registry()->hasMeaningfullyChanged($source, 'Article 3. The rate is 9%.'),
        );
    }

    // ── Helpers ──────────────────────────────────────────────────────────────────────

    /**
     * Run something the database must refuse, and hand back the message it refused with.
     *
     * `RefreshDatabase` wraps each test in a transaction, and PostgreSQL aborts the whole
     * transaction at the first refused statement: every statement after it fails with 25P02 rather
     * than saying what it would have said. A nested transaction is a savepoint, so rolling back to
     * it leaves the surrounding test usable and each refusal can be read on its own.
     */
    private function refused(callable $attempt, string $what = 'this'): string
    {
        DB::beginTransaction();

        try {
            $attempt();
        } catch (QueryException $e) {
            DB::rollBack();

            return $e->getMessage();
        }

        DB::rollBack();

        self::fail('the database should have refused '.$what);
    }

    private function registry(): SourceRegistry
    {
        return app(SourceRegistry::class);
    }

    private function curator(): User
    {
        $this->seedPermissions();

        return $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS]);
    }

    private function approver(): User
    {
        $this->seedPermissions();

        return $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_APPROVE_RULES]);
    }

    /** @return array<string, mixed> */
    private function sourceAttributes(array $overrides = []): array
    {
        return $overrides + [
            'country_code' => 'AE',
            'kind' => 'tax_authority',
            'name' => 'Federal Tax Authority',
            'url' => 'https://tax.example.gov/vat',
            'original_language' => 'ar',
            'trust_tier' => 'official',
            'text_is_permitted' => true,
        ];
    }

    /** A registered and accepted source, which is the state most of these tests start from. */
    private function acceptedSource(array $overrides = []): LegalSource
    {
        [$source] = $this->registry()->register($this->sourceAttributes($overrides), $this->curator());
        self::assertInstanceOf(LegalSource::class, $source);

        [$accepted] = $this->registry()->review($source, $this->curator(), LegalSource::ACCEPTED);
        self::assertInstanceOf(LegalSource::class, $accepted);

        return $accepted;
    }

    /**
     * A draft version and the person who may decide it.
     *
     * @return array{0: LegalSourceVersion, 1: User}
     */
    private function versionAwaitingAcceptance(array $overrides = []): array
    {
        $source = $this->acceptedSource();

        [$version] = $this->registry()->recordVersion($source, $overrides + [
            'version_label' => 'Decree-Law 47 of 2022',
            'original_text' => 'Article 3. The rate is 5%.',
            'effective_from' => '2026-01-01',
        ], $this->curator());

        self::assertInstanceOf(LegalSourceVersion::class, $version);

        return [$version, $this->approver()];
    }

    /** An approval, granted and standing, for exactly this version's text. */
    private function approvalFor(LegalSourceVersion $version, User $approver): Approval
    {
        $this->resolveFor($approver);

        [$approval, $problems] = $this->registry()->requestAcceptance($version, $approver);
        self::assertSame([], $problems);
        self::assertInstanceOf(Approval::class, $approval);

        [$decided, $decisionProblems] = app(ApprovalGate::class)->approve(
            (int) $approval->id,
            $approver,
            (string) $approval->payload_digest,
            null,
            'tax agent',
        );
        self::assertSame([], $decisionProblems);
        self::assertInstanceOf(Approval::class, $decided);

        return $decided;
    }

    /** An accepted, frozen version. */
    private function acceptedVersion(): LegalSourceVersion
    {
        [$version, $approver] = $this->versionAwaitingAcceptance();

        [$accepted, $problems] = $this->registry()->accept(
            $version,
            $approver,
            (int) $this->approvalFor($version, $approver)->id,
        );

        self::assertSame([], $problems);
        self::assertInstanceOf(LegalSourceVersion::class, $accepted);

        return $accepted;
    }

    /** Resolve both scopes, in the order the middleware does. The gate needs them. */
    private function resolveFor(User $user): void
    {
        app(CompanyContext::class)->resolve($user, null);
        app(LegalEntityContext::class)->resolve($user);
    }
}
