<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Tools\ToolRegistry;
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

    /**
     * Did the company scope change at this turn, relative to the turn before it?
     *
     * A declared property, not an attribute: it belongs to the sequence being read rather than
     * to the row, it is set on the way out, and declaring it keeps Eloquent from treating the
     * assignment as a column that a later save would try to write.
     *
     * V3 §42: *"When a user changes company: make the context change visible."*
     */
    public bool $scopeChanged = false;

    /**
     * What is to be said before this answer today, as a block, and nothing where it can stand as it was
     * given. A declared property for the same reason: it is worked out on every reading and never stored.
     *
     * @var array<string, mixed>|null
     */
    public ?array $remark = null;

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
            'connection_ids' => 'array',
            'legal_entity_ids' => 'array',
            'legal_basis' => 'array',
            'asked_about' => 'array',
            'evidence' => 'array',
            'required_permissions' => 'array',
            'drafts_made' => 'array',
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
     * The Odoo connections behind this turn's companies, as they stood when it was written.
     *
     * Null, not an empty list, for a turn written before the column existed: nobody recorded
     * them, and saying "none" would claim a turn touched no mirror when the truth is that
     * nobody wrote it down. An empty list is a real answer — a refusal reaches no mirror.
     *
     * @return ?list<int>
     */
    public function connectionIds(): ?array
    {
        return $this->connection_ids === null
            ? null
            : array_map(intval(...), $this->connection_ids);
    }

    /**
     * The legal entities in scope when an answer about legal records was written, and none for an
     * answer about anything else. Null where nobody wrote it down.
     *
     * @return ?list<int>
     */
    public function legalEntityIds(): ?array
    {
        return $this->legal_entity_ids === null
            ? null
            : array_map(intval(...), $this->legal_entity_ids);
    }

    /** Whether a tool behind this answer read the legal centre. */
    public function restsOnLegalRecords(): bool
    {
        // The adviser on strategy says where the law stands in a plan, and states no law. No tool of the one is a tool of the other.
        return ! in_array(Permissions::STRATEGY_USE_AI, $this->requiredPermissions(), true) && array_filter($this->requiredPermissions(), static fn (string $key): bool => str_starts_with($key, 'legal.')) !== [];
    }

    /** Whether it says something of the records of a legal person, whose own reach then decides who reads it. */
    public function restsOnRecordsOfACompany(): bool
    {
        return array_filter($this->requiredPermissions(), ToolRegistry::isOfACompanysRecords(...)) !== [];
    }

    /**
     * The companies whose strategic center it tells of. An answer closes with the center of its company.
     *
     * @return list<int>
     */
    public function strategicCenters(): array
    {
        if (! in_array(Permissions::STRATEGY_USE_AI, $this->requiredPermissions(), true)) {
            return [];
        }

        return $this->loadMissing('sources')->sources->pluck('legal_entity_id')->filter()->map(intval(...))->unique()->values()->all();
    }

    /**
     * The papers of the legal centre this turn speaks of: those it cites, and the contract it was asked about.
     *
     * @return list<int>
     */
    public function legalPapers(): array
    {
        $papers = $this->loadMissing('sources')->sources->where('kind', 'legal_document')->pluck('record_id')->all();

        if (($this->asked_about['kind'] ?? null) === AskedAbout::AGREEMENT) {
            $papers[] = $this->asked_about['id'] ?? null;
        }

        return array_values(array_unique(array_map(intval(...), array_filter($papers))));
    }

    /**
     * The permissions the tools behind this answer required.
     *
     * Written at answer time, because they cannot be recovered afterwards: the prose does not
     * say which tool produced which sentence, and the registry may have changed since.
     *
     * @return list<string>
     */
    public function requiredPermissions(): array
    {
        return array_values(array_map(strval(...), $this->required_permissions ?? []));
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
