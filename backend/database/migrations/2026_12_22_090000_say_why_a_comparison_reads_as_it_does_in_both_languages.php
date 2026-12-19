<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The reasons behind a comparison, as keys rather than only as English prose.
 *
 * `note` stays exactly as it was: the English sentences, which is what §31's CSV export carries
 * and what an auditor reading that file outside this application needs. What it could not do is
 * be read in Arabic, so the screen printed an English paragraph in the middle of an Arabic page.
 * The keys are stored beside it and said in the reader's language by `ComparisonNote`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reconciliation_checks', function (Blueprint $table): void {
            $table->jsonb('note_keys')->nullable()->after('note');
        });
    }

    public function down(): void
    {
        Schema::table('reconciliation_checks', function (Blueprint $table): void {
            $table->dropColumn('note_keys');
        });
    }
};
