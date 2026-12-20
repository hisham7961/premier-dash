<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Odoo\Exceptions\UnsafeOdooHostException;
use App\Domain\Odoo\Support\AuthorizedHosts;
use App\Domain\Odoo\Support\HostGuard;
use App\Models\OdooAuthorizedHost;
use App\Models\OdooConnection;
use Database\Seeders\OdooConnectionSeeder;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * No file that runs may name a real Odoo tenant, and nothing may default to one.
 *
 * `config/odoo.php` once read `env('ODOO_BASE_URL', 'https://premier-care.odoo.com')` and
 * `env('ODOO_ALLOWED_HOSTS', 'premier-care.odoo.com')` — the owner's live production Odoo, as
 * the fallback for both the endpoint and the SSRF allowlist. Two things were wrong with that,
 * and only one of them is about a public repository.
 *
 * The one that is not: a default endpoint is a production server one missing variable away from
 * being the one a development deployment talks to. `ODOO_PROVIDER` defaults to `mock`, so no
 * call was made by default — but an operator who set `ODOO_PROVIDER=json2` and forgot
 * `ODOO_BASE_URL` would have been pointed at the live books, with the allowlist already
 * agreeing. §53 of the specification forbids reaching the owner's installation from a
 * development environment at all, and a default is the quietest way to do it by accident.
 *
 * So both defaults are gone. An unset endpoint now stops the seeder with the variable's name,
 * and an unset allowlist refuses every host, which is the safe direction for an SSRF guard: it
 * fails closed and says which variable to set. This test is what keeps a convenient default
 * from coming back, since nothing else would notice — the suite passes either way, and on a
 * development machine with a populated `.env` so does everything else.
 *
 * The hostname also remains in this repository's git history and in documents written before
 * this change, which no edit to the tip can undo. That is recorded for the owner as a
 * disclosure decision rather than quietly scrubbed; see `docs/v2.1/VERIFICATION_GAP_REGISTER.md`.
 */
final class NoLiveOdooHostTest extends TestCase
{
    /** Files that are read at runtime or copied to make one. Documents are deliberately not here. */
    private const RUNTIME_FILES = [
        'config/odoo.php',
        '.env.example',
        '../infrastructure/.env.prod.example',
        '../tools/screens/fixtures/admin-odoo.json',
    ];

    #[Test]
    public function no_runtime_file_names_a_real_odoo_tenant(): void
    {
        $offenders = [];

        foreach (self::RUNTIME_FILES as $relative) {
            $path = base_path($relative);

            if (! is_file($path)) {
                self::fail("Expected {$relative} to exist; this test is checking a file that moved.");
            }

            foreach (explode("\n", (string) file_get_contents($path)) as $number => $line) {
                // A tenant on Odoo's own hosting: anything.odoo.com or anything.odoo.sh. The
                // reserved TLDs are what a placeholder is allowed to use, because nobody can
                // register them and so nobody's real server is being named.
                if (preg_match('/[A-Za-z0-9-]+\.odoo\.(com|sh)\b/', $line, $m)) {
                    $offenders[] = $relative.':'.($number + 1).' names '.$m[0];
                }
            }
        }

        self::assertSame([], $offenders, implode("\n", array_merge(
            ['A runtime file names a real Odoo host. Use a reserved placeholder'
                .' (your-company.odoo.example) and let the deployment set its own:'],
            $offenders,
        )));
    }

    #[Test]
    public function the_endpoint_has_no_default_at_all(): void
    {
        // Read the file rather than the resolved value: the resolved value on any machine with a
        // populated .env is whatever that .env says, which tells us nothing about the fallback.
        $source = (string) file_get_contents(base_path('config/odoo.php'));

        self::assertMatchesRegularExpression(
            "/'base_url' => env\('ODOO_BASE_URL'\),/",
            $source,
            "config/odoo.php must read env('ODOO_BASE_URL') with no second argument. A default "
            .'endpoint is a production server one missing variable away from being the live target.',
        );
    }

    /**
     * The property is that nothing is permitted by default, and it now has two sources to be
     * empty of: the environment variable and the table an owner authorises hosts in. Neither has
     * a fallback, and an installation that has set up neither reaches nothing.
     *
     * The message used to be matched on `ODOO_ALLOWED_HOSTS`, which was a way of confirming it
     * was the *name* clause that refused rather than the scheme or the port. It now names the
     * screen instead of the environment variable, because the person who reads it is the owner
     * and not the operator — so the match moved with it and is no looser.
     */
    #[Test]
    public function an_unset_allowlist_refuses_every_host_rather_than_permitting_one(): void
    {
        config()->set('odoo.allowed_hosts', []);
        config()->set('odoo.resolve_dns', false);
        AuthorizedHosts::forget();

        self::assertSame([], AuthorizedHosts::all(), 'no host may be authorised by default');

        $this->expectException(UnsafeOdooHostException::class);
        $this->expectExceptionMessageMatches('/not authorised for this installation/');

        HostGuard::fromConfig()->assertSafe('https://any-tenant.odoo.example/json/2/res.company/search_read');
    }

    /**
     * And the other direction, so the clause above cannot pass by the union being broken: with
     * the environment empty, a host on the owner's own list — and only that host — is reached.
     */
    #[Test]
    public function with_the_environment_empty_only_an_authorised_host_is_reached(): void
    {
        config()->set('odoo.allowed_hosts', []);
        config()->set('odoo.resolve_dns', false);

        OdooAuthorizedHost::query()->create([
            'host' => 'authorised.odoo.example',
            'authorized_at' => now(),
        ]);

        AuthorizedHosts::forget();

        HostGuard::fromConfig()->assertSafe('https://authorised.odoo.example/');

        try {
            HostGuard::fromConfig()->assertSafe('https://any-other.odoo.example/');
            self::fail('a host nobody authorised must not be reached');
        } catch (UnsafeOdooHostException $e) {
            self::assertStringContainsString('not authorised', $e->getMessage());
        }
    }

    #[Test]
    public function the_seeder_refuses_an_endpoint_it_was_not_given(): void
    {
        config()->set('odoo.base_url', null);

        $this->seed(OdooConnectionSeeder::class);

        self::assertSame(
            0,
            OdooConnection::query()->where('name', 'Primary')->count(),
            'With no endpoint configured the seeder must leave no connection row behind. A row '
            .'with an empty base_url looks configured and is not, which is worse than none.',
        );
    }
}
