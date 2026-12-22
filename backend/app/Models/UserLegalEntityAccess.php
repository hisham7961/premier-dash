<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Access\LegalEntityAccessDesk;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\StandingGrant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Grants one user access to one legal entity directly. The owner bypasses this table.
 *
 * Needed for what no company grant can reach: a standalone legal entity, a planned one, and somebody
 * from outside the business who is to read one file. Access to an Odoo-linked entity is derived from
 * `user_company_access` by {@see LegalEntityContext}, so there is one grant to audit and revoking the
 * company grant revokes the legal access in the same act.
 *
 * One row is one decision. It is kept after it runs out or is taken back, so a row here is not
 * access: {@see StandingGrant} says which of them count now, and everything that lets somebody in
 * asks it.
 *
 * With a discipline on it the row is an engagement: somebody whose account is an outside adviser's,
 * and who opens with it the pages and the categories named here and nothing else. That is one row
 * and not two, so ending the access ends the engagement whichever page it is done on.
 *
 * **Not legal-entity-scoped**, for the same reason `UserCompanyAccess` is not company-scoped: the
 * table decides who reaches what, so scoping it by the answer it produces would make the first
 * grant unissuable. {@see LegalEntityAccessDesk} is the only way to write one, behind a password.
 */
class UserLegalEntityAccess extends Model
{
    use HasFactory;

    /** Somebody who works here. */
    public const COLLEAGUE = 'colleague';

    /** An accountant, a lawyer, a bank: outside the business, for a purpose and until a date. */
    public const ADVISOR = 'advisor';

    public const KINDS = [self::COLLEAGUE, self::ADVISOR];

    protected $table = 'user_legal_entity_access';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'revoked_at' => 'datetime',
            'areas' => 'array',
            'opens_accounting' => 'boolean',
            'opens_payroll' => 'boolean',
            'opens_owners' => 'boolean',
            'opens_privileged' => 'boolean',
            'may_take_copies' => 'boolean',
        ];
    }

    /** Whether it says for what somebody from outside was engaged, and what that opens. */
    public function isAnEngagement(): bool
    {
        return $this->kind === self::ADVISOR && $this->discipline !== null;
    }

    /** Whether it lets its holder in at this moment. The same rule as {@see StandingGrant}. */
    public function stands(): bool
    {
        return $this->revoked_at === null
            && ($this->starts_at === null || ! $this->starts_at->isFuture())
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function grantedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by')->withTrashed();
    }

    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by')->withTrashed();
    }
}
