<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What happens to a file the malware scan found something in, and when each file was last looked at.
 *
 * Such a file is shut, and until now nobody could do anything about it. A person decides now whether it
 * is kept shut or destroyed, and says why. It is the only decision there is: nothing opens it again.
 *
 * Whoever brought the file may take away the conversation or the closing it lay in. The file stays for
 * whoever runs the platform, so a set aside file, and no other, may have no place of its own.
 */
return new class extends Migration
{
    private const OWNERS = 'num_nonnulls(ai_conversation_id, legal_entity_id, closing_period_id, legal_source_id)';

    public function up(): void
    {
        Schema::table('ai_attachments', function (Blueprint $table): void {
            $table->timestampTz('scan_tried_at')->nullable();
            $table->string('set_aside_decision', 16)->nullable();
            $table->string('set_aside_reason', 1000)->nullable();
            $table->foreignId('set_aside_decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('set_aside_decided_at')->nullable();

            // The round that looks at what is waiting asks for these every few minutes.
            $table->index(['scan_state', 'scan_tried_at', 'id'], 'ai_attachments_by_scan');
        });

        $this->check('ai_attachments_set_aside_decision_known', "set_aside_decision IS NULL OR set_aside_decision IN ('kept', 'destroyed')");

        // Only about a finding, and never without the reason and the hour.
        $this->check('ai_attachments_a_decision_is_about_a_finding', <<<'SQL'
            (set_aside_decision IS NULL AND set_aside_reason IS NULL AND set_aside_decided_at IS NULL)
            OR (set_aside_decision IS NOT NULL AND set_aside_reason IS NOT NULL AND set_aside_decided_at IS NOT NULL
                AND scan_state = 'quarantined' AND (set_aside_decision <> 'destroyed' OR path IS NULL))
        SQL);

        DB::statement('ALTER TABLE ai_attachments DROP CONSTRAINT IF EXISTS ai_attachments_has_exactly_one_owner');
        $this->check('ai_attachments_has_exactly_one_owner', self::OWNERS.' = 1 OR ('.self::OWNERS." = 0 AND scan_state = 'quarantined')");
    }

    public function down(): void
    {
        // Without a place of its own such a row cannot stand under the older rule. Its file is shut and
        // was let go by whoever brought it.
        DB::statement('DELETE FROM ai_attachments WHERE '.self::OWNERS.' = 0');
        DB::statement('ALTER TABLE ai_attachments DROP CONSTRAINT IF EXISTS ai_attachments_has_exactly_one_owner');
        $this->check('ai_attachments_has_exactly_one_owner', self::OWNERS.' = 1');

        foreach (['ai_attachments_set_aside_decision_known', 'ai_attachments_a_decision_is_about_a_finding'] as $constraint) {
            DB::statement('ALTER TABLE ai_attachments DROP CONSTRAINT IF EXISTS '.$constraint);
        }

        Schema::table('ai_attachments', function (Blueprint $table): void {
            $table->dropIndex('ai_attachments_by_scan');
            $table->dropConstrainedForeignId('set_aside_decided_by');
            $table->dropColumn(['scan_tried_at', 'set_aside_decision', 'set_aside_reason', 'set_aside_decided_at']);
        });
    }

    private function check(string $name, string $expression): void
    {
        DB::statement(sprintf('ALTER TABLE ai_attachments ADD CONSTRAINT %s CHECK (%s)', $name, trim(preg_replace('/\s+/', ' ', $expression) ?? $expression)));
    }
};
