<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A sign-in name that is not an e-mail address, and an e-mail column that may be empty.
 *
 * The owner creates every account by hand and hands it over in person; there is no public
 * registration and no sign-up form to protect. Demanding an address for a colleague who has
 * none meant the owner inventing one, which put a fiction in a column the rest of the
 * application reads as a real address.
 *
 * ## Why a new column rather than a synthesised address
 *
 * The alternative was to keep `email` as the sign-in key and fill it with something like
 * `ali@premier.invalid` when the owner left it blank. That was rejected: `email` is read by
 * the audit trail's actor label, by the exports, by the customer-threshold stamp and by the
 * AI layer's redaction patterns, all of which would then be handling a value nobody can
 * receive post at, with nothing in the row to say so. A separate column means a blank
 * address is blank, and every reader can see that it is.
 *
 * ## Why usernames may not contain '@'
 *
 * Sign-in looks the typed identifier up in BOTH columns. If a username were allowed to look
 * like an address, one person's username could shadow another person's e-mail address and
 * decide, by insertion order, whose account a password was checked against. Forbidding '@'
 * in a username makes the two namespaces provably disjoint — every e-mail address contains
 * one and no username may — so the lookup can never match two different accounts. The
 * application enforces the same rule in validation; it is written here as well because the
 * guarantee belongs to the data, not to one controller.
 *
 * ## Case
 *
 * Stored lower-cased, as `email` already is, and indexed uniquely. Nothing here folds case
 * in the database: the application lower-cases on the way in and on the way out, which is
 * the arrangement `email` has always had and which `LoginEmailNormalisationTest` pins.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('username', 64)->nullable()->unique()->after('name');
        });

        // Postgres keeps the NOT NULL and the unique index separately, and dropping the former
        // must not disturb the latter: an account with no address is one thing, two accounts
        // sharing an address is quite another. `change()` rewrites the column definition only,
        // so the unique index created with the table survives — and a nullable unique column in
        // Postgres permits many NULLs, which is exactly the shape wanted here.
        Schema::table('users', function (Blueprint $table): void {
            $table->string('email')->nullable()->change();
        });

        // An account with neither identifier cannot sign in at all, and a row that cannot sign
        // in is a row somebody will later try to fix by guessing. The controllers refuse it,
        // and so does the table, because a seeder, a console command or a future import reaches
        // the table without passing a controller.
        DB::statement(<<<'SQL'
            ALTER TABLE users
            ADD CONSTRAINT users_identifier_present
            CHECK (email IS NOT NULL OR username IS NOT NULL)
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE users
            ADD CONSTRAINT users_username_is_not_an_address
            CHECK (username IS NULL OR POSITION('@' IN username) = 0)
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_username_is_not_an_address');
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_identifier_present');

        // Reversing the nullability would fail on any account created without an address, and
        // failing halfway through a rollback leaves a schema nobody can reason about. The rows
        // that exist only because the column is nullable are given a placeholder first, so the
        // rollback completes and the placeholders are visible for what they are.
        DB::statement(<<<'SQL'
            UPDATE users
            SET email = username || '@username.invalid'
            WHERE email IS NULL AND username IS NOT NULL
        SQL);

        Schema::table('users', function (Blueprint $table): void {
            $table->string('email')->nullable(false)->change();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique('users_username_unique');
            $table->dropColumn('username');
        });
    }
};
