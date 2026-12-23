<?php

declare(strict_types=1);

use App\Models\ApprovalEvent;
use App\Models\ClosingPeriod;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who prepared a period, each time it was approved, and what was accepted as missing from it.
 *
 * All three are records of this platform about its own process. Nothing here locks a period, posts an
 * entry or changes anything in the books it was read from.
 */
return new class extends Migration
{
    /** The acts on the trail that are work on a period, by whether the period is their subject. */
    private const WORK = [
        'legal.closing_item_completed', 'legal.closing_item_completed_withdrawn',
        'legal.closing_missing_data_raised', 'legal.closing_missing_data_answered',
        'legal.closing_finding_explained', 'legal.closing_finding_explained_withdrawn',
        'legal.closing_document_attached', 'legal.closing_document_attached_withdrawn',
    ];

    public function up(): void
    {
        // Taking an approval back is a record of its own beside the approval, and there is one at most.
        DB::statement('alter table approval_events drop constraint if exists approval_events_action_known');
        DB::statement('alter table approval_events add constraint approval_events_action_known check (action in ('
            .implode(', ', array_map(static fn (string $action): string => "'{$action}'", ApprovalEvent::ACTIONS)).'))');
        DB::statement("create unique index approval_events_taken_back_once on approval_events (approval_id) where action = 'taken_back'");

        $this->whoPrepared();
        $this->versions();
        $this->exceptions();
        $this->whatWasApprovedBefore();
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_closing_exceptions');
        Schema::dropIfExists('legal_closing_versions');
        Schema::table('legal_closing_periods', static function (Blueprint $table): void {
            $table->dropColumn('prepared_by');
        });
        DB::statement('drop index if exists approval_events_taken_back_once');
    }

    private function whoPrepared(): void
    {
        Schema::table('legal_closing_periods', static function (Blueprint $table): void {
            // User ids. A closed account stays here as it stays on the trail.
            $table->jsonb('prepared_by')->default('[]');
        });

        DB::statement("alter table legal_closing_periods add constraint legal_closing_periods_prepared_by_a_list_of_people check (jsonb_typeof(prepared_by) = 'array')");

        // From the rows that still stand, and from the trail for the ones that were taken back.
        DB::statement(<<<'SQL'
            update legal_closing_periods
            set prepared_by = coalesce((
                select jsonb_agg(distinct hands.who order by hands.who)
                from (
                    select legal_closing_periods.opened_by as who
                    union all
                    select done.completed_by from legal_closing_checklist_items done where done.closing_period_id = legal_closing_periods.id
                    union all
                    select asked.raised_by from legal_closing_blockers asked where asked.closing_period_id = legal_closing_periods.id
                    union all
                    select told.answered_by from legal_closing_blockers told where told.closing_period_id = legal_closing_periods.id
                    union all
                    select said.explained_by from legal_closing_explanations said where said.closing_period_id = legal_closing_periods.id
                    union all
                    select added.attached_by from legal_closing_documents added where added.closing_period_id = legal_closing_periods.id
                    union all
                    select sent.requested_by from approvals sent
                    where sent.operation = 'legal.closing_period.review'
                        and sent.subject_type = :period and sent.subject_id = legal_closing_periods.id
                    union all
                    select worked.user_id from audit_logs worked
                    where worked.company_id = legal_closing_periods.company_id
                        and worked.action = any(string_to_array(:work, ','))
                        and worked.changes->>'closing_period_id' = legal_closing_periods.id::text
                ) hands
                where hands.who is not null
            ), '[]'::jsonb)
        SQL, ['period' => ClosingPeriod::class, 'work' => implode(',', self::WORK)]);
    }

    /** One row each time a period was approved by everybody it takes, with how that came to an end. */
    private function versions(): void
    {
        Schema::create('legal_closing_versions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('closing_period_id');
            $table->unsignedSmallInteger('number');

            $table->foreignId('approval_id')->nullable()->unique()->constrained('approvals')->nullOnDelete();
            $table->foreignId('second_approval_id')->nullable()->constrained('approvals')->nullOnDelete();

            // The state of the period it was, and the stored figures everybody signed.
            $table->char('source_fingerprint', 64);
            $table->char('figures_digest', 64)->nullable();
            $table->jsonb('prepared_by')->default('[]');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('approved_at');

            $table->timestampTz('ended_at')->nullable();
            $table->string('ended_because', 32)->nullable();
            // Nobody where the figures moved by themselves.
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('ended_note')->nullable();
            $table->timestampsTz();

            $table->unique(['closing_period_id', 'number'], 'legal_closing_versions_one_of_each_number');
            $table->index(['company_id', 'closing_period_id']);
        });

        $this->belongsToItsPeriod('legal_closing_versions');
        $this->check('legal_closing_versions', 'number_counts_from_one', 'number >= 1');
        $this->check('legal_closing_versions', 'fingerprint_is_lowercase_hex', "source_fingerprint ~ '^[0-9a-f]{64}$'");
        $this->check('legal_closing_versions', 'figures_is_lowercase_hex', "figures_digest is null or figures_digest ~ '^[0-9a-f]{64}$'");
        $this->check('legal_closing_versions', 'prepared_by_a_list_of_people', "jsonb_typeof(prepared_by) = 'array'");
        $this->check('legal_closing_versions', 'says_why_it_ended', '(ended_at is null) = (ended_because is null)');
        $this->check('legal_closing_versions', 'ended_because_known', "ended_because in ('reopened', 'approval_taken_back', 'exception_ended', 'figures_moved', 'not_recorded')");

        // A period is approved once at a time.
        DB::statement('create unique index legal_closing_versions_one_in_force on legal_closing_versions (closing_period_id) where ended_at is null');
    }

    /** What two approvers accepted as it is, for a reason and until a day. */
    private function exceptions(): void
    {
        Schema::create('legal_closing_exceptions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('closing_period_id');

            // The one thing it lifts, and what that said when it was asked about.
            $table->string('hold_reason', 64);
            $table->string('hold_subject', 128);
            $table->char('hold_digest', 64);
            $table->text('missing');
            $table->text('missing_ar');

            $table->text('because');
            $table->date('until');
            $table->foreignId('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('asked_at');

            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->string('ended_because', 32)->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['company_id', 'closing_period_id']);
        });

        $this->belongsToItsPeriod('legal_closing_exceptions');
        $this->check('legal_closing_exceptions', 'digest_is_lowercase_hex', "hold_digest ~ '^[0-9a-f]{64}$'");
        $this->check('legal_closing_exceptions', 'says_what_and_why', "btrim(missing) <> '' and btrim(missing_ar) <> '' and btrim(because) <> ''");
        $this->check('legal_closing_exceptions', 'says_why_it_ended', '(ended_at is null) = (ended_because is null)');
        $this->check('legal_closing_exceptions', 'ended_because_known', "ended_because in ('refused', 'taken_back', 'withdrawn', 'ran_out')");

        // One at a time for one thing, whether it is still asked about or accepted already.
        DB::statement('create unique index legal_closing_exceptions_one_for_each_hold on legal_closing_exceptions (closing_period_id, hold_digest) where ended_at is null');
    }

    /**
     * The approvals that were given before versions were kept, in the order they were given.
     *
     * How one ended is taken from the trail where the trail says so. Where it does not, that is what
     * the row says, and nothing is made up for it.
     */
    private function whatWasApprovedBefore(): void
    {
        $given = DB::table('approvals')
            ->where('operation', 'legal.closing_period.approve')
            ->where('status', 'approved')
            ->where('subject_type', ClosingPeriod::class)
            ->whereNotNull('company_id')
            ->orderBy('decided_at')->orderBy('id')
            ->get(['id', 'company_id', 'subject_id', 'subject_version', 'payload', 'decided_at'])
            ->groupBy('subject_id');

        foreach ($given as $id => $approvals) {
            $period = DB::table('legal_closing_periods')->where('id', $id)->first(['id', 'company_id', 'status', 'prepared_by', 'updated_at']);

            if ($period === null) {
                continue;
            }

            foreach ($approvals->values() as $at => $approval) {
                $next = $approvals->values()[$at + 1] ?? null;
                $stands = $next === null && $period->status === 'approved';

                DB::table('legal_closing_versions')->insert([
                    'company_id' => $period->company_id,
                    'closing_period_id' => $period->id,
                    'number' => $at + 1,
                    'approval_id' => $approval->id,
                    'source_fingerprint' => $approval->subject_version,
                    'figures_digest' => json_decode((string) $approval->payload, true)['figures_digest'] ?? null,
                    'prepared_by' => $period->prepared_by,
                    'reviewed_by' => DB::table('approvals')
                        ->where('operation', 'legal.closing_period.review')->where('status', 'approved')
                        ->where('subject_type', ClosingPeriod::class)->where('subject_id', $period->id)
                        ->where('subject_version', $approval->subject_version)
                        ->orderByDesc('id')->value('decided_by'),
                    'approved_at' => $approval->decided_at,
                    ...($stands ? [] : $this->howItEnded($period, (string) $approval->decided_at, $next?->decided_at)),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    /** @return array{ended_at: mixed, ended_because: string, ended_by: mixed} */
    private function howItEnded(object $period, string $from, ?string $until): array
    {
        $act = DB::table('audit_logs')
            ->where('company_id', $period->company_id)
            ->where('subject_type', ClosingPeriod::class)
            ->where('subject_id', (string) $period->id)
            ->whereIn('action', ['legal.closing_period_reopened', 'legal.closing_approval_lapsed'])
            ->whereRaw("created_at >= (?::timestamptz at time zone 'utc')", [$from])
            ->when($until !== null, static fn ($query) => $query->whereRaw("created_at <= (?::timestamptz at time zone 'utc')", [$until]))
            ->orderBy('id')
            ->first(['action', 'user_id', 'created_at']);

        return match (true) {
            $act === null => ['ended_at' => $until ?? $period->updated_at ?? now(), 'ended_because' => 'not_recorded', 'ended_by' => null],
            $act->action === 'legal.closing_period_reopened' => ['ended_at' => $act->created_at.'+00', 'ended_because' => 'reopened', 'ended_by' => $act->user_id],
            default => ['ended_at' => $act->created_at.'+00', 'ended_because' => 'figures_moved', 'ended_by' => null],
        };
    }

    /** The composite key into the period, so that a row cannot name another company's close. */
    private function belongsToItsPeriod(string $table): void
    {
        DB::statement("alter table {$table} add constraint {$table}_period_foreign foreign key (closing_period_id, company_id) references legal_closing_periods (id, company_id) on delete cascade");
    }

    private function check(string $table, string $name, string $rule): void
    {
        DB::statement("alter table {$table} add constraint {$table}_{$name} check ({$rule})");
    }
};
