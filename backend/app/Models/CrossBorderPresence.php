<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Rules\RecordAttribute;
use App\Models\Concerns\DatedStatement;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a business has on the ground in a country it is not from: premises, people, days, an agent.
 *
 * A record of circumstances. Whether they amount to a permanent establishment is a legal opinion,
 * and nothing here holds one.
 */
class CrossBorderPresence extends Model
{
    use DatedStatement;
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'has_premises' => 'boolean',
            'agent_concludes_contracts' => 'boolean',
            'personnel_count' => 'integer',
            'days_present' => 'integer',
        ];
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class, 'jurisdiction_id');
    }

    public function establishment(): BelongsTo
    {
        return $this->belongsTo(LegalEntityEstablishment::class, 'legal_entity_establishment_id');
    }

    /** @return array<string, mixed> as a rule may ask about it, keyed by `RecordAttribute` */
    public function attributesForRules(): array
    {
        return [
            RecordAttribute::PRESENCE_KIND => $this->kind,
            RecordAttribute::HAS_PREMISES => $this->has_premises,
            RecordAttribute::PERSONNEL_COUNT => $this->personnel_count,
            RecordAttribute::DAYS_PRESENT => $this->days_present,
            RecordAttribute::AGENT_CONCLUDES_CONTRACTS => $this->agent_concludes_contracts,
        ];
    }
}
