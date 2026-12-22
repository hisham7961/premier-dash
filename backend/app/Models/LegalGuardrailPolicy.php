<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\GuardrailScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Which operations a guardrail is about: whose, where, what and over what.
 *
 * What it does about them is on its versions ({@see LegalGuardrailPolicyVersion}), because that is
 * the half that changes. The selectors here never do: a policy about something else is another
 * policy.
 */
#[ScopedBy([GuardrailScope::class])]
class LegalGuardrailPolicy extends Model
{
    public const SCOPE_GROUP = 'global';

    public const SCOPE_COMPANY = 'company';

    public const SCOPE_LEGAL_ENTITY = 'legal_entity';

    /** @var list<string> Widest first. */
    public const SCOPE_KINDS = [self::SCOPE_GROUP, self::SCOPE_LEGAL_ENTITY, self::SCOPE_COMPANY];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'company_id' => 'integer',
            'legal_entity_id' => 'integer',
            'jurisdiction_id' => 'integer',
            'legal_rule_version_id' => 'integer',
            'created_by' => 'integer',
        ];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(LegalGuardrailPolicyVersion::class)->orderByDesc('version_number');
    }

    public function live(): HasOne
    {
        return $this->hasOne(LegalGuardrailPolicyVersion::class)
            ->where('state', LegalGuardrailPolicyVersion::LIVE);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function ruleVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'legal_rule_version_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
