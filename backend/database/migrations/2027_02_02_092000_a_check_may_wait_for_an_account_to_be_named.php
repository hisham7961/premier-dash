<?php

declare(strict_types=1);

use App\Domain\Intelligence\Audit\CheckResult;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A check that waits for somebody to say what an account is for gives that as its reason, apart from
 * the checks that wait for a party or a registration: only the first is settled where accounts are
 * given their role, and a reader is taken there from it.
 */
return new class extends Migration
{
    private const NAME = 'books_audit_units_code_known';

    public function up(): void
    {
        $this->allow(CheckResult::REASONS);
    }

    public function down(): void
    {
        DB::table('books_audit_units')->where('code', CheckResult::ACCOUNTS_NOT_NAMED)->update(['code' => CheckResult::NOT_CLASSIFIED]);

        $this->allow(array_diff(CheckResult::REASONS, [CheckResult::ACCOUNTS_NOT_NAMED]));
    }

    /** @param  array<int, string>  $codes */
    private function allow(array $codes): void
    {
        $known = implode(', ', array_map(static fn (string $code): string => "'{$code}'", $codes));

        DB::statement('ALTER TABLE books_audit_units DROP CONSTRAINT IF EXISTS '.self::NAME);
        DB::statement('ALTER TABLE books_audit_units ADD CONSTRAINT '.self::NAME." CHECK (code IS NULL OR code IN ({$known}))");
    }
};
