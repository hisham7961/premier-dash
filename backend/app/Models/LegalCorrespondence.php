<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One exchange with an authority — V4 §23.
 *
 * {@see CorrespondenceVocabulary} holds the words; the migration holds the reasons the columns are
 * shaped this way. What this model adds is the set of questions a screen asks about one letter, and
 * the refusals that keep the answers honest.
 *
 * ## Three fields that may be read and must not be acted on
 *
 * `requested_action` and `response_due_at` are extractions until somebody confirms them (R23.7,
 * R23.8), and `severity` is a derivation. Each has a predicate here rather than a boolean column,
 * because a column can be set and a predicate cannot: `deadlineIsActionable()` is false for a date
 * nobody reviewed, every time it is asked, and a caller cannot forget to ask by writing `true` into
 * a field.
 *
 * The distinction the deadline columns exist for is the one §35 names: `unknown` means the letter
 * states no deadline, `not_read` means nobody has looked. A platform that merged them would show an
 * owner "no deadline" for a letter nobody opened.
 */
class LegalCorrespondence extends Model
{
    use LegalEntityScoped;

    protected $table = 'legal_correspondence';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'received_on' => 'date',
            'issued_on' => 'date',
            'response_due_at' => 'datetime',
            'requested_action_reviewed_at' => 'datetime',
            'response_due_reviewed_at' => 'datetime',
            'requested_action_confidence' => 'decimal:4',
            'response_due_confidence' => 'decimal:4',
            'severity_inputs' => 'array',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'legal_entity_id');
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id');
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class, 'jurisdiction_id');
    }

    public function authority(): BelongsTo
    {
        return $this->belongsTo(LegalAuthority::class, 'legal_authority_id');
    }

    /** The letter itself, as a legal document. */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    /** The incoming notice this outgoing reply answers. */
    public function repliesTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replies_to_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'replies_to_id');
    }

    /** Every move it has made, oldest first: R23.14's history. */
    public function events(): HasMany
    {
        return $this->hasMany(LegalCorrespondenceEvent::class, 'legal_correspondence_id')->orderBy('id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function scopeInState(Builder $query, string $state): Builder
    {
        return $query->where('state', $state);
    }

    /** Threads nobody has finished with. */
    public function scopeLive(Builder $query): Builder
    {
        return $query->whereNotIn('state', CorrespondenceVocabulary::TERMINAL);
    }

    /**
     * Threads with a reviewed deadline inside a window — the only ones a reminder may fire on.
     *
     * The filter on the reviewer is the point. R23.8's deadline is an extraction, and an alert sent
     * on an unreviewed one is this platform telling an owner a date a model read off a scan.
     */
    public function scopeDueBetween(Builder $query, string $from, string $to): Builder
    {
        return $query
            ->whereIn('response_due_state', CorrespondenceVocabulary::DEADLINE_DATED)
            ->whereNotNull('response_due_reviewed_at')
            ->whereBetween('response_due_at', [$from, $to]);
    }

    public function isExternal(): bool
    {
        return CorrespondenceVocabulary::isExternal((string) $this->state);
    }

    public function isTerminal(): bool
    {
        return in_array((string) $this->state, CorrespondenceVocabulary::TERMINAL, true);
    }

    /** R23.7: what the letter demands, once a person has confirmed the reading of it. */
    public function demandIsActionable(): bool
    {
        return $this->requested_action !== null && $this->requested_action_reviewed_at !== null;
    }

    /**
     * R23.8: the deadline may drive a task, a reminder or a status — once a person confirmed it.
     *
     * False for `unknown` as well as for `not_read`, and that is not an oversight: a letter stating
     * no deadline has no deadline to act on, which is a different sentence from "we do not know"
     * and leads to the same refusal.
     */
    public function deadlineIsActionable(): bool
    {
        return in_array((string) $this->response_due_state, CorrespondenceVocabulary::DEADLINE_DATED, true)
            && $this->response_due_at !== null
            && $this->response_due_reviewed_at !== null;
    }
}
