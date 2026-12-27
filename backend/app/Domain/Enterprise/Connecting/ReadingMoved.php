<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Connecting;

use App\Domain\Connect\Runs\Stops;
use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * How far something was read, a stop, a right or a row that was laid aside is another one. That something is late or
 * ends soon comes with the hour and not with a row, so an answer about it is not kept for longer than a few minutes.
 */
final readonly class ReadingMoved implements SaysWhatMoved
{
    private const MINUTES = 5;

    public function __construct(private Stops $stops) {}

    public function mark(array $companies, array $datasets): array
    {
        if (! in_array('connect', $datasets, true)) {
            return [];
        }

        $of = static fn (string $table): Builder => DB::table($table)->whereIn('legal_entity_id', $companies);
        $marks = array_map(static fn (string $table, string $what): Builder => $of($table)->selectRaw("md5(string_agg(concat_ws('/', id, {$what}), ',' order by id))"), ...[
            ['connect_accounts', 'connect_streams', 'connect_stops'],
            ['state, state_why, name, lock_version, failing_since, failing_why, answered_at', 'is_on, state, why, late_since, whole_at, updated_at', 'until, lifted_at'],
        ]);

        return [
            ...$marks, $of('connect_refused')->where('state', 'open')->selectRaw('count(*)'),
            (string) json_encode($this->stops->everywhere()), (string) intdiv(now()->getTimestamp(), 60 * self::MINUTES),
        ];
    }
}
