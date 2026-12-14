<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One turn. A question, or an answer, or a refusal.
 *
 * A refusal is stored like anything else, with the reason on it, because a conversation that
 * silently drops the turns it could not answer teaches the reader that the assistant always
 * has an answer.
 */
class AiMessage extends Model
{
    public const USER = 'user';

    public const ASSISTANT = 'assistant';

    public const ANSWERED = 'answered';

    public const REFUSED = 'refused';

    public const FAILED = 'failed';

    /** The answer could not be shown to this reader now, whatever it said then. */
    public const WITHHELD = 'withheld';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $attributes = [
        'state' => self::ANSWERED,
        'cost_known' => false,
        'tool_calls' => 0,
    ];

    protected function casts(): array
    {
        return [
            'blocks' => 'array',
            'company_ids' => 'array',
            'asked_about' => 'array',
            'evidence' => 'array',
            'cost_known' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(AiConversation::class, 'ai_conversation_id');
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'ai_model_id');
    }

    public function sources(): HasMany
    {
        return $this->hasMany(AiMessageSource::class);
    }

    /**
     * The files this question carried.
     *
     * On the question, not on the answer: the reader attached them to something they asked,
     * and an answer's relation to them is that it was built while they were on the table.
     */
    public function attachments(): BelongsToMany
    {
        return $this->belongsToMany(AiAttachment::class, 'ai_message_attachments');
    }

    /** @return list<int> */
    public function companyIds(): array
    {
        return array_map(intval(...), $this->company_ids ?? []);
    }

    /**
     * May this reader still see what this message says?
     *
     * Asked on every read rather than once when the message was written. A company the reader
     * has since lost access to makes the whole message unreadable — not the figures redacted
     * and the prose left, because the prose describes the figures.
     *
     * @param  list<int>  $allowed  the companies the reader may see right now
     */
    public function stillReadableBy(array $allowed): bool
    {
        return array_diff($this->companyIds(), $allowed) === [];
    }
}
