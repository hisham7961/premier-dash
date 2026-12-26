<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\LegalEntityContext;
use App\Models\ConnectRefused;
use App\Models\ConnectRun;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What could not be taken in, kept aside with its reason until it comes in after all or somebody says that it need
 * not. Turned down for the same reason with every reading, it stays one thing to look at and counts how often.
 */
final readonly class Refusals
{
    /** So many different ones are kept of one page. A page that is wrong as a whole says so with these as well as with all. */
    private const OF_A_PAGE = 200;

    public function __construct(private AuditLogger $audit, private LegalEntityContext $entities) {}

    /**
     * Within the transaction of the page they came with.
     *
     * @param  list<array{key: ?string, why: string, field: ?string, given?: ?string}>  $refused
     * @return int how many of them nobody knew yet
     */
    public function keep(ConnectRun $run, string $dataset, array $refused): int
    {
        $its = [];

        foreach ($refused as $one) {
            $its[serialize([$one['key'], $one['why'], $one['field']])] ??= $one;
        }

        $new = 0;

        foreach (array_chunk(array_slice(array_values($its), 0, self::OF_A_PAGE), 100) as $some) {
            $rows = array_map(static fn (array $one): array => [
                $run->legal_entity_id, $run->connect_source_id, $run->connect_account_id, $run->id, 'row', $dataset, $one['key'] === null ? null : mb_substr($one['key'], 0, 191), self::code($one['why']),
                $one['field'] === null ? null : self::code($one['field']), isset($one['given']) ? mb_substr((string) $one['given'], 0, 32) : null,
            ], $some);

            $told = DB::select(
                'insert into connect_refused as kept (legal_entity_id, connect_source_id, connect_account_id, connect_run_id, kind, dataset, key, why, field, given, first_at, last_at, created_at, updated_at) values '
                .implode(', ', array_fill(0, count($rows), '(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, now(), now(), now(), now())'))
                ." on conflict (connect_source_id, dataset, coalesce(key, ''), why, coalesce(field, '')) where state = 'open' and kind = 'row'
                    do update set times = kept.times + 1, last_at = now(), updated_at = now(), connect_run_id = excluded.connect_run_id, given = excluded.given returning (xmax = 0) as is_new",
                array_merge(...$rows),
            );
            $new += count(array_filter($told, static fn (object $one): bool => (bool) $one->is_new));
        }

        return $new;
    }

    /**
     * These came in, so nothing of them waits any more.
     *
     * @param  list<string>  $keys
     */
    public function cameIn(ConnectRun $run, string $dataset, array $keys): void
    {
        if ($keys !== []) {
            ConnectRefused::query()->where('connect_source_id', $run->connect_source_id)->where('dataset', $dataset)->where('state', ConnectRefused::OPEN)
                ->whereIn('key', $keys)->update(['state' => ConnectRefused::PLAYED, 'ended_at' => now(), 'connect_run_id' => $run->id]);
        }
    }

    /** Somebody looked and says that it need not come in. It stays to be read, with who said so and why. */
    public function giveUp(ConnectRefused $refused, string $why, User $by): ConnectRefused
    {
        return $this->entities->runOnly((int) $refused->legal_entity_id, fn (): ConnectRefused => DB::transaction(function () use ($refused, $why, $by): ConnectRefused {
            $now = ConnectRefused::query()->lockForUpdate()->findOrFail($refused->id);

            if ($now->state !== ConnectRefused::OPEN) {
                throw new RunRefused('it_is_settled');
            }

            $now->update(['state' => ConnectRefused::GIVEN_UP, 'ended_at' => now(), 'ended_by' => (int) $by->id, 'ended_why' => $why]);
            $this->audit->log('enterprise.runs.given_up', $now, context: ['legal_entity_id' => (int) $now->legal_entity_id, 'source' => $now->connect_source_id, 'dataset' => $now->dataset, 'why' => $now->why], actor: $by);

            return $now;
        }));
    }

    /** A code as this platform writes them. Whatever else came in its place is not repeated. */
    public static function code(string $given): string
    {
        return preg_match('/^[a-z0-9_.]{1,64}$/D', $given) === 1 ? $given : 'other';
    }
}
