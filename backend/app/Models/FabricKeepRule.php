<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How long a company keeps what a dataset told, in a version of its own. The last one holds.
 *
 * @property ?int $days empty for as long as anybody can say
 */
class FabricKeepRule extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['legal_entity_id' => 'integer', 'version' => 'integer', 'days' => 'integer', 'set_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function setBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'set_by')->withTrashed();
    }
}
