<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Modules\Records\RecordVocabulary;
use App\Domain\Legal\Work\TaskSubjects;
use App\Models\Scopes\TaskScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Somebody is doing something about this, and here is how far they got.
 *
 * The other half of §7's workflow primitive. `Approval` records a decision; this records work. They
 * are shaped alike on purpose — the same polymorphic subject, the same three-branch scope — because
 * they answer the same question about who may see a row.
 *
 * ## No statutory date lives here
 *
 * There is deliberately no `due_on`. A deadline belongs to the obligation, which derives it from a
 * reviewed `due_date` rule and names the rule version it came from. A copy on the task is a second
 * date that drifts the moment an authority moves a deadline and the nightly run re-dates the
 * obligation — and the drift shows as a task that looks early while the filing is late.
 *
 * `target_on` is the team's own working target and is never presented as a deadline.
 * {@see statutoryDueOn()} reads the real one through the subject.
 *
 * Every transition goes through `TaskBoard` in the Legal\Work domain, which is what keeps the
 * attribution CHECKs satisfiable — written as prose rather than an `@see` tag because pint's
 * `fully_qualified_strict_types` fixer turns a tag's class path into a real `use` statement.
 */
#[ScopedBy([TaskScope::class])]
class Task extends Model
{
    public const OPEN = 'open';

    public const IN_PROGRESS = 'in_progress';

    public const BLOCKED = 'blocked';

    public const DONE = 'done';

    public const CANCELLED = 'cancelled';

    /** @var list<string> */
    public const STATES = [self::OPEN, self::IN_PROGRESS, self::BLOCKED, self::DONE, self::CANCELLED];

    /** The states in which work has stopped for good. Nothing moves out of these. */
    public const SETTLED = [self::DONE, self::CANCELLED];

    /** The states in which work is still expected. */
    public const LIVE = [self::OPEN, self::IN_PROGRESS, self::BLOCKED];

    public const OBLIGATION_FILING = 'obligation_filing';

    public const OBLIGATION_EVIDENCE = 'obligation_evidence';

    public const OBLIGATION_REVIEW = 'obligation_review';

    public const SOURCE_REVIEW = 'source_review';

    /** A rule is in force on a text nobody compared with its original. Somebody compares it. */
    public const RULE_REVIEW = 'rule_review';

    public const REGISTRATION_RENEWAL = 'registration_renewal';

    /**
     * One step of a risk's remediation plan — R21.11.
     *
     * The one kind a subject may hold several of at once, and the only kind the database requires
     * an assignee for. Both facts are the same fact: a corrective action is written by a person as
     * part of a plan, so there are as many as the plan has steps and each one names who is doing
     * it. See `2027_01_16_090000_a_risk_has_as_many_corrective_actions_as_it_needs`.
     */
    public const RISK_CORRECTIVE_ACTION = 'risk_corrective_action';

    /** One thing somebody has to do about a recalled product. As plural, and as named, as the above. */
    public const RECALL_ACTION = 'recall_action';

    /** Something to do about a report that a product harmed somebody. As plural, and as named. */
    public const REPORT_ACTION = 'report_action';

    /** Something a product's papers ask for in one market: a registration to renew, a label to put right. */
    public const PRODUCT_FILE_ACTION = 'product_file_action';

    /** Something to do about an authority's letter: find a paper, write the answer, attend. */
    public const CORRESPONDENCE_ACTION = 'correspondence_action';

    /** A held operation nobody has answered in the time its policy allows. */
    public const GUARDRAIL_ESCALATION = 'guardrail_escalation';

    /** Putting right the record that led a guardrail to a wrong answer. */
    public const GUARDRAIL_REMEDIATION = 'guardrail_remediation';

    /** One step of forming a company or closing one: who does it and by when. The step keeps its proof. */
    public const LIFECYCLE_STAGE = 'lifecycle_stage';

