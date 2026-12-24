<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;

/**
 * One look for new opportunities, and what each question of it came to. What a question rests on differs, so
 * each says what its reader has to hold and the row itself needs nothing.
 */
class StrategyOpportunityLook extends Model
{
    use LegalEntityScoped;

    public const RUNNING = 'running';

    public const DONE = 'done';

    public const PARTLY = 'partly';

    protected $attributes = ['checks' => '[]', 'parts' => 0];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['checks' => 'array', 'started_at' => 'immutable_datetime', 'done_at' => 'immutable_datetime'];
    }
}
