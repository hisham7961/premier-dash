<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Discovery\ObservedReading;
use App\Domain\Legal\Fetch\FetchOutcome;
use App\Domain\Legal\Monitoring\EvidenceRequests;
use App\Domain\Legal\Monitoring\SourceChanges;
use App\Domain\Legal\Monitoring\SourceTexts;
use App\Domain\Legal\Monitoring\TextComparisons;
use App\Domain\Support\Reading\SourceDigest;
use App\Models\AiAttachment;
use App\Models\Approval;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalObservedSource;
use App\Models\LegalSource;
use App\Models\LegalSourceChange;
use App\Models\LegalSourceCheck;
use App\Models\LegalSourceText;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * §8's source registry: where the law comes from, and which version of it was in force when.
 *
 * Refusals come back as a list of problem keys beside a null row, the shape
 * {@see LegalEntityDirectory} already uses, so a form can show every problem at once and an import
 * can report every bad row instead of stopping at the first.
 *
 * ## No scope check, deliberately, and one consequence
 *
 * Sources and their versions are public legal knowledge, so unlike `LegalEntityDirectory` nothing
 * here consults `CompanyContext` or `LegalEntityContext`: there is no company to be outside of.
 * What replaces the scope check is the permission on the route and the approval on the acceptance.
 * The consequence to keep in mind is that **every reader with `legal.view` sees every source**,
 * which is correct for a published law and would not be correct for anything else — so nothing
 * private may enter these two tables, and `LegalBoundaryTest` asserts the columns to keep it that
 * way.
 *
 * ## Accepting a version goes through the approval gate, not around it
 *
 * §8: "obtain approval, activate only when valid". `ApprovalOperation::SOURCE_ACCEPT` already
 * declares what that costs — `legal.approve_rules`, a stated qualification, and an approval that
 * stands for fourteen days. {@see self::accept()} consumes such an approval and refuses without
 * one, and {@see self::decideAndAccept()} lets one person ask and answer through the same gate. It
 * does not grant itself the authority and there is no second decision path: §2 forbids a legal-only
 * workflow engine beside the shared one.
 *
 * ## Nothing here fetches anything
 *
 * `PublicUrl` decides what counts as a URL at all, and is shared with the authority registry so
 * the two cannot disagree about it.
 *
 * M1 registers sources; it does not read them. The fetch mechanism §8 describes — allowlisted,
 * read-only, with SSRF, redirect, size and TLS controls — is M2's, and `fetch_allowed` is the one
 * place it will ask for permission. {@see self::allowFetch()} is how that flag is set, and it is
 * separate from registering a source on purpose: putting a URL in the registry is a claim about
 * where a law is published, not a decision to go there.
 */
final class SourceRegistry
{
    public function __construct(
        private readonly ApprovalGate $approvals,
        private readonly SourceTexts $texts,
        private readonly SourceChanges $changes,
        private readonly EvidenceRequests $requests,
    ) {}

