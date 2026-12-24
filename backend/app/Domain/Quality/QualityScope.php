<?php

declare(strict_types=1);

namespace App\Domain\Quality;

use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Which connections and which companies a quality run covers, resolved once.
 *
 * §30 asks for *"global and per-connection views"* and *"independent company views"*. All three are
 * this one object with a different filter: the global view is every company the reader was granted,
 * a connection view is those of them that belong to one connection, a company view is one of them.
 * Narrowing happens here and nowhere else, so no check can widen its own scope by writing its own
 * query — the ids a check receives are the ids it may read, which is the same rule the analytics
 * engine works under.
 *
 * A connection appears only through the companies the reader holds. There is deliberately no path
 * from "this reader may see the admin pages" to "this reader may see every company's data quality":
 * the quality of a company's data is a statement about that company's records.
 */
final class QualityScope
{
    /**
     * @param  list<int>  $companyIds
     * @param  array<int, string>  $companyNames  id → name
     * @param  array<int, string>  $connectionNames  id → name
     * @param  array<int, list<int>>  $companiesByConnection  connection id → company ids
     */
    private function __construct(
        public readonly array $companyIds,
        public readonly array $companyNames,
        public readonly array $connectionNames,
        public readonly array $companiesByConnection,
        public readonly User $user,
    ) {}

    /**
     * @param  list<int>  $companyIds  already resolved against what the reader was granted
     */
    public static function of(User $user, array $companyIds, ?int $connectionId = null): self
    {
        $rows = $companyIds === []
            ? collect()
            : Company::query()
                ->withoutGlobalScopes()
                ->whereIn('id', $companyIds)
                ->when($connectionId !== null, static fn ($q) => $q->where('odoo_connection_id', $connectionId))
                ->get(['id', 'name', 'odoo_connection_id']);

        $names = [];
        $byConnection = [];

        foreach ($rows as $row) {
            $names[(int) $row->id] = (string) $row->name;
            $byConnection[(int) $row->odoo_connection_id][] = (int) $row->id;
        }

        $connectionNames = $byConnection === []
            ? []
            : OdooConnection::query()
                ->whereIn('id', array_keys($byConnection))
                ->pluck('name', 'id')
                ->map(static fn ($n): string => (string) $n)
                ->all();

        return new self(
            array_map(intval(...), array_keys($names)),
            $names,
            $connectionNames,
            $byConnection,
            $user,
        );
    }

    /**
     * For what is worked out before anybody asked. The reader it carries is nobody and may see nothing, so a
     * check that did ask who is reading would leave out and never let through.
     *
     * @param  list<int>  $companyIds
     */
    public static function onNobodysBehalf(array $companyIds, int $connectionId): self
    {
        return self::of(new User, $companyIds, $connectionId);
    }

    public function isEmpty(): bool
    {
        return $this->companyIds === [];
    }

    /** @return list<int> */
    public function connectionIds(): array
    {
        return array_map(intval(...), array_keys($this->connectionNames));
    }

    public function companyName(?int $id): ?string
    {
        return $id === null ? null : ($this->companyNames[$id] ?? null);
    }

    public function connectionName(?int $id): ?string
    {
        return $id === null ? null : ($this->connectionNames[$id] ?? null);
    }

    /**
     * The connection a company belongs to, for a finding measured per company.
     */
    public function connectionOf(int $companyId): ?int
    {
        foreach ($this->companiesByConnection as $connectionId => $companies) {
            if (in_array($companyId, $companies, true)) {
                return (int) $connectionId;
            }
        }

        return null;
    }

    /**
     * A query over a company-scoped mirror table, narrowed to this scope.
     *
     * Every check that reads the mirror goes through this rather than building its own `whereIn`:
     * a check that forgot the filter would report another company's records to this reader, which
     * §27 forbids through *"aggregates"* and *"chart datasets"* as firmly as through a direct read.
     */
    /**
     * What this report covered, so a reader can tell a clean page from a narrow one.
     *
     * A finding list is only meaningful next to the set of companies it was asked about. Two
     * readers of the same connection see different pages when they hold different companies, and
     * without this they would have no way to know which of the two they are looking at.
     *
     * @return array<string, mixed>
     */
    public function describe(): array
    {
        return [
            'companies' => array_map(
                fn (int $id): array => ['id' => $id, 'name' => $this->companyName($id)],
                $this->companyIds,
            ),
            'connections' => array_map(
                fn (int $id): array => ['id' => $id, 'name' => $this->connectionName($id)],
                $this->connectionIds(),
            ),
        ];
    }

    public function table(string $table, string $alias = 't'): Builder
    {
        return DB::table($table.' as '.$alias)->whereIn($alias.'.company_id', $this->companyIds);
    }
}
