<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Dashboards\DashboardLayout;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A dashboard somebody arranged — V3 §38. LOCAL only; never written to Odoo.
 *
 * It holds a layout and no authority. Opening one resolves every widget against the reader who
 * opened it, so a shared dashboard shows each person their own figures, and a reader who lacks
 * a permission or a company sees that widget refuse rather than sees somebody else's numbers.
 */
class Dashboard extends Model
{
    protected $table = 'dashboards';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'widgets' => 'array',
            'layout_version' => 'integer',
            'is_default' => 'boolean',
            'shared' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(OdooConnection::class, 'odoo_connection_id');
    }

    /** Whether this reader may open it: their own, or one somebody chose to share. */
    public function isVisibleTo(User $user): bool
    {
        return $this->user_id === $user->id || $this->shared;
    }

    /** Only the author may rearrange, rename, share, reset or delete it. */
    public function isOwnedBy(User $user): bool
    {
        return $this->user_id === $user->id;
    }

    /** @return list<array<string, mixed>> */
    public function layout(): array
    {
        $widgets = $this->widgets;

        return is_array($widgets) ? array_values($widgets) : [];
    }

    public function isCurrentVersion(): bool
    {
        return $this->layout_version === DashboardLayout::VERSION;
    }
}