    /**
     * What is wrong with a proposed source, or an empty list.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    public function problemsWith(array $attributes, ?LegalSource $existing = null): array
    {
        $problems = [];

        if (trim((string) ($attributes['name'] ?? $existing?->name ?? '')) === '') {
            $problems[] = 'missing:name';
        }

        $country = (string) ($attributes['country_code'] ?? $existing?->country_code ?? '');

        if ($country === '') {
            $problems[] = 'missing:country_code';
        } elseif (preg_match('/^[A-Za-z]{2}$/', trim($country)) !== 1) {
            $problems[] = 'not_a_country_code:country_code';
        }

        $kind = (string) ($attributes['kind'] ?? $existing?->kind ?? '');

        if ($kind === '') {
            $problems[] = 'missing:kind';
        } elseif (! in_array($kind, LegalSource::KINDS, true)) {
            $problems[] = 'unknown:kind';
        }

        $tier = (string) ($attributes['trust_tier'] ?? $existing?->trust_tier ?? '');

        if ($tier === '') {
            $problems[] = 'missing:trust_tier';
        } elseif (! in_array($tier, LegalSource::TRUST_TIERS, true)) {
            $problems[] = 'unknown:trust_tier';
        }

        $language = (string) ($attributes['original_language'] ?? $existing?->original_language ?? '');

        if ($language === '') {
            $problems[] = 'missing:original_language';
        } elseif (preg_match('/^[A-Za-z]{2}$/', trim($language)) !== 1) {
            $problems[] = 'not_a_language_code:original_language';
        }

        // An official source that publishes nowhere is a contradiction worth refusing early: §8's
        // whole registry exists so a citation can be followed back, and an authority's own law is
        // published somewhere by definition. An uploaded PDF or an expert note legitimately has no
        // URL, which is exactly why their trust tiers are lower.
        $url = $attributes['url'] ?? $existing?->url;
        $needsUrl = in_array($kind, LegalSource::PUBLISHED_ONLINE, true);

        if ($needsUrl && ($url === null || trim((string) $url) === '')) {
            $problems[] = 'missing:url';
        }

        if ($url !== null && trim((string) $url) !== '' && PublicUrl::hostOf((string) $url) === null) {
            $problems[] = 'not_a_url:url';
        }

        if (array_key_exists('jurisdiction_id', $attributes) && $attributes['jurisdiction_id'] !== null
            && Jurisdiction::query()->whereKey($attributes['jurisdiction_id'])->doesntExist()) {
            $problems[] = 'unknown:jurisdiction';
        }

        // Asked only where one of the two changes, so that nothing else about a source is held up by it.
        if (array_intersect(['authority_id', 'country_code'], array_keys($attributes)) !== []) {
            $id = array_key_exists('authority_id', $attributes) ? $attributes['authority_id'] : $existing?->authority_id;
            $where = $id === null ? null : LegalAuthority::query()->with('jurisdiction')->find($id)?->jurisdiction;

            $problems = [...$problems, ...match (true) {
                $id === null => [],
                $where === null => ['unknown:authority'],
                // A bloc's own authority writes for every country in it, wherever it sits.
                $where->level === JurisdictionRegistry::BLOC,
                mb_strtoupper(trim($country)) === $where->country_code => [],
                default => ['authority_of_another_place'],
            }];
        }

        return $problems;
    }

    /**
     * Register a source. It enters proposed: registering is not accepting.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?LegalSource, 1: list<string>}
     */
    public function register(array $attributes, User $by): array
    {
        $problems = $this->problemsWith($attributes);

        if ($problems !== []) {
            return [null, $problems];
        }

        $url = isset($attributes['url']) && trim((string) $attributes['url']) !== ''
            ? trim((string) $attributes['url'])
            : null;

        $row = [
            'country_code' => mb_strtoupper(trim((string) $attributes['country_code'])),
            'jurisdiction_id' => $attributes['jurisdiction_id'] ?? null,
            'authority_id' => $attributes['authority_id'] ?? null,
            'kind' => $attributes['kind'],
            'name' => trim((string) $attributes['name']),
            'name_ar' => isset($attributes['name_ar']) ? trim((string) $attributes['name_ar']) ?: null : null,
            'url' => $url,
            'fetch_host' => $url === null ? null : PublicUrl::hostOf($url),
            // Never from the request. §8 asks for a separate authorisation, and a caller that could
            // set this while registering would have given itself the fetch permission in the same
            // breath as the claim that a law exists.
            'fetch_allowed' => false,
            'document_identifier' => isset($attributes['document_identifier'])
                ? trim((string) $attributes['document_identifier']) ?: null
                : null,
            'original_language' => mb_strtolower(trim((string) $attributes['original_language'])),
            'trust_tier' => $attributes['trust_tier'],
            'text_is_permitted' => (bool) ($attributes['text_is_permitted'] ?? false),
            'terms_note' => isset($attributes['terms_note']) ? trim((string) $attributes['terms_note']) ?: null : null,
            'staleness_days' => $attributes['staleness_days'] ?? null,
            'review_state' => LegalSource::PROPOSED,
            'created_by' => $by->id,
        ];

        // Found by itself before somebody entered it: the same source, and now it is this person's proposal.
        $found = $url === null ? null : LegalObservedSource::query()->where('address_digest', ObservedReading::digestOf($url))
            ->whereHas('source', static fn ($source) => $source->where('review_state', LegalSource::OBSERVED))->first();

        if ($found !== null) {
            $found->source->forceFill($row)->save();
            $found->forceFill(['taken_up_by' => $by->id, 'taken_up_at' => now()])->save();
        }

        $source = $found->source ?? LegalSource::query()->create($row);

        return [$source, []];
    }

    /**
     * Change a source's own description. Its review state and fetch permission are not edited here.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?LegalSource, 1: list<string>}
     */
    public function update(LegalSource $source, array $attributes): array
    {
        $problems = $this->problemsWith($attributes, $source);

        if ($problems !== []) {
            return [null, $problems];
        }

        $changes = [];

        foreach (['name', 'name_ar', 'document_identifier', 'terms_note'] as $field) {
            if (array_key_exists($field, $attributes)) {
                $changes[$field] = trim((string) $attributes[$field]) ?: null;
            }
        }

        if (array_key_exists('url', $attributes)) {
            $url = trim((string) $attributes['url']) ?: null;
            $changes['url'] = $url;
            $changes['fetch_host'] = $url === null ? null : PublicUrl::hostOf($url);

            // A moved URL is a new place to read, and the permission to read the old one does not
            // carry. §8's allowlist means a host, not a source, so changing the host withdraws it.
            if ($url === null || $changes['fetch_host'] !== $source->fetch_host) {
                $changes['fetch_allowed'] = false;
            }
        }

        foreach (['country_code'] as $field) {
            if (array_key_exists($field, $attributes)) {
                $changes[$field] = mb_strtoupper(trim((string) $attributes[$field]));
            }
        }

        if (array_key_exists('original_language', $attributes)) {
            $changes['original_language'] = mb_strtolower(trim((string) $attributes['original_language']));
        }

        foreach (['jurisdiction_id', 'authority_id', 'kind', 'trust_tier', 'staleness_days'] as $field) {
            if (array_key_exists($field, $attributes)) {
                $changes[$field] = $attributes[$field];
            }
        }

        if (($changes['kind'] ?? null) === LegalSource::GOVERNMENT_API) {
            // The permission was for a page anybody may read, and it is not one.
            $changes['fetch_allowed'] = false;
        }

        if (array_key_exists('text_is_permitted', $attributes)) {
            $changes['text_is_permitted'] = (bool) $attributes['text_is_permitted'];
        }

        $source->forceFill($changes)->save();

        return [$source->fresh(), []];
    }

