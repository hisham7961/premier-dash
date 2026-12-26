<?php

declare(strict_types=1);

use App\Domain\Fabric\Identity\Keys;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * An offer and a line of an order are found by what they call their article, without reading every one of a source.
 * The expression is that of `Keys`, or the index would be of no use.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['listings', 'order_lines'] as $dataset) {
            DB::statement("CREATE INDEX fabric_{$dataset}_of_a_thing ON fabric_{$dataset} (connect_source_id, (".Keys::sql('product', $dataset, 'fabric_'.$dataset).'))');
        }
    }

    public function down(): void
    {
        foreach (['listings', 'order_lines'] as $dataset) {
            DB::statement("DROP INDEX IF EXISTS fabric_{$dataset}_of_a_thing");
        }
    }
};
