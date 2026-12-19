<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An in-app notification, optionally mirrored to a push message.
 *
 * dedupe_key is unique per user: the same logical event can never produce two
 * notifications, however many times the sync engine re-reads the underlying record.
 */
class Notification extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'data' => 'array',
            'read_at' => 'datetime',
            'push_sent_at' => 'datetime',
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

    public function scopeUnread(Builder $query): Builder
    {
        return $query->whereNull('read_at');
    }

    /**
     * This reader's notifications, as of the access they hold right now.
     *
     * The dispatcher checks `canAccessCompany()` once, when it decides who to deliver to. A
     * notification then sits in the table carrying an amount and a counterparty's name, and
     * every read path asked only whose row it was — so a company grant withdrawn afterwards
     * left the feed paying out indefinitely. §31 is explicit that revoked access must not be
     * recoverable *"through old conversations, summaries, attachments, embeddings, cached
     * responses, or reports"*; a notification is the same kind of keepsake.
     *
     * A row with no company is about the platform rather than about a business — an expiring
     * API key, a sync that stopped — and belongs to whoever holds the permission, so it stays.
     *
     * @param  list<int>  $allowed  the companies the reader may see right now
     */
    public function scopeVisibleTo(Builder $query, User $user, array $allowed): Builder
    {
        return $query
            ->where('user_id', $user->id)
            ->where(static fn (Builder $scoped): Builder => $scoped
                ->whereNull('company_id')
                ->orWhereIn('company_id', $allowed));
    }
}
