<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Scopes\PrivilegeScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * What a passage of a contract promises, in numbers. The contract, its versions and its words stay where they are kept;
 * this points at one passage of one reading of one version. It counts for nothing until somebody who wrote none of it
 * verified it, and from then on it is replaced or ended and never written again, which a trigger holds.
 */
class EnterpriseTerm extends Model
{
    use LegalEntityScoped;

    public const EXCLUSIVE = 'exclusive';

    public const PRICE_LIST = 'price_list';

    public const REBATE = 'rebate';

    public const LEAST = 'least_quantity';

    public const COMMISSION = 'commission';

    public const BONUS = 'bonus';

    public const PAYMENT = 'payment';

    public const DELIVERY = 'delivery';

    public const SERVICE = 'service_level';

    public const CREDIT = 'credit';

    public const FEE = 'fee';

    public const KINDS = [self::EXCLUSIVE, self::PRICE_LIST, self::REBATE, self::LEAST, self::COMMISSION, self::BONUS, self::PAYMENT, self::DELIVERY, self::SERVICE, self::CREDIT, self::FEE];

    /** What follows from how much was bought. */
    public const COUNTED = [self::REBATE, self::BONUS, self::LEAST];

    public const DRAFT = 'draft';

    public const DROPPED = 'dropped';

    public const VERIFIED = 'verified';

    public const REPLACED = 'replaced';

    public const ENDED = 'ended';

    public const STATES = [self::DRAFT, self::DROPPED, self::VERIFIED, self::REPLACED, self::ENDED];

    /** Those that were verified once. Each speaks for its own days, also after it was replaced. */
    public const SPEAK = [self::VERIFIED, self::REPLACED, self::ENDED];

    public const BY_RULES = 'rules';

    public const BY_MODEL = 'model';

    public const BY_PERSON = 'person';

    public const THEY = 'they';

    public const WE = 'we';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return [
            'legal_entity_id' => 'integer', 'legal_document_id' => 'integer', 'legal_document_extraction_id' => 'integer', 'passage_at' => 'integer', 'passage_long' => 'integer', 'cited_line' => 'integer', 'cited_page' => 'integer', 'fabric_entity_id' => 'integer', 'connect_source_id' => 'integer', 'body' => 'array', 'writers' => 'array',
            'holds_from' => 'immutable_date', 'holds_to' => 'immutable_date', 'notice_days' => 'integer', 'claim_days' => 'integer', 'lock_version' => 'integer', 'replaces_id' => 'integer', 'approval_id' => 'integer',
            'read_at' => 'immutable_datetime', 'changed_at' => 'immutable_datetime', 'verified_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    /** @return BelongsTo<LegalDocument, $this> also a privileged one: who may read it is asked by whoever shows it */
    public function paper(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id')->withoutGlobalScope(PrivilegeScope::class);
    }

    /** @return BelongsTo<LegalDocumentExtraction, $this> */
    public function reading(): BelongsTo
    {
        return $this->belongsTo(LegalDocumentExtraction::class, 'legal_document_extraction_id');
    }

    /** @return BelongsTo<FabricEntity, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(FabricEntity::class, 'fabric_entity_id');
    }

    /** @return BelongsTo<ConnectSource, $this> */
    public function connectSource(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class, 'connect_source_id');
    }

    /** @return BelongsTo<EnterpriseTerm, $this> */
    public function replaces(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaces_id');
    }

    /** @return HasMany<EnterpriseTermPrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(EnterpriseTermPrice::class)->orderBy('line');
    }

    /** @return HasMany<EnterpriseTermCredit, $this> those that stand */
    public function credits(): HasMany
    {
        return $this->hasMany(EnterpriseTermCredit::class)->whereNull('taken_back_at')->orderBy('on_day')->orderBy('id');
    }

    /** @return BelongsTo<Approval, $this> */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'approval_id');
    }

    /** @return BelongsTo<User, $this> */
    public function readBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'read_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by')->withTrashed();
    }

    /**
     * @param  Builder<EnterpriseTerm>  $query
     * @return Builder<EnterpriseTerm>
     */
    public function scopeSpeaks(Builder $query): Builder
    {
        return $query->whereIn('state', self::SPEAK);
    }

    public function isDraft(): bool
    {
        return $this->state === self::DRAFT;
    }

    /** Whether it is about what is bought. The rest is about what is sold and about services, and stands with selling. */
    public function isOfSupply(): bool
    {
        return $this->connect_source_id === null && ! in_array($this->kind, [self::EXCLUSIVE, self::COMMISSION, self::FEE, self::SERVICE], true);
    }

    /** Who it was agreed with, as whoever may read the contract knows them. */
    public function agreedWith(): string
    {
        return (string) ($this->supplier?->name ?? $this->connectSource?->name ?? $this->partner ?? '-');
    }
}
