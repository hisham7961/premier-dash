<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One run of a legal scenario: the question, the rule versions and the figures it was answered from.
 *
 * Readable by the person who ran it and by nobody else. Sharing a scenario shares the question; a
 * run holds figures, and they are the ones its runner was allowed to see on the day.
 */
class WhatIfScenarioRun extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'question' => 'array',
            'rules' => 'array',
            'readings' => 'array',
            'grants' => 'array',
            'times' => 'integer',
            'first_ran_at' => 'immutable_datetime',
            'last_ran_at' => 'immutable_datetime',
        ];
    }

    public function scenario(): BelongsTo
    {
        return $this->belongsTo(WhatIfScenario::class, 'what_if_scenario_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function belongsToRunner(User $reader): bool
    {
        return (int) $this->user_id === (int) $reader->id;
    }
}
