<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\Contracts\ContractStanding;
use App\Domain\Legal\Documents\Reading\Clause;
use App\Domain\Legal\Documents\Reading\ProposedValue;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\WrittenAmount;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Models\AiAttachment;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalDocumentDecision;
use App\Models\LegalDocumentExtraction;
use App\Models\LegalDocumentFinding;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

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
 * | the title and the reference number, on any paper | every company its file arrived under |
 * | a name read off any document, and every quoted passage | `legal.view_sensitive_parties` |
 * | an amount read off a document, and its passage | `legal.view_financial_exposure`, and for a paper about a tax `tax.view_exposure` |
 * | the original file | `legal.manage_documents` and `legal.view_sensitive_parties` |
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
 * A quoted passage is the narrow exception, and it is why a passage carries its own gate. Somebody
 * asked to confirm an expiry date has to see the line it was read from, so the line is given to a
 * reader who may see parties, and withheld from one who may not: a line of a licence can carry its
 * owner's name whatever the value beside it is.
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

    /** What a clause is drawn with beside the finding itself, for whoever loads a list of them. */
    public const CLAUSE_WITH = ['reviewer:id,name', 'extraction:id,version', 'obligation:id,legal_entity_id,due_on'];

    public function __construct(
        /** The title and reference of a document whose kind names a party. */
        public bool $parties,
        /** The original itself. */
        public bool $files = false,
        /** What a paper filed with a tax registration may say of that registration. */
        private ?RegistrationDisclosure $taxes = null,
        /** The permission a reader lacks for an amount of money, and for one of tax. Null where they may see it. */
        private ?string $lackedForAmounts = Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
        private ?string $lackedForTax = Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
        private ?User $reader = null,
    ) {}

    /** Whether a registration a paper is filed with may be named here by its kind and its number. */
    public function names(LegalEntityRegistration $registration): bool
    {
        return ($this->taxes ?? RegistrationDisclosure::visibleTo(null))->opens((int) $registration->legal_entity_id, (string) $registration->kind);
    }

    public static function visibleTo(User $user): self
    {
        // `hasPermission`, which is how this platform asks; `can()` goes through a gate that
        // registers no such ability and would answer false for everybody.
        $parties = $user->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);

        return new self(
            parties: $parties,
            // Any line of a paper can carry a name, so somebody who is refused the lines is refused
            // the file they are in. Filing papers is not a way round what may be read in them.
            // Somebody from outside files nothing here: theirs is an engagement that says they may
            // take a copy.
            files: $parties && $user->hasPermission($user->isFromOutside() ? Permissions::REPORTS_EXPORT : Permissions::LEGAL_MANAGE_DOCUMENTS),
            taxes: RegistrationDisclosure::visibleTo($user),
            lackedForAmounts: $user->firstMissing([Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE]),
            lackedForTax: $user->firstMissing(TaxDisclosure::MODELLED),
            reader: $user,
        );
    }

    /**
     * Does this reader see the words on this particular document?
     *
     * Two questions, wherever a paper is named: whether its kind names somebody they may not be told
     * of, and whether they still reach every company its file arrived under. The filing cabinet has
     * always asked both. A page that asked only the first told somebody the title of a paper that the
     * cabinet had just refused them.
     */
    public function showsWordsOf(LegalDocument $document): bool
    {
        return ($this->parties || ! $document->namesAParty()) && $this->reaches($document);
    }

    /**
     * Whether they still reach every company its file arrived under: what they were given, and not what
     * a page is narrowed to. Where nobody in particular asks there is nobody to have lost one.
     */
    public function reaches(LegalDocument $document): bool
    {
        return $this->reader === null || $document->ai_attachment_id === null || $document->stillReachedBy($this->companies());
    }

    /**
     * Whether they could take the file away themselves, which is what handing it to somebody else costs.
     * Asked of the person this was made for, who need not be the one signed in.
     */
    public function mayHandOn(LegalDocument $document): bool
    {
        $file = $document->loadMissing('attachment')->attachment;

        return $this->reader !== null && $this->files
            && LegalEntityContext::keptFrom($this->reader, (int) $file?->legal_entity_id, $file?->companyIds() ?? []) === []
            && ContractStanding::lackedForPaper($this->reader, $document) === null;
    }

    /** The same of a letter, which has a company of its own besides those its paper arrived under. */
    public function reachesLetter(LegalCorrespondence $letter): bool
    {
        return $this->reader === null || $letter->stillReachedBy($this->companies());
    }

    /**
     * Those of some papers they still reach, for a search that is not to look into the others.
     *
     * @param  Builder<LegalDocument>  $papers
     * @return Builder<LegalDocument>
     */
    public function onlyReached(Builder $papers): Builder
    {
        return $this->reader === null ? $papers : $papers->stillReachedWith($this->companies());
    }

    /** @return list<int> read once for everything one answer shows */
    private function companies(): array
    {
        return once(fn (): array => CompanyContext::openTo($this->reader));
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
            // A classifier's word and not yet a person's.
            'classification_is_suggested' => $document->classifiedByMachine(),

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
            // Only ever said to somebody who may read one. For everybody else the document is not here.
            'is_privileged' => $document->privileged_at !== null,

            'legal_hold' => (bool) $document->legal_hold,
            // Why it is being kept, to a reader who may see parties: a hold usually names a dispute.
            'legal_hold_reason' => $this->parties ? $document->legal_hold_reason : ($document->legal_hold_reason === null ? null : self::MASK),
            'legal_hold_reason_withheld' => ! $this->parties && $document->legal_hold_reason !== null,
            'legal_hold_at' => $document->legal_hold_at?->toIso8601String(),
            'retain_until' => $document->retain_until?->toDateString(),
            // What keeps a file whose day has passed: a letter, a hold, or nothing but the next purge.
            'removal_waits_for' => DocumentRegister::removalWaitsFor($document),
            'bytes_discarded_at' => $document->bytes_discarded_at?->toIso8601String(),
            'bytes_available' => ! $document->bytesAreGone(),
            'may_download' => $this->files && $attachment !== null && ! $attachment->isQuarantined() && ! $attachment->awaitsAScan() && ! $document->bytesAreGone(),

            // R22.10: the hash is published so a holder of the original can check the platform's
            // copy against their own, which is the only form of byte verification a client can do.
            'sha256' => $attachment?->sha256,
            'original_name' => $words ? $attachment?->original_name : ($attachment === null ? null : self::MASK),
            'bytes' => $attachment === null ? null : (int) $attachment->bytes,
            // How reading it ended, which a paper keeps while its file is held for the scan.
            'extraction_state' => $attachment?->state,
            'read_from_a_picture' => $attachment?->readFromAPicture() === true,
            'scan_state' => $attachment?->awaitsAScan() === true ? AiAttachment::WAITING : $attachment?->scan_state,
            // How the file is stored, where there is one. A file that was removed is not stored at all.
            'encrypted_at_rest' => $document->bytesAreGone() ? null : $attachment?->encryption !== null,

            // R22.13: the detection, rendered. Never the text it was detected in.
            'content_flags' => $attachment?->flags ?? [],
        ];
    }

    /**
     * One value read off the document, with the place it was read from.
     *
     * The hash is what a confirmation names. It goes only to a reader who can see the value: a
     * digest of somebody's name is a way of checking a guess at it.
     *
     * An amount costs what the same amount costs where it is recorded on a letter, or recording it
     * there would hide what this page had just shown. Its passage says it too, and goes with it.
     *
     * @return array<string, mixed>
     */
    public function value(LegalEntityFact $fact, LegalDocument $document): array
    {
        $held = (array) $fact->value;
        $lacks = $this->lackedFor($fact, $document);
        $masked = $this->withholds($fact, $document);

        return [
            'id' => (int) $fact->id,
            'key' => (string) $fact->fact_key,
            // What sort of number, date or person this is. Never masked: it is this platform's word.
            'kind' => (string) ($held['kind'] ?? $held['role'] ?? ''),
            'value' => $masked ? null : self::shown($held),
            'value_sha256' => $masked ? null : ProposedValue::identityOf((string) $fact->fact_key, $held),
            'masked' => $masked,
            'withheld_because' => MissingPermission::field($lacks, $this->reader),
            'state' => match (true) {
                $fact->rejected_at !== null => 'rejected',
                $fact->isProposal() => 'proposed',
                default => 'confirmed',
            },
            'confidence' => $fact->confidence === null ? null : (string) $fact->confidence,
            'extraction_version' => $fact->extraction?->version === null ? null : (int) $fact->extraction->version,
            ...$this->passage($fact->quote, $fact->cited_page, $fact->cited_line, $fact->cited_section),
            ...($lacks === null ? [] : ['quote' => null, 'quote_withheld' => $fact->quote !== null]),
            'decided_by' => ($fact->rejectedBy ?? $fact->verifiedBy)?->name,
            'decided_at' => ($fact->rejected_at ?? $fact->verified_at)?->toIso8601String(),
            // Why it was turned down, for the next person to read it. It often says whose name it is.
            'rejection_reason' => $this->parties || $fact->rejection_reason === null ? $fact->rejection_reason : self::MASK,
        ];
    }

    /** Whether this reader may not see a value, and so may not settle it either. */
    public function withholds(LegalEntityFact $fact, LegalDocument $document): bool
    {
        return $this->lackedFor($fact, $document) !== null
            || (! $this->parties && ($fact->fact_key === LegalFactKey::DOCUMENT_PARTY || ! $this->showsWordsOf($document)));
    }

    /** The permission this reader lacks for an amount of money read in a paper. Null for every other value. */
    private function lackedFor(LegalEntityFact $fact, LegalDocument $document): ?string
    {
        return match (true) {
            $fact->fact_key !== LegalFactKey::DOCUMENT_AMOUNT => null,
            $this->lackedForAmounts === $this->lackedForTax || ! $document->isAboutTax() => $this->lackedForAmounts,
            default => $this->lackedForTax,
        };
    }

    /**
     * The value without the word for what it is, and an amount with the places its currency carries.
     *
     * @param  array<string, mixed>  $held
     * @return array<string, mixed>
     */
    private static function shown(array $held): array
    {
        $shown = array_diff_key($held, ['kind' => true, 'role' => true]);

        return isset($shown['amount'], $shown['currency'])
            ? [...$shown, 'amount' => WrittenAmount::of((string) $shown['amount'], (string) $shown['currency'])]
            : $shown;
    }

    /**
     * One clause that was found, or the statement that none of its kind was.
     *
     * @return array<string, mixed>
     */
    public function clause(LegalDocumentFinding $finding, LegalDocument $document): array
    {
        return [
            'id' => (int) $finding->id,
            'clause' => (string) $finding->clause,
            'risky' => Clause::isRisky((string) $finding->clause),
            'found' => (bool) $finding->found,
            'stated_on' => $finding->stated_on?->toDateString(),
            'stated_days' => $finding->stated_days === null ? null : (int) $finding->stated_days,
            'review_state' => (string) $finding->review_state,
            'review_note' => $this->parties ? $finding->review_note : ($finding->review_note === null ? null : self::MASK),
            'reviewed_by' => $finding->reviewer?->name,
            'reviewed_at' => $finding->reviewed_at?->toIso8601String(),
            'extraction_version' => $finding->extraction?->version === null ? null : (int) $finding->extraction->version,
            'legal_obligation_id' => $finding->legal_obligation_id === null ? null : (int) $finding->legal_obligation_id,
            'obligation_due_on' => $finding->obligation?->due_on?->toDateString(),
            ...$this->passage($finding->quote, $finding->cited_page, $finding->cited_line, $finding->cited_section),
        ];
    }

    /**
     * One reading of the file: who read it, when, and how it ended. Never what it said.
     *
     * @return array<string, mixed>
     */
    public function reading(LegalDocumentExtraction $extraction): array
    {
        return [
            'version' => (int) $extraction->version,
            'state' => (string) $extraction->state,
            'failure' => $extraction->failure,
            'reader' => $extraction->reader,
            'reader_version' => $extraction->reader_version,
            'recogniser' => $extraction->recogniser,
            'recogniser_version' => $extraction->recogniser_version,
            'recognition' => $extraction->recognition,
            'pages' => $extraction->pages,
            'characters' => (int) $extraction->characters,
            'truncated' => (bool) $extraction->truncated,
            'source_sha256' => (string) $extraction->source_sha256,
            'suggested_classification' => $extraction->suggested_classification,
            'classifier' => $extraction->classifier,
            'classifier_version' => $extraction->classifier_version,
            'classifier_confidence' => $extraction->classifier_confidence === null ? null : (string) $extraction->classifier_confidence,
            'words_removed_at' => $extraction->text_discarded_at?->toIso8601String(),
            'read_at' => $extraction->read_at?->toIso8601String(),
        ];
    }

    /**
     * Who decided something about keeping the document, when, and why for a reader who may see parties.
     *
     * @return array{by: ?string, at: ?string, reason: ?string, reason_withheld: bool}
     */
    public function decision(LegalDocumentDecision $decision): array
    {
        return [
            'by' => $decision->decider?->name,
            'at' => $decision->decided_at?->toIso8601String(),
            'reason' => $this->parties ? $decision->reason : null,
            'reason_withheld' => ! $this->parties && $decision->reason !== null,
        ];
    }

    /**
     * Another document in one line, where a page mentions it.
     *
     * @return array<string, mixed>
     */
    public function mention(LegalDocument $document): array
    {
        $words = $this->showsWordsOf($document);

        return [
            'id' => (int) $document->id,
            'classification' => (string) $document->classification,
            'title' => $words ? (string) $document->title : null,
            'title_ar' => $words ? (string) $document->title_ar : null,
            'masked' => ! $words,
            'version' => (int) $document->version,
            'state' => (string) $document->state,
        ];
    }

    /** @return array{quote: ?string, quote_withheld: bool, cited_page: ?int, cited_line: ?int, cited_section: ?string} */
    private function passage(?string $quote, ?int $page, ?int $line, ?string $section): array
    {
        return [
            'quote' => $this->parties ? $quote : null,
            'quote_withheld' => ! $this->parties && $quote !== null,
            'cited_page' => $page,
            'cited_line' => $line,
            'cited_section' => $section,
        ];
    }
}
