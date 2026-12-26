<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What was carried out about an advice on the staff, with the reasons the advice rested on that day. Only added to. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workforce_advice_taken', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->string('kind', 20);
            $table->unsignedBigInteger('deployment_id');
            $table->unsignedBigInteger('with_id')->nullable();
            $table->jsonb('because');
            // What was done: to whom, by which version or how many pieces of work, and its place in the record of the office.
            $table->string('did', 20);
            $table->unsignedBigInteger('done_to_id');
            $table->unsignedInteger('count')->nullable();
            $table->unsignedBigInteger('event_seq')->nullable();
            $table->foreignId('by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('advised_at');
            $table->timestampTz('at');
            $table->char('note', 64);
            foreach (['deployment_id', 'with_id', 'done_to_id'] as $of) {
                $table->foreign([$of, 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
                $table->index([$of, 'office_id']);
            }
            $table->unique(['office_id', 'note']);
            $table->index(['office_id', 'done_to_id', 'event_seq']);
        });
        DB::statement("alter table workforce_advice_taken add constraint workforce_advice_taken_said check (kind in ('train', 'specialise', 'join', 'move_work', 'hold', 'retire', 'share') and did in ('version_begun', 'trial_begun', 'work_moved', 'paused', 'retired', 'shared_begun'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('workforce_advice_taken');
    }
};
