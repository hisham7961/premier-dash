<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyAuthorityDesk;
use App\Domain\Access\StandingGrant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One permission given to one person for one company.
 *
 * One row is one decision and is kept after it ends, so a row here is not authority:
 * {@see StandingGrant} says which of them count now and {@see CompanyAuthority} what they open.
 *
 * Not company-scoped, for the reason the two tables of access are not: it decides what a person may
 * do in a company, and whoever administers it reads it for companies they do not have open.
 * {@see CompanyAuthorityDesk} is the only way to write one, behind a password.
 */
class UserCompanyPermission extends Model
{
    use HasFactory;

    /** Why a grant ended without anybody writing a reason: the company itself was taken from its holder. */
    public const COMPANY_TAKEN_AWAY = 'company_taken_away';

    protected $table = 'user_company_permissions';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'expires_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    /** The same rule as {@see StandingGrant}. */
    public function stands(): bool
    {
        return $this->revoked_at === null
            && ! $this->starts_at->isFuture()
            && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /** Whether it could still open something, now or on a day to come. */
    public function isOpen(): bool
    {
        return $this->revoked_at === null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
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
