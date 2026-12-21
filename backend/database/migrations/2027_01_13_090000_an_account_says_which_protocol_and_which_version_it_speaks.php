<?php

declare(strict_types=1);

use App\Domain\Odoo\OdooProtocol;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which protocol and which Odoo version an account speaks — V4's P2.
 *
 * The owner's report: *"the current Odoo account management interface has no option to select the
 * Odoo version or communication protocol"*, and *"do not assume that every Odoo installation uses
 * JSON-2"*. The assumption was in the code: `ProviderFactory` matched `'json2'` and everything else
 * fell through to the demo fixtures, so an Odoo 16 server — which has no `/json/2/` endpoint —
 * answered 404 to every call with nothing on any screen saying why.
 *
 * ## Detected and configured are two columns, deliberately
 *
 * `server_series` is what the server said about itself. `configured_series` is what the owner
 * chose. They are kept apart because the owner asked for both to be shown — *"display of detected
 * server version, configured version and actual communication protocol"* — and because the
 * interesting state is when they disagree: an owner who has pinned 17.0 against a server reporting
 * 19.0 has either upgraded Odoo or made a mistake, and a single column would hide which.
 *
 * The same for the protocol. `detected_protocol` is what answered when this platform asked;
 * `protocol` is what it will use. `protocol_mode` says which of the two is in charge, and an
 * automatic account follows detection while a manual one does not — *"automatic Odoo version and
 * capability detection by default"*, with the manual choice left alone once made.
 *
 * ## `auth_login` is not a credential
 *
 * JSON-RPC and XML-RPC authenticate with `common.authenticate(db, login, password)`, so they need a
 * login as well as a secret. The login is a username or an email address, it appears in Odoo's own
 * audit trail, and it is not a secret — so it is a plain column beside the encrypted key rather
 * than inside it. Encrypting it would make it unsearchable and unreadable on screen for no gain,
 * and putting it *in* the key would mean re-entering the key to correct a typo in an email address.
 *
 * ## Nothing here changes a working account
 *
 * Every column defaults to what the existing behaviour already was: `protocol` to `json2`,
 * `protocol_mode` to automatic, everything else null. The owner's first account keeps its
 * credentials, its companies, its history and its protocol, which is what *"preserve all existing
 * working connections"* means at the schema level.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('odoo_connections', function (Blueprint $table): void {
            // What this platform will actually speak. Defaults to what every account already
            // spoke, so no existing connection changes behaviour by being migrated.
            $table->string('protocol', 16)->default(OdooProtocol::JSON2)->after('provider');

            // Whether detection may change it. Automatic by default, as the owner asked.
            $table->string('protocol_mode', 16)->default(OdooProtocol::AUTOMATIC)->after('protocol');

            // What answered when this platform last asked. Kept beside what is configured, because
            // the state worth seeing is the two of them disagreeing.
            $table->string('detected_protocol', 16)->nullable()->after('protocol_mode');

            // The series the owner pinned, against `server_series`, which is what the server said.
            $table->string('configured_series', 8)->nullable()->after('server_major');

            // The login JSON-RPC and XML-RPC authenticate with. Not a secret: it is in Odoo's own
            // audit trail, and it has to be correctable without re-entering the key.
            $table->string('auth_login', 255)->nullable()->after('api_key_last_four');

            // When the protocols this server answers were last probed, so a stale answer can be
            // told from a fresh one rather than read as current.
            $table->timestampTz('protocol_detected_at')->nullable()->after('server_detected_at');
        });

        $this->check('odoo_connections', 'odoo_connections_protocol_known', sprintf(
            'protocol IN (%s)',
            implode(', ', array_map(static fn (string $p): string => "'".$p."'", OdooProtocol::ALL)),
        ));

        $this->check('odoo_connections', 'odoo_connections_detected_protocol_known', sprintf(
            'detected_protocol IS NULL OR detected_protocol IN (%s)',
            implode(', ', array_map(static fn (string $p): string => "'".$p."'", OdooProtocol::ALL)),
        ));

        $this->check('odoo_connections', 'odoo_connections_protocol_mode_known', <<<'SQL'
            protocol_mode IN ('automatic', 'manual')
        SQL);

        // A series is `<major>.<minor>` and nothing else. The column is eight characters and the
        // shape is checked, so a free-text "Odoo 17 Enterprise" cannot be compared numerically
        // against a protocol's first version and silently come out as zero.
        $this->check('odoo_connections', 'odoo_connections_configured_series_is_a_series', <<<'SQL'
            configured_series IS NULL OR configured_series ~ '^[0-9]{1,2}\.[0-9]{1,2}$'
        SQL);

        // A login that is only whitespace is not a login, and would authenticate nothing while
        // looking filled in on the screen.
        $this->check('odoo_connections', 'odoo_connections_auth_login_is_not_blank', <<<'SQL'
            auth_login IS NULL OR btrim(auth_login) <> ''
        SQL);
    }

    public function down(): void
    {
        foreach ([
            'odoo_connections_protocol_known',
            'odoo_connections_detected_protocol_known',
            'odoo_connections_protocol_mode_known',
            'odoo_connections_configured_series_is_a_series',
            'odoo_connections_auth_login_is_not_blank',
        ] as $constraint) {
            DB::statement('ALTER TABLE odoo_connections DROP CONSTRAINT IF EXISTS '.$constraint);
        }

        Schema::table('odoo_connections', function (Blueprint $table): void {
            $table->dropColumn([
                'protocol',
                'protocol_mode',
                'detected_protocol',
                'configured_series',
                'auth_login',
                'protocol_detected_at',
            ]);
        });
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement(sprintf(
            'ALTER TABLE %s ADD CONSTRAINT %s CHECK (%s)',
            $table,
            $name,
            trim(preg_replace('/\s+/', ' ', $expression) ?? $expression),
        ));
    }
};
