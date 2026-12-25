<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The house of an office, by versions: one is current, the ones before are kept as they were, and somebody may have a
 * draft that began from one of them. Beside it who sits where: one row for whoever belongs to the office, employee or
 * colleague, kept when they leave, so that whoever comes back finds the desk they had. And the rooms an office kept to
 * use them again: walls and furniture, without anybody in them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workforce_layouts', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            // Drafts have none: a number is given with publishing.
            $table->unsignedInteger('number')->nullable();
            $table->string('state', 8);
            $table->jsonb('body');
            // Rooms nobody sits in now, with the day it began.
            $table->jsonb('empty')->default('{}');
            // What whoever arranges is to know: a desk that was added, a room that was opened, somebody without a place.
            $table->jsonb('told')->default('[]');
            $table->unsignedInteger('from_number')->nullable();
            $table->string('why', 48);
            $table->string('note', 500)->nullable();
            // Null where the office did it by itself.
            $table->foreignId('made_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();
            $table->unique(['id', 'office_id']);
            $table->unique(['office_id', 'number']);
            $table->index('made_by');
        });
        DB::statement("ALTER TABLE workforce_layouts
            ADD CONSTRAINT workforce_layouts_state_known CHECK (state IN ('draft', 'current', 'past')),
            ADD CONSTRAINT workforce_layouts_a_draft_is_somebodys CHECK (state <> 'draft' OR made_by IS NOT NULL),
            ADD CONSTRAINT workforce_layouts_numbered_once_published CHECK ((state = 'draft') = (number IS NULL) AND (state = 'draft') = (published_at IS NULL)),
            ADD CONSTRAINT workforce_layouts_counted CHECK (number > 0 AND lock_version > 0)");
        DB::statement("CREATE UNIQUE INDEX workforce_layouts_one_is_current ON workforce_layouts (office_id) WHERE state = 'current'");
        DB::statement("CREATE UNIQUE INDEX workforce_layouts_one_draft_each ON workforce_layouts (office_id, made_by) WHERE state = 'draft'");

        Schema::create('workforce_seats', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->unsignedBigInteger('deployment_id')->nullable();
            $table->unsignedBigInteger('person_id')->nullable();
            $table->string('room', 24);
            $table->string('seat', 64);
            // As what they were given it; where that changes, another desk may be theirs.
            $table->unsignedBigInteger('department_id')->nullable();
            $table->string('sits_as', 12)->default('member');
            $table->boolean('by_hand')->default(false);
            $table->timestampTz('since');
            $table->timestampTz('left_at')->nullable();
            $table->timestampsTz();
            $table->unique(['office_id', 'deployment_id']);
            $table->unique(['office_id', 'person_id']);
            $table->index('deployment_id');
            $table->index('person_id');
            $table->index('department_id');
            $table->foreign(['deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['person_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_people')->restrictOnDelete();
            $table->foreign(['department_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_departments')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_seats
            ADD CONSTRAINT workforce_seats_of_one CHECK (num_nonnulls(deployment_id, person_id) = 1),
            ADD CONSTRAINT workforce_seats_sits_as_known CHECK (sits_as IN ('member', 'leads', 'direction', 'officer', 'auditor', 'shared'))");
        DB::statement('CREATE UNIQUE INDEX workforce_seats_one_at_a_desk ON workforce_seats (office_id, seat) WHERE left_at IS NULL');

        Schema::create('workforce_room_sets', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->string('name_en', 80);
            $table->string('name_ar', 80);
            $table->string('kind', 12);
            // Walls, door and furniture by their place in the room; nobody, no department and no number.
            $table->jsonb('body');
            $table->foreignId('made_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
            $table->index(['office_id', 'archived_at']);
            $table->index('made_by');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workforce_room_sets');
        Schema::dropIfExists('workforce_seats');
        Schema::dropIfExists('workforce_layouts');
    }
};
