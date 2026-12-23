<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Documents\DocumentDuties;
use App\Domain\Legal\Documents\Reading\Clause;
use App\Domain\Legal\Obligations\Happening;
use App\Domain\Legal\Obligations\LicenceRenewals;
use App\Domain\Legal\Obligations\ObligationMerge;
use App\Domain\Legal\Obligations\ObligationRegistry;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Status\StatusJudgement;
use App\Models\Concerns\LegalEntityScoped;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * What one legal entity owes in one period, which rule said so, and what has been done about it.
 *
 * §9's row. Two things about it are worth knowing before reading any code that touches it.
 *
 * ## The two axes are separate and neither derives the other
 *
 * `compliance_status` answers "where does this stand with the law" — §9's seven values.
 * `lifecycle_state` answers "where does this stand with us" — §9's eight. A filing that was submitted
 * and rejected is `submitted` on one axis and `non_compliant` on the other, at the same time, and a
 * reader that computed either from the other would be unable to say that.
 *
 * ## `applicability` is three-valued, and the database spends none of it
 *
 * §9 forbids "implicit conversion of unknown to not applicable", and
 * `legal_obligations_not_applicable_rests_on_a_no` plus
 * `legal_obligations_unknown_is_not_a_clean_bill` make the conversion unwritable. In code, the trap
 * is `! $obligation->appliesTo()` — which reads an unknown as a no. Use {@see self::isUnknown()}.
 */
class LegalObligation extends Model
{
    use LegalEntityScoped;

    /** §9's seven compliance statuses, and no eighth. */
    public const COMPLIANT = 'compliant';

    public const PENDING = 'pending';

    public const AT_RISK = 'at_risk';

    public const NON_COMPLIANT = 'non_compliant';

    public const UNKNOWN = 'unknown';

    public const NOT_APPLICABLE = 'not_applicable';

    public const UNDER_REVIEW = 'under_review';

    /** @var list<string> */
    public const STATUSES = [
        self::COMPLIANT, self::PENDING, self::AT_RISK, self::NON_COMPLIANT,
        self::UNKNOWN, self::NOT_APPLICABLE, self::UNDER_REVIEW,
    ];

    /** What each status is called, wherever this platform writes it out itself. */
    public const LABELS = [
        self::COMPLIANT => ['en' => 'Compliant', 'ar' => 'ملتزم'],
        self::PENDING => ['en' => 'Pending', 'ar' => 'لم يُستوفَ بعد'],
        self::AT_RISK => ['en' => 'At risk', 'ar' => 'معرّض للمخالفة'],
        self::NON_COMPLIANT => ['en' => 'Non-compliant', 'ar' => 'مخالف'],
        self::UNKNOWN => ['en' => 'Unknown', 'ar' => 'غير معروف'],
        self::NOT_APPLICABLE => ['en' => 'Not applicable', 'ar' => 'لا ينطبق'],
        self::UNDER_REVIEW => ['en' => 'Under review', 'ar' => 'قيد المراجعة'],
    ];

    /** Where a possible breach ends and a real one begins, said to every reader who sees either. */
    public const BOUNDARY = [
        'en' => 'At risk means nothing accepted shows the duty was met and its date is near or has '
            .'passed, or a forecast says it is about to apply. Non-compliant means accepted evidence '
            .'shows that a duty under an approved rule was not met.',
        'ar' => 'يعني «معرّض للمخالفة» أنه لا يوجد دليل مقبول على الوفاء بالالتزام وقد اقترب موعده أو '
            .'فات، أو أن التوقعات تشير إلى قرب انطباقه. أما «مخالف» فيعني أن دليلاً مقبولاً يُظهر عدم '
            .'الوفاء بالتزام تفرضه قاعدة معتمدة.',
    ];

    /** The forecast says a registration threshold will be crossed. It has not been. */
    public const THRESHOLD_FORECAST = 'threshold_forecast_to_be_crossed';

