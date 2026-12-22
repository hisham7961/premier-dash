<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Two more kinds of work: a held operation nobody has answered, and a wrong decision to put right.
 *
 * Both are tasks rather than a table of their own, because the platform has one place where work is
 * assigned, dated and closed.
 *
 * The list of kinds is read from the constraint as it stands and extended, not restated. Several
 * migrations extend it, and one that restated the list would drop whatever a neighbour had added.
 */
return new class extends Migration
{
    private const ADDED = ['guardrail_escalation', 'guardrail_remediation'];

    public function up(): void
    {
        $this->rewrite(static fn (array $kinds): array => array_values(array_unique([...$kinds, ...self::ADDED])));
    }

    public function down(): void
    {
        DB::table('tasks')->whereIn('kind', self::ADDED)->delete();

        $this->rewrite(static fn (array $kinds): array => array_values(array_diff($kinds, self::ADDED)));
    }

    /** @param  callable(list<string>): list<string>  $change */
    private function rewrite(callable $change): void
    {
        $definition = (string) DB::scalar(<<<'SQL'
            SELECT pg_get_constraintdef(oid) FROM pg_constraint
             WHERE conrelid = 'tasks'::regclass AND conname = 'tasks_kind_known'
        SQL);

        preg_match_all("/'([a-z_]+)'/", $definition, $found);

        if ($found[1] === []) {
            throw new RuntimeException('tasks_kind_known names no kinds; refusing to replace it with a guess.');
        }

        $kinds = $change(array_values(array_unique($found[1])));

        DB::statement('ALTER TABLE tasks DROP CONSTRAINT tasks_kind_known');
        DB::statement(sprintf(
            'ALTER TABLE tasks ADD CONSTRAINT tasks_kind_known CHECK (kind IN (%s))',
            implode(', ', array_map(static fn (string $kind): string => "'".$kind."'", $kinds)),
        ));
    }
};