    /**
     * Accept or reject a source, which is what makes it citable at all.
     *
     * @return array{0: ?LegalSource, 1: list<string>}
     */
    public function review(LegalSource $source, User $by, string $state, ?string $note = null): array
    {
        if (! in_array($state, [LegalSource::ACCEPTED, LegalSource::REJECTED, LegalSource::RETIRED], true)) {
            return [null, ['unknown:review_state']];
        }

        if ($source->review_state === $state) {
            return [null, ['already:'.$state]];
        }

        // Taken up first, with what it is; set aside where it is not wanted. Neither happens by a review.
        if ($source->isObserved()) {
            return [null, ['the_source_is_only_observed']];
        }

        $source->forceFill([
            'review_state' => $state,
            'reviewed_by' => $by->id,
            'reviewed_at' => now(),
            'review_note' => $note,
        ])->save();

        return [$source->fresh(), []];
    }

    /**
     * Permit, or withdraw permission for, reading this source over the network.
     *
     * Separate from everything else on purpose. §8 asks for "a separately authorized, allowlisted
     * read-only fetch mechanism", and the separation is the point: a person who may describe where
     * a law is published is not thereby a person who may send this platform to fetch it. The route
     * behind this costs `legal.manage_settings` — "which sources the centre may read" — while
     * registering costs `legal.manage_jurisdictions`.
     *
     * @return array{0: ?LegalSource, 1: list<string>}
     */
    public function allowFetch(LegalSource $source, User $by, bool $allowed): array
    {
        if ($allowed && ($source->url === null || $source->fetch_host === null)) {
            return [null, ['no_host_to_fetch']];
        }

        if ($allowed && $source->access() === LegalSource::WITH_CREDENTIALS) {
            return [null, ['needs_credentials']];
        }

        if ($allowed && ! $source->isCitable()) {
            // Fetching from a source nobody has accepted would put this platform on the network for
            // a place whose standing is still an open question.
            return [null, ['source_not_accepted']];
        }

        $source->forceFill([
            'fetch_allowed' => $allowed,
            'reviewed_by' => $by->id,
            'reviewed_at' => now(),
        ])->save();
        // From here on it is read as was decided, and no longer because it was found by itself.
        $source->observation()->update(['reading_decided_at' => now()]);

        return [$source->fresh(), []];
    }

    /**
     * Name the person who reads what changes in this source, or nobody.
     *
     * @return array{0: ?LegalSource, 1: list<string>}
     */
    public function nameReader(LegalSource $source, ?User $reader, User $by): array
    {
        if ($reader !== null && ! SourceChanges::mayReadChanges($reader)) {
            return [null, ['the_person_may_not_decide_a_change']];
        }

        $source->forceFill([
            'reader_id' => $reader?->id,
            'reader_named_by' => $reader === null ? null : $by->id,
            'reader_named_at' => $reader === null ? null : now(),
        ])->save();

        return [$source->fresh(['reader', 'readerNamer']), []];
    }

    /**
     * Record the result of a monitoring check. §8's "Monitor source outages/staleness".
     *
     * A failure does not reset `last_succeeded_at`: staleness is measured from the last time the
     * source actually answered, and resetting it on a failure would report a source as current for
     * as long as it kept failing.
     *
     * ## Which of the five states a check can move the source to
     *
     * `withdrawn` is never written or overwritten here. It is a statement about the publication —
     * the authority pulled it — and a 200 from a URL does not undo that. A check on a withdrawn
     * source records the check and leaves the state alone.
     *
     * `unreachable` wins over `stale` on a run of failures, because "we cannot reach it" is the more
     * specific thing to tell a reviewer than "we have not had a fresh copy lately".
     *
     * `stale` is evaluated on a FAILED check and not on a successful one, which is the opposite of
     * what it looks like it should be. A success sets `last_succeeded_at` to now, so the source is
     * current by definition and `isStale()` cannot be true — a re-check after a success is dead code
     * wearing the clothes of a safety net, and this version does not pretend otherwise. The live
     * case is the other one: a source that fails once keeps its old `last_succeeded_at`, which
     * recedes until the window it was given has passed, and until this branch existed such a source
     * read `healthy` right up to its third consecutive failure.
     *
     * @return array{0: ?LegalSource, 1: list<string>}
     */
    public function recordCheck(LegalSource $source, bool $succeeded, ?string $failureReason = null): array
    {
        $withdrawn = $source->monitoring_state === 'withdrawn';

        $source->forceFill([
            'last_checked_at' => now(),
            'last_succeeded_at' => $succeeded ? now() : $source->last_succeeded_at,
            'consecutive_failures' => $succeeded ? 0 : $source->consecutive_failures + 1,
            'last_failure_reason' => $succeeded ? null : $failureReason,
        ])->save();

        $fresh = $source->fresh();

        if ($fresh === null || $withdrawn) {
            return [$fresh, []];
        }

        // Computed from the row as it now stands, so `consecutive_failures` and `isStale()` are read
        // after the counters moved rather than from the values this check started with.
        $state = match (true) {
            $succeeded => LegalSource::MONITORING_STATES[1],     // healthy
            $fresh->consecutive_failures >= 3 => 'unreachable',
            $fresh->isStale() => 'stale',
            default => $fresh->monitoring_state,
        };

        if ($state !== $fresh->monitoring_state) {
            $fresh->forceFill(['monitoring_state' => $state])->save();
            $fresh = $fresh->fresh();
        }

        return [$fresh, []];
    }

