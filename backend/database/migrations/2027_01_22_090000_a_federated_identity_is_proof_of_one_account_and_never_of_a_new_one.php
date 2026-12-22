<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Who may sign in as whom through Google or Apple — V4-OPS.
 *
 * The owner asked for these two buttons and, in the same breath, for the protections not to
 * weaken: *"Preserve the existing security protections. Never bypass password reconfirmation
 * merely to enable mobile functionality."* Everything shaped into this table follows from that.
 *
 * ## The row is a link, not an account
 *
 * A federated sign-in answers *this person controls this Google account*. It does not answer
 * *this person is Fatima from accounts*, and the gap between those two is the whole security
 * question. So a row here can only ever be created for a `users.id` that already exists — the
 * foreign key says so — and there is no path that creates a user from a provider's response.
 * Without that, anyone with a Google account signs into the dashboard.
 *
 * ## Why the subject, and never the email
 *
 * `subject` is the provider's own immutable identifier for the account (`sub` in the ID token).
 * The obvious alternative is to match on email, and it is wrong twice over. A provider's email
 * claim is not proof of control of an account *here* — somebody who registers
 * `fatima@company.com` at a provider the company does not own would be handed Fatima's
 * dashboard. And Apple lets a user hide behind a per-app relay address, so the email that
 * arrives is often not the one in `users`, and the match that looks safest simply fails.
 *
 * `email_at_link` is therefore kept as a record of what the provider said at the time, for the
 * audit trail and for the screen that shows the owner which account is linked. Nothing
 * authenticates against it, which is why it carries no unique index and no foreign key.
 *
 * ## One link per account per provider
 *
 * Two unique indexes, answering two different questions. `(provider, subject)` stops one Google
 * account from being a key to two dashboard accounts. `(user_id, provider)` stops one dashboard
 * account from accumulating several Google links, which would make the revocation screen a list
 * where removing one entry leaves another way in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('federated_identities', function (Blueprint $table): void {
            $table->id();

            // cascade: the link is meaningless without the account, and leaving an orphan row
            // behind would keep a (provider, subject) pair spent against a user that is gone.
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            $table->string('provider', 32);
            $table->string('subject', 255);
            $table->string('email_at_link', 255)->nullable();

            // Who linked it, and when — a new way to sign in to an account is a governance act,
            // and the audit log alone would not survive a log rotation.
            $table->foreignId('linked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('linked_at');
            $table->timestamp('last_used_at')->nullable();

            $table->timestamps();

            $table->unique(['provider', 'subject']);
            $table->unique(['user_id', 'provider']);
            $table->index('user_id');
        });

        // The closed vocabulary, in the database rather than only in PHP. `IntegrationProvider`
        // knows these three; only two of them are a way to sign in, and `sentry` must never
        // appear here — a monitoring integration is not an identity provider.
        DB::statement(<<<'SQL'
            ALTER TABLE federated_identities
            ADD CONSTRAINT federated_identities_provider_is_an_identity_provider
            CHECK (provider IN ('google_sign_in', 'apple_sign_in'))
        SQL);

        // A blank subject would make the unique index useless: two blank rows differ only by
        // provider, and the second would collide rather than being refused for what it is.
        DB::statement(<<<'SQL'
            ALTER TABLE federated_identities
            ADD CONSTRAINT federated_identities_subject_is_not_blank
            CHECK (length(btrim(subject)) > 0)
        SQL);

        // An empty string is not an absent email. Storing one would put `''` on the screen where
        // "no address given" belongs, and Apple's relay case makes absence ordinary here.
        DB::statement(<<<'SQL'
            ALTER TABLE federated_identities
            ADD CONSTRAINT federated_identities_email_is_absent_or_real
            CHECK (email_at_link IS NULL OR length(btrim(email_at_link)) > 0)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('federated_identities');
    }
};
