<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Odoo\CircuitBreaker;
use App\Domain\Odoo\Contracts\OdooProvider;
use App\Domain\Odoo\Exceptions\ForbiddenOdooMethod;
use App\Domain\Odoo\Exceptions\OdooMappingException;
use App\Domain\Odoo\Exceptions\UnsafeOdooHostException;
use App\Domain\Odoo\MethodAllowlist;
use App\Domain\Odoo\OdooClient;
use App\Domain\Odoo\Support\HostGuard;
use App\Domain\Support\Redactor;
use App\Models\OdooConnection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

/**
 * Odoo is never written to.
 *
 * This is the promise the owner was given, and it is the one failure that could not be undone
 * from inside this platform: a wrongly posted journal entry or a cancelled order in live
 * accounting data is somebody's afternoon at best.
 *
 * It is guarded by THREE enforced layers, and each is tested separately here — the point of
 * independent layers is that no single mistake can reach Odoo, which only holds if each works
 * on its own. The layers are the method allowlist, the model registry and the request-body
 * scan. All three live in this application.
 *
 * ## Tested as rules, and tested as wiring
 *
 * Most of the cases below call `MethodAllowlist::assertAllowed()` and `::assertBodyIsClean()`
 * directly, which asks whether the RULE is right. That is not the same question as whether the
 * transport asks it: for layers 1 and 3 every case was a static call, so deleting either line
 * from `OdooClient::call()` left the whole file green while the guarantee was gone — the model
 * registry alone would have been carrying it. `the_client_itself_*` are the two cases that go
 * through `call()` with the HTTP layer faked and assert that nothing was sent, which is the
 * only form of the question an owner cares about: did anything leave this machine.
 *
 * There is a fourth check, and it is an OPERATOR VERIFICATION rather than a layer: asking Odoo
 * whether the integration user may write. Nothing in the request path calls it —
 * `premier:odoo-verify-readonly` does, and nobody is obliged to run it — so it cannot stop a
 * write; it can only confirm that the server agrees with the three above. This docblock used to
 * say four layers each tested here, which told a reader that Odoo itself would refuse a write
 * from this platform. It would not; the three layers mean nothing ever asks it to. A
 * write-capable API key would be caught by that command and by nothing else.
 */
final class ReadOnlyGuaranteeTest extends TestCase
{
    use RefreshDatabase;

