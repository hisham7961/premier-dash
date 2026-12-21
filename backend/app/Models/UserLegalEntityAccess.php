<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Access\LegalEntityContext;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Grants one user access to one legal entity directly. The owner bypasses this table.
 *
 * Needed only for the entities no company grant can reach: a standalone legal entity and a planned
 * one. Access to an Odoo-linked entity is derived from `user_company_access` by
 * {@see LegalEntityContext}, so there is one grant to audit and revoking the
 * company grant revokes the legal access in the same act.
 *
 * **Not legal-entity-scoped**, for the same reason `UserCompanyAccess` is not company-scoped: the
 * table decides who reaches what, so scoping it by the answer it produces would make the first
 * grant unissuable. It is reachable only through the administration routes, which carry
 * `legal.manage_entities` and the re-authentication middleware.
 */
class UserLegalEntityAccess extends Model
{
    use HasFactory;

    protected $table = 'user_legal_entity_access';

    protected $guarded = ['id'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }
}
