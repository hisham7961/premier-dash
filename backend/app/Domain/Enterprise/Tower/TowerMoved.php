<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;

/**
 * What the pages of the tower rest on beside the facts: what the guardians, the cases, the law, the notices, the
 * employees and the requests did since. Each is asked for its count and its last change, over an index of the company.
 */
final readonly class TowerMoved implements SaysWhatMoved
{
    /** What every page of the tower rests on, in this order, by which it is known here. */
    public const DATASETS = ['connect', 'odoo:sales'];

    private const OF_A_COMPANY = [
        'strategy_incidents' => 'last_changed_at', 'strategy_remedies' => 'updated_at', 'fabric_cases' => 'moved_at', 'enterprise_leaks' => 'moved_at', 'enterprise_improvements' => 'updated_at', 'legal_obligations' => 'updated_at',
        'legal_risks' => 'updated_at', 'strategy_inbox_marks' => 'updated_at', 'strategy_opportunities' => 'updated_at', 'strategy_decisions' => 'updated_at', 'strategy_scores' => 'created_at', 'strategy_score_models' => 'created_at',
        'strategy_plan_readings' => 'created_at', 'strategy_plan_versions' => 'updated_at', 'connect_accounts' => 'updated_at',
    ];

    public function mark(array $companies, array $datasets): array
    {
        if (array_slice($datasets, 0, 2) !== self::DATASETS) {
            return [];
        }

        $ours = '{'.implode(',', $companies).'}';
        $books = '{'.implode(',', array_merge(...array_map(CompanyAuthority::companiesBehind(...), $companies))).'}';
        $marks = [];

        foreach (self::OF_A_COMPANY as $table => $moved) {
            $marks[] = ["select concat(count(*), ':', max({$moved})) from {$table} where legal_entity_id = any(?::bigint[])", [$ours]];
        }

        return [
            ...$marks,
            ["select concat(count(*), ':', max(updated_at)) from approvals where legal_entity_id = any(?::bigint[]) or company_id = any(?::bigint[])", [$ours, $books]],
            ["select concat(max(id), ':', count(read_at), ':', max(acknowledged_at)) from notifications where (legal_entity_id = any(?::bigint[]) or company_id = any(?::bigint[])) and created_at > now() - interval '31 days'", [$ours, $books]],
            ["select concat(count(*), ':', max(w.stage_at)) from workforce_orders w join workforce_offices o on o.id = w.office_id where o.legal_entity_id = any(?::bigint[])", [$ours]],
        ];
    }
}