    /**
     * What is wrong with a proposed version, or an empty list.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    public function versionProblemsWith(LegalSource $source, array $attributes): array
    {
        // What was found by itself is evidence of what is published there, and nobody has said yet what it is.
        if ($source->isObserved()) {
            return ['the_source_is_only_observed'];
        }

        $problems = [];

        if (trim((string) ($attributes['version_label'] ?? '')) === '') {
            $problems[] = 'missing:version_label';
        }

        $text = isset($attributes['original_text']) ? trim((string) $attributes['original_text']) : '';
        $evidence = isset($attributes['evidence_reference']) ? trim((string) $attributes['evidence_reference']) : '';
        $kept = $attributes['legal_source_text_id'] ?? null;

        if ($text === '' && $evidence === '' && $kept === null) {
            $problems[] = 'cites_nothing';
        }

        if ($kept !== null) {
            $copy = LegalSourceText::query()->where('legal_source_id', $source->id)->find((int) $kept);

            $problems = [...$problems, ...match (true) {
                $copy === null => ['unknown:source_text'],
                $text !== '' => ['two_texts_for_one_version'],
                ! $copy->isIntact() => ['the_kept_text_has_been_altered'],
                $copy->body === null => ['the_kept_text_has_no_words'],
                default => [],
            }];
        }

        // §8's "terms/licensing respect", enforced where the text would be stored rather than
        // trusted to whoever pastes it. A source whose licence does not permit reproduction gets an
        // evidence reference, not the words.
        if ($text !== '' && ! $source->text_is_permitted) {
            $problems[] = 'text_not_permitted_for_this_source';
        }

        $translation = isset($attributes['translation']) ? trim((string) $attributes['translation']) : '';

        // The whole of it in other words is a copy as well.
        if ($translation !== '' && $text === '' && ! $source->text_is_permitted) {
            $problems[] = 'text_not_permitted_for_this_source';
        }

        $language = (string) ($attributes['original_language'] ?? $source->original_language);

        if (preg_match('/^[A-Za-z]{2}$/', trim($language)) !== 1) {
            $problems[] = 'not_a_language_code:original_language';
        }

        $translationLanguage = isset($attributes['translation_language'])
            ? trim((string) $attributes['translation_language'])
            : '';

        if (($translation === '') !== ($translationLanguage === '')) {
            $problems[] = 'translation_and_its_language_go_together';
        }

        if ($translationLanguage !== '' && preg_match('/^[A-Za-z]{2}$/', $translationLanguage) !== 1) {
            $problems[] = 'not_a_language_code:translation_language';
        }

        $kind = (string) ($attributes['change_kind'] ?? 'initial');

        if (! in_array($kind, LegalSourceVersion::CHANGE_KINDS, true)) {
            $problems[] = 'unknown:change_kind';
        }

        $verification = (string) ($attributes['verification_state'] ?? 'unverified');

        if (! in_array($verification, LegalSourceVersion::VERIFICATION_STATES, true)) {
            $problems[] = 'unknown:verification_state';
        }

        // Whoever says that somebody compared it says with what, where the source itself is not the original.
        if ($verification === LegalSourceVersion::HUMAN_VERIFIED) {
            $problems = [...$problems, ...TextComparisons::problemsWith($source, self::comparisonIn($attributes))];
        }

        // A confidence figure is a machine's hedge. §7 keeps AI readings and human verification
        // apart, and a 0.82 beside a person's verification invites a reader to discount what somebody
        // actually checked.
        if (isset($attributes['confidence']) && $attributes['confidence'] !== null
            && $verification !== 'machine_checked') {
            $problems[] = 'confidence_is_only_for_a_machine_reading';
        }

        $from = $attributes['effective_from'] ?? null;
        $to = $attributes['effective_to'] ?? null;

        if ($from !== null && $to !== null && (string) $to < (string) $from) {
            $problems[] = 'period_out_of_order';
        }

        // §8 notes amendments and repeals as real events, and a retroactive decree is a real event
        // too — but an undeclared one is usually a typed date. Declaring it as a correction is the
        // honest way to record the genuine case.
        $published = $attributes['published_on'] ?? null;

        if ($published !== null && $from !== null && (string) $from < (string) $published && $kind !== 'correction') {
            $problems[] = 'effective_before_publication_must_be_declared_a_correction';
        }

        if (isset($attributes['supersedes_id']) && $attributes['supersedes_id'] !== null) {
            $predecessor = LegalSourceVersion::query()->whereKey($attributes['supersedes_id'])->first();

            if ($predecessor === null) {
                $problems[] = 'unknown:supersedes';
            } elseif ((int) $predecessor->legal_source_id !== (int) $source->id) {
                // A version supersedes one from the same source. Across sources it would be two
                // authorities' texts chained together, and §8's history would stop being a history.
                $problems[] = 'supersedes_another_source';
            }
        }

        return $problems;
    }

    /**
     * Record a version of a source's text. It enters `draft`; nothing is in force yet.
     *
     * One recorded as compared with the original keeps who says so and with what, like a comparison
     * made later.
     *
     * Both digests are computed here, from the text if there is one and from the evidence reference
     * if there is not, so that a caller cannot supply a digest that does not match what was stored.
     * §8 asks for a checksum; a checksum somebody else calculated is a claim about a checksum.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?LegalSourceVersion, 1: list<string>}
     */
    public function recordVersion(LegalSource $source, array $attributes, User $by): array
    {
        $problems = $this->versionProblemsWith($source, $attributes);

        if ($problems !== []) {
            return [null, $problems];
        }

        $text = isset($attributes['original_text']) ? trim((string) $attributes['original_text']) : '';
        $evidence = isset($attributes['evidence_reference']) ? trim((string) $attributes['evidence_reference']) : '';
        $kept = isset($attributes['legal_source_text_id'])
            ? LegalSourceText::query()->find((int) $attributes['legal_source_text_id'])
            : null;

        if ($text !== '') {
            [$kept, $problems] = $this->texts->keepTyped($source, $text, $by);

            if ($kept === null) {
                return [null, $problems];
            }
        }

        $text = (string) $kept?->words();
        $digestSubject = $text !== '' ? $text : $evidence;

        return DB::transaction(function () use ($source, $attributes, $by, $kept, $text, $evidence, $digestSubject): array {
            $version = $this->writeVersion($source, $attributes, $by, $kept, $text, $evidence, $digestSubject);

            if ($version->verification_state === LegalSourceVersion::HUMAN_VERIFIED) {
                TextComparisons::write($version, $source, self::comparisonIn($attributes), $by);
            }

            return [$version, []];
        });
    }

