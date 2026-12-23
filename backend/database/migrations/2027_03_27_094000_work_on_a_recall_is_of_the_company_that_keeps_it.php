<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Work on a recall belongs to the company that keeps the recall.
 *
 * A recall opens for whoever holds that company. The work on it was kept under the legal entity alone, so
 * somebody who holds another company of the same entity read what was to be done, and could be given it,
 * about a recall that is closed to them. Work on a report of harm and on the file of a product already
 * belongs to its company.
 */
return new class extends Migration
{
    private const RECALL = 'App\\Models\\ProductRecall';

    public function up(): void
    {
        DB::update(<<<'SQL'
            update tasks set scope_kind = 'company', company_id = product_recalls.company_id
            from product_recalls
            where tasks.kind = 'recall_action' and tasks.subject_type = ? and tasks.subject_id = product_recalls.id
              and tasks.legal_entity_id = product_recalls.legal_entity_id and tasks.scope_kind = 'legal_entity'
            SQL, [self::RECALL]);
    }

    public function down(): void
    {
        DB::update("update tasks set scope_kind = 'legal_entity', company_id = null where kind = 'recall_action' and subject_type = ? and scope_kind = 'company'", [self::RECALL]);
    }
};
