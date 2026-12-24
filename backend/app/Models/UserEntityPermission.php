<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Access\EntityAuthorityDesk;
use App\Domain\Access\StandingGrant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One permission, given to one person for the books of one legal entity, between two moments.
 *
 * {@see UserCompanyPermission} is the same for a company on Odoo. Books kept here have no such company
 * behind them. {@see EntityAuthorityDesk} is the only way to write one, behind a password.
 */
class UserEntityPermission extends Model
{
    public const TABLE = 'user_entity_permissions';

    protected $table = self::TABLE;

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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function permission(): BelongsTo
    {
        return $this->belongsTo(Permission::class);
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
