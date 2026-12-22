<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A registration number is unique on the register that issued it, and not in the whole country.
 *
 * Two free zones each number their own companies from one, so two real companies in one country can
 * hold the same number. The index refused the second of them. It now refuses a number that two
 * entities hold on the same register, and on no stated register at all.
 *
 * Where one says which register it is on and the other does not, the database cannot tell a
 * duplicate from a namesake. `LegalEntityDirectory::problemsWith()` takes it to be a duplicate until
 * somebody says otherwise.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('drop index if exists legal_entities_registration_unique');
        DB::statement(
            'create unique index legal_entities_registration_unique'
            .' on legal_entities (country_code, jurisdiction_id, registration_number) nulls not distinct'
            .' where registration_number is not null'
        );
    }

    /** Fails where two registers in one country have since recorded the same number, which it must. */
    public function down(): void
    {
        DB::statement('drop index if exists legal_entities_registration_unique');
        DB::statement(
            'create unique index legal_entities_registration_unique'
            .' on legal_entities (country_code, registration_number)'
            .' where registration_number is not null'
        );
    }
};
