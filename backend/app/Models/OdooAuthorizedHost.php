<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One host this deployment has been authorised to reach, and who authorised it.
 *
 * Not scoped to a company or a connection, and that is deliberate: this answers *may this server
 * open a connection to that host at all*, which is a property of the deployment. Which account
 * may use it is {@see OdooHostApproval}, which is per connection and narrower. Both
 * must say yes.
 */
final class OdooAuthorizedHost extends Model
{
    /** Somebody authorised it on the page. This is the permission itself. */
    public const BY_A_PERSON = 'person';

    /**
     * Carried over from the server's own list, for an account that was already here.
     *
     * A record of where the permission came from and no permission of its own: the server's list still
     * decides, and a host taken out of it there is closed.
     */
    public const BY_THE_SERVER = 'server';

    protected $table = 'odoo_authorized_hosts';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'authorized_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    public function authorizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by')->withTrashed();
    }

    public function revoker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by')->withTrashed();
    }

    /** What may be reached on it besides the ports the server allows for every host. */
    public function ports(): HasMany
    {
        return $this->hasMany(OdooAuthorizedHostPort::class)->orderBy('port');
    }

    /** Somebody opens a port on this host. One that was closed before is the same record again, as with the host. */
    public function allowPort(int $port, ?User $by): void
    {
        $this->ports()->firstOrNew(['port' => $port])->forceFill([
            'authorized_by' => $by?->id,
            'authorized_at' => now(),
            'revoked_by' => null,
            'revoked_at' => null,
        ])->save();
    }

    /** Closed by somebody: one port, or every one that is open. Answers whether anything was. */
    public function closePorts(?User $by, ?int $only = null): bool
    {
        return $this->ports()->live()
            ->when($only !== null, static fn (Builder $ports) => $ports->where('port', $only))
            ->update(['revoked_by' => $by?->id, 'revoked_at' => now()]) > 0;
    }

    /** Hosts nobody has withdrawn. */
    public function scopeLive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at');
    }

    public function isLive(): bool
    {
        return $this->revoked_at === null;
    }
}
