<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One person's conversation with the assistant.
 *
 * Not shared, and not shareable. A conversation carries the figures a reader was entitled to
 * see at the time, and handing it to somebody else would hand them that entitlement.
 */
class AiConversation extends Model
{
    protected $guarded = ['id'];

    protected $attributes = [
        'locale' => 'en',
        'message_count' => 0,
        'is_archived' => false,
    ];

    protected static function booted(): void
    {
        // The rows cascade in the database, which never runs a model event, so the uploaded
        // bytes would survive a deleted conversation as files nothing points at. Deleting a
        // conversation has to mean deleting what was attached to it — on disk as well as in
        // the table — or "delete this conversation" is a promise only half kept.
        static::deleting(function (self $conversation): void {
            $conversation->attachments()->get()->each->discard();
        });
    }

    protected function casts(): array
    {
        return [
            'company_ids' => 'array',
            'is_archived' => 'boolean',
            'last_message_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(AiMessage::class)->orderBy('id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(AiAttachment::class)->orderByDesc('id');
    }

    /** @return list<int> */
    public function companyIds(): array
    {
        return array_map(intval(...), $this->company_ids ?? []);
    }
}
