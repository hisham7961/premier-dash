<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\LegalScenarioScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * A saved supposition. LOCAL only; never written to Odoo.
 *
 * The row holds a question — levers, a period, a currency — and no part of an answer. Every
 * execution re-resolves the companies, the permissions and the figures against the reader running
 * it, so sharing a scenario shares the supposition and never the money it produced for its author.
 *
 * Deliberately a plain `Model` and not `CompanyScoped`: a scenario belongs to the person who wrote
 * it, not to a company, and it carries no company list to scope by. {@see ScenarioLibrary}
 *
 * One about a legal entity does say whose it is, and {@see LegalScenarioScope} holds every query to
 * that.
 */
class WhatIfScenario extends Model
{
    /** The shape of `definition`, so a later vocabulary change can migrate rather than misread. */
    public const DEFINITION_VERSION = 1;

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        self::addGlobalScope(new LegalScenarioScope);

        // A name is one slot for each author, and it can be held by a scenario about an entity they
        // no longer reach. Without this the database finds out, and answers with a fault.
        self::creating(static function (self $scenario): void {
            $taken = self::query()->withoutGlobalScope(LegalScenarioScope::class)
                ->where('user_id', $scenario->user_id)->where('name', $scenario->name)->exists();

            if ($taken) {
                throw ValidationException::withMessages(['name' => trans('legal.scenario_name_taken')]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'definition' => 'array',
            'definition_version' => 'integer',
            'shared' => 'boolean',
            'last_run_at' => 'datetime',

            // V4 §20's legal half. Null on a V3 finance scenario, which is every row this table
            // held before the simulator: the two are the same record with different parts of it
            // filled in, because R20.1 forbids a second scenario table.
            'legal_definition' => 'array',
            'legal_definition_version' => 'integer',
            'pinned_rule_versions' => 'array',
            'pinned_treaty_versions' => 'array',
        ];
    }

    /** Whether this row carries a §20 legal supposition as well as a financial one. */
    public function isALegalScenario(): bool
    {
        return $this->legal_scenario_type !== null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** The company a legal scenario is about, or null where that is out of this reader's reach. */
    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    /** The decision that made this the plan, where one has. */
    public function planningApproval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'planning_approval_id');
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
