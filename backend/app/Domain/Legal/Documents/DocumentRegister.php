<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Documents\Reading\DocumentText;
use App\Models\AiAttachment;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalDocumentDecision;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of `legal_documents` — V4 §22.
 *
 * Every method returns `[$row, $problems]`: the row on success, or null with a list of stable
 * machine keys like `unknown:legal_entity` or `hold:set`. That is the shape `LegalEntityDirectory`
 * uses and the legal controllers already know how to turn into a status code, and a key rather
 * than a sentence is what lets a test assert on the refusal and a client act on it.
 *
 * ## Why the grant checks are here and not in the controller
 *
 * *A request body naming a legal entity id is a request, not an authority.* The only thing that
 * knows which entities a reader holds is the context the middleware resolved, so the check lives
 * beside the write where no route can be added that forgets it. `ApprovalGate` states the same
 * argument for approvals and §29 asks for isolation to be structural.
 *
 * ## What this class does not do
 *
 * It does not take the upload. The bytes go through `Attachments::store()` (in `Domain\Ai`), which
 * is this application's one uploader — count ceiling, size, extension allowlist, `fileinfo`
 * byte-sniff, private-disk write under a generated name, reader dispatch, injection scan — and
 * §22 forbids a second one. The controller calls that, then calls this with the attachment it got
 * back. The boundary is also what `ARCHITECTURE.md` §2 requires: `Legal` may import `Access`,
 * `Approvals` and `Money`, and reaching into the AI module from here would be an undeclared
 * dependency that `ModuleBoundaryTest` fails on.
 *
 * What was read out of the file is {@see DocumentReadings}'. This class hands it the reading that
 * came with the upload, inside the same transaction, so a document is never on record with its words
 * missing. Where nobody said what kind of paper it is the classifier's suggestion is recorded as the
 * classifier's, and the document's words stay masked until a person confirms the kind.
 */
