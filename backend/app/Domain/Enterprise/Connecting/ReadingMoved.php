<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Connecting;

use App\Domain\Connect\Runs\Stops;
use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;
use Illuminate\Support\Facades\DB;

/**
 * How far something was read, a stop, a right or a row that was laid aside is another one. That something is late or
 * ends soon comes with the hour and not with a row, so an answer about it is not kept for longer than a few minutes.
 */
final readonly class ReadingMoved implements SaysWhatMoved
{
    private const MINUTES = 5;

    public function __construct(private Stops $stops) {}

    public function mark(array $companies, array $datasets): string
    {
        if (! in_array('connect', $datasets, true)) {
            return '';
        }

        $marks = array_map(static fn (string $table, string $what): string => (string) DB::table($table)->whereIn('legal_entity_id', $companies)->selectRaw("md5(string_agg(concat_ws('/', id, {$what}), ',' order by id)) as mark")->value('mark'), ...[
            ['connect_accounts', 'connect_streams', 'connect_stops'],
            ['state, state_why, name, lock_version, failing_since, failing_why, answered_at', 'is_on, state, why, late_since, whole_at, updated_at', 'until, lifted_at'],
        ]);

        return implode('/', [
            ...$marks, DB::table('connect_refused')->whereIn('legal_entity_id', $companies)->where('state', 'open')->count(),
            json_encode($this->stops->everywhere()), intdiv(now()->getTimestamp(), 60 * self::MINUTES),
        ]);
    }
}