    /** A verdict an adviser from outside was asked for. The only work they are ever given. */
    public const ADVISER_REVIEW = 'adviser_review';

    /** What an adviser needs from the business: something done, or a paper or a figure that is missing. */
    public const ADVISER_REQUEST = 'adviser_request';

    /** What the closing of a period is waiting for and somebody of the business has. */
    public const CLOSING_INFORMATION = 'closing_information';

    /** The kinds a subject may hold more than one live task of. */
    public const PLURAL_KINDS = [
        self::RISK_CORRECTIVE_ACTION, self::RECALL_ACTION, self::CORRESPONDENCE_ACTION,
        self::REPORT_ACTION, self::PRODUCT_FILE_ACTION,
    ];

    /**
     * The kinds whose words may name the people a record is about.
     *
     * Kept, wherever work is listed, from whoever may not read those words on the record it is about:
     * {@see self::kindsWithheldFrom()}.
     */
    public const NAMES_PARTIES = [
        self::RISK_CORRECTIVE_ACTION, self::AUDIT_REMEDIATION, self::CORRESPONDENCE_ACTION, self::ADVISER_REQUEST,
        self::REPORT_ACTION,
    ];

    /** The kinds that end with a decision on what they are about, and are not ticked off a list. */
    public const CLOSES_WITH_ITS_SUBJECT = [
        self::SOURCE_REVIEW, self::RULE_REVIEW, self::ADVISER_REVIEW, self::ADVISER_REQUEST, self::CLOSING_INFORMATION,
    ];

    /** The kinds the database refuses to leave unassigned. */
    public const MUST_BE_ASSIGNED = [
        self::RISK_CORRECTIVE_ACTION, self::RECALL_ACTION, self::REPORT_ACTION, self::PRODUCT_FILE_ACTION,
        self::CLOSING_INFORMATION,
    ];

    /** Somebody asked for what an audit found to be put right in the source system. */
    public const AUDIT_REMEDIATION = 'audit_remediation';

    /** The checks on the books found something nobody had seen before. */
    public const AUDIT_REVIEW = 'audit_review';

    /** Looking again at a compliance requirement or record and saying where it stands. */
    public const COMPLIANCE_REVIEW = 'compliance_review';

    /** The kinds that are done only once somebody says what was done, or files what proves it. */
    public const CLOSES_ON_EVIDENCE = [self::CORRESPONDENCE_ACTION];

    /** Something was given out and no answer came. Somebody finds out whether it arrived. */
    public const OUTWARD_ANSWER = 'outward_answer';

    public const GENERAL = 'general';

    /**
     * The kinds of legal work. What other modules give out is on `App\Domain\Legal\Work\TaskSubjects`.
     *
     * @var list<string>
     */
    public const KINDS = [
        self::OBLIGATION_FILING, self::OBLIGATION_EVIDENCE, self::OBLIGATION_REVIEW,
        self::SOURCE_REVIEW, self::RULE_REVIEW, self::REGISTRATION_RENEWAL, self::GENERAL,
        self::RISK_CORRECTIVE_ACTION, self::RECALL_ACTION, self::CORRESPONDENCE_ACTION,
        self::AUDIT_REMEDIATION, self::AUDIT_REVIEW, self::COMPLIANCE_REVIEW,
        self::GUARDRAIL_ESCALATION, self::GUARDRAIL_REMEDIATION,
        self::LIFECYCLE_STAGE, self::OUTWARD_ANSWER, self::ADVISER_REVIEW, self::ADVISER_REQUEST,
        self::REPORT_ACTION, self::PRODUCT_FILE_ACTION, self::CLOSING_INFORMATION,
    ];

    public const SCOPE_GLOBAL = 'global';

    public const SCOPE_COMPANY = 'company';

    public const SCOPE_LEGAL_ENTITY = 'legal_entity';

    /** Of a group. Work of one company stays filed under that company, whoever does it. */
    public const SCOPE_OFFICE = 'office';

