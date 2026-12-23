<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Documents\Contracts\ContractVocabulary;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\MadeByTheOfficer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * The words of a contract in work: a template the business drafts from, or one draft.
 *
 * What it says is in its versions. Nothing here sends or signs anything, and there is no state for it.
 */
class LegalContractText extends Model
{
    use LegalEntityScoped;
    use MadeByTheOfficer;

    private const OFFICER_KIND = 'contract_text';

    protected $table = 'legal_contract_texts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ended_at' => 'datetime'];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function versions(): HasMany
    {
        return $this->hasMany(LegalContractTextVersion::class);
    }

    public function latestVersion(): HasOne
    {
        return $this->hasOne(LegalContractTextVersion::class)->ofMany('version', 'max');
    }

    /** The newest version somebody approved, which is not always the newest there is. */
    public function approvedVersion(): HasOne
    {
        return $this->hasOne(LegalContractTextVersion::class)
            ->ofMany(['version' => 'max'], static fn (Builder $versions): Builder => $versions->whereNotNull('approval_id'));
    }

    /** The last request that was made about it. */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class);
    }

    /** What a draft was made from. */
    public function templateVersion(): BelongsTo
    {
        return $this->belongsTo(LegalContractTextVersion::class, 'template_version_id');
    }

    /** The entry of the contract it is for. */
    public function record(): BelongsTo
    {
        return $this->belongsTo(ComplianceRecord::class, 'compliance_record_id');
    }

    /** The contract as it was signed, once that is on file. */
    public function signedPaper(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'signed_document_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    public function ender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ended_by')->withTrashed();
    }

    /** @param  Builder<LegalContractText>  $query */
    public function scopeTemplates(Builder $query): Builder
    {
        return $query->where('kind', ContractVocabulary::TEMPLATE);
    }

    /** @param  Builder<LegalContractText>  $query */
    public function scopeDrafts(Builder $query): Builder
    {
        return $query->where('kind', ContractVocabulary::DRAFT);
    }

    /** @param  Builder<LegalContractText>  $query */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('ended_at');
    }

    public function isTemplate(): bool
    {
        return $this->kind === ContractVocabulary::TEMPLATE;
    }

    public function isDraft(): bool
    {
        return $this->kind === ContractVocabulary::DRAFT;
    }
}