    /** Layer 1: the method allowlist, checked before a socket is opened. */
    #[Test]
    #[DataProvider('mutatingMethods')]
    public function a_mutating_method_is_refused_before_any_request_is_made(string $method): void
    {
        $this->expectException(ForbiddenOdooMethod::class);

        MethodAllowlist::assertAllowed('sale.order', $method);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function mutatingMethods(): iterable
    {
        foreach (MethodAllowlist::KNOWN_MUTATING as $method) {
            yield $method => [$method];
        }
    }

    #[Test]
    public function an_unrecognised_method_is_refused_rather_than_assumed_harmless(): void
    {
        // The allowlist is a list of what is permitted, not a list of what is banned. A method
        // nobody has heard of — a new Odoo action, a typo — must fail closed.
        $this->expectException(ForbiddenOdooMethod::class);

        MethodAllowlist::assertAllowed('sale.order', 'action_something_invented_in_odoo_20');
    }

    /** Layer 2: the model registry, checked in the transport rather than above it. */
    #[Test]
    public function a_model_the_registry_does_not_name_is_refused_by_the_transport(): void
    {
        // Layer 2 was documented as a layer every call passes through and was not one: the
        // check lived in the provider's data methods, so the version probe and the access
        // check both reached models the registry had never heard of. This asserts it at the
        // one place no call can go round.
        $this->expectException(OdooMappingException::class);

        $this->client()->call('res.users', 'search_read', ['domain' => []]);
    }

    #[Test]
    public function the_registry_check_runs_before_the_network_does(): void
    {
        // If it ran after, a refused model would still have cost a request — and on a
        // connection with no key at all the error would be about the key, not the model.
        try {
            // This connection has no API key, so a call that reached the network would fail
            // for that reason instead.
            $this->client(withKey: false)->call('ir.cron', 'search_read', ['domain' => []]);
            self::fail('An unregistered model should not have been reachable.');
        } catch (OdooMappingException $e) {
            self::assertStringContainsString('ir.cron', $e->getMessage());
        }
    }

    #[Test]
    public function every_permitted_method_is_one_that_only_reads(): void
    {
        // Guards the allowlist itself: someone adding a method here is the one change that
        // could quietly undo the whole guarantee, so the list is asserted, not just used.
        self::assertSame([
            'search', 'search_read', 'search_count', 'read', 'read_group', 'fields_get',
            'name_search', 'web_search_read', 'web_read_group',
            // What `read_group` is called from 19.0 on. It answers the same sums and writes nothing.
            'formatted_read_group', 'search_fetch',
            // Odoo renamed the access-check methods in 18.0. Two names are listed so one
            // codebase answers on 17, 18 and 19; neither of them writes.
            //
            // `check_access` was a third, and it is gone. This assertion is stricter for it:
            // the method is `@api.private` on 18 and 19, so a remote call could never succeed,
            // and its refusal was indistinguishable from a real "no" — which made the
            // read-only verification report "read-only" for an API key it had never managed to
            // ask about. Removing it from the allowlist is what stops that rung existing.
            'has_access', 'check_access_rights',
            'get_views', 'has_group',
        ], MethodAllowlist::READ_ONLY);

        self::assertSame(
            [],
            array_intersect(MethodAllowlist::READ_ONLY, MethodAllowlist::KNOWN_MUTATING),
            'No method may appear in both lists.',
        );
    }

    #[Test]
    public function a_read_method_passes(): void
    {
        MethodAllowlist::assertAllowed('sale.order', 'search_read');

        $this->expectNotToPerformAssertions();
    }

    /** Layer 3: the outgoing request body is scanned for nested mutating calls. */
    #[Test]
    public function a_mutating_method_smuggled_into_the_request_body_is_caught(): void
    {
        // A domain or context can carry a nested call. The method name on the envelope is
        // 'search_read' and perfectly allowed; what it would make Odoo do is not.
        $this->expectException(ForbiddenOdooMethod::class);

        MethodAllowlist::assertBodyIsClean('sale.order', 'search_read', [
            'domain' => [['id', '=', 1]],
            'context' => ['force_method' => 'action_confirm'],
        ]);
    }

    #[Test]
    public function a_nested_method_is_caught_however_deep_it_is(): void
    {
        $this->expectException(ForbiddenOdooMethod::class);

        MethodAllowlist::assertBodyIsClean('account.move', 'read', [
            'options' => ['extra' => ['deep' => ['on_action' => 'action_post']]],
        ]);
    }

    #[Test]
    public function a_filter_on_a_value_that_happens_to_match_a_method_name_is_not_a_false_positive(): void
    {
        // Listing cancelled orders is an ordinary read. 'cancel' is also a mutating method, so
        // a scan that looked at values rather than keys would refuse a legitimate query — and
        // a guard that blocks real work is a guard that gets switched off.
        MethodAllowlist::assertBodyIsClean('sale.order', 'search_read', [
            'domain' => [['state', '=', 'cancel'], ['name', 'ilike', 'post']],
        ]);

        $this->expectNotToPerformAssertions();
    }

    #[Test]
    public function an_ordinary_request_body_passes_the_scan(): void
    {
        MethodAllowlist::assertBodyIsClean('sale.order', 'search_read', [
            'domain' => [['state', 'in', ['sale', 'done']]],
            'fields' => ['name', 'amount_total'],
            'limit' => 200,
        ]);

        $this->expectNotToPerformAssertions();
    }

    /*
     * Layers 1 and 3 as the transport runs them, not as rules in isolation.
     *
     * `Http::fake()` with `assertNothingSent()` is the assertion that matters: the refusal has
     * to happen before a socket is opened, because a request that reached Odoo and was refused
     * there would depend on the integration user's own rights, and those are exactly what this
     * platform does not control.
     */
    #[Test]
    public function the_client_itself_refuses_a_mutating_method_and_sends_nothing(): void
    {
        Http::fake();

        try {
            $this->client()->call('sale.order', 'action_confirm', ['ids' => [1]]);
            self::fail('OdooClient::call() let a mutating method through.');
        } catch (ForbiddenOdooMethod $e) {
            self::assertStringContainsString('action_confirm', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    #[Test]
    public function the_client_itself_refuses_a_mutating_method_smuggled_into_the_body_and_sends_nothing(): void
    {
        Http::fake();

        try {
            $this->client()->call('sale.order', 'search_read', [
                'domain' => [['id', '=', 1]],
                'context' => ['force_method' => 'action_confirm'],
            ]);
            self::fail('OdooClient::call() let a nested mutating call through.');
        } catch (ForbiddenOdooMethod $e) {
            self::assertStringContainsString('action_confirm', $e->getMessage());
        }

        Http::assertNothingSent();
    }

    /** The host guard: Odoo requests cannot be redirected somewhere else. */
    #[Test]
    public function the_cloud_metadata_address_is_refused(): void
    {
        $this->expectException(UnsafeOdooHostException::class);

        HostGuard::fromConfig()->assertSafe('https://169.254.169.254/latest/meta-data/');
    }

    #[Test]
    public function plain_http_is_refused(): void
    {
        $this->expectException(UnsafeOdooHostException::class);

        HostGuard::fromConfig()->assertSafe('http://tenant.odoo.example');
    }

    #[Test]
    public function a_url_with_embedded_credentials_is_refused(): void
    {
        $this->expectException(UnsafeOdooHostException::class);

        HostGuard::fromConfig()->assertSafe('https://user:secret@tenant.odoo.example');
    }

    #[Test]
    public function a_host_outside_the_allowlist_is_refused(): void
    {
        $this->expectException(UnsafeOdooHostException::class);

        HostGuard::fromConfig()->assertSafe('https://evil.example.com');
    }

    #[Test]
    public function the_configured_odoo_host_is_allowed(): void
    {
        // DNS resolution is part of the guard in production — it is what stops an allowed
        // hostname that resolves to a private address. It is off in the test environment
        // because the suite must not depend on outbound DNS to pass.
        //
        // The allowlist is set here rather than inherited from config/odoo.php, which defaults
        // to empty. A test that read a default would be asserting the default, not the rule.
        config()->set('odoo.allowed_hosts', ['tenant.odoo.example']);
        config()->set('odoo.resolve_dns', false);

        HostGuard::fromConfig()->assertSafe('https://tenant.odoo.example/json/2/sale.order/search_read');

        $this->expectNotToPerformAssertions();
    }

    /** Nothing in this suite may reach a real Odoo server. */
    #[Test]
    public function the_test_environment_is_wired_to_the_mock_provider(): void
    {
        $this->seedCompanies();

        self::assertSame('mock', config('odoo.provider'));
        self::assertTrue(app(OdooProvider::class)->isDemo());
    }

    /** The provider contract itself exposes no way to write. */
    #[Test]
    public function the_provider_interface_offers_no_write_method(): void
    {
        $methods = array_map(
            static fn (\ReflectionMethod $m): string => $m->getName(),
            (new ReflectionClass(OdooProvider::class))->getMethods(),
        );

        foreach (['create', 'write', 'unlink', 'call', 'execute', 'execute_kw', 'rpc'] as $forbidden) {
            self::assertNotContains(
                $forbidden,
                $methods,
                "The provider contract must not expose '{$forbidden}'. A generic call method is "
                .'how a read-only integration becomes a writable one by accident.',
            );
        }
    }

    /** Secrets never reach a log line. */
    #[Test]
    public function the_redactor_removes_credentials_from_anything_logged(): void
    {
        $redacted = Redactor::array([
            'api_key' => 'THIS-IS-NOT-A-REAL-KEY',
            'Authorization' => 'Bearer THIS-IS-NOT-A-REAL-KEY',
            'nested' => ['password' => 'hunter2', 'safe' => 'keep me'],
            'model' => 'sale.order',
        ]);

        $flattened = json_encode($redacted);

        self::assertStringNotContainsString('THIS-IS-NOT-A-REAL-KEY', (string) $flattened);
        self::assertStringNotContainsString('hunter2', (string) $flattened);
        self::assertStringContainsString('keep me', (string) $flattened);
        self::assertStringContainsString('sale.order', (string) $flattened);
    }

    /**
     * Every place an exception message is kept goes through the redactor.
     *
     * SEC-07 named two sites that bypassed it. The re-check found nine: a report's failure
     * reason, two of the three sync-failure paths in the class that redacts the third, the
     * notification engine, the push transport, the sync-cycle chain, the Odoo connection test
     * and the discovery command. A guarded helper that most call sites remember to use is a
     * secret waiting to be written somewhere else in full, so this reads the source rather
     * than trusting the habit.
     *
     * Two sites are marked `@redaction-exempt` in place, each with its reason: a missing
     * exchange rate and a missing PDF browser, both sentences this application composes
     * itself out of validated input. A marker has to be written beside the line, so adding
     * one is a decision somebody takes rather than a whole file quietly falling out of scope.
     */
    #[Test]
    public function no_exception_message_is_kept_without_passing_through_the_redactor(): void
    {
        $offenders = [];
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(base_path('app'), \FilesystemIterator::SKIP_DOTS),
        );

        /** @var \SplFileInfo $file */
        foreach ($files as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $relative = str_replace(base_path().'/', '', $file->getPathname());
            $lines = file($file->getPathname()) ?: [];

            foreach ($lines as $number => $line) {
                if (! str_contains($line, 'getMessage()')) {
                    continue;
                }

                /*
                 * The wrappers that count as having handled it. `Redactor::` is the baseline —
                 * credential shapes struck out by pattern. `safeToShow()` is the gateway's own,
                 * and is strictly stronger: it strikes Premier's key by value, then calls
                 * `Redactor::string`, then `Minimiser::scrubContacts` for addresses and
                 * telephone numbers. A name is listed here only when it does at least what
                 * `Redactor` does; anything weaker belongs behind `@redaction-exempt` with a
                 * reason, where a person has to decide to put it.
                 */
                /*
                 * Read the whole statement, not the one line.
                 *
                 * A formatter will put `Redactor::string(` and the `$e->getMessage()` it wraps on
                 * different lines the moment the call grows past the line length — which is what
                 * happened to `RunAiBenchmark::failed()`, where the wrapper sits two lines above
                 * the argument. A guard that a reformat turns red is a guard people learn to
                 * silence with an exemption, so it reads backwards to the start of the statement
                 * instead: while the preceding line does not end one, it is part of this one.
                 *
                 * Bounded by the statement rather than by a fixed window, so an unrelated
                 * `Redactor::` call in an earlier statement cannot excuse a raw message here.
                 */
                $statement = $line;

                for ($above = $number - 1; $above >= 0; $above--) {
                    $previous = rtrim($lines[$above]);

                    if ($previous === '' || str_ends_with($previous, ';') || str_ends_with($previous, '{') || str_ends_with($previous, '}')) {
                        break;
                    }

                    $statement = $previous.$statement;
                }

                if (str_contains($statement, 'Redactor::') || str_contains($statement, 'safeToShow(')) {
                    continue;
                }

                // A marker may sit on the line or in the comment immediately above it, which
                // is where the reason fits.
                $window = implode('', array_slice($lines, max(0, $number - 2), 3));

                if (str_contains($window, '@redaction-exempt')) {
                    continue;
                }

                $offenders[] = $relative.':'.($number + 1).' — '.trim($line);
            }
        }

        self::assertSame([], $offenders, "an exception message is kept raw:\n".implode("\n", $offenders));
    }

    /**
     * A real OdooClient against a connection that never answers: every test using it asserts
     * a refusal that happens before a socket is opened.
     */
    private function client(bool $withKey = true): OdooClient
    {
        $connection = OdooConnection::query()->create([
            'name' => 'Test',
            'base_url' => 'https://tenant.odoo.example',
            'provider' => 'json2',
            'is_active' => true,
            'timeout_seconds' => 5,
            'max_concurrency' => 1,
            'max_retries' => 0,
            'page_size' => 10,
            'circuit_state' => 'closed',
            'consecutive_failures' => 0,
            'health_state' => 'unknown',
        ]);

        if ($withKey) {
            $connection->setApiKey('not-a-real-key');
            $connection->save();
        }

        return new OdooClient(
            app(HttpFactory::class),
            $connection,
            new CircuitBreaker(app('cache')->store(), 'test-breaker'),
            HostGuard::fromConfig(),
        );
    }
}
