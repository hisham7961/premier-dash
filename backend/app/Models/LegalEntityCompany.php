<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Access\LegalEntityContext;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * V4 §5's "explicit verified linking/unlinking with audit history": the claim that one Odoo company
 * and one legal entity are the same legal person.
 *
 * ## A history, not a current state
 *
 * An unlink sets `link_state` and leaves the row. A re-link inserts a new one. So the table reads
 * as what happened, and "the current link" is derived — which is what the partial unique index
 * `legal_entity_companies_one_live_per_company` makes safe: one company has at most one live link,
 * enforced by Postgres rather than by whichever writer happens to be running. That index is §5's
 * "Do not duplicate a real company" in the database.
 *
 * The reverse is deliberately unconstrained. One legal entity may hold several companies — §5's
 * "multiple-source companies", the same legal person mirrored in two Odoo accounts or appearing as
 * two `res.company` rows in one. That is the case `companies` cannot express at all, and the reason
 * this table exists.
 *
 * ## Verification is what grants anything
 *
 * {@see LegalEntityContext} derives access through `verified` links only. A
 * proposal grants nothing, which matters because §7 lets the AI propose one: a model writing a row
 * must not be able to widen a person's scope. `verified_by` is a user id and the AI does not have
 * one, and `legal_entity_companies_verified_is_attributed` refuses a verified row with nobody's
 * name on it.
 */
class LegalEntityCompany extends Model
{
    use HasFactory;
    use LegalEntityScoped;

    public const PROPOSED = 'proposed';

    public const VERIFIED = 'verified';

    public const REJECTED = 'rejected';

    public const UNLINKED = 'unlinked';

    public const STATES = [self::PROPOSED, self::VERIFIED, self::REJECTED, self::UNLINKED];

    /** The states the unique index treats as occupying the company. */
    public const LIVE = [self::PROPOSED, self::VERIFIED];

    protected $table = 'legal_entity_companies';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'proposed_at' => 'datetime',
            'verified_at' => 'datetime',
            'unlinked_at' => 'datetime',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(OdooConnection::class, 'odoo_connection_id');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by')->withTrashed();
    }

    public function scopeVerified(Builder $query): Builder
    {
        return $query->where('link_state', self::VERIFIED);
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->whereIn('link_state', self::LIVE);
    }

    public function isVerified(): bool
    {
        return $this->link_state === self::VERIFIED;
    }
}
