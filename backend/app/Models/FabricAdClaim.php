<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\APartOfAFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** What a platform says an ad brought. A signal and never a sale. */
class FabricAdClaim extends Model
{
    use APartOfAFact;
    use LegalEntityScoped;

    protected $table = 'fabric_ad_claims';
}
