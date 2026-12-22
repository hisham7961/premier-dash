<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A record that one host is permitted for one Odoo account — V3 §12.
 *
 * Not a permission in itself: `HostGuard` decides what this server may reach at all, from the
 * configured allowlist and the resolved address, and this row is checked afterwards. It can
 * refuse a host the guard would have allowed; it can never allow one the guard refused.
 *
 * @property int $id
 * @property int $odoo_connection_id
 * @property string $host
 * @property string $state
 * @property int|null $approved_by
 * @property CarbonImmutable|null $approved_at
 * @property CarbonImmutable|null $revoked_at
 * @property int|null $revoked_by
 * @property string|null $note
 */
class OdooHostApproval extends Model
{
    /** A person said yes to this host for this account. */
    public const APPROVED = 'approved';

    /**
     * Recorded from an account that predates the approval record.
     *
     * Honoured by the guard, so introducing the record stopped nothing that was running, and
     * reported as what it is so that "nobody has approved this" is visible rather than implied
     * by a null approver on a row that says approved.
     */
    public const GRANDFATHERED = 'grandfathered';

    protected $fillable = [
        'odoo_connection_id',
        'host',
        'state',
        'approved_by',
        'approved_at',
        'revoked_at',
        'revoked_by',
        'note',
    ];

    protected function casts(): array
    {
        return [
            'approved_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(OdooConnection::class, 'odoo_connection_id');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }

    public function isLive(): bool
    {
        return $this->revoked_at === null;
    }

    /** Whether a person, rather than a migration, put this host on the record. */
    public function wasApprovedByAPerson(): bool
    {
        return $this->state === self::APPROVED && $this->approved_by !== null;
    }
}
