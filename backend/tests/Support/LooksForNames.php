<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Ai\Privacy\Minimiser;
use App\Domain\Ai\Tools\ToolResult;
use Illuminate\Support\Facades\DB;

/**
 * Who is called by name in what a lookup hands to a model.
 *
 * The names are read out of the tables the seed was written to and not out of a list kept beside it,
 * so a record added to a fixture is looked for without anybody thinking of it.
 */
trait LooksForNames
{
    /** Where this platform keeps what somebody or something is called. */
    private const NAMED_IN = [
        'companies' => ['name', 'display_name_override'],
        'partners' => ['name', 'display_name'],
        'products' => ['name'],
        'product_brands' => ['name', 'name_ar'],
        'legal_entities' => ['name', 'name_ar', 'short_name'],
        'legal_entity_establishments' => ['name'],
        'sales_orders' => ['partner_name', 'salesperson_name'],
        'invoices' => ['partner_name'],
        'purchase_orders' => ['partner_name'],
        'users' => ['name'],
    ];

    /** @return list<string> every name there is, the longest first */
    private function everyName(): array
    {
        $names = [];

        foreach (self::NAMED_IN as $table => $columns) {
            foreach ($columns as $column) {
                $names = [...$names, ...DB::table($table)->whereNotNull($column)->distinct()->pluck($column)->all()];
            }
        }

        $names = array_values(array_unique(array_filter(array_map(trim(...), $names), static fn (string $name): bool => mb_strlen($name) > 3)));
        usort($names, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        return $names;
    }

    /**
     * The names still readable in a result once everybody it declares has become a token.
     *
     * The minimiser is a new one, so a name another lookup taught it before does not hide one that
     * this result says nothing of.
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    private function leavesByName(ToolResult $result, array $names): array
    {
        $minimiser = new Minimiser;

        foreach ($result->entities as $entity) {
            $minimiser->learn((string) $entity['kind'], $entity['id'], $entity['name'] === null ? null : (string) $entity['name']);
        }

        $leaves = $minimiser->apply((string) json_encode($result->payload(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

        return array_values(array_filter($names, static fn (string $name): bool => mb_stripos($leaves, $name) !== false));
    }
}
