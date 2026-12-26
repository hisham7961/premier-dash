<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** What the digests of one company's persons are made with. It is sealed, and outlives a change of the platform's own key. */
class FabricPersonKey extends Model
{
    use LegalEntityScoped;

    protected $guarded = ['id'];

    protected $hidden = ['secret'];

    protected function casts(): array
    {
        return ['legal_entity_id' => 'integer', 'secret' => 'encrypted'];
    }
}