    /**
     * What was said of a comparison while a text was being recorded.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private static function comparisonIn(array $attributes): array
    {
        return array_intersect_key($attributes, array_flip(['compared_with', 'compared_with_url', 'compared_on']));
    }

    /** @param  array<string, mixed>  $attributes */
    private function writeVersion(LegalSource $source, array $attributes, User $by, ?LegalSourceText $kept, string $text, string $evidence, string $digestSubject): LegalSourceVersion
    {
        return LegalSourceVersion::query()->create([
            'legal_source_id' => $source->id,
            'legal_source_text_id' => $kept?->id,
            'text_came_from' => $kept->came_from ?? LegalSourceText::TYPED,
            'version_label' => trim((string) $attributes['version_label']),
            'document_identifier' => isset($attributes['document_identifier'])
                ? trim((string) $attributes['document_identifier']) ?: null
                : $source->document_identifier,
            'article_section' => isset($attributes['article_section'])
                ? trim((string) $attributes['article_section']) ?: null
                : null,
            'original_text' => $text !== '' ? $text : null,
            'evidence_reference' => $evidence !== '' ? $evidence : null,
            'content_digest' => SourceDigest::content($digestSubject),
            'normalised_digest' => SourceDigest::normalised($digestSubject),
            'original_language' => mb_strtolower(trim((string) ($attributes['original_language'] ?? $source->original_language))),
            'translation' => isset($attributes['translation']) ? trim((string) $attributes['translation']) ?: null : null,
            'translation_language' => isset($attributes['translation_language'])
                ? mb_strtolower(trim((string) $attributes['translation_language'])) ?: null
                : null,
            'interpretation' => isset($attributes['interpretation'])
                ? trim((string) $attributes['interpretation']) ?: null
                : null,
            'published_on' => $attributes['published_on'] ?? null,
            'effective_from' => $attributes['effective_from'] ?? null,
            'effective_to' => $attributes['effective_to'] ?? null,
            'retrieved_at' => $attributes['retrieved_at'] ?? null,
            'applicability_note' => isset($attributes['applicability_note'])
                ? trim((string) $attributes['applicability_note']) ?: null
                : null,
            'exceptions_note' => isset($attributes['exceptions_note'])
                ? trim((string) $attributes['exceptions_note']) ?: null
                : null,
            'verification_state' => $attributes['verification_state'] ?? LegalSourceVersion::UNVERIFIED,
            'confidence' => $attributes['confidence'] ?? null,
            'supersedes_id' => $attributes['supersedes_id'] ?? null,
            'change_kind' => $attributes['change_kind'] ?? 'initial',
            'status' => LegalSourceVersion::DRAFT,
            'recorded_by' => $by->id,
            'source_note' => isset($attributes['source_note']) ? trim((string) $attributes['source_note']) ?: null : null,
        ]);
    }

    /**
     * Put a version forward for review. Nothing is in force; this is the ask.
     *
     * @return array{0: ?LegalSourceVersion, 1: list<string>}
     */
    public function submitForReview(LegalSourceVersion $version): array
    {
        if ($version->status !== LegalSourceVersion::DRAFT) {
            return [null, ['not_a_draft']];
        }

        $version->forceFill(['status' => LegalSourceVersion::PENDING_REVIEW])->save();

        return [$version->fresh(), []];
    }

    /**
     * The payload an approval for accepting this version must be bound to.
     *
     * §4: an approval must be "specific to recipient, payload, company, jurisdiction, version,
     * expiry and operation", and "changes invalidate approval". So the payload names the digests —
     * if the text moves between the request and the acceptance, the digest moves with it and the
     * approval no longer matches. That is the whole mechanism, and it is why the digest is computed
     * here rather than taken from the caller.
     *
     * @return array<string, mixed>
     */
    public function acceptancePayload(LegalSourceVersion $version): array
    {
        return [
            'legal_source_id' => (int) $version->legal_source_id,
            'version_id' => (int) $version->id,
            'version_label' => (string) $version->version_label,
            'content_digest' => (string) $version->content_digest,
            'normalised_digest' => (string) $version->normalised_digest,
            'effective_from' => $version->effective_from?->toDateString(),
            'effective_to' => $version->effective_to?->toDateString(),
            'change_kind' => (string) $version->change_kind,
        ];
    }

    /**
     * Ask for permission to accept a version. Returns the approval to be decided, not an acceptance.
     *
     * @return array{0: ?Approval, 1: list<string>}
     */
    public function requestAcceptance(LegalSourceVersion $version, User $by): array
    {
        if (! self::isWaiting($version)) {
            return [null, ['not_awaiting_acceptance']];
        }

        $source = $version->source;

        return $this->approvals->request(
            ApprovalOperation::SOURCE_ACCEPT,
            $by,
            $this->acceptancePayload($version),
            jurisdictionId: $source?->jurisdiction_id,
            subjectType: 'legal_source_version',
            subjectId: (int) $version->id,
            subjectVersion: (string) $version->content_digest,
        );
    }

