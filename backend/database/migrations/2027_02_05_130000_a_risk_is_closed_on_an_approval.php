<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A closed risk names the approval it was closed on.
 *
 * The approval carries who agreed, when, and a digest of the evidence they were shown, so the
 * column is the whole of the account and nothing is copied out of it.
 *
 * NOT VALID: risks closed before this had no approval to name, and inventing one for them would be
 * writing a review nobody did. They stay as they are, and every closure from now on is held to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('legal_risks', function (Blueprint $table): void {
            $table->foreignId('closure_approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legal_risks ADD CONSTRAINT legal_risks_a_closure_is_approved
            CHECK (remediation_state NOT IN ('resolved', 'accepted', 'withdrawn') OR closure_approval_id IS NOT NULL)
            NOT VALID
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE legal_risks DROP CONSTRAINT IF EXISTS legal_risks_a_closure_is_approved');

        Schema::table('legal_risks', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('closure_approval_id');
        });
    }
};
