<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** Up to when what came in for a company was tied and compared. */
final class FabricTieLook extends Model
{
    use LegalEntityScoped;

    public $incrementing = false;

    public $timestamps = false;

    protected $primaryKey = 'legal_entity_id';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['seen_until' => 'immutable_datetime', 'looked_at' => 'immutable_datetime'];
    }
}