    /**
     * What may put a duty at risk before anything has happened.
     *
     * @var list<string>
     */
    public const INDICATIONS = [self::THRESHOLD_FORECAST];

    /**
     * The statuses an obligation may hold while its applicability is unknown.
     *
     * Each is honest about not knowing. The four that are absent — compliant, not applicable, at
     * risk, non-compliant — each assert that somebody established something.
     *
     * @var list<string>
     */
    public const STATUSES_WITHOUT_AN_ANSWER = [self::UNKNOWN, self::UNDER_REVIEW, self::PENDING];

    /** §9's eight lifecycle states. */
    public const DRAFT = 'draft';

    public const ASSIGNED = 'assigned';

    public const IN_PROGRESS = 'in_progress';

    public const SUBMITTED = 'submitted';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    public const REMEDIED = 'remedied';

    public const CLOSED = 'closed';

    /** @var list<string> */
    public const LIFECYCLE_STATES = [
        self::DRAFT, self::ASSIGNED, self::IN_PROGRESS, self::SUBMITTED,
        self::ACCEPTED, self::REJECTED, self::REMEDIED, self::CLOSED,
    ];

    /**
     * Lifecycle states that mean a person has acted on this and the engine may not overwrite it.
     *
     * §9: "Preserve obligations already filed under historical versions." Once somebody has
     * submitted a filing, re-running the applicability engine must not rewrite the determination
     * they filed under — the row records what was filed and against which rule version, and that is
     * the whole of its evidentiary value.
     *
     * @var list<string>
     */
    public const FILED_STATES = [self::SUBMITTED, self::ACCEPTED, self::REJECTED, self::REMEDIED, self::CLOSED];

    /** §9's six kinds of obligation. */
    public const RECURRENCES = [
        'periodic', 'annual', 'rolling_threshold', 'conditional', 'one_off', 'event_driven',
    ];

    /** A rule found it. */
    public const DERIVED = 'derived';

    /** A person put it on the register, or it was read off a paper or a licence of the company's own. */
    public const MANUAL = 'manual';

    /** It came in with a list the company keeps. */
    public const IMPORTED = 'imported';

    /** @var list<string> */
    public const ORIGINS = [self::DERIVED, self::MANUAL, self::IMPORTED];

    /** The name of a duty that somebody added and no rule describes begins with this. */
    public const OWN_NAME = 'by_hand:';

    /** Kept as the reason a duty applies where that is somebody's word. */
    public const SAID_BY_A_PERSON = ['recorded_by_a_person' => true];

    /** And under this, beside it, what a rule answered that did not find it. */
    public const RULE_ANSWERED = 'the_rule_answered';

    /** Which registration its period was read off, where an authority gave that one periods of its own. */
    public const PERIOD_GIVEN = 'period_given';

    /** What left the answer open beside the conditions of the rule, as codes. */
    public const LEFT_OPEN_BY = 'left_open_by';

    /** Everything the books lack for what the rule asked, by input, where that left it open. */
    public const BOOKS_LACK = 'books_lack';

