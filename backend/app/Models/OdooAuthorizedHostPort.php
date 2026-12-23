<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One port that may be reached on one authorised host, and who said so.
 *
 * It opens nothing by itself: the host it belongs to has to be authorised as well, and the ports the server
 * allows for every host are not in here.
 */
final class OdooAuthorizedHostPort extends Model
{
    protected $table = 'odoo_authorized_host_ports';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'port' => 'integer',
            'authorized_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function host(): BelongsTo
    {
        return $this->belongsTo(OdooAuthorizedHost::class, 'odoo_authorized_host_id');
    }

    public function authorizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by')->withTrashed();
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by')->withTrashed();
    }

    /** Ports nobody has withdrawn. */
    public function scopeLive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at');
    }

    public function isLive(): bool
    {
        return $this->revoked_at === null;
    }
}