    /** @var list<string> */
    public const SCOPE_KINDS = [self::SCOPE_GLOBAL, self::SCOPE_COMPANY, self::SCOPE_LEGAL_ENTITY, self::SCOPE_OFFICE];

    /** Somebody opened it. */
    public const BY_A_PERSON = 'person';

    /** A schedule opened it on somebody's standing instruction, or because something was found. */
    public const BY_A_SCHEDULE = 'schedule';

    /** The legal officer opened it by itself, in the run it names. */
    public const BY_THE_OFFICER = 'officer';

    /** An employee opened it, inside a piece of work somebody had asked for. */
    public const BY_THE_WORKFORCE = 'workforce';

    /** @var list<string> */
    public const ORIGINS = [self::BY_A_PERSON, self::BY_A_SCHEDULE, self::BY_THE_OFFICER, self::BY_THE_WORKFORCE];

    protected $guarded = ['id'];

    /** The run of the officer that opened it, where one did. */
    public function officerRun(): BelongsTo
    {
        return $this->belongsTo(LegalOfficerRun::class, 'legal_officer_run_id');
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public function legalEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to')->withTrashed();
    }

    public function assigner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by')->withTrashed();
    }

    public function completer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by')->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** What was filed to show the work was done, where a document was. */
    public function completionDocument(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'completion_document_id');
    }

    /**
     * The kinds whose words this reader is not told, though they may see that there is such work.
     *
     * Work about a report of harm takes what the report takes. Whoever is cleared to know who owns a
     * company is not cleared by that to know who was hurt. What an adviser is asked is read by whoever may
     * engage one, as on the page of the engagement.
     *
     * Whether the record behind one piece is closed to this reader is a second question. Whatever prints
     * work asks both of `App\Domain\Legal\Work\WorkIsAbout`.
     *
     * @return list<string>
     */
    public static function kindsWithheldFrom(?User $reader): array
    {
        return [
            ...($reader?->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES) === true ? [] : array_values(array_diff(self::NAMES_PARTIES, [self::REPORT_ACTION]))),
            ...($reader?->hasPermission(Permissions::LEGAL_VIEW_ADVERSE_EVENTS) === true ? [] : [self::REPORT_ACTION]),
            ...($reader?->hasPermission(Permissions::LEGAL_MANAGE_ADVISORS) === true ? [] : [self::ADVISER_REVIEW]),
            ...app(TaskSubjects::class)->closedTo($reader),
        ];
    }

    /**
     * A run of the legal officer put it on its holder's list, and nobody has handed it on since.
     *
     * The officer opens work and gives it in one go, on the authority of whoever let it work. That person's name
     * stands on the row, and they gave nobody anything. Whoever hands it on does so later, and is named for it.
     */
    public function wasGivenByTheOfficer(): bool
    {
        return $this->origin === self::BY_THE_OFFICER
            && $this->assigned_at !== null
            && abs($this->assigned_at->getTimestamp() - $this->created_at->getTimestamp()) <= 1;
    }

    /** Work has stopped on this, one way or the other. */
    public function isSettled(): bool
    {
        return in_array((string) $this->state, self::SETTLED, true);
    }

    /** Somebody is expected to do something about this. */
    public function isLive(): bool
    {
        return in_array((string) $this->state, self::LIVE, true);
    }

    /** This task is about nothing in particular, so no statute dates it. */
    public const DEADLINE_NONE = 'this_task_names_no_subject';

    /** The subject is not a kind of thing that falls due on a date. */
    public const DEADLINE_NOT_DATED = 'this_kind_of_subject_does_not_fall_due';

    /** The subject falls due, but no reviewed rule has dated this one. */
    public const DEADLINE_UNDATED = 'the_subject_states_no_date';

    /** A date was read off the subject and nobody has confirmed the reading. */
    public const DEADLINE_UNCONFIRMED = 'the_date_was_read_and_nobody_confirmed_it';

    /** There is a subject and it is dated, but this caller cannot read it. */
    public const DEADLINE_OUT_OF_REACH = 'the_subject_is_out_of_this_callers_reach';

    /**
     * The statutory date this task's subject falls due on, where its subject has one.
     *
     * Read through the subject rather than stored, so it cannot disagree with the obligation.
     *
     * Null is not an answer on its own. {@see deadlineAbsence()} says which of four things the null
     * means, and the fourth is the one that matters: a caller whose scope cannot reach the subject
     * gets null here, and reading that as "no deadline" is how a task with a filing date next week
     * comes to show nothing at all. §4 forbids a missing figure presented as a settled one, and a
     * date is a figure.
     */
    public function statutoryDueOn(): ?string
    {
        $subject = $this->subject;

        if ($subject instanceof LegalObligation) {
            return $subject->due_on?->toDateString();
        }

        if ($subject instanceof LegalRisk) {
            // The risk's own statutory deadline, read through the subject like every other date
            // here. A corrective action has no deadline of its own: the law's date belongs to the
            // violation, not to the step somebody chose to fix it with, and copying it onto the
            // task would make a changed deadline leave a stale copy behind on every action.
            return $subject->statutory_deadline?->toDateString();
        }

        if ($subject instanceof ComplianceRequirement) {
            // A date a person chose is their target and not the law's, so it is not repeated here.
            return $subject->due_rule_version_id === null ? null : $subject->due_on?->toDateString();
        }

        if ($subject instanceof ComplianceRecord) {
            $dated = $subject->relationLoaded('deadlines')
                ? $subject->deadlines->where('state', RecordVocabulary::CLOCK_DATED)
                : $subject->deadlines()->dated()->get();

            return $dated->sortBy('due_on')->first()?->due_on?->toDateString();
        }

        if ($subject instanceof LegalCorrespondence) {
            // The day the letter has to be answered by, once a person has confirmed it.
            return $subject->deadlineIsActionable() ? $subject->responseDueOn() : null;
        }

        return null;
    }

    /**
     * Why there is no statutory date, or null when there is one.
     *
     * The out-of-reach case is reachable and ordinary: `LegalEntityScope` fails closed for a caller
     * with no resolved reader, so a queue worker or a scheduled command reading a task outside
     * `LegalEntityContext::runUnscoped()` sees `subject_type` and `subject_id` on the row and no
     * subject behind them. Saying so is the difference between a gap and a false clean bill.
     */
    public function deadlineAbsence(): ?string
    {
        if ($this->subject_type === null) {
            return self::DEADLINE_NONE;
        }

        $subject = $this->subject;

        if ($subject === null) {
            return self::DEADLINE_OUT_OF_REACH;
        }

        if ($subject instanceof LegalRisk || $subject instanceof ComplianceRequirement || $subject instanceof ComplianceRecord) {
            return $this->statutoryDueOn() === null ? self::DEADLINE_UNDATED : null;
        }

        if ($subject instanceof LegalCorrespondence) {
            return match (true) {
                $subject->deadlineIsActionable() => null,
                $subject->response_due_at !== null => self::DEADLINE_UNCONFIRMED,
                default => self::DEADLINE_UNDATED,
            };
        }

        if (! $subject instanceof LegalObligation) {
            return self::DEADLINE_NOT_DATED;
        }

        return $subject->due_on === null ? self::DEADLINE_UNDATED : null;
    }

    /**
     * Whether the team's own target falls after the statutory date it is meant to meet.
     *
     * Not a constraint — the database cannot see the subject's date, and a trigger that joined to
     * find it would make every task write depend on the shape of every possible subject table. It is
     * a planning error, and showing it is more useful than refusing the write: somebody chose that
     * target for a reason and the reason may be that the deadline moved.
     *
     * False where no date was found, which includes the out-of-reach case — so a screen must ask
     * `deadlineAbsence()` before it prints this as "on schedule". A false here means "not shown to
     * miss", not "meets the deadline".
     */
    public function targetMissesTheDeadline(): bool
    {
        $statutory = $this->statutoryDueOn();

        if ($statutory === null || $this->target_on === null) {
            return false;
        }

        return $this->target_on->toDateString() > $statutory;
    }

    /**
     * What it is called, in both languages. A changed text goes by the name of its source, one that
     * has to be compared by that name and its own, and what a closing asks for by what was written
     * there; the rest were typed once, in whichever language that person works in.
     *
     * @return array{en: string, ar: string}
     */
    public function called(): array
    {
        $about = $this->subject;
        $registered = TaskSubjects::titleOf($this);
        $name = match (true) {
            $registered !== null => $registered['ar'],
            $this->kind === self::SOURCE_REVIEW && $about instanceof LegalSourceChange => $about->source?->name_ar,
            $this->kind === self::RULE_REVIEW && $about instanceof LegalSourceVersion && $about->source?->name_ar !== null => $about->source->name_ar.'، '.$about->version_label,
            $about instanceof ClosingBlocker => $about->subject_ar,
            default => null,
        };

        return ['en' => (string) $this->title, 'ar' => (string) ($name ?? $this->title)];
    }

    /**
     * With what it is about, and what that needs to say its own name.
     *
     * What a closing asks for is read past the companies being looked at. Work stays on the list of whoever
     * has it when they turn to another company, and there it still says what it is and where. Whoever may
     * see the work may open that company: the one is worked out from the other. What is kept within its legal
     * entity as well is named on that list by `Inbox`, which reads it over all its reader may open.
     *
     * @param  Builder<Task>  $query
     */
    public function scopeWithSubjectNamed(Builder $query): Builder
    {
        return $query->with(['subject' => static fn (MorphTo $subject): MorphTo => $subject->morphWith([
            LegalAuditRemediationRequest::class => ['finding'],
            LegalSourceChange::class => ['source'],
            LegalSourceVersion::class => ['source'],
            LegalObligation::class => ['rule'],
            // A list asks each of them for its day.
            ComplianceRecord::class => ['deadlines'],
            LegalAdviceReview::class => ['engagement'],
            LegalAdviceRequest::class => [
                'engagement',
                'closing' => static fn (BelongsTo $period): BelongsTo => $period->withoutCompanyScope()->with(['company', 'legalEntity']),
            ],
            ProductComplianceProfile::class => [
                'product' => static fn (BelongsTo $product): BelongsTo => $product->withoutCompanyScope()->select(['id', 'name']),
                'jurisdiction:id,name,name_ar',
            ],
        ])->constrain([
            ClosingBlocker::class => static fn (Builder $asked): Builder => $asked->withoutCompanyScope()
                ->with(['period' => static fn (BelongsTo $period): BelongsTo => $period->withoutCompanyScope()->with(['company', 'legalEntity'])]),
        ])]);
    }

    /** @param  Builder<Task>  $query */
    public function scopeLive(Builder $query): Builder
    {
        return $query->whereIn('state', self::LIVE);
    }

    /** @param  Builder<Task>  $query */
    public function scopeAssignedTo(Builder $query, int $userId): Builder
    {
        return $query->where('assigned_to', $userId);
    }

    /** @param  Builder<Task>  $query neither a person nor an employee has it */
    public function scopeHeldByNobody(Builder $query): Builder
    {
        return $query->whereNull('assigned_to')->whereNull('assigned_deployment_id');
    }

    /** @param  Builder<Task>  $query */
    public function scopeForSubject(Builder $query, Model $subject): Builder
    {
        return $query
            ->where('subject_type', $subject->getMorphClass())
            ->where('subject_id', $subject->getKey());
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'target_on' => 'date',
            'assigned_at' => 'datetime',
            'completed_at' => 'datetime',
            'progress_percent' => 'integer',
            'one_of_several' => 'boolean',
        ];
    }
}
