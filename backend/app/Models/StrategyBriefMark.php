<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;

/** That one person has seen a brief, and whether they took it on. */
class StrategyBriefMark extends Model
{
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['seen_at' => 'immutable_datetime', 'acknowledged_at' => 'immutable_datetime'];
    }
}
