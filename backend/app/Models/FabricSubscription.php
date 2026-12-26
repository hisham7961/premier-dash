<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\AFact;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** One subscription as the system that bills it told it. */
class FabricSubscription extends Model
{
    use AFact;
    use LegalEntityScoped;

    protected $table = 'fabric_subscriptions';
}
