<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * "Not known" joins the kinds that may be said of an expense account.
 *
 * It is proposed and approved the way every kind is, and takes back the one that stood. No line of the
 * books ever carries it: a line it covers has no kind again.
 */
return new class extends Migration
{
    private const KINDS = "'expense', 'expense_other', 'expense_depreciation', 'expense_direct_cost'";

    public function up(): void
    {
        self::allow(self::KINDS.", 'not_known'");
    }

    public function down(): void
    {
        // What a release before this one cannot say. The lines have no kind already, so none changes.
        DB::table('expense_kind_classifications')->where('kind', 'not_known')->delete();
        self::allow(self::KINDS);
    }

    private static function allow(string $kinds): void
    {
        DB::statement('alter table expense_kind_classifications
            drop constraint expense_kind_classifications_kind_known,
            add constraint expense_kind_classifications_kind_known check (kind in ('.$kinds.'))');
    }
};