    /**
     * The request still open on each version: asked for and undecided, or granted and not used yet.
     *
     * @param  Collection<int, LegalSourceVersion>  $versions
     * @return Collection<int, Approval> by version
     */
    public function requestsOpenOn(Collection $versions): Collection
    {
        return Approval::query()
            ->forOperation(ApprovalOperation::SOURCE_ACCEPT)
            ->where('subject_type', 'legal_source_version')
            ->whereIn('subject_id', $versions->filter(self::isWaiting(...))->modelKeys())
            ->whereIn('status', [Approval::PENDING, Approval::APPROVED])
            ->where(static fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->with('requester:id,name')
            ->orderBy('id')
            ->get()
            ->filter(fn (Approval $open): bool => $open->isPending() || $this->approvals->stillGivenBy($open))
            ->keyBy('subject_id');
    }

    /**
     * Ask, decide and accept in one act, for somebody who may do all three.
     *
     * Where a second person is needed the request stays with them, and nothing is accepted.
     *
     * @return array{0: ?LegalSourceVersion, 1: list<string>}
     */
    public function decideAndAccept(LegalSourceVersion $version, User $by, ?string $qualification = null, ?string $note = null): array
    {
        // Before anything is granted: an approval for a text that cannot be accepted would stand unused.
        $problems = $this->acceptanceProblemsWith($version);

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($version, $by, $qualification, $note): array {
            $digest = ApprovalDigest::of($this->acceptancePayload($version));
            $request = $this->requestsOpenOn(new Collection([$version]))->first();
            $problems = [];

            if (! $request instanceof Approval || ! hash_equals((string) $request->payload_digest, $digest)) {
                [$request, $problems] = $this->requestAcceptance($version, $by);
            }

            if ($request instanceof Approval && $request->isPending()) {
                [$request, $problems] = $this->approvals->approve((int) $request->id, $by, $digest, $note, $qualification);
            }

            return $request instanceof Approval ? $this->accept($version, $by, (int) $request->id) : [null, $problems];
        });
    }

    /** @return list<string> why this text cannot be accepted, whoever asks */
    private function acceptanceProblemsWith(LegalSourceVersion $version): array
    {
        if (! self::isWaiting($version)) {
            return ['not_awaiting_acceptance'];
        }

        if ($version->effective_from === null) {
            // §1 forbids inventing a deadline, and §9 dates every obligation from the version that
            // created it. A version in force from no particular day would make every date it feeds
            // a guess, so this is refused rather than defaulted.
            return ['missing:effective_from'];
        }

        // One accepted version per source per effective date. The database holds this too, as a
        // partial unique index; the check here exists so the answer is a problem key rather than a
        // 500 with a constraint name in it.
        $clash = LegalSourceVersion::query()
            ->where('legal_source_id', $version->legal_source_id)
            ->where('status', LegalSourceVersion::ACCEPTED)
            ->whereDate('effective_from', $version->effective_from->toDateString())
            ->whereKeyNot($version->id)
            ->exists();

        return $clash ? ['another_version_is_already_in_force_from_that_date'] : [];
    }

    private static function isWaiting(LegalSourceVersion $version): bool
    {
        return in_array($version->status, [LegalSourceVersion::DRAFT, LegalSourceVersion::PENDING_REVIEW], true);
    }

    /**
     * Accept a version, on an approval that was granted for exactly this text.
     *
     * The acceptance and the consumption of the approval are one transaction. Half of this —
     * an approval spent against a version that did not become accepted, or a version accepted on an
     * approval that was never spent — would leave §4's record of what authorised the act unable to
     * answer the only question it exists for.
     *
     * Where this version supersedes another, the predecessor is closed in the same transaction: its
     * status becomes `superseded` and its forward pointer is set. The predecessor's text is frozen
     * and stays frozen; the trigger permits exactly these two columns to move.
     *
     * @return array{0: ?LegalSourceVersion, 1: list<string>}
     */
    public function accept(LegalSourceVersion $version, User $by, int $approvalId): array
    {
        $problems = $this->acceptanceProblemsWith($version);

        if ($problems !== []) {
            return [null, $problems];
        }

        [$consumed, $problems] = $this->approvals->consume(
            ApprovalOperation::SOURCE_ACCEPT,
            $approvalId,
            $by,
            $this->acceptancePayload($version),
        );

        if ($consumed === null) {
            return [null, $problems];
        }

        DB::transaction(function () use ($version, $by, $consumed): void {
            $version->forceFill([
                'status' => LegalSourceVersion::ACCEPTED,
                'reviewed_by' => $by->id,
                'reviewed_at' => now(),
                'approval_id' => $consumed->id,
            ])->save();

            $predecessor = $version->supersedes_id === null
                ? null
                : LegalSourceVersion::query()->whereKey($version->supersedes_id)->first();

            if ($predecessor !== null && $predecessor->status === LegalSourceVersion::ACCEPTED) {
                $predecessor->forceFill([
                    'status' => LegalSourceVersion::SUPERSEDED,
                    'superseded_by_id' => $version->id,
                    'superseded_at' => now(),
                ])->save();
            }
        });

        return [$version->fresh(), []];
    }

    /**
     * Refuse a version. Its text stays, because what was rejected and why is part of the history.
     *
     * @return array{0: ?LegalSourceVersion, 1: list<string>}
     */
    public function reject(LegalSourceVersion $version, User $by, ?string $note = null): array
    {
        if (! self::isWaiting($version)) {
            return [null, ['not_awaiting_acceptance']];
        }

        $version->forceFill([
            'status' => LegalSourceVersion::REJECTED,
            'reviewed_by' => $by->id,
            'reviewed_at' => now(),
            'source_note' => $note ?? $version->source_note,
        ])->save();

        return [$version->fresh(), []];
    }

