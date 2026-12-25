<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * A figure is read from its engine each time, so what was noted from one is never kept as a fact. And somebody may
 * propose to keep the words of an item and to change for what or until when they hold: until that is agreed to, the
 * same words stand once in use and once waiting.
 */
return new class extends Migration
{
    private const PLACE = '(office_id, layer, coalesce(department_id, 0), coalesce(deployment_id, 0), digest';

    public function up(): void
    {
        DB::statement("ALTER TABLE workforce_knowledge ADD CONSTRAINT workforce_knowledge_a_figure_is_no_fact CHECK (kind <> 'fact' OR source_kind IS DISTINCT FROM 'figure')");
        DB::statement('DROP INDEX workforce_knowledge_said_once');
        DB::statement('CREATE UNIQUE INDEX workforce_knowledge_said_once ON workforce_knowledge '.self::PLACE.", state) WHERE state IN ('proposed', 'approved')");
    }

    public function down(): void
    {
        DB::statement("UPDATE workforce_knowledge AS waits SET state = 'refused', decided_at = now() FROM workforce_knowledge AS holds
            WHERE waits.state = 'proposed' AND holds.state = 'approved' AND holds.id = waits.replaces_id AND holds.digest = waits.digest");
        DB::statement('DROP INDEX workforce_knowledge_said_once');
        DB::statement('CREATE UNIQUE INDEX workforce_knowledge_said_once ON workforce_knowledge '.self::PLACE.") WHERE state IN ('proposed', 'approved')");
        DB::statement('ALTER TABLE workforce_knowledge DROP CONSTRAINT workforce_knowledge_a_figure_is_no_fact');
    }
};
