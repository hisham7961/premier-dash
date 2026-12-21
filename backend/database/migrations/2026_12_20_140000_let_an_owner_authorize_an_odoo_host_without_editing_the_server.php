<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which Odoo hosts this deployment may reach, as a record the owner can change.
 *
 * There are two questions about a host and they have always been different. *May this deployment
 * reach it at all* is `HostGuard`, which reads `ODOO_ALLOWED_HOSTS` from the environment. *May
 * this account reach it* is `odoo_host_approvals`, which is per connection, has routes, a screen
 * and sixteen tests. The second was built; the first never had an interface, so an owner adding
 * their second Odoo account was told to *"add it to ODOO_ALLOWED_HOSTS before connecting"* — a
 * server environment variable, on a deployment they do not have a shell on.
 *
 * This is the first question given a record. It is **unioned with** the environment variable and
 * never replaces it: a deployment that lists its hosts in `ODOO_ALLOWED_HOSTS` keeps working
 * exactly as it did, and nothing already reachable becomes unreachable.
 *
 * ## What this table deliberately cannot say
 *
 * **No patterns.** The environment variable accepts `*.example.com`; this does not. A wildcard
 * authorises hosts nobody has looked at, and the point of moving this question into the product
 * is that a person decides each one. The environment keeps its wildcards for compatibility.
 *
 * **No private addresses.** Authorising a host here does not reach past `HostGuard`'s address
 * check: a host that resolves into a private, loopback, link-local or reserved range is still
 * refused, and no row in this table changes that. A self-hosted Odoo on an internal network
 * therefore still cannot be reached, which is the honest state — the owner's report requires an
 * *"explicitly approved security policy"* before internal endpoints are allowed, and that policy
 * does not exist yet. The capability waits for the policy rather than the other way round.
 *
 * **Nothing is deleted.** A revoked host keeps its row, its authoriser and its revoker, because
 * who opened a destination and who closed it is the sort of thing an audit asks about a year
 * later. `revoked_at` is the whole of the state: a row with it set authorises nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('odoo_authorized_hosts', function (Blueprint $table): void {
            $table->id();

            // Lowercase, no scheme, no port, no trailing dot — normalised once on the way in so
            // that two spellings of one host cannot both be authorised and only one revoked.
            $table->string('host', 253)->unique();

            // Why this host was authorised, in the words of whoever authorised it.
            $table->text('note')->nullable();

            $table->foreignId('authorized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('authorized_at');

            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('revoked_at')->nullable();

            $table->timestamps();

            // Every read of this table asks the same question: which hosts are live right now.
            $table->index(['revoked_at', 'host']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('odoo_authorized_hosts');
    }
};