    /**
     * Withdraw an accepted version — it should not have been accepted, or the source has repealed it
     * without a replacement.
     *
     * A status change, never a delete: §8 asks that version history be preserved, and the database
     * refuses the delete anyway. A rule that cited this version still cites it; what changes is that
     * nothing new may.
     *
     * @return array{0: ?LegalSourceVersion, 1: list<string>}
     */
    public function withdraw(LegalSourceVersion $version, User $by, string $reason): array
    {
        if ($version->status !== LegalSourceVersion::ACCEPTED) {
            return [null, ['not_accepted']];
        }

        if (trim($reason) === '') {
            return [null, ['missing:reason']];
        }

        // `source_note` is frozen on an accepted row, so the reason goes where the trigger allows it
        // and the audit log carries the rest. Recording the reason by editing the frozen row is
        // exactly the retroactive rewriting §30 forbids, even when the edit is well meant.
        $version->forceFill(['status' => LegalSourceVersion::WITHDRAWN])->save();

        return [$version->fresh(), []];
    }

    /**
     * Whether a newly retrieved text differs meaningfully from what is in force. §8's change detector.
     *
     * Returns `null` where nothing is in force, which is a different answer from "no change" and
     * must not be collapsed into it: a source with no accepted version has not stayed the same, it
     * has never been read.
     */
    public function hasMeaningfullyChanged(LegalSource $source, string $retrievedText): ?bool
    {
        $current = $this->currentVersion($source);

        if ($current === null) {
            return null;
        }

        return $current->normalised_digest !== SourceDigest::normalised($retrievedText);
    }

    /**
     * Write down one look at a source: what came back, whether it differs, and how the source is now.
     *
     * §8's change monitoring, and the only writer of `legal_source_checks`. Two things happen here
     * and they are deliberately not separable: the observation is recorded, and the source's health
     * columns are moved to match it. A caller that could do one without the other would be able to
     * record a fetch that left `monitoring_state` saying something else, or move the state with no
     * row to say why.
     *
     * ## This accepts nothing and writes no version
     *
     * A difference is a *candidate* amendment. Deciding that it is an amendment is a reading, and
     * §§7 and 29 put a reading in front of a person: recording the new text as a version costs
     * `legal.manage_settings`, and accepting it costs `legal.approve_rules` plus an approval plus
     * re-authentication. Nothing on this path has any of those, by construction — it is given a
     * {@see FetchOutcome} and a source, and it has no `User` at all.
     *
     * ## The three-valued answer
     *
     * `changed` is left NULL where the question could not be answered — nothing was fetched, or the
     * source has no accepted version to compare against. §1 forbids converting an unknown into a
     * "no", and the database holds the same rule in
     * `legal_source_checks_change_is_answerable`, so a later caller cannot write `false` onto a
     * refused check even by mistake.
     *
     * ## What it is compared with
     *
     * The words are compared, never the page: a menu or a date in a footer is not law. They are
     * compared with the version in force where that version was itself read from the source, and
     * otherwise with the last copy that was, because one article somebody typed and the whole page
     * it came from differ every day without anything having changed.
     *
     * @return array{0: ?LegalSourceCheck, 1: list<string>}
     */
    public function recordFetch(LegalSource $source, FetchOutcome $outcome): array
    {
        $reading = $this->texts->readingOf($outcome);
        $words = $reading?->words;
        $body = (string) $outcome->body;
        $inForce = $this->currentVersion($source);
        $copy = $this->texts->lastComparable($source, LegalSourceText::FETCHED);

        $digest = $outcome->digest ?? ($words === null ? null : SourceDigest::normalised($words));
        [$version, $against] = $digest === null ? [null, null] : $this->comparedWith($inForce, $copy);
        $recorded = $version->normalised_digest ?? $against?->normalised_digest;
        $changed = $recorded === null ? null : $recorded !== $digest;

        // What is on record was kept by an earlier reader, and this one would have kept the same: the page
        // is as it was. Only until a copy is on file in the words of today, which is then what is compared.
        if ($changed === true && in_array($recorded, array_map(SourceDigest::normalised(...), $reading->asBefore ?? []), true)
            && ($copy === null || in_array($copy->normalised_digest, [$recorded, $digest], true))) {
            $changed = false;
        }

        [$check, $change] = DB::transaction(function () use ($source, $outcome, $reading, $body, $version, $against, $inForce, $copy, $digest, $changed): array {
            $check = LegalSourceCheck::query()->create([
                'legal_source_id' => $source->id,
                'checked_at' => now(),
                'outcome' => $outcome->ok ? LegalSourceCheck::FETCHED : (string) $outcome->reason,
                'detail' => $outcome->detail,
                'http_status' => $outcome->status,
                'bytes' => $outcome->ok ? $outcome->bytes : null,
                'redirect_hops' => $outcome->hops,
                'final_url' => $outcome->finalUrl,
                'content_digest' => $reading === null ? null : SourceDigest::content($body),
                // A document nobody could read is known by its bytes alone.
                'normalised_digest' => $reading === null ? null : ($digest ?? SourceDigest::content($body)),
                'compared_to_version_id' => $version?->id,
                'compared_to_text_id' => $against?->id,
                'changed' => $changed,
            ]);

            // In the same transaction as the row that explains it, so the health columns and the
            // history can never disagree about whether a check happened.
            $this->recordCheck($source, $outcome->ok, $outcome->reason);

            if ($reading === null) {
                $this->requests->askAfter($source, $check, null);

                return [$check, null];
            }

            $isNew = $digest === null || $copy?->normalised_digest !== $digest;
            $text = $isNew ? $this->texts->keepFetched($source, $check, $outcome, $reading) : $copy;
            $this->requests->askAfter($source, $check, $text);

            return [$check, $changed === true
                ? $this->changes->notice($source, $text, $inForce, $isNew ? $copy : null, LegalSourceChange::BY_MONITORING, $check)
                : null];
        });

        // Outside the transaction: what a change means is worked out from it, and a failure there
        // must not lose the observation it was worked out from.
        if ($change !== null) {
            $this->changes->follow($change);
        }

        return [$check->fresh(), []];
    }

