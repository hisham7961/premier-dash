<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One thing of one company that several sources can tell of: an article, a customer, an order. What every source calls
 * it hangs on it as a link, and nothing of what they say is copied here.
 *
 * Changed through `Fabric\Identity\Things` and the rules of `Matcher` only.
 */
class FabricEntity extends Model
{
    use LegalEntityScoped;

    public const KINDS = ['product', 'customer', 'supplier', 'order', 'campaign', 'project', 'place'];

    public const STANDS = 'stands';

    /** It became part of another one. */
    public const JOINED = 'joined';

    public const STATES = [self::STANDS, self::JOINED];

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::STANDS, 'lock_version' => 1];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return ['lock_version' => 'integer', 'joined_into_id' => 'integer'];
    }

    /** @return BelongsTo<LegalEntity, $this> */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    /** @return HasMany<FabricEntityLink, $this> what hangs on it now */
    public function links(): HasMany
    {
        return $this->hasMany(FabricEntityLink::class)->where('state', FabricEntityLink::LINKED)->whereNull('valid_to')->orderBy('id');
    }
}
