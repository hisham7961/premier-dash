<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An approved exemption standing against an obligation — V4 §15's R15.11.
 *
 * Where one activity's rule requires a filing and another's exempts it, the obligation stays on
 * record and reads `exempt`, with this row naming what let it go. §15 asks for exceptions beside
 * provenance; R15.11 adds that "no code path deletes the obligation row", and the deletion is the
 * thing being ruled out — a row that was never written reproduces nothing, and a reader asking "do
 * we file a VAT return?" gets silence instead of "no, and here is the article that says so".
 *
 * ## A partial exemption leaves the duty where it is
 *
 * `is_full` is the whole of it. An exemption that lowers a rate still leaves a return to file, and
 * is recorded here because a reader should know it exists — but nothing anywhere lets `false`
 * suppress an obligation. Only a full exemption moves the applicability to `exempt`, and the
 * trigger `legal_obligations_exempt_rests_on_an_exception` refuses that word without one of these
 * behind it.
 *
 * `legal_entity_id` is denormalised so `LegalEntityScope` reaches this table directly, and the
 * two-column foreign key onto `legal_obligations (id, legal_entity_id)` is what makes that safe.
 */
class LegalObligationException extends Model
{
    use LegalEntityScoped;

    /** An exempting rule that reads no activity fact records its line under this, not under null. */
    public const NO_ACTIVITY = '';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'is_full' => 'boolean',
            'effective_from' => 'date',
            'effective_to' => 'date',
            'determined_at' => 'datetime',
        ];
    }

    public function obligation(): BelongsTo
    {
        return $this->belongsTo(LegalObligation::class, 'legal_obligation_id');
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(LegalRule::class, 'legal_rule_id');
    }

    public function ruleVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'legal_rule_version_id');
    }

    /** Whether this exemption was in force on a date — the legal clock, not the system one. */
    public function coversDate(string $date): bool
    {
        if ($this->effective_from?->toDateString() > $date) {
            return false;
        }

        return $this->effective_to === null || $this->effective_to->toDateString() >= $date;
    }
}
