<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One model at one provider.
 *
 * Three facts about it are kept apart on purpose, because the brief forbids collapsing them:
 * the gateway **lists** it, a **connection** to it has been checked, and a real
 * **generation** has come back from it. `listed_at` is a catalogue entry and is not evidence
 * of anything — *"do not claim a model is verified simply because it appears in a provider
 * catalog."*
 *
 * Capabilities and prices are nullable and null means **unknown**. `costKnown()` exists so a
 * budget can tell "this costs nothing" from "nobody has recorded what this costs", which are
 * very different things to charge against a reservation.
 */
class AiModel extends Model
{
    use HasFactory;

    /**
     * What a model can be asked to do. Each is nullable in the table, and null means nobody
     * has established it — which `capabilityKnown()` keeps distinct from false.
     */
    public const CAPABILITIES = [
        'supports_tools',
        'supports_vision',
        'supports_json',
        'supports_transcription',
        'supports_web_search',
    ];

    protected $guarded = ['id'];

    /** The table's own defaults, so a just-created row does not answer null to any of them. */
    protected $attributes = [
        'probe_ok' => false,
        'generation_ok' => false,
        'is_enabled' => false,
    ];

    protected function casts(): array
    {
        return [
            'supports_tools' => 'boolean',
            'supports_vision' => 'boolean',
            'supports_json' => 'boolean',
            'supports_transcription' => 'boolean',
            'supports_web_search' => 'boolean',
            'probe_ok' => 'boolean',
            'generation_ok' => 'boolean',
            'is_enabled' => 'boolean',
            'listed_at' => 'datetime',
            'probe_at' => 'datetime',
            'generation_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<AiProvider, $this> */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(AiProvider::class, 'ai_provider_id');
    }

    /** @return BelongsTo<User, $this> */
    public function authoriser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'generation_authorised_by')->withTrashed();
    }

    /**
     * Has a real answer ever come back from this model?
     *
     * Not "is it in the catalogue", and not "did the gateway say hello". The only state that
     * justifies calling a model verified.
     */
    public function generationVerified(): bool
    {
        return $this->generation_ok && $this->generation_at !== null;
    }

    /** Do we know what a call to this model costs? Zero is known; absent is not. */
    public function costKnown(): bool
    {
        return $this->cost_input_per_million !== null && $this->cost_output_per_million !== null;
    }

    /** Is a capability established, as opposed to merely unconfirmed? */
    public function capabilityKnown(string $capability): bool
    {
        return in_array($capability, self::CAPABILITIES, true) && $this->{$capability} !== null;
    }
}
