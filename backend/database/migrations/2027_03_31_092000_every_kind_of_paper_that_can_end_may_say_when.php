<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A contract has a last day, and so can a guarantee, an agreement among shareholders and a paper nobody
 * has classified yet. The table kept one for licences, certificates and approvals alone, so a date typed
 * for a contract was refused and one read in it was lost.
 */
return new class extends Migration
{
    private const AT_FIRST = ['commercial_licence', 'tax_certificate', 'product_certificate', 'regulatory_approval'];

    private const SINCE = [...self::AT_FIRST, 'incorporation_document', 'contract', 'bank_document', 'shareholder_document', 'unclassified'];

    public function up(): void
    {
        $this->only(self::SINCE);
    }

    public function down(): void
    {
        // Not asked of the rows that are there: a day somebody recorded is not thrown away by going back.
        $this->only(self::AT_FIRST, 'NOT VALID');
    }

    /** @param  list<string>  $kinds */
    private function only(array $kinds, string $how = ''): void
    {
        DB::statement('ALTER TABLE legal_documents DROP CONSTRAINT legal_documents_only_expirable_kinds_expire');
        DB::statement(sprintf(
            "ALTER TABLE legal_documents ADD CONSTRAINT legal_documents_only_expirable_kinds_expire CHECK (expires_on IS NULL OR classification IN ('%s')) %s",
            implode("','", $kinds),
            $how,
        ));
    }
};
