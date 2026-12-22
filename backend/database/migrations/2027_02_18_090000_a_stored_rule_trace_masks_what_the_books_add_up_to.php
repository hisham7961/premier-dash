<?php

declare(strict_types=1);

use App\Domain\Legal\Rules\ProtectedEvidence;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Take the figures worked out of the books out of the rule traces that are already stored.
 *
 * What an entity sold costs `finance.view` and every company behind it. A stored trace is served to
 * whoever may open the entity's duties, and until now it carried the turnover a rule had compared.
 *
 * `2027_01_03_090000` did the same for the protected facts and is left as it ran. This asks the same
 * question of every leaf again, through the class the evaluator asks, and reaches the traces of the
 * rules that only contributed to a duty as well. An input nobody can classify any more is masked.
 *
 * The answer, the limit it was compared with and every date and status stay as they are.
 */
return new class extends Migration
{
    /** The table, and the column that names the rule version whose inputs the trace read. */
    private const STORED = [
        'legal_obligations' => 'determined_rule_version_id',
        'legal_obligation_contributions' => 'legal_rule_version_id',
    ];

    public function up(): void
    {
        foreach (self::STORED as $table => $version) {
            DB::table($table)
                ->whereRaw("jsonb_typeof(applicability_reason -> 'trace') = 'object'")
                ->select(['id', 'applicability_reason', $version.' as version'])
                ->orderBy('id')
                ->chunkById(200, function ($rows) use ($table): void {
                    $inputs = DB::table('legal_rule_versions')
                        ->whereIn('id', $rows->pluck('version')->filter()->unique())
                        ->pluck('inputs', 'id');

                    foreach ($rows as $row) {
                        $reason = json_decode((string) $row->applicability_reason, true);
                        $declared = json_decode((string) ($inputs[$row->version] ?? '[]'), true);
                        $masked = self::masked($reason['trace'], is_array($declared) ? $declared : []);

                        if ($masked !== $reason['trace']) {
                            DB::table($table)->where('id', $row->id)
                                ->update(['applicability_reason' => json_encode([...$reason, 'trace' => $masked])]);
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        // The figures are gone from these rows, which is the point. They are still in the books.
    }

    /**
     * @param  array<string, mixed>  $step
     * @param  array<string, mixed>  $declared
     * @return array<string, mixed>
     */
    private static function masked(array $step, array $declared): array
    {
        if (is_string($step['input'] ?? null)) {
            $input = $declared[$step['input']] ?? null;
            $step['evidence_is_protected'] = ! is_array($input) || ProtectedEvidence::isProtected($input);

            if ($step['evidence_is_protected'] && array_key_exists('evidence', $step)) {
                $step['evidence'] = ProtectedEvidence::mask();
            }
        }

        if (is_array($step['children'] ?? null)) {
            $step['children'] = array_map(
                static fn (mixed $child): mixed => is_array($child) ? self::masked($child, $declared) : $child,
                $step['children'],
            );
        }

        return $step;
    }
};
