<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something already settled under one version of a rule, for dates another version now governs.
 *
 * What was settled is left exactly as it was. This row is the question it raises: does it have to be
 * corrected with the authority, or does it stand? A person answers.
 */
class LegalRestatement extends Model
{
    use LegalEntityScoped;

    public const OBLIGATION = 'legal_obligation';

    public const AUDIT_PERIOD = 'legal_audit_period';

    public const OPEN = 'open';

    public const LEFT_AS_IT_WAS = 'left_as_it_was';

    public const TO_BE_CORRECTED = 'to_be_corrected';

    public const ANSWERS = [self::LEFT_AS_IT_WAS, self::TO_BE_CORRECTED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['noticed_at' => 'immutable_datetime', 'reviewed_at' => 'immutable_datetime'];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function wasUnder(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'was_under_version_id');
    }

    public function nowUnder(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'now_under_version_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by')->withTrashed();
    }
}