final class DocumentRegister
{
    private readonly DocumentReadings $readings;

    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly AuditLogger $audit = new AuditLogger,
        ?DocumentReadings $readings = null,
    ) {
        $this->readings = $readings ?? new DocumentReadings($entities, $audit);
    }

    /**
     * Record a document, optionally as the next version of one already held.
     *
     * @param  array<string, mixed>  $attributes
     * @param  bool  $draft  the paper of a contract that is being drafted, which only its drafting files
     * @return array{0: LegalDocument|null, 1: list<string>}
     */
    public function record(
        array $attributes,
        ?User $by,
        ?AiAttachment $attachment = null,
        ?DocumentText $reading = null,
        bool $draft = false,
    ): array {
        $entityId = isset($attributes['legal_entity_id']) ? (int) $attributes['legal_entity_id'] : 0;
        $attributes = $this->withClassification($attributes, $attachment, $reading);
        $problems = $this->problemsWith($attributes, $entityId);

        if (isset($attributes['supersedes_id'])) {
            array_push($problems, ...$this->problemsSuperseding((int) $attributes['supersedes_id'], $entityId, $attachment, $draft));
        }

        if ($attachment !== null && $attachment->legal_entity_id !== null
            && (int) $attachment->legal_entity_id !== $entityId) {
            $problems[] = 'scope_mismatch:attachment';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $document = DB::transaction(function () use ($attributes, $by, $attachment, $reading, $draft): ?LegalDocument {
            $supersedes = isset($attributes['supersedes_id'])
                ? LegalDocument::query()->whereKey((int) $attributes['supersedes_id'])->lockForUpdate()->first()
                : null;

            // Asked again now that the row is held. Two people replacing the same version at once
            // would otherwise fork the chain, and the second of them has to be told.
            if (isset($attributes['supersedes_id']) && ($supersedes === null || $supersedes->superseded_by_id !== null)) {
                return null;
            }

            /** @var LegalDocument $document */
            $document = LegalDocument::query()->create([
                ...$this->writable($attributes),
                'ai_attachment_id' => $attachment?->id,
                'version' => $supersedes === null ? 1 : ((int) $supersedes->version + 1),
                'supersedes_id' => $supersedes?->id,
                'state' => $draft ? LegalDocument::DRAFT : LegalDocument::ACTIVE,
                'recorded_by' => $by?->id,
            ]);

            if ($supersedes !== null) {
                // Close the old one and open the new, which is the pattern `legal_entity_facts`
                // uses: nothing is deleted, so a filing made last year still cites the version
                // that was current then.
                $supersedes->forceFill([
                    'superseded_by_id' => $document->id,
                    'superseded_at' => CarbonImmutable::now(),
                    'state' => LegalDocument::SUPERSEDED,
                ])->save();
            }

            if ($attachment !== null && $reading !== null) {
                $this->readings->record($document, $reading, $by);

                // The words live with the reading from here on, so there is one copy of them to
                // search, one to quote from and one to take away.
                $attachment->forceFill(['text' => null])->save();
            }

            return $document;
        });

        if ($document === null) {
            return [null, ['already_superseded']];
        }

        $this->audit->log(
            'legal.document.recorded',
            $document,
            [],
            [
                'legal_entity_id' => (int) $document->legal_entity_id,
                'classification' => (string) $document->classification,
                'classification_method' => $document->classification_method,
                'version' => (int) $document->version,
                'supersedes_id' => $document->supersedes_id === null ? null : (int) $document->supersedes_id,
                'sha256' => $attachment?->sha256,
                'scan_state' => $attachment?->scan_state,
            ],
            $by,
        );

        return [$document->refresh(), []];
    }

    /**
     * Correct what the register says about a document, or settle what kind of paper it is.
     *
     * The file is not touched and cannot be: a different file is a new version. Saying what kind it
     * is looks through the words again, because a contract is read for clauses and a licence is not.
     *
     * @param  array<string, mixed>  $changes
     * @return array{0: LegalDocument|null, 1: list<string>}
     */
    public function amend(LegalDocument $document, array $changes, User $by): array
    {
        $entityId = (int) $document->legal_entity_id;
        $classification = (string) ($changes['classification'] ?? $document->classification);
        $reclassified = array_key_exists('classification', $changes);

        $proposed = [
            'classification' => $classification,
            'title' => $changes['title'] ?? $document->title,
            'title_ar' => $changes['title_ar'] ?? $document->title_ar,
            'jurisdiction_id' => array_key_exists('jurisdiction_id', $changes) ? $changes['jurisdiction_id'] : $document->jurisdiction_id,
            'authority_id' => array_key_exists('authority_id', $changes) ? $changes['authority_id'] : $document->authority_id,
        ];

        // An expiry a classifier's reading proposed goes with the kind it was proposed under. One a
        // person recorded does not, so the change is refused and they decide which of the two is wrong.
        $drops = $document->expires_on !== null && ! DocumentCategory::expires($classification)
            && $document->expiry_provenance === LegalDocument::AI_PROPOSED && ! array_key_exists('expires_on', $changes);

        if (array_key_exists('expires_on', $changes)) {
            $proposed['expires_on'] = $changes['expires_on'];
            $proposed['expiry_provenance'] = $changes['expires_on'] === null ? null : LegalDocument::ASSERTED;
        } elseif ($document->expires_on !== null && ! $drops) {
            $proposed['expires_on'] = $document->expires_on->toDateString();
            $proposed['expiry_provenance'] = LegalDocument::ASSERTED;
        }

        $problems = $document->isADraft() ? ['is_a_draft:document'] : $this->problemsWith($proposed, $entityId);

        if ($problems !== []) {
            return [null, $problems];
        }

        $fill = array_intersect_key($changes, array_flip([
            'title', 'title_ar', 'reference', 'jurisdiction_id', 'authority_id', 'issued_on',
        ]));

        if ($reclassified) {
            // Chosen by a person now, whatever it was before.
            $fill += [
                'classification' => $classification,
                'classification_method' => null,
                'classification_version' => null,
                'classification_confidence' => null,
            ];
        }

        if (array_key_exists('expires_on', $changes) || $drops) {
            $fill += [
                'expires_on' => $changes['expires_on'] ?? null,
                'expiry_provenance' => ($changes['expires_on'] ?? null) === null ? null : LegalDocument::ASSERTED,
                'expiry_confidence' => null,
                'expiry_citation' => null,
                'expiry_verified_by' => null,
                'expiry_verified_at' => null,
            ];
        }

        $before = (string) $document->classification;

        DB::transaction(function () use ($document, $fill, $reclassified): void {
            $document->forceFill($fill)->save();

            if ($reclassified) {
                $this->readings->proposeAgain($document);
            }
        });

        $this->audit->log(
            $reclassified ? 'legal.document.classified' : 'legal.document.amended',
            $document,
            $reclassified && $before !== $classification ? ['classification' => ['from' => $before, 'to' => $classification]] : [],
            // The names of the fields and not what they held: a contract's title names its other side.
            ['legal_entity_id' => $entityId, 'fields' => array_values(array_keys($changes))],
            $by,
        );

        return [$document->refresh(), []];
    }

    /**
     * Take a document out of use without replacing it.
     *
     * @param  bool  $withItsDraft  the draft it is the paper of has ended. On its own it is not retired.
     * @return array{0: LegalDocument|null, 1: list<string>}
     */
    public function retire(LegalDocument $document, string $reason, User $by, bool $withItsDraft = false): array
    {
        if (! $this->entities->isGranted((int) $document->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        if (trim($reason) === '') {
            return [null, ['required:reason']];
        }

        if ($document->state !== ($withItsDraft ? LegalDocument::DRAFT : LegalDocument::ACTIVE)) {
            return [null, [$document->state === LegalDocument::DRAFT ? 'is_a_draft:document' : 'not_active:document']];
        }

        DB::transaction(function () use ($document, $reason, $by): void {
            $document->forceFill(['state' => LegalDocument::RETIRED])->save();
            $this->decided($document, LegalDocumentDecision::RETIRED, $reason, $by);
        });

        $this->audit->log('legal.document.retired', $document, [], ['legal_entity_id' => (int) $document->legal_entity_id], $by);

        return [$document, []];
    }

    /**
     * Say how long the file has to be kept.
     *
     * The day has to be ahead. A date typed in the wrong century would otherwise remove a file the
     * same night, and a purge is the one thing here nobody can undo.
     *
     * @return array{0: LegalDocument|null, 1: list<string>}
     */
    public function setRetention(LegalDocument $document, ?string $retainUntil, User $by): array
    {
        if (! $this->entities->isGranted((int) $document->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        if ($retainUntil !== null && $retainUntil <= (new EntityClock)->today($document->loadMissing('legalEntity')->legalEntity)->toDateString()) {
            return [null, ['not_ahead:retain_until']];
        }

        if ($document->bytes_discarded_at !== null) {
            return [null, ['retention:words_discarded']];
        }

        $before = $document->retain_until?->toDateString();
        $document->forceFill(['retain_until' => $retainUntil])->save();

        $this->audit->log(
            'legal.document.retention_set',
            $document,
            ['retain_until' => ['from' => $before, 'to' => $retainUntil]],
            ['legal_entity_id' => (int) $document->legal_entity_id],
            $by,
        );

        return [$document, []];
    }

    /**
     * Other documents of the same legal person holding exactly these bytes.
     *
     * @return Collection<int, LegalDocument>
     */
    public function sameFileAs(LegalDocument $document): Collection
    {
        $hash = $document->attachment?->sha256;

        return $hash === null
            ? new Collection
            : $this->holding((int) $document->legal_entity_id, (string) $hash)->except([$document->id]);
    }

    /**
     * The documents of a legal person that hold a file with this hash.
     *
     * By hash, so a scan made twice is two files and a file sent twice is one. The caller decides
     * what the reader may be told about each: this returns rows and not words.
     *
     * @return Collection<int, LegalDocument>
     */
    public function holding(int $entityId, string $sha256): Collection
    {
        return LegalDocument::query()
            ->where('legal_entity_id', $entityId)
            ->whereHas('attachment', static fn ($files) => $files
                ->where('legal_entity_id', $entityId)
                ->where('sha256', $sha256))
            ->with('attachment')
            ->orderBy('id')
            ->get();
    }

    /**
     * Check the stored bytes against the hash recorded when they arrived — R22.10.
     *
     * Called on every download and whenever a document is used as evidence, not once at upload.
     * The whole value is in re-reading: a hash computed at write time and never checked again
     * records what arrived, which is not the same claim as what is on the disk now.
     *
     * @return array{0: bool, 1: list<string>}
     */
    public function verifyBytes(LegalDocument $document): array
    {
        [$bytes, $problems] = $this->openOriginal($document);

        return [$bytes !== null, $problems];
    }

    /**
     * The original as it arrived, or the named reason it cannot be produced.
     *
     * @return array{0: ?string, 1: list<string>}
     */
    public function openOriginal(LegalDocument $document): array
    {
        if ($document->attachment === null) {
            return [null, ['integrity:no_original']];
        }

        [$bytes, $problem] = $document->attachment->toHandOver();

        return [$bytes, $problem === null ? [] : [$problem]];
    }

    /**
     * A person stands behind an extracted expiry date — R22.8.
     *
     * Until this happens the date is `ai_proposed`: `DocumentExpiry` withholds the countdown and
     * `scopeWithAuthoritativeExpiry()` excludes the row, so no deadline, notification or filing can
     * be computed from it. The verification names the date it approved, so approving a value and
     * then changing it leaves a visible disagreement rather than a silent upgrade.
     *
     * @return array{0: LegalDocument|null, 1: list<string>}
     */
    public function verifyExpiry(LegalDocument $document, string $expiresOn, User $by): array
    {
        if (! $this->entities->isGranted((int) $document->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        if ($document->expires_on === null) {
            return [null, ['nothing_to_verify']];
        }

        if ($document->expires_on->toDateString() !== $expiresOn) {
            // The verifier confirms the date they were shown. A stale screen approving a date that
            // has since changed is exactly the race an approval digest exists to catch, and the
            // same reasoning applies to a one-field confirmation.
            return [null, ['stale:expires_on']];
        }

        $before = (string) $document->expiry_provenance;

        $document->forceFill([
            'expiry_provenance' => LegalDocument::VERIFIED,
            'expiry_confidence' => null,
            'expiry_verified_by' => $by->id,
            'expiry_verified_at' => CarbonImmutable::now(),
        ])->save();

        $this->audit->log(
            'legal.document.expiry_verified',
            $document,
            ['expiry_provenance' => ['from' => $before, 'to' => LegalDocument::VERIFIED]],
            ['legal_entity_id' => (int) $document->legal_entity_id, 'expires_on' => $expiresOn],
            $by,
        );

        return [$document, []];
    }

    /**
     * Put a legal hold on a document, or lift one — R22.17.
     *
     * A hold is attributed by a database CHECK, because a hold nobody set is a hold nobody can
     * lift. Lifting clears all three columns together for the same reason, and says why: what the
     * hold was for and what ended it stay in the document's decisions.
     *
     * @return array{0: LegalDocument|null, 1: list<string>}
     */
    public function setHold(LegalDocument $document, bool $hold, ?string $reason, User $by): array
    {
        if (! $this->entities->isGranted((int) $document->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        if ($reason === null || trim($reason) === '') {
            return [null, ['required:reason']];
        }

        // Nothing is lifted from a document that is not held, and nothing says it was.
        if (! $hold && ! $document->legal_hold) {
            return [$document, []];
        }

        $done = DB::transaction(function () use ($document, $hold, $reason, $by): bool {
            // Asked with the row held: the purge may have taken the file while this was being typed,
            // and a hold on a file that is gone would say that it is being kept.
            $gone = LegalDocument::query()->whereKey($document->id)->lockForUpdate()->value('bytes_discarded_at') !== null;

            if ($hold && $gone) {
                return false;
            }

            $document->forceFill($hold ? [
                'legal_hold' => true,
                'legal_hold_reason' => trim($reason),
                'legal_hold_by' => $by->id,
                'legal_hold_at' => CarbonImmutable::now(),
            ] : [
                'legal_hold' => false,
                'legal_hold_reason' => null,
                'legal_hold_by' => null,
                'legal_hold_at' => null,
            ])->save();
            $this->decided($document, $hold ? LegalDocumentDecision::HOLD_PLACED : LegalDocumentDecision::HOLD_LIFTED, $reason, $by);

            return true;
        });

        if (! $done) {
            return [null, ['hold:file_gone']];
        }

        $this->audit->log(
            $hold ? 'legal.document.hold_placed' : 'legal.document.hold_lifted',
            $document,
            [],
            // The reason stays on the paper, which shows it to fewer people than read the trail.
            ['legal_entity_id' => (int) $document->legal_entity_id],
            $by,
        );

        return [$document, []];
    }

    /**
     * Retention takes the bytes and the row stays — R22.17.
     *
     * The shape `PruneExports` already uses: delete the file, keep the account of it marked. A hold
     * refuses, and so does a retention date that has not arrived — a prune that deleted whatever it
     * was pointed at would make `retain_until` decorative.
     *
     * @return array{0: LegalDocument|null, 1: list<string>}
     */
    public function discardBytes(LegalDocument $document, ?CarbonImmutable $asOf = null, ?User $by = null): array
    {
        $asOf ??= CarbonImmutable::now();

        [$problems, $done] = DB::transaction(function () use ($document, $asOf): array {
            // Held for the length of the removal, so a hold placed while the purge runs either
            // stops it or waits and finds the file already gone. It cannot be placed on a file in
            // the middle of being removed.
            $held = LegalDocument::query()->whereKey($document->id)->lockForUpdate()->first();
            $problems = $held === null ? ['unknown:document'] : self::whyKept($held, $asOf);

            if ($problems !== [] || $held->bytes_discarded_at !== null) {
                return [$problems, false];
            }

            $attachment = $held->attachment()->lockForUpdate()->first();

            if ($attachment !== null) {
                // `discard()` removes the file and nulls the path, keeping the row's account of
                // what was in it — the hash, the size, the extraction state. The bytes go; the
                // record that they existed and what they hashed to does not.
                $attachment->discard();
                $attachment->forceFill(['text' => null, 'summary' => null])->save();
            }

            $this->readings->discardWords($held);
            $held->forceFill(['bytes_discarded_at' => CarbonImmutable::now()])->save();

            return [[], true];
        });

        if ($problems !== []) {
            return [null, $problems];
        }

        $document->refresh();

        if ($done) {
            $this->audit->log(
                'legal.document.bytes_discarded',
                $document,
                [],
                ['legal_entity_id' => (int) $document->legal_entity_id, 'retain_until' => $document->retain_until?->toDateString()],
                $by,
            );
        }

        return [$document, []];
    }

    /**
     * Why a file may not be removed yet. The hold is asked first and no date outranks it.
     *
     * @return list<string>
     */
    public static function whyKept(LegalDocument $document, ?CarbonImmutable $asOf = null): array
    {
        $asOf ??= CarbonImmutable::now();

        return match (true) {
            $document->legal_hold === true => ['hold:set'],
            $document->retain_until === null => ['retention:not_set'],
            ! self::retentionHasEnded($document, $asOf) => ['retention:not_reached'],
            self::letterIsOpen($document) => ['retention:letter_open'],
            default => [],
        };
    }

    /** Kept through the whole of its last day, and the day is the entity's and not the server's. */
    private static function retentionHasEnded(LegalDocument $document, CarbonImmutable $asOf): bool
    {
        return $document->retain_until !== null && $document->retain_until->toDateString()
            < BusinessTime::dayOf($asOf, (new EntityClock)->zoneOf($document->loadMissing('legalEntity')->legalEntity)['zone']);
    }

    /**
     * Whether a letter with something left to do rests on this paper. Whoever set its last day could
     * not know the letter would still be open, and what an authority asked for, what shows when it
     * arrived and what our answer cites are the last things to lose before the answer has gone.
     */
    private static function letterIsOpen(LegalDocument $document): bool
    {
        return LegalCorrespondence::query()->stillOpen()->restingOn((int) $document->id)->exists();
    }

    /**
     * What a file whose last day has passed is waiting for: a `letter` to be finished with, a `hold`
     * to be lifted, or only the next `purge`. Null while its day has not passed, and once it is gone.
     *
     * Somebody about to lift the hold or close the letter has to know it: the file goes that night.
     */
    public static function removalWaitsFor(LegalDocument $document): ?string
    {
        return match (true) {
            $document->bytes_discarded_at !== null, ! self::retentionHasEnded($document, CarbonImmutable::now()) => null,
            self::letterIsOpen($document) => 'letter',
            $document->legal_hold === true => 'hold',
            default => 'purge',
        };
    }

    /**
     * Everything wrong with a proposed document, as machine keys.
     *
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    public function problemsWith(array $attributes, int $entityId): array
    {
        $problems = [];

        if ($entityId <= 0 || ! $this->entities->isGranted($entityId)) {
            $problems[] = 'unknown:legal_entity';
        }

        $classification = (string) ($attributes['classification'] ?? '');

        if (! DocumentCategory::exists($classification)) {
            $problems[] = 'unknown:classification';
        }

        foreach (['title', 'title_ar'] as $field) {
            if (trim((string) ($attributes[$field] ?? '')) === '') {
                $problems[] = 'required:'.$field;
            }
        }

        $expiresOn = $attributes['expires_on'] ?? null;
        $provenance = $attributes['expiry_provenance'] ?? null;

        if ($expiresOn !== null && ! DocumentCategory::expires($classification)) {
            // Refused rather than dropped. A licence filed as an audit report with a real expiry
            // date is a misfiling worth telling somebody about, and silently discarding the date
            // would lose the one field the owner cares most about.
            $problems[] = 'not_expirable:classification';
        }

        if (($expiresOn === null) !== ($provenance === null)) {
            $problems[] = 'required:expiry_provenance';
        }

        if ($provenance !== null && ! in_array((string) $provenance, LegalDocument::PROVENANCES, true)) {
            $problems[] = 'unknown:expiry_provenance';
        }

        if ($provenance === LegalDocument::VERIFIED) {
            // R22.8: a verified value names its verifier. Recording one straight from a request
            // would be a value verified by nobody, so the only route to `verified` is
            // `verifyExpiry()`, which attributes it.
            $problems[] = 'not_recordable:verified';
        }

        if (isset($attributes['expiry_confidence']) && $provenance !== LegalDocument::AI_PROPOSED) {
            $problems[] = 'not_a_proposal:expiry_confidence';
        }

        if (isset($attributes['classification_confidence']) && ($attributes['classification_method'] ?? null) === null) {
            $problems[] = 'required:classification_method';
        }

        // Public knowledge, so asking whether one exists discloses nothing. Without it a wrong id
        // reaches the foreign key and comes back as a server error.
        if (isset($attributes['jurisdiction_id']) && ! Jurisdiction::query()->whereKey((int) $attributes['jurisdiction_id'])->exists()) {
            $problems[] = 'unknown:jurisdiction';
        }

        if (isset($attributes['authority_id']) && ! LegalAuthority::query()->whereKey((int) $attributes['authority_id'])->exists()) {
            $problems[] = 'unknown:authority';
        }

        return $problems;
    }

    /** Why, in the words of whoever decided it, kept with the document whatever becomes of it next. */
    private function decided(LegalDocument $document, string $decision, string $reason, User $by): void
    {
        LegalDocumentDecision::query()->create([
            'legal_entity_id' => (int) $document->legal_entity_id,
            'legal_document_id' => (int) $document->id,
            'decision' => $decision,
            'reason' => trim($reason),
            'decided_by' => $by->id,
            'decided_at' => CarbonImmutable::now(),
        ]);
    }

    /**
     * What kind of paper this is, where the person recording it did not say.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function withClassification(array $attributes, ?AiAttachment $attachment, ?DocumentText $reading): array
    {
        if (isset($attributes['classification'])) {
            return $attributes;
        }

        if ($reading === null) {
            return ['classification' => DocumentCategory::UNCLASSIFIED] + $attributes;
        }

        $suggestion = $this->readings->suggest($reading, (string) $attachment?->original_name);

        return [
            'classification' => $suggestion['classification'],
            'classification_method' => $suggestion['method'],
            'classification_version' => $suggestion['version'],
            'classification_confidence' => $suggestion['confidence'],
        ] + $attributes;
    }

    /** @return list<string> */
    private function problemsSuperseding(int $id, int $entityId, ?AiAttachment $attachment, bool $draft): array
    {
        // Resolved through the scope rather than around it: a predecessor the reader cannot reach
        // is a predecessor that does not exist as far as this call is concerned, which is the
        // 404-not-403 rule the rest of the module answers by. One they could not open is no other:
        // a new version closes it, and "the same file" would tell what is in it.
        $supersedes = LegalDocument::query()->openToWhoeverAsks()->whereKey($id)->first();

        return match (true) {
            $supersedes === null => ['unknown:supersedes'],
            (int) $supersedes->legal_entity_id !== $entityId => ['scope_mismatch:supersedes'],
            // R22.9: a chain is a line. Superseding an already-superseded version would fork it,
            // and "which one was current in March" would then have two answers.
            $supersedes->superseded_by_id !== null => ['already_superseded'],
            // Signed or not, a file somebody brings in is not the next version of words written here,
            // and those are not the next version of a paper that arrived.
            ($supersedes->state === LegalDocument::DRAFT) !== $draft => ['is_a_draft:document'],
            // The file it already holds, sent again. A new version that changes nothing would close
            // the one people cite and open one that says the same.
            $attachment !== null && $attachment->sha256 === $supersedes->attachment?->sha256 => ['duplicate:same_file_as_current'],
            default => [],
        };
    }

    /**
     * The columns a caller may set. Everything else — the version, the chain, the hold, the
     * attachment — is this class's to write.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function writable(array $attributes): array
    {
        $writable = [
            'legal_entity_id' => (int) $attributes['legal_entity_id'],
            'classification' => (string) $attributes['classification'],
            'title' => trim((string) $attributes['title']),
            'title_ar' => trim((string) $attributes['title_ar']),
        ];

        foreach ([
            'jurisdiction_id', 'authority_id', 'classification_method', 'classification_version',
            'classification_confidence', 'reference', 'issued_on', 'expires_on', 'expiry_provenance',
            'expiry_citation', 'expiry_confidence', 'retain_until', 'engagement_id',
            'redacted_from_id', 'redacted_from_sha256', 'redaction',
        ] as $optional) {
            if (array_key_exists($optional, $attributes)) {
                $writable[$optional] = $attributes[$optional];
            }
        }

        return $writable;
    }
}
