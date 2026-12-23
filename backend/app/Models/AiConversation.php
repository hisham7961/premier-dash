<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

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
        // the table — or "delete this conversation" is a promise only half kept. A file the malware
        // scan set aside is the one that stays, for whoever runs the platform to decide about.
        static::deleting(function (self $conversation): void {
            $conversation->attachments()->get()->each->letGo();
        });
    }

    protected function casts(): array
    {
        return [
            'company_ids' => 'array',
            'connection_ids' => 'array',
            'title_company_ids' => 'array',
            'legal_entity_ids' => 'array',
            'title_entity_ids' => 'array',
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

    /** The question it is called after. */
    public function firstQuestion(): HasOne
    {
        return $this->hasOne(AiMessage::class)->ofMany(['id' => 'min'], static fn ($turns) => $turns->where('role', AiMessage::USER));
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

    /**
     * The companies the title is about: the scope the titling question was asked under.
     *
     * Falls back to the conversation's own scope for a row written before the column existed.
     * For a conversation titled by its first question those are the same list anyway, since
     * `start()` and that first `ask()` happen in one request.
     *
     * @return list<int>
     */
    public function titleCompanyIds(): array
    {
        return array_map(intval(...), $this->title_company_ids ?? $this->company_ids ?? []);
    }

    /**
     * May this reader still be told what this conversation is called?
     *
     * The same all-or-nothing test `AiMessage::stillReadableBy()` applies to a turn, for the
     * same reason: a title is a sentence about a company, and half a sentence is not a
     * redaction. A conversation with no title has nothing to withhold.
     *
     * @param  list<int>  $allowed  the companies the reader may see right now
     * @param  list<int>  $entities  and the legal entities
     */
    public function titleReadableBy(array $allowed, array $entities = []): bool
    {
        if ($this->title === null || $this->title === '') {
            return true;
        }

        return array_diff($this->titleCompanyIds(), $allowed) === []
            && array_diff(array_map(intval(...), $this->title_entity_ids ?? []), $entities) === [];
    }

    /** @return list<int> the legal entities any of its turns was about */
    public function legalEntityIds(): array
    {
        return array_map(intval(...), $this->legal_entity_ids ?? []);
    }
}
