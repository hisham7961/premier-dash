<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Numbers of statistical offices are one more way to the web, with its own switch. */
return new class extends Migration
{
    public function up(): void
    {
        $this->knows("'browser', 'lists', 'named', 'service', 'model', 'statistics'", "'json_ld', 'microdata', 'open_graph', 'feed', 'site_map', 'table', 'markup', 'series'");
    }

    public function down(): void
    {
        DB::table('research_adapters')->where('key', 'statistics')->delete();
        $this->knows("'browser', 'lists', 'named', 'service', 'model'", "'json_ld', 'microdata', 'open_graph', 'feed', 'site_map', 'table', 'markup'");
    }

    private function knows(string $ways, string $methods): void
    {
        DB::statement('ALTER TABLE research_adapters DROP CONSTRAINT IF EXISTS research_adapters_key_known');
        DB::statement("ALTER TABLE research_adapters ADD CONSTRAINT research_adapters_key_known CHECK (key IN ({$ways}))");
        // What was read is never changed, also not on the way back. So the rows that are there are not asked again.
        DB::statement('ALTER TABLE research_observations DROP CONSTRAINT IF EXISTS research_observations_method_known');
        DB::statement("ALTER TABLE research_observations ADD CONSTRAINT research_observations_method_known CHECK (method IN ({$methods})) NOT VALID");
    }
};