    /**
     * A text a person brought, uploaded or typed, compared the same way a fetched one is.
     *
     * @return array{0: ?LegalSourceText, 1: list<string>, 2: ?LegalSourceChange}
     */
    public function recordText(LegalSource $source, AiAttachment|string $given, User $by): array
    {
        $inForce = $this->currentVersion($source);
        $typed = is_string($given);
        $copy = $this->texts->lastComparable($source, $typed ? LegalSourceText::TYPED : LegalSourceText::UPLOADED);

        [$text, $problems, $change] = DB::transaction(function () use ($source, $given, $by, $typed, $inForce, $copy): array {
            [$text, $problems] = $typed
                ? $this->texts->keepTyped($source, $given, $by)
                : $this->texts->keepUploaded($source, $given, $by);

            if (! $text instanceof LegalSourceText) {
                return [null, $problems, null];
            }

            $this->requests->answerWith($text, $by);

            if ($text->normalised_digest === null) {
                return [$text, [], null];
            }

            [$version, $against] = $this->comparedWith($inForce, $copy);
            $before = $version->normalised_digest ?? $against?->normalised_digest;

            return [$text, [], $before !== null && $before !== $text->normalised_digest
                ? $this->changes->notice($source, $text, $inForce, $against, $typed ? LegalSourceChange::BY_TYPING : LegalSourceChange::BY_UPLOAD, null, $by)
                : null];
        });

        if ($change !== null) {
            $this->changes->follow($change);
        }

        return [$text, $problems, $change];
    }

    /**
     * Put the new words of a change forward as the source's next version. A draft, like any other.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: ?LegalSourceVersion, 1: list<string>}
     */
    public function recordVersionFrom(LegalSourceChange $change, array $attributes, User $by): array
    {
        if ($change->state === LegalSourceChange::REFUSED) {
            return [null, ['the_change_was_refused']];
        }

        if ($change->recorded_version_id !== null) {
            return [null, ['already_recorded_as_a_version']];
        }

        if (! $change->isRead()) {
            return [null, ['nobody_has_said_what_kind_of_change_it_is']];
        }

        /** @var LegalSource $source */
        $source = $change->source;
        $kept = $change->afterText?->state === LegalSourceText::READ;

        return DB::transaction(function () use ($change, $attributes, $by, $source, $kept): array {
            [$version, $problems] = $this->recordVersion($source, [
                'change_kind' => $change->change_kind === 'new_instrument' ? 'initial' : $change->change_kind,
                'effective_from' => $change->takes_effect_on?->toDateString(),
                'supersedes_id' => $change->before_version_id,
                'retrieved_at' => $change->afterText?->obtained_at,
                ...$attributes,
                ...($kept ? ['legal_source_text_id' => $change->after_text_id, 'original_text' => null] : []),
            ], $by);

            if ($version !== null) {
                $change->forceFill(['recorded_version_id' => $version->id])->save();
            }

            return [$version, $problems];
        });
    }

    /**
     * @return array{0: ?LegalSourceVersion, 1: ?LegalSourceText} at most one of the two
     */
    private function comparedWith(?LegalSourceVersion $inForce, ?LegalSourceText $copy): array
    {
        $hasWords = $inForce?->original_text !== null;

        if ($hasWords && ($copy === null
            || $inForce->text_came_from !== LegalSourceText::TYPED
            || $inForce->normalised_digest === $copy->normalised_digest)) {
            return [$inForce, null];
        }

        return [null, $copy];
    }

    /**
     * A person has looked at a detected difference.
     *
     * Acknowledging a difference is not accepting a new text and does not pretend to be: it records
     * that somebody read the alert, so the queue the partial index serves empties. Whether the
     * difference is an amendment is answered by recording a version and taking it through the
     * approval gate, which is a different method and a different permission.
     *
     * @return array{0: ?LegalSourceCheck, 1: list<string>}
     */
    public function markChangeReviewed(LegalSourceCheck $check): array
    {
        if ($check->changed !== true) {
            // The database says the same thing in `legal_source_checks_review_follows_a_change`.
            // Here so that a caller meets a sentence rather than a constraint violation.
            return [null, ['no_change_was_detected']];
        }

        if ($check->reviewed_at !== null) {
            return [null, ['already_reviewed']];
        }

        $check->forceFill(['reviewed_at' => now()])->save();

        return [$check->fresh(), []];
    }

    /**
     * The version of this source that is in force, or null where none is.
     *
     * Shared by the change detector and the check recorder so that "what was it compared against"
     * and "did it differ" can never be answered from two different rows.
     */
    private function currentVersion(LegalSource $source): ?LegalSourceVersion
    {
        return LegalSourceVersion::query()
            ->where('legal_source_id', $source->id)
            ->where('status', LegalSourceVersion::ACCEPTED)
            ->orderByDesc('effective_from')
            ->first();
    }
}
