<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A saved supposition. LOCAL only; never written to Odoo.
 *
 * The row holds a question — levers, a period, a currency — and no part of an answer. Every
 * execution re-resolves the companies, the permissions and the figures against the reader running
 * it, so sharing a scenario shares the supposition and never the money it produced for its author.
 *
 * Deliberately a plain `Model` and not `CompanyScoped`: a scenario belongs to the person who wrote
 * it, not to a company, and it carries no company list to scope by. {@see ScenarioLibrary}
 */
class WhatIfScenario extends Model
{
    /** The shape of `definition`, so a later vocabulary change can migrate rather than misread. */
    public const DEFINITION_VERSION = 1;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'definition' => 'array',
            'definition_version' => 'integer',
            'shared' => 'boolean',
            'last_run_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Whether this reader may run it: their own, or one somebody chose to share. */
    public function isVisibleTo(User $user): bool
    {
        return $this->user_id === $user->id || $this->shared;
    }

    /** Only the author may rename, redefine, share or delete it. */
    public function isOwnedBy(User $user): bool
    {
        return $this->user_id === $user->id;
    }
}
