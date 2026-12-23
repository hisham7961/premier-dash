<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * V4 §5's canonical legal entity: what exists in law, or is planned to.
 *
 * Not a company. `Company` mirrors `res.company` and is keyed by the Odoo database it came from;
 * this is written by a person, synced by nothing, and may be linked to zero, one or several
 * companies. The migration's docblock carries the reasoning for the separation at length.
 *
 * ## Scoped on its own primary key
 *
 * Every other legal model is scoped on `legal_entity_id`. This one is the entity, so
 * `legalEntityScopeColumn()` returns `id` — the one override of that method in the codebase, and
 * the reason the method exists rather than the column being a constant in the scope.
 *
 * ## kind: registered or planned
 *
 * A planned entity is not an incomplete registered one. §5 asks for "Planned Company records
 * (without requiring Odoo)" so that §19's expansion advisor and §20's simulator can reason about an
 * entity before it is formed. The database refuses it a registration number
 * (`legal_entities_planned_is_unregistered`), because §5 forbids dummy identifiers and a planned
 * row carrying a real-looking number is one.
 *
 * It must also never be counted as subject to anything. A planned entity has no obligations — the
 * law does not apply to a company that does not exist — so `registered()` is the scope every
 * compliance figure reads, and the Control Tower reports planned entities in a section of their
 * own rather than in the denominator of a compliance score.
 */
class LegalEntity extends Model
{
    use HasFactory;
    use LegalEntityScoped;

    public const KIND_REGISTERED = 'registered';

    public const KIND_PLANNED = 'planned';

    public const KINDS = [self::KIND_REGISTERED, self::KIND_PLANNED];

    /** §18's lifecycle. Dissolution is recorded; a row is never deleted to represent it. */
    public const STATUSES = ['draft', 'active', 'dormant', 'suspended', 'liquidating', 'dissolved'];

    /** Still a going concern: neither dissolved nor a draft nobody finished entering. */
    public const LIVE = ['active', 'dormant', 'suspended', 'liquidating'];

    protected $table = 'legal_entities';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'formation_date' => 'date',
            'dissolution_date' => 'date',
        ];
    }

    /** The entity is scoped on its own id, not on a `legal_entity_id` column it does not have. */
    public function legalEntityScopeColumn(): string
    {
        return 'id';
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class, 'jurisdiction_id');
    }

    public function companyLinks(): HasMany
    {
        return $this->hasMany(LegalEntityCompany::class, 'legal_entity_id');
    }

    public function facts(): HasMany
    {
        return $this->hasMany(LegalEntityFact::class, 'legal_entity_id');
    }

    public function establishments(): HasMany
    {
        return $this->hasMany(LegalEntityEstablishment::class, 'legal_entity_id');
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(LegalEntityRegistration::class, 'legal_entity_id');
    }

    public function accessGrants(): HasMany
    {
        return $this->hasMany(UserLegalEntityAccess::class, 'legal_entity_id');
    }

    /**
     * Entities the law actually applies to.
     *
     * Every compliance count, score and denominator reads this. A planned entity in a compliance
     * total would report an obligation nobody has for a company nobody has formed.
     */
    public function scopeRegistered(Builder $query): Builder
    {
        return $query->where('kind', self::KIND_REGISTERED);
    }

    /** Those whose books are their own: nobody has confirmed a company on Odoo as theirs. */
    public function scopeWithoutAnOdooCompany(Builder $query): Builder
    {
        return $query->whereDoesntHave('companyLinks', static fn (Builder $link) => $link->where('link_state', LegalEntityCompany::VERIFIED));
    }

    public function scopePlanned(Builder $query): Builder
    {
        return $query->where('kind', self::KIND_PLANNED);
    }

    /** By the name of its legal form, however it was capitalised when it was written down. */
    public function scopeOfForm(Builder $query, string $form): Builder
    {
        return $query->whereRaw('lower(entity_form) = ?', [mb_strtolower(trim($form))]);
    }

    /** Still a going concern: not dissolved, not a draft nobody finished entering. */
    public function scopeLive(Builder $query): Builder
    {
        return $query->whereIn('status', self::LIVE);
    }

    /** What the two scopes above ask of a query, asked of one row. */
    public function isRegisteredAndLive(): bool
    {
        return $this->kind === self::KIND_REGISTERED && in_array($this->status, self::LIVE, true);
    }

    public function isPlanned(): bool
    {
        return $this->kind === self::KIND_PLANNED;
    }

    /** What the UI shows: the short name if the owner set one, otherwise the legal name. */
    public function displayName(string $locale = 'en'): string
    {
        if ($locale === 'ar' && $this->name_ar) {
            return (string) $this->name_ar;
        }

        return (string) ($this->short_name ?: $this->name);
    }

    /**
     * The companies this entity is verified-linked to, as ids.
     *
     * Verified only. A proposed link is a claim awaiting a person, and reading evidence through one
     * would let §7's AI widen what a legal record draws on by writing a row.
     *
     * @return list<int>
     */
    public function linkedCompanyIds(): array
    {
        return $this->companyLinks()
            ->where('link_state', LegalEntityCompany::VERIFIED)
            ->pluck('company_id')
            ->map(intval(...))
            ->all();
    }
}
