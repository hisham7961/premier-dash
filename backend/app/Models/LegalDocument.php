<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Documents\DocumentPrivilege;
use App\Models\Concerns\CanBeNamedAsProof;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Scopes\PrivilegeScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use RuntimeException;

/**
 * The legal identity of one document — V4 §22.
 *
 * The bytes are in `ai_attachments`, which is this application's one uploader. This row is what
 * they *are*: whose paper it is, what kind, when it lapses, which version, and whether anybody may
 * delete it. See the migration for the version chain and the provenance rules.
 *
 * ## Four things this model refuses, and where each refusal lives
 *
 *  - **A changed original.** R22.9. `path` and `sha256` belong to the attachment and are read
 *    through it, so there is no column here to mutate — but `ai_attachment_id` itself is held
 *    immutable by {@see booted()}, because re-pointing a document at different bytes is the same
 *    act with an extra step.
 *  - **A delete under hold.** R22.17. The `deleting` hook throws rather than returning false:
 *    a silent refusal would let a prune command report success having deleted nothing.
 *  - **Bytes it no longer has.** `bytes_discarded_at` is stamped when retention takes the file,
 *    and the row stays — the "delete the file, keep the row" shape `PruneExports` already uses.
 *  - **An expiry an engine may act on.** `expiryIsAuthoritative()` is false for `ai_proposed`,
 *    the same line `LegalEntityFact::scopeAuthoritative()` draws and for the same reason (§7).
 *
 * ## Scope
 *
 * `legal_entity_id` is NOT NULL and `LegalEntityScope` filters every query. A reader also has to
 * still hold the companies the attachment was scoped to; `AiAttachment::stillReadableBy()` is the
 * second gate and the controller applies it on every read, not only on the list.
 */
class LegalDocument extends Model
{
    use CanBeNamedAsProof;
    use LegalEntityScoped;

    /** Current. The version a filing made today would cite. */
    public const ACTIVE = 'active';

    /** Replaced by a later version, and still readable, because last year's filing cited it. */
    public const SUPERSEDED = 'superseded';

    /** Withdrawn from use without being replaced. */
    public const RETIRED = 'retired';

    /**
     * The words of a contract nobody has signed, made here from its draft. It is not a paper in use, so
     * nothing that asks for a contract on file finds it.
     */
    public const DRAFT = 'draft';

    /** @var list<string> */
    public const STATES = [self::ACTIVE, self::DRAFT, self::SUPERSEDED, self::RETIRED];

    /**
     * What a withheld row reports as its state. Not a stored value, and the CHECK refuses it.
     *
     * A reader who has lost a company sees the row's shape with this in place of everything else,
     * the way `AiAttachment::WITHHELD` works for a chat attachment. It exists as a constant so the
     * string in the payload and the string a test asserts on are the same string.
     */
    public const WITHHELD_STATE = 'withheld';

    /* ── Where an expiry date came from. `legal_entity_facts.provenance`, restated. ── */

    public const OBSERVED = 'observed';

    public const ASSERTED = 'asserted';

    public const VERIFIED = 'verified';

    public const AI_PROPOSED = 'ai_proposed';

    /** @var list<string> */
    public const PROVENANCES = [self::OBSERVED, self::ASSERTED, self::VERIFIED, self::AI_PROPOSED];

    /**
     * The provenances an engine may compute from. Never a proposal — §7, R22.8.
     *
     * @var list<string>
     */
    public const AUTHORITATIVE = [self::OBSERVED, self::ASSERTED, self::VERIFIED];

    /** Its file, for a list that needs no more of it than the companies it arrived under. */
    public const FILED_UNDER = 'attachment:id,company_ids,legal_entity_id';

