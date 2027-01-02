<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Odoo\Exceptions\UnsafeOdooHostException;
use App\Domain\Odoo\Support\AuthorizedHosts;
use App\Domain\Odoo\Support\HostGuard;
use App\Models\OdooAuthorizedHost;
use App\Models\OdooConnection;
use Database\Seeders\OdooConnectionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * No file that runs may name a real Odoo tenant, and nothing may default to one.
 *
 * `config/odoo.php` once read `env('ODOO_BASE_URL', 'https://your-company.odoo.example')` and
 * `env('ODOO_ALLOWED_HOSTS', 'your-company.odoo.example')` — the owner's live production Odoo, as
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
 * **The owner has since decided the documents too.** Every real owner-specific identifier — the
 * live Odoo tenant, a staging tenant, the Odoo database name, the owner's two company names as
 * they were used for demo data, and the production API host the Flutter app had compiled in — is
 * now a synthetic equivalent across code, documentation, tests and fixtures. So this file no
 * longer checks a short list of runtime files: {@see self::no_file_in_this_repository_names_a_real_odoo_tenant}
 * walks the whole tree.
 *
 * What no edit to the tip can undo is the **git history**, which still holds all of it. That is
 * not scrubbed here — rewriting history was explicitly not authorised and a force-push would be
 * worse than the disclosure — and it is reported separately for the owner in the tracker.
 *
 * Two identifiers were deliberately kept, and the reasons are in `docs/RELEASE.md`: the bundle
 * identifier `com.premiercare.premier_dashboard`, because it is visible on both store listings
 * already and changing it after an upload orphans every install; and the product's own name, which
 * is what this repository is.
 */
final class NoLiveOdooHostTest extends TestCase
{
    /*
     * This class writes rows — an authorised host, and a seeder run — and did not clean up, which
     * made two of its own assertions pass by luck. Run the file on its own twice and the second run
     * failed: `with_the_environment_empty_only_an_authorised_host_is_reached()` left
     * `authorised.odoo.example` behind, and `an_unset_allowlist_refuses_every_host_rather_than_permitting_one()`
     * then found a host authorised "by default" that was its own predecessor's. In the whole suite
     * it passed because some other class's `RefreshDatabase` had wiped the table first — so a
     * **security** assertion was resting on an unrelated test running before it.
     */
    use RefreshDatabase;

    /**
     * Labels a placeholder is allowed to wear on a real Odoo domain.
     *
     * `odoo.com` and `odoo.sh` are Odoo's own, so no subdomain of either is reservable and any
     * name *could* be somebody's tenant. What makes one safe is that it reads as a placeholder to
     * a person: `your-company.odoo.sh` in a document is obviously an instruction to substitute,
     * and `admin.odoo.com` in a fixture is obviously a fixture. Preferring a reserved TLD —
     * `.odoo.example` — is better still, and most of this tree does.
     *
     * @var list<string>
     */
    private const PLACEHOLDER_LABELS = [
        'your-company', 'example', 'example-tenant', 'admin', 'second', 'second-account', 'other',
        'never-used', 'anything', 'www',
    ];

    /** Directories with nothing of ours in them. */
    private const NOT_OURS = [
        '.git', 'node_modules', 'vendor', 'build', '.dart_tool', 'public/build', 'storage',
        'mobile/test/shots', 'mobile/build',
    ];

    /**
     * Nothing anywhere in this repository names a real Odoo tenant.
     *
     * The whole tree, not a list of four runtime files. The list was the right scope while the
     * documents were a recorded disclosure decision; the owner has since decided them, so a test
     * that only watched the four would let the next document put the host back.
     */
    #[Test]
    public function no_file_in_this_repository_names_a_real_odoo_tenant(): void
    {
        $root = dirname(base_path());
        $offenders = [];

        /** @var \RecursiveIteratorIterator<\RecursiveDirectoryIterator> $walk */
        $walk = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST,
        );

        foreach ($walk as $file) {
            /** @var \SplFileInfo $file */
            $relative = str_replace($root.'/', '', $file->getPathname());

            foreach (self::NOT_OURS as $skip) {
                if ($relative === $skip || str_starts_with($relative, $skip.'/')) {
                    continue 2;
                }
            }

            // This file names the forbidden hosts in order to forbid them, which is the one place
            // in the tree they belong — and it caught itself the first time it ran, which is a
            // reasonable sign the walk works.
            if ($relative === 'backend/tests/Architecture/NoLiveOdooHostTest.php') {
                continue;
            }

            if (! $file->isFile() || $file->getSize() > 2_000_000) {
                continue;
            }

            if (in_array(strtolower($file->getExtension()), ['png', 'jpg', 'jpeg', 'gif', 'ico', 'lock', 'woff', 'woff2', 'ttf', 'pdf', 'zip'], true)) {
                continue;
            }

            $contents = @file_get_contents($file->getPathname());

            if ($contents === false || ! mb_check_encoding($contents, 'UTF-8')) {
                continue;
            }

            foreach (explode("\n", $contents) as $number => $line) {
                if (preg_match_all('/([A-Za-z0-9-]+)\.odoo\.(com|sh)\b/', $line, $found, PREG_SET_ORDER) === 0) {
                    continue;
                }

                foreach ($found as $match) {
                    if (in_array($match[1], self::PLACEHOLDER_LABELS, true)) {
                        continue;
                    }

                    $offenders[] = $relative.':'.($number + 1).' names '.$match[0];
                }
            }
        }

