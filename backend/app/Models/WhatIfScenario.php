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
 * One about a legal entity does say whose it is, and so does one of a model of the business, which names
 * every company its figures are of: {@see LegalScenarioScope} holds every query to both.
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
            // The other half V7 adds: one of the models of the business, kept as it was tried.
            'model_version' => 'integer',
            'companies' => 'array',
            'needs' => 'array',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'ground_from' => 'immutable_date',
            'ground_to' => 'immutable_date',
            'ground' => 'array',
            'assumed' => 'array',
            'result' => 'array',
            'came' => 'array',
            'came_at' => 'immutable_datetime',
        ];
    }

    /** Whether this row carries a §20 legal supposition as well as a financial one. */
    public function isALegalScenario(): bool
    {
        return $this->legal_scenario_type !== null;
    }

    /** Whether this is a question about the business, answered by one of its models and never changed again. */
    public function isOfAModel(): bool
    {
        return $this->model !== null;
    }

    /** The one it goes on from, or null where that is gone or out of this reader's reach. */
    public function follows(): BelongsTo
    {
        return $this->belongsTo(self::class, 'follows_id');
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
