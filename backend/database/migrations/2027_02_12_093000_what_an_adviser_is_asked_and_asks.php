<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The work between a business and its adviser: a verdict asked for, a question or a paper asked
 * back, and the notes either writes.
 *
 * None of it moves the record it is about. A verdict stays beside the version it was given on, and
 * the work itself is one task on the one board, so it is in the same inbox as everything else.
 */
return new class extends Migration
{
    private const SUBJECTS = "'obligation', 'filing', 'rule_version', 'report'";

    private const KINDS_BEFORE = [
        'obligation_filing', 'obligation_evidence', 'obligation_review', 'source_review', 'rule_review',
        'registration_renewal', 'general', 'risk_corrective_action', 'recall_action', 'correspondence_action',
        'audit_remediation', 'audit_review', 'compliance_review', 'guardrail_escalation', 'guardrail_remediation',
        'lifecycle_stage',
    ];

    private const KINDS_ADDED = ['adviser_review', 'adviser_request'];

    public function up(): void
    {
        Schema::create('legal_advice_reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->foreignId('engagement_id')->constrained('user_legal_entity_access')->restrictOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('asked_at');
            $table->string('subject_kind', 16);
            $table->unsignedBigInteger('subject_id');
            // What the record said on the day it was asked about, as facts and as one digest of them.
            $table->jsonb('subject_facts');
            $table->char('asked_digest', 64);
            $table->text('question')->nullable();
            $table->date('wanted_by')->nullable();
            $table->string('state', 12)->default('open');
            $table->string('verdict', 12)->nullable();
            $table->text('remarks')->nullable();
            // What was in front of the adviser when they answered, which may not be what was asked about.
            $table->jsonb('answered_facts')->nullable();
            $table->char('answered_digest', 64)->nullable();
            $table->timestampTz('answered_at')->nullable();
            // The standing they signed on, and how it read that day: a record of it may be withdrawn later.
            $table->foreignId('standing_id')->nullable()->constrained('advisor_standings')->restrictOnDelete();
            $table->string('signed_as', 400)->nullable();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->nullOnDelete();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->foreignId('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['legal_entity_id', 'state']);
            $table->index(['reviewer_id', 'state']);
            $table->index(['subject_kind', 'subject_id']);
        });

        foreach ([
            'subject_known' => 'check (subject_kind in ('.self::SUBJECTS.'))',
            'state_known' => "check (state in ('open', 'answered', 'withdrawn'))",
            'verdict_known' => "check (verdict is null or verdict in ('reviewed', 'queried', 'accepted'))",
            'digests_are_hex' => "check (asked_digest ~ '^[0-9a-f]{64}$' and (answered_digest is null or answered_digest ~ '^[0-9a-f]{64}$'))",
            // An answer names its verdict, its moment and the version it is about, or it is not one.
            'an_answer_is_whole' => "check ((state = 'answered') = (verdict is not null and answered_at is not null and answered_digest is not null and answered_facts is not null))",
            'a_question_says_why' => "check (verdict <> 'queried' or btrim(coalesce(remarks, '')) <> '')",
            'withdrawn_is_dated' => "check ((state = 'withdrawn') = (withdrawn_at is not null))",
            // Signing off a rule's text or a report claims a profession, and names the record of it.
            'a_sign_off_names_its_standing' => "check (verdict <> 'accepted' or subject_kind not in ('rule_version', 'report') or (standing_id is not null and signed_as is not null and approval_id is not null))",
        ] as $name => $rule) {
            DB::statement("alter table legal_advice_reviews add constraint legal_advice_reviews_{$name} {$rule}");
        }

        // The same thing is not asked of the same person twice at once.
        DB::statement("create unique index legal_advice_reviews_one_open on legal_advice_reviews (engagement_id, subject_kind, subject_id) where state = 'open'");

        Schema::create('legal_advice_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->foreignId('engagement_id')->constrained('user_legal_entity_access')->restrictOnDelete();
            $table->foreignId('asked_by')->constrained('users')->restrictOnDelete();
            $table->string('kind', 16);
            $table->string('title', 200);
            $table->text('detail')->nullable();
            $table->string('subject_kind', 16)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->date('needed_on')->nullable();
            $table->foreignId('asked_of')->nullable()->constrained('users')->nullOnDelete();
            // The same question asked again finds the first one, whoever's screen it was asked from.
            $table->char('dedupe_key', 64);
            $table->string('state', 12)->default('open');
            $table->text('answer')->nullable();
            $table->unsignedBigInteger('answer_document_id')->nullable();
            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('answered_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->index(['legal_entity_id', 'state']);
            $table->foreign(['answer_document_id', 'legal_entity_id'], 'legal_advice_requests_document_foreign')
                ->references(['id', 'legal_entity_id'])->on('legal_documents');
        });

        foreach ([
            'kind_known' => "check (kind in ('task', 'missing_data'))",
            'state_known' => "check (state in ('open', 'answered', 'closed', 'withdrawn'))",
            'title_is_not_blank' => "check (btrim(title) <> '')",
            'subject_is_whole' => 'check ((subject_kind is null) = (subject_id is null) and (subject_kind is null or subject_kind in ('.self::SUBJECTS.')))',
            'an_answer_is_whole' => "check (state not in ('answered', 'closed') or (answered_at is not null and (btrim(coalesce(answer, '')) <> '' or answer_document_id is not null)))",
            'closed_is_dated' => "check ((state in ('closed', 'withdrawn')) = (closed_at is not null))",
        ] as $name => $rule) {
            DB::statement("alter table legal_advice_requests add constraint legal_advice_requests_{$name} {$rule}");
        }

        DB::statement("create unique index legal_advice_requests_one_live on legal_advice_requests (legal_entity_id, engagement_id, dedupe_key) where state in ('open', 'answered')");

        Schema::create('legal_advice_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->foreignId('engagement_id')->constrained('user_legal_entity_access')->restrictOnDelete();
            $table->foreignId('written_by')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->string('subject_kind', 16)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            // Marked, it is absent for whoever may not read privileged papers. Not masked: absent.
            $table->timestampTz('privileged_at')->nullable();
            $table->foreignId('privileged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
            $table->index(['engagement_id', 'id']);
        });

        foreach ([
            'body_is_not_blank' => "check (btrim(body) <> '')",
            'subject_is_whole' => 'check ((subject_kind is null) = (subject_id is null) and (subject_kind is null or subject_kind in ('.self::SUBJECTS.')))',
        ] as $name => $rule) {
            DB::statement("alter table legal_advice_notes add constraint legal_advice_notes_{$name} {$rule}");
        }

        // Which engagement a paper came in under. One pipeline and one register: this is a column
        // on the paper that is there already.
        Schema::table('legal_documents', function (Blueprint $table): void {
            $table->foreignId('engagement_id')->nullable()->constrained('user_legal_entity_access')->nullOnDelete();
        });
        DB::statement('create index legal_documents_engagement_id_index on legal_documents (engagement_id) where engagement_id is not null');

        $this->kinds([...self::KINDS_BEFORE, ...self::KINDS_ADDED]);
    }

    public function down(): void
    {
        DB::table('tasks')->whereIn('kind', self::KINDS_ADDED)->delete();
        $this->kinds(self::KINDS_BEFORE);

        Schema::table('legal_documents', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('engagement_id');
        });

        Schema::dropIfExists('legal_advice_notes');
        Schema::dropIfExists('legal_advice_requests');
        Schema::dropIfExists('legal_advice_reviews');
    }

    /** @param  list<string>  $kinds */
    private function kinds(array $kinds): void
    {
        $list = "'".implode("', '", $kinds)."'";

        DB::statement('alter table tasks drop constraint tasks_kind_known');
        DB::statement("alter table tasks add constraint tasks_kind_known check (kind in ({$list}))");
    }
};
