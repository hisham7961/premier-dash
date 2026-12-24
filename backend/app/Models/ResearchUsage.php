<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/** How much of one unit the research of a company took on a day, in one run. Written by `Research\Limits\Consumption`. */
final class ResearchUsage extends Model
{
    use LegalEntityScoped;

    protected $table = 'research_usage';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['day' => 'immutable_date', 'amount' => 'integer'];
    }
}