        sort($offenders);

        self::assertSame([], $offenders, implode("\n", array_merge(
            ['A file names an Odoo tenant that is not a placeholder. Use a reserved host'
                .' (your-company.odoo.example) and let the deployment name its own:'],
            $offenders,
        )));
    }

    /**
     * And no file names the owner's own businesses, their database, or their API host.
     *
     * The hostname was the one this file was written for; the owner's decision covers every
     * owner-specific identifier, and the rest are not Odoo hosts so the pattern above cannot see
     * them. Each string here was verified present before it was replaced — the two company names
     * were `DemoDatasetGenerator`'s `res.company` rows, the database name was a connection
     * header's expected value, and the API host was `Env.apiBaseUrl`, compiled into every build of
     * the Flutter app.
     */
    #[Test]
    public function no_file_names_the_owners_own_business(): void
    {
        $root = dirname(base_path());

        $forbidden = [
            // The live Odoo tenant and the database on it.
            'premier-care.odoo.com',
            'premier-staging.odoo.sh',
            "'premier-care'",
            // The owner's two companies, as they were used for demo data.
            'Premier Care Medical Supplies',
            'Premier Vital Trading FZ',
            'premier-care.invalid',
            'premier-vital.invalid',
            // The production API host the mobile app had compiled in.
            'premiercare.work',

            /*
             * A document reference the owner sent in a screenshot during the P1 investigation.
             *
             * It was left in fourteen places across `ErrorScrubber` and four test files while the
             * hostname and the e-mail address beside it had both been anonymised to the
             * `synthetic-example.test` convention — the sweep that produced this list was looking
             * for hosts and company names, and a document reference is neither.
             *
             * The owner's instruction names it in as many words: *"Do not commit real customer
             * names, actual invoice numbers, confidential invoices..."* So the shape is now
             * forbidden here too, and the fixtures use `INV/2099/...`, which keeps the shape the
             * scrubber's own regex must match while being unmistakably not a real document.
             */
            'INV/2026/00517',
            'INV/2026/00518',

            /*
             * The Arabic transliteration of the second company's name, which the Latin entries
             * above cannot see.
             *
             * `tools/screens/fixtures/me-longnames.json` carried the owner's real company in
             * Arabic in both `name` and `odoo_name` while the company BESIDE it in the same
             * fixture had already been anonymised to the synthetic brand. The earlier sweep
             * matched on Latin strings, and a company name written in Arabic is not one.
             *
             * Only the brand stem is listed, not the whole trading name: the rest of that string
             * — medical supplies, laboratory equipment, limited liability, Kuwait branch — is
             * ordinary commercial vocabulary that a synthetic fixture is entitled to use, and
             * forbidding it would fail on the replacement.
             */
            'برمير',

            // The first company in Arabic. It stood in the fixture of the brands until 2 January 2027, beside a Latin name that had been invented long before.
            'بريمير كير',

            /*
             * The brand stem of the production API host, which survived in a test as
             * `erp.premiercare.example`. The reserved `.example` suffix made it a synthetic HOST
             * while leaving the real brand in place, and the convention this sweep established is
             * `your-company` — the stem comes out, not just the suffix.
             *
             * The Android application id (`com.premiercare.premier_dashboard`) is NOT covered by
             * this and must not be: it is the identity the app ships under in the Play Store,
             * public by its nature, and changing it would orphan every installed copy. It is
             * named only inside `mobile/test/handset_privacy_test.dart`, which asserts what the
             * app does not leak.
             */
            'premiercare.example',

            /*
             * A live, registrable commercial domain used as a contact fixture. The tests were
             * corrected to a reserved `.invalid` domain during the V2.1 review — but that
             * review's own register went on naming the original in order to record that it had
             * been removed, in a file that is itself public and in scope. Same mistake, two
             * documents apart.
             */
            'al-noor-trading.com.kw',
        ];

        $offenders = [];

        foreach ($forbidden as $needle) {
            $found = trim((string) shell_exec(sprintf(
                'grep -rIl --exclude-dir=.git --exclude-dir=node_modules --exclude-dir=vendor '
                .'--exclude-dir=build --exclude-dir=.dart_tool --exclude-dir=shots -F %s %s 2>/dev/null',
                escapeshellarg($needle),
                escapeshellarg($root),
            )));

            foreach (array_filter(explode("\n", $found)) as $path) {
                $relative = str_replace($root.'/', '', $path);

                // This file names them in order to forbid them, which is the one place they belong.
                if ($relative === 'backend/tests/Architecture/NoLiveOdooHostTest.php') {
                    continue;
                }

                $offenders[] = $relative.' names '.$needle;
            }
        }

        sort($offenders);

        self::assertSame([], $offenders, implode("\n", array_merge(
            ['A file names one of the owner\'s own identifiers. The public repository uses'
                .' synthetic equivalents; see docs/RELEASE.md for the two that were kept and why:'],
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
