<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Models\Concerns\CanBeNamedAsProof;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\MadeByTheOfficer;
use App\Models\Scopes\PrivilegeScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Query\Builder as QueryBuilder;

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
    use CanBeNamedAsProof;
    use LegalEntityScoped;
    use MadeByTheOfficer;

    private const OFFICER_KIND = 'letter';

    /** The day a letter is to be answered by, in the place the letter names. */
    public const DUE_ON = '(legal_correspondence.response_due_at AT TIME ZONE legal_correspondence.response_due_zone)::date';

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
            'response_period_days' => 'integer',
            'stated_amount' => 'decimal:6',
            'severity_inputs' => 'array',
        ];
    }

    /**
     * The start of the day where the letter is from, kept as the moment it is.
     *
     * Whoever writes it says it by the clock of that place. The clock would be dropped on the way to the
     * database, and a day in a place west of Greenwich would be read back as the day before.
     *
     * @return Attribute<string|null, mixed>
     */
    protected function responseDueAt(): Attribute
    {
        return Attribute::make(set: static fn (mixed $day): ?string => $day === null ? null : CarbonImmutable::parse($day)->utc()->toDateTimeString());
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
        return $this->belongsTo(LegalAuthority::class, 'authority_id');
    }

    /** The letter itself, as a legal document. */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id');
    }

    /**
     * The same paper, for the one question under which companies it arrived.
     *
     * Past the marker of privilege, which keeps the paper from a reader and not the letter. Asked through it,
     * the paper would have arrived under nobody, and marking it would open the letter to whoever had lost it.
     * No more is read of it than says whose it is.
     */
    public function paperAsFiled(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'legal_document_id')
            ->withoutGlobalScope(PrivilegeScope::class)
            ->select(['id', 'legal_entity_id', 'ai_attachment_id'])
            ->with(LegalDocument::FILED_UNDER);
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

    /** The report of harm it is about, where it is about one. */
    public function adverseEvent(): BelongsTo
    {
        return $this->belongsTo(ProductAdverseEvent::class, 'product_adverse_event_id');
    }

    /** The recall it is about, where it is about one. */
    public function recall(): BelongsTo
    {
        return $this->belongsTo(ProductRecall::class, 'product_recall_id');
    }

    public function isAboutACase(): bool
    {
        return $this->product_adverse_event_id !== null || $this->product_recall_id !== null;
    }

    /** @param  Builder<self>  $query */
    public function scopeAbout(Builder $query, ProductAdverseEvent|ProductRecall $case): Builder
    {
        return $query->where('legal_entity_id', $case->legal_entity_id)
            ->where($case instanceof ProductRecall ? 'product_recall_id' : 'product_adverse_event_id', $case->getKey());
    }

    /**
     * The report of harm behind it: the one it is about, or the one its recall began with. What that
     * report keeps about a person is never said in the letter, whoever is asking.
     */
    public function reportBehind(): ?ProductAdverseEvent
    {
        $id = $this->product_adverse_event_id ?? ($this->product_recall_id === null ? null : ProductRecall::query()
            ->withoutCompanyScope()->where('legal_entity_id', $this->legal_entity_id)
            ->whereKey($this->product_recall_id)->value('product_adverse_event_id'));

        return $id === null ? null : ProductAdverseEvent::query()
            ->withoutCompanyScope()->where('legal_entity_id', $this->legal_entity_id)->find($id);
    }

    /** Every move it has made, oldest first: R23.14's history. */
    public function events(): HasMany
    {
        return $this->hasMany(LegalCorrespondenceEvent::class, 'legal_correspondence_id')->orderBy('id');
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    public function demandReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_action_reviewed_by')->withTrashed();
    }

    public function deadlineReviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'response_due_reviewed_by')->withTrashed();
    }

    /** The words of a reply, version by version, newest first. */
    public function drafts(): HasMany
    {
        return $this->hasMany(LegalCorrespondenceDraft::class, 'legal_correspondence_id')->orderByDesc('version');
    }

    public function latestDraft(): HasOne
    {
        return $this->hasOne(LegalCorrespondenceDraft::class, 'legal_correspondence_id')->ofMany('version', 'max');
    }

    /** What the authority asked to be sent, in the order it was listed. */
    public function requirements(): HasMany
    {
        return $this->hasMany(LegalCorrespondenceRequirement::class, 'legal_correspondence_id')->orderBy('id');
    }

    /** The work this letter gave somebody, on the one shared board. */
    public function tasks(): MorphMany
    {
        return $this->morphMany(Task::class, 'subject')->orderBy('id');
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
     *
     * Both ends are days, and the last one counts. A deadline is a day in the place the letter
     * names, so it is compared as that day and not as the moment the server keeps it as.
     */
    public function scopeDueBetween(Builder $query, string $from, string $to): Builder
    {
        return $query
            ->whereIn('response_due_state', CorrespondenceVocabulary::DEADLINE_DATED)
            ->whereNotNull('response_due_reviewed_at')
            ->whereRaw(self::DUE_ON.' BETWEEN ?::date AND ?::date', [$from, $to]);
    }

    /**
     * Letters to us that nothing has been sent in answer to.
     *
     * With {@see scopeDueBetween()}, what a calendar or a reminder asks for. A letter that has been
     * answered has no deadline left to miss, whatever date it still carries.
     */
    public function scopeUnanswered(Builder $query): Builder
    {
        return $query
            ->live()
            ->where('direction', CorrespondenceVocabulary::INCOMING)
            ->whereNot(static fn (Builder $either): Builder => $either->answered());
    }

    /** Letters with something left to do: one to us that nobody answered, or one of ours not yet sent. */
    public function scopeStillOpen(Builder $query): Builder
    {
        return $query->where(static fn (Builder $either): Builder => $either
            ->where(static fn (Builder $theirs): Builder => $theirs->unanswered())
            ->orWhere(static fn (Builder $ours): Builder => $ours->beingWritten()));
    }

    /** Letters of ours that nobody has sent yet. */
    public function scopeBeingWritten(Builder $query): Builder
    {
        return $query
            ->where($this->qualifyColumn('direction'), CorrespondenceVocabulary::OUTGOING)
            ->whereIn($this->qualifyColumn('state'), CorrespondenceVocabulary::NOT_SENT);
    }

    /** Letters this paper is the text of, is the proof for, has to go with, or is cited in. */
    public function scopeRestingOn(Builder $query, int $documentId): Builder
    {
        return $query->where(static fn (Builder $either): Builder => $either
            ->where('legal_document_id', $documentId)
            ->orWhereHas('events', static fn (Builder $event): Builder => $event->where('proof_document_id', $documentId))
            ->orWhereHas('requirements', static fn (Builder $listed): Builder => $listed->where('legal_document_id', $documentId))
            ->orWhereHas('drafts', static fn (Builder $draft): Builder => $draft
                ->whereJsonContains('paragraphs', [['rests_on' => [['document_id' => $documentId]]]])));
    }

    /** Letters something was sent in answer to. */
    public function scopeAnswered(Builder $query): Builder
    {
        return $query->whereExists(static fn ($reply) => $reply
            ->selectRaw('1')
            ->from('legal_correspondence as reply')
            ->join('legal_correspondence_events as sent', static fn ($join) => $join
                ->on('sent.legal_correspondence_id', '=', 'reply.id')
                ->where('sent.to_state', CorrespondenceVocabulary::SENT))
            ->whereColumn('reply.replies_to_id', 'legal_correspondence.id')
            ->whereColumn('reply.legal_entity_id', 'legal_correspondence.legal_entity_id'));
    }

    /** Load with each letter whether something was sent in answer to it, for {@see isAnswered()}. */
    public function scopeWithAnswered(Builder $query): Builder
    {
        return $query->withExists(['replies as answered' => static fn (Builder $replies): Builder => $replies
            ->whereHas('events', static fn (Builder $events): Builder => $events->where('to_state', CorrespondenceVocabulary::SENT))]);
    }

    /**
     * The companies it is kept under: the one it came to, and every one its paper arrived under. Whoever
     * does not hold them all has lost it ({@see self::stillReachedBy()}).
     *
     * @return list<int>
     */
    public function filedUnder(): array
    {
        return array_values(array_unique([
            ...($this->company_id === null ? [] : [(int) $this->company_id]),
            ...($this->paperAtHand()?->loadMissing(LegalDocument::FILED_UNDER)->attachment?->companyIds() ?? []),
        ]));
    }

    /**
     * Whether whoever may open these companies still has this letter: the company it came to, and every one
     * its paper arrived under ({@see LegalDocument::stillReachedBy()}). For whoever was given the entity as a
     * whole its own companies keep nothing back.
     *
     * @param  list<int>  $companies
     */
    public function stillReachedBy(array $companies): bool
    {
        return ($this->company_id === null
                || in_array((int) $this->company_id, $companies, true)
                || in_array((int) $this->company_id, app(LegalEntityContext::class)->givenWhole()[(int) $this->legal_entity_id] ?? [], true))
            && $this->paperAtHand()?->stillReachedBy($companies) !== false;
    }

    /** Its paper where that was read already, and otherwise no more of it than {@see self::paperAsFiled()} has. */
    private function paperAtHand(): ?LegalDocument
    {
        return ($this->relationLoaded('document') ? $this->document : null) ?? $this->loadMissing('paperAsFiled')->paperAsFiled;
    }

    /**
     * The same, asked of the database.
     *
     * @param  list<int>  $companies
     */
    public function scopeStillReachedWith(Builder $query, array $companies): Builder
    {
        $given = array_keys(app(LegalEntityContext::class)->givenWhole());

        return $query
            ->where(static fn (Builder $either): Builder => $either
                ->whereNull('legal_correspondence.company_id')
                ->orWhereIn('legal_correspondence.company_id', $companies)
                ->orWhereExists(static fn (QueryBuilder $own): QueryBuilder => $own
                    ->from('legal_entity_companies as own')
                    ->whereColumn('own.legal_entity_id', 'legal_correspondence.legal_entity_id')
                    ->whereColumn('own.company_id', 'legal_correspondence.company_id')
                    ->where('own.link_state', 'verified')
                    ->whereIn('own.legal_entity_id', $given)))
            ->whereDoesntHave('paperAsFiled', static fn (Builder $paper): Builder => $paper
                ->whereNotNull('ai_attachment_id')
                ->whereDoesntHave('attachment', static fn (Builder $file): Builder => $file->stillReadableWith($companies)));
    }

    /** Something was sent in answer. A reply that is only written or approved has not answered anybody. */
    public function isAnswered(): bool
    {
        return (bool) ($this->attributes['answered'] ?? $this->replies()
            ->whereHas('events', static fn (Builder $events): Builder => $events->where('to_state', CorrespondenceVocabulary::SENT))
            ->exists());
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

    /**
     * Somebody has settled the question of the deadline, whichever way.
     *
     * "The letter states none" is a finding too. Until a person says so it is only that a reader
     * looked and found nothing.
     */
    public function deadlineIsSettled(): bool
    {
        return $this->response_due_reviewed_at !== null;
    }

    /** The day it is to be answered by, as a day in the place the letter names. */
    public function responseDueOn(): ?string
    {
        return $this->response_due_at === null
            ? null
            : CarbonImmutable::parse($this->response_due_at)->setTimezone((string) $this->response_due_zone)->toDateString();
    }

    public function isDraft(): bool
    {
        return (string) $this->state === CorrespondenceVocabulary::INTERNAL_DRAFT;
    }

    public function isOutgoing(): bool
    {
        return (string) $this->direction === CorrespondenceVocabulary::OUTGOING;
    }
}
