<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\DatedStatement;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * Where a related party is resident for tax, or whether income paid to it is really its own.
 */
class RelatedPartyFact extends Model
{
    use DatedStatement;
    use LegalEntityScoped;

    protected $guarded = ['id'];

    public function oneStandsFor(): array
    {
        return ['related_party_id', 'kind'];
    }

    protected function casts(): array
    {
        return ['holds' => 'boolean'];
    }
}
