<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Models\AiAttachment;
use App\Models\LegalDocument;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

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
 * It also does not classify. R22.4's classifier needs extracted text and an owner-approved
 * extraction capability; until one exists a document arrives `unclassified` unless a person says
 * otherwise, which is the honest state and not a defaulted guess.
 */
final class DocumentRegister
{
    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly AuditLogger $audit = new AuditLogger,
    ) {}

    /**
     * Record a document, optionally as the next version of one already held.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: LegalDocument|null, 1: list<string>}
     */
    public function record(array $attributes, ?User $by, ?AiAttachment $attachment = null): array
    {
        $entityId = isset($attributes['legal_entity_id']) ? (int) $attributes['legal_entity_id'] : 0;
        $problems = $this->problemsWith($attributes, $entityId);

        $supersedes = null;

        if (isset($attributes['supersedes_id'])) {
            // Resolved through the scope rather than around it: a predecessor the reader cannot
            // reach is a predecessor that does not exist as far as this call is concerned, which
            // is the 404-not-403 rule the rest of the module answers by.
            $supersedes = LegalDocument::query()->whereKey((int) $attributes['supersedes_id'])->first();

            if ($supersedes === null) {
                $problems[] = 'unknown:supersedes';
            } elseif ((int) $supersedes->legal_entity_id !== $entityId) {
                $problems[] = 'scope_mismatch:supersedes';
            } elseif ($supersedes->superseded_by_id !== null) {
                // R22.9: a chain is a line. Superseding an already-superseded version would fork
                // it, and "which one was current in March" would then have two answers.
                $problems[] = 'already_superseded';
            }
        }

        if ($attachment !== null && $attachment->legal_entity_id !== null
            && (int) $attachment->legal_entity_id !== $entityId) {
            $problems[] = 'scope_mismatch:attachment';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $document = DB::transaction(function () use ($attributes, $by, $attachment, $supersedes): LegalDocument {
            /** @var LegalDocument $document */
            $document = LegalDocument::query()->create([
                ...$this->writable($attributes),
                'ai_attachment_id' => $attachment?->id,
                'version' => $supersedes === null ? 1 : ((int) $supersedes->version + 1),
                'supersedes_id' => $supersedes?->id,
                'state' => LegalDocument::ACTIVE,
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

            return $document;
        });

        $this->audit->log(
            'legal.document.recorded',
            $document,
            [],
            [
                'legal_entity_id' => (int) $document->legal_entity_id,
                'classification' => (string) $document->classification,
                'version' => (int) $document->version,
                'supersedes_id' => $document->supersedes_id === null ? null : (int) $document->supersedes_id,
                'sha256' => $attachment?->sha256,
            ],
            $by,
        );

        return [$document, []];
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
        $attachment = $document->attachment;

        if ($attachment === null) {
            return [false, ['integrity:no_original']];
        }

        if ($attachment->path === null || $attachment->path === '') {
            // Retention took the bytes. That is an honest state and not a tampering finding, so it
            // is named separately: a caller showing "integrity failure" for a pruned document would
            // be reporting a forgery that did not happen.
            return [false, ['integrity:bytes_discarded']];
        }

        $disk = Storage::disk($attachment->disk());

        if (! $disk->exists($attachment->path)) {
            return [false, ['integrity:file_missing']];
        }

        $actual = hash_file('sha256', $disk->path($attachment->path));

        if (! is_string($actual) || ! hash_equals((string) $attachment->sha256, $actual)) {
            // Timing-safe, like every other digest comparison in this codebase. The attacker model
            // is thin here, but a hash comparison written with `===` is the one a later reader
            // copies into a place where it matters.
            return [false, ['integrity:hash_mismatch']];
        }

        return [true, []];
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
     * lift. Lifting clears all three columns together for the same reason.
     *
     * @return array{0: LegalDocument|null, 1: list<string>}
     */
    public function setHold(LegalDocument $document, bool $hold, ?string $reason, User $by): array
    {
        if (! $this->entities->isGranted((int) $document->legal_entity_id)) {
            return [null, ['unknown:legal_entity']];
        }

        if ($hold && ($reason === null || trim($reason) === '')) {
            return [null, ['required:reason']];
        }

        $document->forceFill($hold ? [
            'legal_hold' => true,
            'legal_hold_reason' => trim((string) $reason),
            'legal_hold_by' => $by->id,
            'legal_hold_at' => CarbonImmutable::now(),
        ] : [
            'legal_hold' => false,
            'legal_hold_reason' => null,
            'legal_hold_by' => null,
            'legal_hold_at' => null,
        ])->save();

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

        if ($document->legal_hold === true) {
            return [null, ['hold:set']];
        }

        if ($document->retain_until === null) {
            return [null, ['retention:not_set']];
        }

        if ($document->retain_until->endOfDay()->greaterThan($asOf)) {
            return [null, ['retention:not_reached']];
        }

        if ($document->bytes_discarded_at !== null) {
            return [$document, []];
        }

        DB::transaction(function () use ($document): void {
            $attachment = $document->attachment;

            if ($attachment !== null) {
                // `discard()` removes the file and nulls the path, keeping the row's account of
                // what was in it — the hash, the size, the extraction state. The bytes go; the
                // record that they existed and what they hashed to does not.
                $attachment->discard();
                $attachment->save();
            }

            $document->forceFill(['bytes_discarded_at' => CarbonImmutable::now()])->save();
        });

        $this->audit->log(
            'legal.document.bytes_discarded',
            $document,
            [],
            ['legal_entity_id' => (int) $document->legal_entity_id, 'retain_until' => $document->retain_until->toDateString()],
            $by,
        );

        return [$document, []];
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

        return $problems;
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
            'expiry_citation', 'expiry_confidence', 'retain_until',
        ] as $optional) {
            if (array_key_exists($optional, $attributes)) {
                $writable[$optional] = $attributes[$optional];
            }
        }

        return $writable;
    }
}
