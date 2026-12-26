<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/** What a page asks of the database, for its owner and at the second time it is opened. */
trait CountsWhatIsAsked
{
    /** @return list<string> the tables of a center that are read to answer it, by how their names begin */
    private function ofTheCenter(string $address, string ...$tables): array
    {
        // A question about tasks may name one of these tables in a condition. What is counted is a question more.
        $met = array_map(static fn (string $one): string => preg_match('/^\(?select .*? from "?(\w+)/', $one, $its) === 1 ? $its[1] : '', $this->statements($address));

        return array_values(array_unique(array_filter($met, static fn (string $table): bool => array_any($tables, static fn (string $one): bool => str_starts_with($table, $one)))));
    }

    /** @return list<string> what the second reader asks: what is kept for some minutes is kept */
    private function statements(string $address): array
    {
        $this->actingAs($this->owner)->getJson($address)->assertOk();
        $this->app->forgetScopedInstances();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($this->owner)->getJson($address)->assertOk();
        DB::disableQueryLog();

        return array_column(DB::getQueryLog(), 'query');
    }
}
