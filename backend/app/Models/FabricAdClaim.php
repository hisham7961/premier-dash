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

    /**
     * Which claims a figure is made of. A platform tells the same purchases once for each way it counts them, and its
     * manifest says which way counts. Where nobody said so, only a claim that is told in a single way does.
     */
    public static function counted(string $claim): string
    {
        return "({$claim}.is_counted or ({$claim}.is_counted is null and not exists (select 1 from fabric_ad_claims as other where other.parent_id = {$claim}.parent_id and other.legal_entity_id = {$claim}.legal_entity_id and other.action = {$claim}.action"
            ." and (coalesce(other.\"window\", ''), coalesce(other.model, '')) <> (coalesce({$claim}.\"window\", ''), coalesce({$claim}.model, '')))))";
    }
}
