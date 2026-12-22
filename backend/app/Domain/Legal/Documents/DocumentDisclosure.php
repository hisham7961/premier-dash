<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents;

use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Models\LegalDocument;
use App\Models\User;

/**
 * Which parts of a legal document a reader may see — V4 §22, R22.15 and the privacy-by-default rule.
 *
 * `legal.view` opens the filing cabinet: a reader holding it sees that a document exists, what kind
 * it is, which entity and jurisdiction it belongs to, which version this is, when it expires and
 * whether a hold is on it. That is a screen worth opening and it discloses no evidence.
 *
 * What it does **not** open is the document's contents. A legal document is the densest sensitive
 * material this platform holds: a shareholder register names people who never agreed to be in a
 * database, a bank document names an account, a contract names a counterparty and its price. So:
 *
 * | Part | Grant |
 * |---|---|
 * | the title and the reference number, on the kinds that name a party | `legal.view_sensitive_parties` |
 * | the extracted text, ever, to anybody, through this payload | nothing — it is never here |
 *
 * ## Masked in place, never dropped
 *
 * The same construction `LegalEntityFact::maskedValue()` uses, and its docblock gives the reason in
 * one line: *a shareholding that is absent reads as a company with no shareholders, which is a
 * false fact; one that is masked reads as a company whose shareholders this reader may not see,
 * which is true.* A document whose row vanished for want of a grant reads as a business with no
 * contracts.
 *
 * ## The extracted text is not gated, it is absent
 *
 * This is the part that is easy to get wrong by being generous. The owner's rule is *"do not expose
 * raw sensitive evidence values through stored rule traces, ordinary API responses, logs, reports,
 * exports or AI tools"*, and the honest reading is that a document's body is not a field with a
 * permission on it. It is reached by authenticating and downloading the original, through the one
 * audited route, or not at all. So {@see payload()} has no branch that adds `text` — there is no
 * permission that turns it on, and a later reader looking for the flag to flip will find none.
 *
 * What the payload *does* carry is the injection-scan flags, because R22.13 is explicit that a
 * detection nobody renders is a detection wasted: a letter that tried to address the assistant is
 * something the human reader must be told about, and the warning is a fact about the file rather
 * than a quotation from it.
 */
final readonly class DocumentDisclosure
{
    /**
     * What a masked field reads as — the mark `LegalFactKey` already owns, not a second copy of it.
     *
     * `RuleTracePrivacyTest::the_mask_has_one_definition` caught the duplicate, and it is right to:
     * two spellings of a mask drift, and the day one of them becomes an empty string a masked field
     * stops reading as withheld and starts reading as absent. Aliasing keeps the catalogue the
     * single place it is written down while this class can still be read on its own.
     */
    public const MASK = LegalFactKey::MASK;

    public function __construct(
        /** The title and reference of a document whose kind names a party. */
        public bool $parties,
    ) {}

    public static function visibleTo(User $user): self
    {
        // `hasPermission`, which is how this platform asks; `can()` goes through a gate that
        // registers no such ability and would answer false for everybody.
        return new self(
            parties: $user->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES),
        );
    }

    /** Does this reader see the words on this particular document? */
    public function showsWordsOf(LegalDocument $document): bool
    {
        return $this->parties || ! $document->namesAParty();
    }

    /**
     * The document as this reader sees it.
     *
     * Built as an allowlist — every key named, nothing spread in from the model. `Attachments`
     * records why in a comment worth repeating: a denylist there once returned `original_name`
     * verbatim in the very response meant to withhold the file. A list of what may go out cannot
     * fail that way; a list of what must be removed fails every time a column is added.
     *
     * @return array<string, mixed>
     */
    public function payload(LegalDocument $document): array
    {
        $words = $this->showsWordsOf($document);
        $attachment = $document->ai_attachment_id === null ? null : $document->attachment;

        return [
            'id' => (int) $document->id,
            'legal_entity_id' => (int) $document->legal_entity_id,
            'jurisdiction_id' => $document->jurisdiction_id === null ? null : (int) $document->jurisdiction_id,
            'authority_id' => $document->authority_id === null ? null : (int) $document->authority_id,

            'classification' => (string) $document->classification,
            'classification_method' => $document->classification_method,
            'classification_version' => $document->classification_version,
            'classification_confidence' => $document->classification_confidence === null
                ? null
                : (string) $document->classification_confidence,

            // The words, or the mark that says a reader may not have them. Both languages together:
            // masking one and publishing the other would disclose the same facts in Arabic.
            'title' => $words ? (string) $document->title : self::MASK,
            'title_ar' => $words ? (string) $document->title_ar : self::MASK,
            'reference' => $words ? $document->reference : ($document->reference === null ? null : self::MASK),
            'masked' => ! $words,

            'issued_on' => $document->issued_on?->toDateString(),
            'expires_on' => $document->expires_on?->toDateString(),
            'expiry_provenance' => $document->expiry_provenance,
            'expiry_is_authoritative' => $document->expiryIsAuthoritative(),

            'version' => (int) $document->version,
            'supersedes_id' => $document->supersedes_id === null ? null : (int) $document->supersedes_id,
            'superseded_by_id' => $document->superseded_by_id === null ? null : (int) $document->superseded_by_id,
            'state' => (string) $document->state,

            'legal_hold' => (bool) $document->legal_hold,
            'retain_until' => $document->retain_until?->toDateString(),
            'bytes_available' => ! $document->bytesAreGone(),

            // R22.10: the hash is published so a holder of the original can check the platform's
            // copy against their own, which is the only form of byte verification a client can do.
            'sha256' => $attachment?->sha256,
            'original_name' => $words ? $attachment?->original_name : ($attachment === null ? null : self::MASK),
            'bytes' => $attachment === null ? null : (int) $attachment->bytes,
            'extraction_state' => $attachment?->state,

            // R22.13: the detection, rendered. Never the text it was detected in.
            'content_flags' => $attachment?->flags ?? [],
        ];
    }
}
