<?php

declare(strict_types=1);

namespace Tests\Unit\Odoo;

use App\Domain\Odoo\Support\RedirectDestination;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Where Odoo tried to send us, and what may be quoted back.
 *
 * The owner has two Odoo Online databases: one works, one answers 303 to every request. The old
 * diagnosis — "a redirect, so the key is probably not accepted; a proxy is the other cause" — was
 * true and useless: it named two causes and left a third out, and an owner told to reissue a key
 * while Odoo is asking which database to use will reissue keys for ever.
 *
 * The `Location` header tells them apart, and these are the cases it has to tell apart correctly.
 * A unit test with no HTTP and no database, because the reading is a pure function of one header
 * and the host it was sent to.
 */
final class RedirectDestinationTest extends TestCase
{
    #[Test]
    public function a_login_page_means_odoo_knows_the_database_and_refuses_the_key(): void
    {
        $read = RedirectDestination::read('https://example.odoo.com/web/login', 'example.odoo.com');

        self::assertSame(RedirectDestination::LOGIN, $read->kind);
        self::assertStringContainsString('API key belongs', $read->explain('account.move', 'fields_get', 303));
        self::assertStringContainsString('مفتاح الواجهة', $read->explainAr('account.move', 'fields_get', 303));
    }

    #[Test]
    public function a_database_selector_means_name_a_database_and_leave_the_key_alone(): void
    {
        foreach ([
            '/web/database/selector',
            '/web/database/manager',
            '/web/database/list',
        ] as $path) {
            $read = RedirectDestination::read('https://example.odoo.com'.$path, 'example.odoo.com');

            self::assertSame(RedirectDestination::DATABASE_SELECTOR, $read->kind, $path);

            // The sentence must send the owner to the database field and away from the key. This
            // is the assertion that stops the two diagnoses being swapped by a later edit.
            $english = $read->explain('account.move', 'fields_get', 303);

            self::assertStringContainsString('database name', $english);
            self::assertStringContainsString('the key is not the problem', $english);
        }
    }

    #[Test]
    public function another_host_means_something_in_front_of_odoo_answered(): void
    {
        $read = RedirectDestination::read('https://sso.example.com/saml/login', 'example.odoo.com');

        self::assertSame(RedirectDestination::ANOTHER_HOST, $read->kind);
        self::assertSame('sso.example.com', $read->host);

        $english = $read->explain('account.move', 'fields_get', 303);

        self::assertStringContainsString('different host', $english);
        // And it says this platform will not follow it, because an owner who has just been told a
        // proxy is in the way will otherwise ask why it was not simply followed.
        self::assertStringContainsString('does not follow a redirect', $english);
    }

    #[Test]
    public function the_same_host_on_its_default_port_is_not_another_host(): void
    {
        // A redirect from `example.odoo.com` to `example.odoo.com:443` is the same place, and
        // reporting it as a proxy would send the owner looking for one that is not there.
        $read = RedirectDestination::read('https://example.odoo.com/web/login', 'example.odoo.com:443');

        self::assertSame(RedirectDestination::LOGIN, $read->kind);
    }

    #[Test]
    public function a_relative_location_is_read_against_the_host_it_came_from(): void
    {
        // Odoo sends a relative `Location` more often than an absolute one.
        $read = RedirectDestination::read('/web/login?redirect=%2Fjson%2F2', 'example.odoo.com');

        self::assertSame(RedirectDestination::LOGIN, $read->kind);
        self::assertSame('/web/login', $read->path);
    }

    #[Test]
    public function the_query_string_never_survives(): void
    {
        /*
         * §24 keeps credentials out of stored diagnostics, and this is the clearest way to break
         * it: a login redirect carries the original URL in `?redirect=`, a database selector can
         * carry a database name, and an SSO portal can carry a token. The destination is shown on
         * a screen and written to a log, so what it may carry is decided here.
         */
        $read = RedirectDestination::read(
            'https://sso.example.com/callback?token=SECRET-VALUE&state=abc#fragment',
            'example.odoo.com',
        );

        self::assertSame('https://sso.example.com/callback', $read->sanitised);
        self::assertStringNotContainsString('SECRET-VALUE', (string) $read->sanitised);
        self::assertStringNotContainsString('SECRET-VALUE', $read->explain('m', 'f', 303));
        self::assertStringNotContainsString('SECRET-VALUE', $read->explainAr('m', 'f', 303));
    }

    #[Test]
    public function userinfo_never_survives_either(): void
    {
        // `https://user:password@host/path` is a legal URL and a redirect may contain one.
        $read = RedirectDestination::read('https://admin:hunter2@sso.example.com/go', 'example.odoo.com');

        self::assertSame('https://sso.example.com/go', $read->sanitised);
        self::assertStringNotContainsString('hunter2', (string) $read->sanitised);
        self::assertStringNotContainsString('admin', (string) $read->sanitised);
    }

    #[Test]
    public function a_redirect_with_no_destination_is_not_odoo_answering(): void
    {
        foreach ([null, '', '   '] as $header) {
            $read = RedirectDestination::read($header, 'example.odoo.com');

            self::assertSame(RedirectDestination::NOWHERE, $read->kind, var_export($header, true));
            self::assertNull($read->sanitised);
            self::assertStringContainsString('no destination', $read->explain('m', 'f', 303));
        }
    }

    #[Test]
    public function anything_else_on_the_same_host_is_reported_rather_than_guessed(): void
    {
        $read = RedirectDestination::read('https://example.odoo.com/odoo/maintenance', 'example.odoo.com');

        self::assertSame(RedirectDestination::ELSEWHERE, $read->kind);
        self::assertStringContainsString('/odoo/maintenance', $read->explain('m', 'f', 303));

        // No guess about which cause it is: naming one would be inventing a diagnosis.
        self::assertStringNotContainsString('database name', $read->explain('m', 'f', 303));
    }

    #[Test]
    public function every_kind_explains_itself_in_both_languages(): void
    {
        // A kind added without its Arabic would fall through `match` to the default and read as a
        // different diagnosis, which is worse than no sentence at all.
        foreach (RedirectDestination::ALL as $kind) {
            self::assertIsString($kind);
        }

        $cases = [
            'https://example.odoo.com/web/login' => RedirectDestination::LOGIN,
            'https://example.odoo.com/web/database/selector' => RedirectDestination::DATABASE_SELECTOR,
            'https://other.example.com/x' => RedirectDestination::ANOTHER_HOST,
            'https://example.odoo.com/elsewhere' => RedirectDestination::ELSEWHERE,
            '' => RedirectDestination::NOWHERE,
        ];

        self::assertSame(
            RedirectDestination::ALL,
            array_values(array_unique(array_values($cases))),
            'every declared kind is reachable from a real header',
        );

        foreach ($cases as $location => $kind) {
            $read = RedirectDestination::read($location === '' ? null : $location, 'example.odoo.com');

            self::assertSame($kind, $read->kind, $location);
            self::assertNotSame('', trim($read->explain('m', 'f', 303)));
            self::assertNotSame('', trim($read->explainAr('m', 'f', 303)));
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $read->explainAr('m', 'f', 303), $kind);
        }
    }
}
