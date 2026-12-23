<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * What an authority's system calls a filing is as long as it likes, and is what it is asked by later.
 *
 * One longer than this column had room for was refused by the database after the document had left, and
 * then nothing here said that it had.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('alter table legal_filing_submissions alter column submission_reference type text');
    }

    public function down(): void
    {
        // The older code reads it as it is. Cut short it would be the number of something else.
    }
};