    protected $table = 'legal_documents';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'issued_on' => 'date',
            'expires_on' => 'date',
            'retain_until' => 'date',
            'expiry_verified_at' => 'datetime',
            'superseded_at' => 'datetime',
            'legal_hold_at' => 'datetime',
            'bytes_discarded_at' => 'datetime',
            'legal_hold' => 'boolean',
            'privileged_at' => 'datetime',
            'version' => 'integer',
            'redaction' => 'array',
            'classification_confidence' => 'decimal:4',
            'expiry_confidence' => 'decimal:4',
        ];
    }

    protected static function booted(): void
    {
        // Absent, on every path, for a reader without the key; and a record of each one who has it.
        static::addGlobalScope(new PrivilegeScope);
        static::retrieved(static fn (self $document) => app(DocumentPrivilege::class)->read($document));

        static::creating(static function (self $document): void {
            $source = $document->supersedes_id ?? $document->redacted_from_id;

            if ($source !== null) {
                $document->forceFill(DocumentPrivilege::inherited((int) $source));
            }
        });

        /*
         * R22.9: the original is immutable, and so is which original this is. A document whose
         * bytes were swapped under it is a forgery with an audit trail that says otherwise, and
         * the cheapest place to make that impossible is here, where every write passes.
         */
        static::updating(function (self $document): void {
            if ($document->isDirty('ai_attachment_id') && $document->getOriginal('ai_attachment_id') !== null) {
                throw new RuntimeException(
                    'A legal document\'s original cannot be repointed. Record a new version instead.',
                );
            }
        });

        /*
         * R22.17: a hold refuses the delete, loudly. Returning false would cancel the delete
         * silently and let a caller report having pruned a document it did not touch.
         */
        static::deleting(function (self $document): void {
            if ($document->legal_hold === true) {
                throw new RuntimeException('This document is under a legal hold and cannot be deleted.');
            }
        });
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function privilegedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'privileged_by')->withTrashed();
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class, 'jurisdiction_id');
    }

    public function authority(): BelongsTo
    {
        return $this->belongsTo(LegalAuthority::class, 'authority_id');
    }

    /** The bytes. Nullable: retention may have taken them, and the account of them stays. */
    public function attachment(): BelongsTo
    {
        return $this->belongsTo(AiAttachment::class, 'ai_attachment_id');
    }

    public function supersedes(): BelongsTo
    {
        return $this->belongsTo(self::class, 'supersedes_id');
    }

    public function supersededBy(): BelongsTo
    {
        return $this->belongsTo(self::class, 'superseded_by_id');
    }

    /** The version of the paper this one was made from by taking passages out of it. */
    public function redactedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'redacted_from_id');
    }

    public function redactedCopies(): HasMany
    {
        return $this->hasMany(self::class, 'redacted_from_id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    public function expiryVerifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'expiry_verified_by')->withTrashed();
    }

    /** Every reading of it, the latest first. */
    public function extractions(): HasMany
    {
        return $this->hasMany(LegalDocumentExtraction::class, 'legal_document_id')->orderByDesc('version');
    }

    /** The version of a drafted contract this is the paper of. */
    public function draftedAs(): HasOne
    {
        return $this->hasOne(LegalContractTextVersion::class, 'legal_document_id');
    }

    /** The reading everything shown about it rests on. */
    public function latestExtraction(): HasOne
    {
        return $this->hasOne(LegalDocumentExtraction::class, 'legal_document_id')->ofMany('version', 'max');
    }

    /** What was read off it, proposed or confirmed, leaving out what was replaced. */
    public function values(): HasMany
    {
        return $this->hasMany(LegalEntityFact::class, 'legal_document_id')->whereNull('superseded_by_id');
    }

    public function findings(): HasMany
    {
        return $this->hasMany(LegalDocumentFinding::class, 'legal_document_id');
    }

    public function links(): HasMany
    {
        return $this->hasMany(LegalDocumentLink::class, 'legal_document_id');
    }

    public function holder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'legal_hold_by')->withTrashed();
    }

    /** Correspondence threads that cite this document as their letter or as a receipt. */
    public function correspondence(): HasMany
    {
        return $this->hasMany(LegalCorrespondence::class, 'legal_document_id');
    }

    /** The version a filing made today would cite. */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->where('state', self::ACTIVE);
    }

    public function scopeOfCategory(Builder $query, string $category): Builder
    {
        return $query->where('classification', $category);
    }

    /**
     * Documents whose expiry an engine may read — R22.8.
     *
     * The asymmetry is deliberate, exactly as it is on `LegalEntityFact`: the default excludes
     * proposals, and a caller that wants to *show* one — the review queue does — asks for it by
     * name. A default that included them would put a model's reading of a blurred scan into a
     * statutory deadline, which is the requirement's own example of what must not happen.
     */
    public function scopeWithAuthoritativeExpiry(Builder $query): Builder
    {
        return $query->whereIn('expiry_provenance', self::AUTHORITATIVE);
    }

    /** True when the expiry date on this row may drive a deadline or a filing. R22.8. */
    public function expiryIsAuthoritative(): bool
    {
        return $this->expires_on !== null
            && in_array((string) $this->expiry_provenance, self::AUTHORITATIVE, true);
    }

    /**
     * Whether whoever may open these companies still has this paper. Its file arrived under particular
     * ones, and who loses one of them has lost the paper, whatever they still hold of the entity
     * ({@see AiAttachment::stillReadableBy()}). One that has no file goes by its entity alone.
     *
     * @param  list<int>  $companies
     */
    public function stillReachedBy(array $companies): bool
    {
        if ($this->ai_attachment_id === null) {
            return true;
        }

        // Asked for by itself where nobody brought it along, and not kept: whoever reads the paper
        // next may want more of its file than this needs.
        $file = $this->relationLoaded('attachment')
            ? $this->attachment
            : AiAttachment::query()->whereKey($this->ai_attachment_id)->first(['id', 'company_ids', 'legal_entity_id']);

        return $file === null || $file->stillReadableBy($companies);
    }

    /**
     * The same, asked of the database.
     *
     * @param  list<int>  $companies
     */
    public function scopeStillReachedWith(Builder $query, array $companies): Builder
    {
        return $query->where(static fn (Builder $either): Builder => $either
            ->whereNull($query->qualifyColumn('ai_attachment_id'))
            ->orWhereHas('attachment', static fn (Builder $file): Builder => $file->stillReadableWith($companies)));
    }

    /**
     * Whether its words may name a counterparty, an owner or an account. See `DocumentDisclosure`.
     *
     * The kinds that do, and every document whose kind nobody has settled. One filed as unclassified
     * may be a shareholder register, and one a classifier filed as a licence may be a contract that
     * mentions one. Until a person says what it is the safe reading is that it names somebody.
     */
    public function namesAParty(): bool
    {
        return DocumentCategory::namesAParty((string) $this->classification)
            || (string) $this->classification === DocumentCategory::UNCLASSIFIED
            || $this->classifiedByMachine();
    }

    /** Whether it is about a tax: a certificate of one, or the paper of a letter that assesses one. */
    public function isAboutTax(): bool
    {
        return (string) $this->classification === DocumentCategory::TAX_CERTIFICATE
            || once(fn (): bool => LegalCorrespondence::query()
                ->where('legal_document_id', $this->id)
                ->where('classification', CorrespondenceVocabulary::TAX_ASSESSMENT)
                ->exists());
    }

    /** A classifier chose the kind and no person has confirmed it. */
    public function classifiedByMachine(): bool
    {
        return $this->classification_method !== null;
    }

    /** Its kind is a suggestion, and the file it was read from is still here to check it against. */
    public function kindAwaitsAPerson(): bool
    {
        return $this->classifiedByMachine() && $this->bytes_discarded_at === null;
    }

    /**
     * Whether it may go out with a letter: in use, with its file here, and not privileged.
     *
     * An authority that is sent a privileged paper has been given the privilege with it. Somebody lifts
     * the marker first and says why, and until then the letter is the same letter for every reader.
     */
    public function mayLeaveWithALetter(): bool
    {
        return ! $this->bytesAreGone() && $this->state !== self::RETIRED && $this->privileged_at === null && ! $this->isADraft();
    }

    /** Whether it is the paper of a draft, the newest or one a later version took the place of. */
    public function isADraft(): bool
    {
        return $this->state === self::DRAFT || $this->draftedAs()->exists();
    }

    /** The bytes are gone — retention took them — but the account of them is still here. */
    public function bytesAreGone(): bool
    {
        return $this->bytes_discarded_at !== null
            || $this->ai_attachment_id === null
            || ($this->attachment?->path ?? null) === null;
    }
}
