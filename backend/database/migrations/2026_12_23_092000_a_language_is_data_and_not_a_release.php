<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Languages the owner adds themselves, and the messages that fill them.
 *
 * Today a third language means a third 3,900-line dictionary in the web bundle, a third table in the
 * handset's strings file, and a release of both. The owner asked that adding one in the dashboard
 * reach the apps and the websites — so a language becomes data.
 *
 * ## The built-in dictionaries stay the floor
 *
 * This table does NOT replace `en.js`, `ar.js` or `strings.dart`; it layers over them. Three
 * consequences, all of them wanted:
 *
 * - every client works offline and on first run, before it has ever reached this endpoint;
 * - the owner cannot empty a screen by deleting rows, because the built-in text is always underneath;
 * - and the key list is still owned by the code, which is right — a new KEY means new interface, and
 *   new interface is a release whatever happens to its wording.
 *
 * What the owner gets is a new language, and corrections to the two that exist.
 *
 * ## Direction is a property of the language, not of the device
 *
 * An owner adding Farsi or Urdu needs the whole interface to mirror. Stored here rather than guessed
 * from the code, because the guess would be a list of right-to-left language codes maintained in
 * this codebase — and the first language the list did not know about would render as a
 * left-to-right page in a right-to-left script.
 *
 * ## And a half-translated language must not look finished
 *
 * A language with 60% of its messages is useful, and a screen that silently falls back to English
 * under an Arabic heading is not — the reader cannot tell a translated label from an untranslated
 * one. So coverage is counted and published, and the gap is nameable: this is the same rule §4
 * applies to legal coverage, one module over.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locales', function (Blueprint $table): void {
            $table->id();

            // BCP 47, lowercased: `ar`, `en`, `fa`, `ur`, `ar-kw`. Not an enum, because the whole
            // point is that the owner adds one this codebase has never heard of.
            $table->string('code', 16)->unique();

            $table->string('name', 64);              // English name, for an English screen
            $table->string('native_name', 64);       // What speakers of it call it

            /*
             * Which way the interface runs. A property of the language, stored rather than guessed:
             * a guess would be a list of right-to-left codes maintained here, and the first language
             * the list did not know would render as a left-to-right page in a right-to-left script.
             */
            $table->string('direction', 3);

            /*
             * Offered to readers, or not yet. A language in the middle of being translated should
             * not appear in the language menu — and the owner needs somewhere to put it while they
             * work on it, or they will do the work in a spreadsheet and lose it.
             */
            $table->boolean('is_enabled')->default(false);

            /*
             * Built in to the clients, so it is the floor under everything else and cannot be
             * removed. `ar` and `en` are seeded with this set; nothing the owner adds ever is.
             */
            $table->boolean('is_built_in')->default(false);

            $table->foreignId('added_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['is_enabled', 'code']);
        });

        Schema::create('locale_messages', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('locale_id')->constrained('locales')->cascadeOnDelete();

            // The dotted key the clients already use. The code owns the key list; this table owns
            // the words.
            $table->string('key', 160);

            $table->text('value');

            /*
             * Who wrote it and when. A translation is somebody's judgement about wording, and when
             * a label reads oddly the useful question is who to ask — not when the row was touched.
             */
            $table->foreignId('written_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['locale_id', 'key']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE locales
            ADD CONSTRAINT locales_direction_known
            CHECK (direction IN ('ltr', 'rtl'))
        SQL);

        /*
         * A built-in language is always offered. Disabling `ar` or `en` would leave the clients
         * serving a language the server says is not available — and since the built-in dictionary
         * is compiled in, the screen would work while the menu denied it exists.
         */
        DB::statement(<<<'SQL'
            ALTER TABLE locales
            ADD CONSTRAINT locales_a_built_in_language_is_always_offered
            CHECK (is_built_in = false OR is_enabled = true)
        SQL);

        // A code is lowercase, so two rows cannot differ only by case and race to be the same
        // language. Letters, digits and hyphens: BCP 47's shape without its full grammar.
        DB::statement(<<<'SQL'
            ALTER TABLE locales
            ADD CONSTRAINT locales_a_code_is_lowercase_bcp47
            CHECK (code = lower(code) AND code ~ '^[a-z]{2,3}(-[a-z0-9]{2,8})*$')
        SQL);

        // An empty translation is worse than none: it renders as a blank label, while a missing row
        // falls back to text that reads.
        DB::statement(<<<'SQL'
            ALTER TABLE locale_messages
            ADD CONSTRAINT locale_messages_an_empty_translation_is_worse_than_none
            CHECK (btrim(value) <> '')
        SQL);

        DB::statement(<<<'SQL'
            COMMENT ON TABLE locales IS
            'Languages the owner adds from the dashboard, which the web app and the handset pick up '
            'without a release. The built-in dictionaries stay underneath as the floor, so every '
            'client works offline and on first run and no row the owner deletes can empty a screen. '
            'Direction is stored rather than guessed: a maintained list of right-to-left codes would '
            'render the first language it did not know as a left-to-right page in a right-to-left '
            'script.'
        SQL);

        DB::statement(<<<'SQL'
            COMMENT ON TABLE locale_messages IS
            'One translated message. The code owns the key list — a new key means new interface, '
            'which is a release whatever happens to its wording — and this table owns the words.'
        SQL);

        /*
         * The two the clients already carry. Seeded as built in and enabled, because they are
         * compiled into every client: a row saying otherwise would be a row the screen contradicts.
         */
        DB::table('locales')->insert([
            [
                'code' => 'ar',
                'name' => 'Arabic',
                'native_name' => 'العربية',
                'direction' => 'rtl',
                'is_enabled' => true,
                'is_built_in' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'code' => 'en',
                'name' => 'English',
                'native_name' => 'English',
                'direction' => 'ltr',
                'is_enabled' => true,
                'is_built_in' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('locale_messages');
        Schema::dropIfExists('locales');
    }
};
