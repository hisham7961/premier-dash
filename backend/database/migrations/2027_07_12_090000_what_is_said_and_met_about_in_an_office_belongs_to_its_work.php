<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workforce_meetings', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->string('kind', 12);
            $table->string('subject', 200);
            $table->text('aim');
            $table->jsonb('agenda')->default('[]');
            $table->jsonb('evidence')->default('[]');
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->string('state', 12);
            // Whoever leads it. An employee may ask for one, and a person says whether there is any.
            $table->foreignId('called_by')->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('asked_by_deployment_id')->nullable();
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('opened_at')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->timestampTz('last_did_at')->nullable();
            $table->string('outcome', 12)->nullable();
            $table->text('why')->nullable();
            // The room of the layout it is held in, while it is held.
            $table->string('room', 40)->nullable();
            $table->jsonb('limits')->default('{}');
            $table->boolean('keeps_words')->default(false);
            $table->char('confirmed_digest', 64)->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('confirmed_at')->nullable();
            $table->string('dedupe_key', 80)->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestampsTz();

            $table->unique(['id', 'office_id']);
            $table->unique(['office_id', 'dedupe_key']);
            $table->index(['office_id', 'state', 'starts_at']);
            foreach (['called_by', 'confirmed_by', 'asked_by_deployment_id', 'order_id', 'department_id', 'project_id'] as $points) {
                $table->index($points);
            }
            $table->foreign(['order_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
            $table->foreign(['department_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_departments')->restrictOnDelete();
            $table->foreign(['asked_by_deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_meetings
            ADD CONSTRAINT workforce_meetings_kind_known CHECK (kind IN ('work', 'review', 'planning')),
            ADD CONSTRAINT workforce_meetings_state_known CHECK (state IN ('asked', 'planned', 'open', 'ended', 'called_off', 'declined')),
            ADD CONSTRAINT workforce_meetings_is_asked_by_an_employee CHECK (state NOT IN ('asked', 'declined') OR asked_by_deployment_id IS NOT NULL),
            ADD CONSTRAINT workforce_meetings_runs_once_it_was_opened CHECK ((state IN ('open', 'ended')) = (opened_at IS NOT NULL)),
            ADD CONSTRAINT workforce_meetings_ends_with_an_outcome CHECK ((state = 'ended') = (outcome IS NOT NULL) AND (outcome IS NULL OR outcome IN ('ended', 'went_quiet')) AND (ended_at IS NOT NULL) = (state IN ('ended', 'called_off', 'declined'))),
            ADD CONSTRAINT workforce_meetings_is_confirmed_whole CHECK ((confirmed_digest IS NULL) = (confirmed_by IS NULL) AND (confirmed_by IS NULL) = (confirmed_at IS NULL) AND (confirmed_at IS NULL OR state = 'ended'))");
        DB::statement("CREATE UNIQUE INDEX workforce_meetings_one_in_a_room ON workforce_meetings (office_id, room) WHERE state = 'open' AND room IS NOT NULL");

        Schema::create('workforce_meeting_people', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('meeting_id');
            $table->foreignId('user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('deployment_id')->nullable();
            // Of a person: what they did, and nothing else says that they were there.
            $table->timestampTz('joined_at')->nullable();
            $table->timestampTz('last_did_at')->nullable();
            $table->timestampTz('left_at')->nullable();
            $table->boolean('agrees_to_keep')->nullable();
            // Of an employee: what it is asked for, and the piece of work that came of it.
            $table->text('asked_for')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->string('why_not', 80)->nullable();
            $table->timestampsTz();

            $table->unique(['meeting_id', 'user_id']);
            $table->unique(['meeting_id', 'deployment_id']);
            foreach (['office_id', 'user_id', 'deployment_id', 'order_id'] as $points) {
                $table->index($points);
            }
            $table->foreign(['meeting_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_meetings')->cascadeOnDelete();
            $table->foreign(['deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['order_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE workforce_meeting_people
            ADD CONSTRAINT workforce_meeting_people_is_one_of_both CHECK (num_nonnulls(user_id, deployment_id) = 1),
            ADD CONSTRAINT workforce_meeting_people_an_employee_is_not_present CHECK (deployment_id IS NULL OR num_nonnulls(joined_at, last_did_at, left_at, agrees_to_keep) = 0),
            ADD CONSTRAINT workforce_meeting_people_a_person_does_not_work_it_off CHECK (user_id IS NULL OR num_nonnulls(asked_for, order_id, why_not) = 0),
            ADD CONSTRAINT workforce_meeting_people_leaves_after_joining CHECK (left_at IS NULL OR joined_at IS NOT NULL)');

        Schema::create('workforce_meeting_items', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('meeting_id');
            $table->string('kind', 12);
            // Gone where nobody agreed to keep it, or its time was over.
            $table->text('words')->nullable();
            $table->timestampTz('words_gone_at')->nullable();
            $table->foreignId('by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('by_deployment_id')->nullable();
            $table->unsignedBigInteger('answers_id')->nullable();
            $table->jsonb('refs')->default('[]');
            $table->jsonb('needs')->default('[]');
            $table->string('state', 12);
            $table->string('belongs_to', 10)->default('here');
            $table->foreignId('to_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('to_deployment_id')->nullable();
            $table->date('due_on')->nullable();
            $table->unsignedBigInteger('order_id')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('note')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestampsTz();

            $table->unique(['id', 'meeting_id']);
            $table->index(['meeting_id', 'kind', 'id']);
            foreach (['office_id', 'by_user_id', 'by_deployment_id', 'answers_id', 'to_user_id', 'to_deployment_id', 'order_id', 'decided_by'] as $points) {
                $table->index($points);
            }
            $table->foreign(['meeting_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_meetings')->cascadeOnDelete();
            $table->foreign(['answers_id', 'meeting_id'])->references(['id', 'meeting_id'])->on('workforce_meeting_items')->restrictOnDelete();
            $table->foreign(['by_deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['to_deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['order_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_meeting_items
            ADD CONSTRAINT workforce_meeting_items_kind_known CHECK (kind IN ('said', 'evidence', 'question', 'option', 'disagreement', 'decision', 'action')),
            ADD CONSTRAINT workforce_meeting_items_state_known CHECK (state IN ('noted', 'open', 'answered', 'proposed', 'approved', 'refused', 'given', 'withdrawn')),
            ADD CONSTRAINT workforce_meeting_items_belongs_somewhere CHECK (belongs_to IN ('here', 'strategy', 'legal') AND (belongs_to = 'here' OR kind = 'decision')),
            ADD CONSTRAINT workforce_meeting_items_is_somebodys CHECK (num_nonnulls(by_user_id, by_deployment_id) = 1),
            ADD CONSTRAINT workforce_meeting_items_goes_to_one CHECK (num_nonnulls(to_user_id, to_deployment_id) <= 1),
            ADD CONSTRAINT workforce_meeting_items_words_are_there_or_gone CHECK ((words IS NULL) = (words_gone_at IS NOT NULL)),
            ADD CONSTRAINT workforce_meeting_items_is_decided_by_somebody CHECK (kind <> 'decision' OR (state IN ('approved', 'refused')) = (decided_by IS NOT NULL)),
            ADD CONSTRAINT workforce_meeting_items_is_decided_where_it_belongs CHECK (belongs_to = 'here' OR state NOT IN ('approved', 'refused')),
            ADD CONSTRAINT workforce_meeting_items_is_given_with_its_work CHECK ((state = 'given') = (order_id IS NOT NULL))");

        Schema::create('workforce_messages', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->string('kind', 14);
            // What it is about. There is none about nothing.
            $table->unsignedBigInteger('order_id')->nullable();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->unsignedBigInteger('meeting_id')->nullable();
            $table->foreignId('from_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('from_deployment_id')->nullable();
            $table->foreignId('on_behalf_of')->constrained('users')->restrictOnDelete();
            $table->foreignId('to_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedBigInteger('to_deployment_id')->nullable();
            $table->unsignedBigInteger('answers_id')->nullable();
            $table->text('words')->nullable();
            $table->timestampTz('words_gone_at')->nullable();
            $table->jsonb('refs')->default('[]');
            $table->jsonb('needs')->default('[]');
            // The work it asked for. What came of it stands there.
            $table->unsignedBigInteger('asked_order_id')->nullable();
            $table->string('dedupe_key', 80)->nullable();
            $table->timestampTz('created_at');

            $table->unique(['id', 'office_id']);
            $table->unique(['office_id', 'dedupe_key']);
            $table->index(['office_id', 'id']);
            foreach (['order_id', 'project_id', 'department_id', 'meeting_id', 'from_user_id', 'from_deployment_id', 'on_behalf_of', 'to_user_id', 'to_deployment_id', 'answers_id', 'asked_order_id'] as $points) {
                $table->index($points);
            }
            foreach (['order_id' => 'workforce_orders', 'asked_order_id' => 'workforce_orders', 'department_id' => 'workforce_departments', 'meeting_id' => 'workforce_meetings', 'from_deployment_id' => 'workforce_deployments', 'to_deployment_id' => 'workforce_deployments', 'answers_id' => 'workforce_messages'] as $column => $of) {
                $table->foreign([$column, 'office_id'])->references(['id', 'office_id'])->on($of)->restrictOnDelete();
            }
        });
        DB::statement("ALTER TABLE workforce_messages
            ADD CONSTRAINT workforce_messages_kind_known CHECK (kind IN ('request', 'answer', 'evidence', 'clarification', 'review', 'escalation', 'handover', 'note')),
            ADD CONSTRAINT workforce_messages_is_about_one_thing CHECK (num_nonnulls(order_id, project_id, department_id, meeting_id) = 1),
            ADD CONSTRAINT workforce_messages_is_from_one CHECK (num_nonnulls(from_user_id, from_deployment_id) = 1),
            ADD CONSTRAINT workforce_messages_goes_to_one_or_to_all CHECK (num_nonnulls(to_user_id, to_deployment_id) <= 1),
            ADD CONSTRAINT workforce_messages_words_are_there_or_gone CHECK ((words IS NULL) = (words_gone_at IS NOT NULL)),
            ADD CONSTRAINT workforce_messages_only_a_request_makes_work CHECK (asked_order_id IS NULL OR kind = 'request')");

        Schema::create('workforce_message_reads', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('message_id');
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('why', 10);
            // When a notice of it really stood in their inbox. Null: none did.
            $table->timestampTz('told_at')->nullable();
            $table->timestampTz('read_at')->nullable();
            $table->timestampTz('created_at');

            $table->unique(['message_id', 'user_id']);
            $table->index(['user_id', 'office_id', 'read_at']);
            $table->index('office_id');
            $table->foreign(['message_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_messages')->cascadeOnDelete();
        });
        DB::statement("ALTER TABLE workforce_message_reads ADD CONSTRAINT workforce_message_reads_why_known CHECK (why IN ('to_you', 'mention', 'team'))");

        Schema::table('workforce_orders', static function (Blueprint $table): void {
            $table->unsignedBigInteger('meeting_id')->nullable();
            // Work of a personal assistant is told to its person and to nobody else.
            $table->foreignId('private_to')->nullable()->constrained('users')->restrictOnDelete();
            $table->index('meeting_id');
            $table->index('private_to');
            $table->foreign(['meeting_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_meetings')->restrictOnDelete();
        });

        Schema::table('workforce_deployments', static function (Blueprint $table): void {
            // Of a personal assistant: what its person ticked, beginning with nothing. Null for every other employee.
            $table->jsonb('person_allows')->nullable();
            $table->timestampTz('person_allowed_at')->nullable();
        });
        DB::statement("UPDATE workforce_deployments SET person_allows = '[]' FROM workforce_employees AS who WHERE who.id = workforce_deployments.employee_id AND who.kind = 'personal'");
        DB::statement("UPDATE workforce_orders SET private_to = who.for_user_id FROM workforce_deployments AS place JOIN workforce_employees AS who ON who.id = place.employee_id WHERE place.id = workforce_orders.deployment_id AND who.kind = 'personal' AND who.for_user_id = workforce_orders.on_behalf_of");
    }

    public function down(): void
    {
        Schema::table('workforce_deployments', static fn (Blueprint $table) => $table->dropColumn(['person_allows', 'person_allowed_at']));
        Schema::table('workforce_orders', static function (Blueprint $table): void {
            $table->dropForeign(['meeting_id', 'office_id']);
            $table->dropConstrainedForeignId('private_to');
            $table->dropColumn('meeting_id');
        });
        foreach (['workforce_message_reads', 'workforce_messages', 'workforce_meeting_items', 'workforce_meeting_people', 'workforce_meetings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
