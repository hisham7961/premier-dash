<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A risk whose rule could not be shown to apply is a possibility and not a finding.
 *
 * The register checks each condition of the rule a risk names and refuses to confirm one while any
 * is unknown or does not hold. This is the floor under that, for a row written around it. The one
 * way past is the authority's own document, because its decision does not wait for this platform's
 * record.
 *
 * NOT VALID: what stands on earlier rows was typed by whoever sent it and was never checked, so
 * there is no answer there to hold them to.
 */
return new class extends Migration
{
    private const CHECKS = [
        'legal_risks_a_condition_has_three_answers' => <<<'SQL'
            condition_trace->>'answer' IS NULL
            OR condition_trace->>'answer' IN ('matched', 'not_matched', 'unknown')
        SQL,
        'legal_risks_an_open_condition_confirms_nothing' => <<<'SQL'
            determination = 'possible'
            OR condition_trace->>'answer' IS NULL
            OR condition_trace->>'answer' = 'matched'
            OR btrim(coalesce(determining_document, '')) <> ''
        SQL,
    ];

    public function up(): void
    {
        foreach (self::CHECKS as $name => $holds) {
            DB::statement("ALTER TABLE legal_risks ADD CONSTRAINT {$name} CHECK ({$holds}) NOT VALID");
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::CHECKS) as $name) {
            DB::statement("ALTER TABLE legal_risks DROP CONSTRAINT IF EXISTS {$name}");
        }
    }
};