    /** And why it is not asked for, whatever those conditions come to. */
    public const NOT_ASKED = 'not_asked';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'applicability_reason' => 'array',
            'period_start' => 'date',
            'period_end' => 'date',
            'due_on' => 'date',
            'due_moved_from' => 'date',
            'determined_at' => 'datetime',
            'status_since' => 'immutable_datetime',
            'assigned_at' => 'immutable_datetime',
            'indicated_for' => 'date',
            'looked_back_on' => 'date',
        ];
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(LegalRule::class, 'legal_rule_id');
    }

    public function determinedByVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'determined_rule_version_id');
    }

    /**
     * The rule version the deadline came from, which is not the one that decided applicability.
     *
     * One rule says this entity must file; another says when. They are separately reviewed and
     * separately superseded, so they are separate columns and separate relations.
     */
    public function dueByVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'due_rule_version_id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(LegalObligationEvidence::class);
    }

    /**
     * Every rule that asked for this obligation — §15's R15.10.
     *
     * A merged obligation keeps one line per contributing rule rather than collapsing them into an
     * unattributed row, so a reader can tell a filing two laws agree on from one resting on a
     * single leg. {@see ObligationMerge} combines them into the
     * applicability this row carries.
     */
    /**
     * The approved exemptions standing against it — §15's R15.11.
     *
     * An obligation reading `exempt` has a full one of these behind it; the trigger
     * `legal_obligations_exempt_rests_on_an_exception` refuses the word without one. A partial
     * exemption is recorded here and leaves the duty exactly where it is.
     */
    public function exceptions(): HasMany
    {
        return $this->hasMany(LegalObligationException::class, 'legal_obligation_id');
    }

    public function contributions(): HasMany
    {
        return $this->hasMany(LegalObligationContribution::class, 'legal_obligation_id');
    }

    /** Every answer this obligation has been given, and what each one rested on. */
    public function evaluations(): HasMany
    {
        return $this->hasMany(LegalObligationEvaluation::class, 'legal_obligation_id');
    }

    public function overrides(): HasMany
    {
        return $this->hasMany(LegalObligationOverride::class, 'legal_obligation_id');
    }

    /** The one override that stands or waits. The database allows no second. */
    public function liveOverride(): HasOne
    {
        return $this->hasOne(LegalObligationOverride::class, 'legal_obligation_id')
            ->whereIn('state', LegalObligationOverride::LIVE);
    }

    public function escalations(): HasMany
    {
        return $this->hasMany(LegalObligationEscalation::class, 'legal_obligation_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** Whoever gave it to its holder. Null where the holder took it on, or was given it before that was kept. */
    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by')->withTrashed();
    }

    /** The paper that states the date. Nobody who may not open it is told that there is one. */
    public function dueDocument(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'due_document_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    /**
     * The work opened against this obligation.
     *
     * A morph, because a task is about a subject rather than about an obligation specifically — §7's
     * primitive is shared, and a source review or a licence renewal will hang off this same table.
     * Scoped twice over: `TaskScope` on the task and `LegalEntityScope` on this obligation, and the
     * two agree because `TaskBoard::scopeOf()` copies this obligation's entity onto the task.
     *
     * @return MorphMany<Task, $this>
     */
    public function tasks(): MorphMany
    {
        return $this->morphMany(Task::class, 'subject');
    }

    /** Whether it stands on a rule, and not on somebody's word or on a record of the company's own. */
    public function wasFoundByARule(): bool
    {
        return ! in_array($this->origin, [self::MANUAL, self::IMPORTED], true);
    }

    /**
     * What somebody wrote as their reason for adding it, or null where it was read off a paper or a
     * record, whose note only repeats what {@see self::cameFrom()} says.
     */
    public function basisGiven(): ?string
    {
        $wasRead = str_starts_with((string) $this->obligation_key, 'contract:')
            || in_array($this->obligation_key, [DocumentDuties::RENEWAL_KEY, LicenceRenewals::DUTY], true);

        return $wasRead ? null : $this->manual_provenance;
    }

    /** The paper behind it is one this reader is not told about. The caller has loaded it. */
    public function restsOnAPaperOutOfSight(): bool
    {
        return $this->due_document_id !== null && $this->dueDocument === null;
    }

    /**
     * How it came to be on record, in both languages, or null where that would tell of a paper this
     * reader is not told about. One a person added before a rule found it says both, because the
     * reason they gave is still beside it.
     *
     * @return array{code: string, en: string, ar: string}|null
     */
    public function howItCame(): ?array
    {
        if ($this->restsOnAPaperOutOfSight()) {
            return null;
        }

        $code = match (true) {
            $this->origin === self::IMPORTED => 'came_with_a_list',
            $this->origin === self::MANUAL => $this->basisGiven() === null ? 'read_off_a_record' : 'added_by_a_person',
            default => $this->basisGiven() === null ? 'found_by_a_rule' : 'added_and_found_by_a_rule_since',
        };

        return [
            'code' => $code,
            'en' => (string) __('legal_duties.came.'.$code, [], 'en'),
            'ar' => (string) __('legal_duties.came.'.$code, [], 'ar'),
        ];
    }

    /**
     * What to call a duty no rule produced, in both languages, or null where a rule has the title.
     *
     * The name it was given where somebody named it, and made from the key otherwise. Never from the
     * paper it came from: a contract's own title names the other side, and a list of duties is read
     * by people who may not see that.
     *
     * @return array{en: string, ar: string}|null
     */
    public function manualTitle(): ?array
    {
        if ($this->wasFoundByARule()) {
            return null;
        }

        if ($this->manual_title !== null) {
            return ['en' => $this->manual_title, 'ar' => $this->manual_title_ar ?? $this->manual_title];
        }

        [$kind, $what] = [...explode(':', (string) $this->obligation_key, 2), ''];

        if ($kind === 'contract' && isset(Clause::labels()[$what])) {
            $label = Clause::labels()[$what];

            return ['en' => 'Contract: '.mb_strtolower($label['en']), 'ar' => 'عقد: '.$label['ar']];
        }

        return match ($this->obligation_key) {
            DocumentDuties::RENEWAL_KEY => ['en' => 'Renew a document before it ends', 'ar' => 'تجديد مستند قبل انتهائه'],
            LicenceRenewals::DUTY => ['en' => 'Renew a licence or a certificate before it ends', 'ar' => 'تجديد ترخيص أو شهادة قبل انتهاء المدة'],
            default => ['en' => 'A duty recorded by hand', 'ar' => 'التزام مسجَّل يدوياً'],
        };
    }

    /**
     * What a duty came from other than a rule: the paper or the licence it rests on, or the thing
     * that happened and set the rule off. A sentence with the record it speaks of, or null where
     * there is nothing to point at.
     *
     * A paper is told by its number, for the reason {@see manualTitle()} gives. Whoever may open it
     * reads its name there.
     *
     * @return array{en: string, ar: string, link: string|null}|null
     */
    public function cameFrom(): ?array
    {
        if ($this->due_document_id !== null) {
            return [
                ...DocumentDuties::source((string) $this->trigger_key, (int) $this->due_document_id),
                'link' => RecordPage::of(RecordPage::PAGES[LegalDocument::class].$this->due_document_id, (int) $this->legal_entity_id),
            ];
        }

        $event = $this->applicability_reason['event'] ?? null;

        if (is_array($event)) {
            return Happening::said($event, (int) $this->legal_entity_id);
        }

        return $this->obligation_key !== LicenceRenewals::DUTY ? null : [
            'en' => 'It rests on a licence or a certificate on the company\'s own record.',
            'ar' => 'يستند إلى ترخيص أو شهادة في سجل الشركة.',
            'link' => RecordPage::PAGES[LegalEntity::class].$this->legal_entity_id,
        ];
    }

    /** Why it was closed: in the words of whoever closed it, or in the reader's language where this platform did. */
    public function closedBecause(): ?string
    {
        return match ($this->closure_reason) {
            ObligationRegistry::DID_NOT_HAPPEN => (string) __('legal_duties.closed.did_not_happen'),
            ObligationRegistry::OTHER_PERIODS => (string) __('legal_duties.closed.other_periods'),
            ObligationRegistry::NOT_ASKED_THEN => (string) __('legal_duties.closed.not_asked_then'),
            default => $this->closure_reason,
        };
    }

    /**
     * What an authority said of the periods this return is asked for, or null where they are the rule's own.
     *
     * @return array{registration_id: int, every: string|null, days: int|null, from: string|null, en: string, ar: string, link: string}|null
     */
    public function periodGiven(): ?array
    {
        $given = $this->applicability_reason[self::PERIOD_GIVEN] ?? null;

        if (! is_array($given)) {
            return null;
        }

        [$every, $days, $from] = [$given['every'] ?? null, $given['days'] ?? null, $given['from'] ?? null];
        $say = static fn (string $language): string => implode(' ', [
            (string) __('legal_duties.period_given.'.($every ?? 'days'), ['days' => (string) $days], $language),
            (string) __('legal_duties.period_given.'.($from === null && $every !== 'month' ? 'no_first_day' : 'on_the_registration'), [], $language),
        ]);

        return [
            'registration_id' => (int) ($given['registration_id'] ?? 0),
            'every' => $every, 'days' => $days, 'from' => $from,
            'en' => $say('en'), 'ar' => $say('ar'),
            'link' => RecordPage::PAGES[LegalEntity::class].$this->legal_entity_id.'/who',
        ];
    }

    /** The law reaches this entity. */
    public function appliesTo(): bool
    {
        return $this->applicability === 'yes';
    }

    /**
     * Nobody could tell whether the law reaches this entity.
     *
     * A method of its own because the mistake §9 forbids is easiest to make by writing
     * `! $obligation->appliesTo()`, which reads an unknown as a no.
     */
    public function isUnknown(): bool
    {
        return $this->applicability === 'unknown';
    }

    /** Whether a person has acted on this, so the engine must leave the determination alone. */
    public function wasFiled(): bool
    {
        return in_array($this->lifecycle_state, self::FILED_STATES, true);
    }

    /**
     * A duty of a period that was over when it was found, and nobody has said a word about it since.
     *
     * It is neither done nor let pass here, so nothing calls it late and nobody is asked about it one
     * by one. Taken up by somebody, or with anything on file, it is a duty like any other.
     */
    public function isUntold(): bool
    {
        return $this->status_because === StatusJudgement::NOTHING_RECORDED && $this->compliance_status === self::UNKNOWN;
    }

    /**
     * Whether this is a breach rather than a risk of one. {@see self::BOUNDARY} is the line.
     *
     * A date that passed with nothing recorded is still only a risk: the duty may have been met
     * outside this platform and nobody said so. It becomes a breach when evidence that it was not
     * met is accepted.
     */
    public function isBreach(): bool
    {
        return $this->compliance_status === self::NON_COMPLIANT;
    }

    /**
     * Why it reads as it does. An override answers for itself: the worked-out reason explains a
     * status that is no longer the one shown.
     */
    public function saysWhy(): string
    {
        return $this->computed_status !== null && $this->computed_status !== $this->compliance_status
            ? 'an_approved_override'
            : (string) $this->status_because;
    }

    /**
     * What the duty is called, in both languages: its rule's title, or what it is where a person
     * recorded it. The key is a word of this platform's own, and stands only where nothing else does.
     *
     * @return array{en: string, ar: string}
     */
    public function called(): array
    {
        $title = trim((string) $this->rule?->title);
        $arabic = trim((string) $this->rule?->title_ar);

        return $title === ''
            ? $this->manualTitle() ?? ['en' => (string) $this->obligation_key, 'ar' => (string) $this->obligation_key]
            : ['en' => $title, 'ar' => $arabic === '' ? $title : $arabic];
    }

    /**
     * The same for what goes to a model. A name somebody typed is where a person's name can stand,
     * so a duty that goes by one is only said to be one that was recorded by hand.
     *
     * @return array{en: string, ar: string}
     */
    public function calledWithoutTypedWords(): array
    {
        return $this->manual_title === null || $this->wasFoundByARule()
            ? $this->called()
            : ['en' => 'A duty recorded by hand', 'ar' => 'التزام مسجَّل يدوياً'];
    }

    /** Which inputs the determination could not read. Empty where it read everything it needed. */
    public function unreadInputs(): array
    {
        $reason = $this->applicability_reason;

        return is_array($reason) && isset($reason['missing']) && is_array($reason['missing'])
            ? array_values(array_filter($reason['missing'], is_string(...)))
            : [];
    }

    /** Those a word is part of the name of, in either language: the title of their rule, or what somebody called them. */
    public function scopeCalledWith(Builder $query, string $words): Builder
    {
        $like = '%'.addcslashes($words, '%_\\').'%';

        return $query->where(static fn (Builder $duty) => $duty
            ->where('manual_title', 'ilike', $like)
            ->orWhere('manual_title_ar', 'ilike', $like)
            ->orWhereHas('rule', static fn (Builder $rule) => $rule
                ->where(static fn (Builder $title) => $title->where('title', 'ilike', $like)->orWhere('title_ar', 'ilike', $like))));
    }

    /** Obligations whose applicability was decided either way. Never `where('applicability', '!=', 'no')`. */
    public function scopeDecided(Builder $query): Builder
    {
        return $query->whereIn('applicability', ['yes', 'no']);
    }

    /**
     * Due before today, on the calendar each obligation itself is due by.
     *
     * Compared in the database, row by row, because one list can hold a filing due in Dubai and one
     * due in Kuwait, and at eleven at night in one of them it is already tomorrow.
     *
     * What nothing is recorded about is not late, and is left out unless it is asked for.
     */
    public function scopePastDueAt(Builder $query, CarbonInterface $instant, bool $withUntold = false): Builder
    {
        return $query->whereNotNull('due_on')
            ->whereRaw('due_on < (cast(? as timestamptz) at time zone due_timezone)::date', [$instant->toIso8601String()])
            ->when(! $withUntold, static fn (Builder $q): Builder => $q->exceptUntold());
    }

    /** {@see self::isUntold()}, asked of the database. */
    public function scopeUntold(Builder $query): Builder
    {
        return $query->where('status_because', StatusJudgement::NOTHING_RECORDED)->where('compliance_status', self::UNKNOWN);
    }

    public function scopeExceptUntold(Builder $query): Builder
    {
        return $query->whereRaw(
            '(status_because is distinct from ? or compliance_status <> ?)',
            [StatusJudgement::NOTHING_RECORDED, self::UNKNOWN],
        );
    }

    /**
     * Those come after what somebody still has to do: they are years of returns that were over before
     * anybody looked.
     */
    public function scopeUntoldLast(Builder $query): Builder
    {
        return $query->orderByRaw(
            'coalesce(status_because = ? and compliance_status = ?, false)',
            [StatusJudgement::NOTHING_RECORDED, self::UNKNOWN],
        );
    }

    /**
     * Whether it asks the company to register, because it passed a limit. Its last day is counted from the day
     * the limit was passed, and nothing is filed for the days the limit is measured over.
     */
    public function isToRegister(): bool
    {
        return $this->rule?->kind === RuleOutcome::REGISTRATION_THRESHOLD;
    }

    /** Leaves those out, for whoever reads a duty as a return of its period. */
    public function scopeExceptToRegister(Builder $query): Builder
    {
        return $query->whereDoesntHave('rule', static fn (Builder $rule): Builder => $rule->where('kind', RuleOutcome::REGISTRATION_THRESHOLD));
    }

    /** Due from today to `$days` days from now, each on its own calendar. */
    public function scopeDueWithin(Builder $query, CarbonInterface $instant, int $days): Builder
    {
        return $query->whereNotNull('due_on')->whereRaw(
            'due_on between (cast(? as timestamptz) at time zone due_timezone)::date'
            .' and (cast(? as timestamptz) at time zone due_timezone)::date + ?::int',
            [$instant->toIso8601String(), $instant->toIso8601String(), $days],
        );
    }

    /** Due on or before a date and not yet settled. The calendar's query. */
    public function scopeDueBy(Builder $query, string $date): Builder
    {
        return $query->whereNotNull('due_on')
            ->whereDate('due_on', '<=', $date)
            ->whereNotIn('lifecycle_state', [self::CLOSED, self::ACCEPTED]);
    }
}
