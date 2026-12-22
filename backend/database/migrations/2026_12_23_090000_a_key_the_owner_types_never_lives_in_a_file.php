<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One place for the keys that connect this platform to an outside service.
 *
 * The owner asked to paste a Sentry key into the dashboard and have it work. The alternative — a
 * line in a `.env` on the server — is what they have already ruled out: *"Do not instruct ordinary
 * users to edit server environment variables when a secure administrative workflow is available."*
 * This is that workflow, and it follows the one this platform already has for Odoo: the secret is
 * encrypted at rest with the application key, hidden from every serialisation, and decrypted only
 * inside the one client that uses it. The repository is PUBLIC, so nothing here is ever seeded with
 * a real value and no fixture carries one.
 *
 * ## Why a public half and a secret half
 *
 * Every one of these providers has both. A Sentry DSN is embedded in the browser bundle and the
 * app binary, so it is not a secret and pretending otherwise would mean encrypting something a
 * reader can read off the wire. Its API token is a secret. A Google OAuth client ID appears in a
 * redirect URL; its client secret must never leave the server. Apple publishes a key id and a team
 * id and signs with a private key. Keeping them in one column would force every reader to decrypt
 * to learn a thing that was never hidden — and a decrypt on a hot path is how a secret ends up
 * cached somewhere it should not be.
 *
 * ## Enabled is not the same as configured
 *
 * Three states, not two: nothing stored, stored but off, and on. The owner pasting a key is not the
 * owner consenting to error reports leaving the building, and the second needs its own deliberate
 * act. `enabled_at` records when that act happened and `enabled_by` who did it, because turning on
 * an outbound data flow from a finance platform is a governance event and §22 says those are
 * recorded.
 *
 * ## And verification is a third thing again
 *
 * `verified_at` is set only by an actual authenticated round trip to the provider. A key that was
 * typed with a trailing space is a key that looks perfect in the form and fails on the first real
 * call — and the owner has already been shown one connection that reported itself healthy while
 * every dataset under it failed. A row is never presented as working on the strength of being
 * filled in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_integrations', function (Blueprint $table): void {
            $table->id();

            // One row per provider, platform-wide. Not per company: a Sentry project that received
            // one company's errors and not another's would make a silent gap look like a quiet week.
            $table->string('provider', 32)->unique();

            /*
             * The half that is not a secret, as JSON because each provider's is a different shape:
             * a DSN and an environment name for Sentry, a client id and redirect for Google, a key
             * id and team id for Apple. Readable without a decrypt, which is the point.
             */
            $table->jsonb('public_config')->default(DB::raw("'{}'::jsonb"));

            // The half that is. Encrypted with the application key, hidden from serialisation, and
            // decrypted only inside the client that calls the provider.
            $table->text('secret_encrypted')->nullable();
            $table->string('secret_last_four', 8)->nullable();
            $table->timestampTz('secret_set_at')->nullable();
            $table->foreignId('secret_set_by')->nullable()->constrained('users')->nullOnDelete();

            /*
             * Stored, and separately, on. The owner pasting a key is not the owner consenting to
             * error reports leaving the building.
             */
            $table->boolean('is_enabled')->default(false);
            $table->timestampTz('enabled_at')->nullable();
            $table->foreignId('enabled_by')->nullable()->constrained('users')->nullOnDelete();

            // Set only by a real authenticated round trip. Never by the form being filled in.
            $table->timestampTz('verified_at')->nullable();
            $table->string('last_error_code', 64)->nullable();
            $table->text('last_error_detail')->nullable();
            $table->timestampTz('last_checked_at')->nullable();

            /*
             * What this platform is allowed to send, per provider, as the owner set it. Not a
             * constant in code: the owner's answer to "may an error report carry the request body"
             * is a decision of theirs, and a decision of theirs belongs in a row they can change
             * rather than in a deploy.
             */
            $table->jsonb('privacy_policy')->default(DB::raw("'{}'::jsonb"));

            $table->timestampsTz();

            $table->index(['is_enabled', 'provider']);
        });

        // A secret's shadow fields travel with it or not at all: a last-four with no secret is a
        // row that looks configured in the UI and has nothing to send.
        DB::statement(<<<'SQL'
            ALTER TABLE platform_integrations
            ADD CONSTRAINT platform_integrations_a_shadow_without_a_secret_is_a_lie
            CHECK (
                (secret_encrypted IS NULL AND secret_last_four IS NULL AND secret_set_at IS NULL)
                OR (secret_encrypted IS NOT NULL AND secret_last_four IS NOT NULL AND secret_set_at IS NOT NULL)
            )
        SQL);

        /*
         * Enabled is a deliberate act with a time and a person on it. A row that is on and cannot
         * say when or by whom is a row whose outbound data flow nobody owns — and §22 records
         * governance acts precisely so that the answer to "who turned this on" exists.
         */
        DB::statement(<<<'SQL'
            ALTER TABLE platform_integrations
            ADD CONSTRAINT platform_integrations_somebody_turned_this_on
            CHECK (
                is_enabled = false
                OR (enabled_at IS NOT NULL AND enabled_by IS NOT NULL)
            )
        SQL);

        // Verified means a round trip succeeded, so it cannot predate the key it verified.
        DB::statement(<<<'SQL'
            ALTER TABLE platform_integrations
            ADD CONSTRAINT platform_integrations_verification_follows_its_key
            CHECK (
                verified_at IS NULL
                OR secret_set_at IS NULL
                OR verified_at >= secret_set_at
            )
        SQL);

        DB::statement(<<<'SQL'
            COMMENT ON TABLE platform_integrations IS
            'One row per outside service this platform connects to, with the key the owner typed in '
            'the dashboard rather than in a server file. The secret half is encrypted at rest and '
            'never serialised; the public half (a Sentry DSN, an OAuth client id) is not, because it '
            'is already in the browser bundle and the app binary. Stored, enabled and verified are '
            'three different states: pasting a key is not consenting to data leaving the building, '
            'and neither is proof that the key works.'
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_integrations');
    }
};
