<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\AuditLogger;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The defences that are not about a particular endpoint.
 *
 * Headers, rate limits and the audit trail are the things most easily lost in a refactor,
 * because nothing visibly breaks when they go. A missing header does not fail a page; an
 * absent rate limit does not fail a sign-in. These tests are the only thing that notices.
 */
final class HardeningTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_dashboard_page_carries_its_security_headers(): void
    {
        // The headers are the subject here, not the asset pipeline. Without this the test
        // would require `npm run build` to have run first, which is a different job's
        // concern and is why this failed in CI while passing on a developer's machine.
        $this->withoutVite();

        $response = $this->get('/');

        $response->assertOk();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');

        // A private dashboard has no business in a search index.
        $response->assertHeader('X-Robots-Tag', 'noindex, nofollow, noarchive');

        $csp = $response->headers->get('Content-Security-Policy');

        $this->assertNotNull($csp, 'the page should carry a content security policy');
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);

        // Scripts are first-party only. There is no CDN and no tag manager, so a policy
        // admitting a third-party script would be admitting it for nothing.
        $this->assertStringContainsString("script-src 'self'", $csp);
        $this->assertStringNotContainsString("script-src 'self' 'unsafe-inline'", $csp);
        $this->assertStringNotContainsString("'unsafe-eval'", $csp);

        // The letters are served with the build: neither a style nor a font comes from another host.
        $this->assertStringContainsString("font-src 'self';", $csp);
        $this->assertStringContainsString("style-src 'self' 'unsafe-inline';", $csp);
        $this->assertStringNotContainsString('https://', $csp);
        $this->assertStringNotContainsString('https://fonts', (string) $response->getContent());

        // The boot payload rides on the mount element. It used to be an inline <script>,
        // which the policy above silently blocked and left the dashboard blank.
        $response->assertSee('id="app" data-boot="', false);
        $this->assertStringNotContainsString('window.__PREMIER__', (string) $response->getContent());
    }

    #[Test]
    public function only_the_microphone_is_permitted_and_only_to_this_origin(): void
    {
        /*
         * The assistant records spoken questions, so the microphone had to be permitted. The
         * value is pinned here because widening it is a security change and should not be
         * possible to make by accident.
         *
         * `(self)` and not `*`: a page embedded in this one could otherwise record through us,
         * and the entire reason recordings go to Premier's own gateway is that the audio must
         * reach only a model the owner approved. Everything else stays forbidden outright.
         */
        $this->withoutVite();

        $policy = $this->get('/')->headers->get('Permissions-Policy');

        self::assertNotNull($policy);
        self::assertStringContainsString('microphone=(self)', $policy);
        self::assertStringContainsString('camera=()', $policy);
        self::assertStringContainsString('geolocation=()', $policy);
        self::assertStringContainsString('payment=()', $policy);
        self::assertStringContainsString('usb=()', $policy);
        // Not a wildcard, and not granted to any other origin.
        self::assertStringNotContainsString('microphone=*', $policy);
        self::assertStringNotContainsString('microphone=(self "', $policy);
    }

    #[Test]
    public function api_responses_carry_the_headers_too(): void
    {
        $response = $this->getJson('/api/v1/companies');

        $response->assertUnauthorized();
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
    }

    #[Test]
    public function hsts_is_not_set_over_plain_http(): void
    {
        // Setting it on a development request would pin localhost to HTTPS in the
        // developer's browser for a year, and nothing would undo it.
        $this->get('/')->assertHeaderMissing('Strict-Transport-Security');
    }

    #[Test]
    public function an_unauthenticated_api_call_is_refused_as_json_not_as_a_redirect(): void
    {
        // There is no web login route to redirect a guest to. Before this was handled the
        // response was a 500 from resolving a route that does not exist.
        $response = $this->getJson('/api/v1/dashboard');

        $response->assertUnauthorized();
        $response->assertJsonStructure(['message']);
    }

    #[Test]
    public function repeated_sign_in_attempts_are_rate_limited_per_account(): void
    {
        $this->seedCompanies();

        $attempt = fn () => $this->postJson('/api/v1/auth/login', [
            'email' => 'someone@premier-dash.test',
            'password' => 'not-the-password',
        ]);

        // Five a minute per email address. The sixth is refused without the password being
        // checked at all, which is what makes guessing expensive.
        for ($i = 0; $i < 5; $i++) {
            $this->assertNotSame(429, $attempt()->status(), "attempt {$i} should still be answered");
        }

        $attempt()->assertStatus(429);
    }

    #[Test]
    public function the_sign_in_limit_is_keyed_on_the_account_not_only_the_address(): void
    {
        $this->seedCompanies();

        for ($i = 0; $i < 6; $i++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'first@premier-dash.test',
                'password' => 'wrong',
            ]);
        }

        // A different account is still answered: one person being attacked must not lock
        // everyone else out of their own dashboard.
        $this->postJson('/api/v1/auth/login', [
            'email' => 'second@premier-dash.test',
            'password' => 'wrong',
        ])->assertStatus(422);

        RateLimiter::clear('email:first@premier-dash.test');
    }

    #[Test]
    public function an_audit_entry_cannot_be_edited(): void
    {
        $entry = AuditLog::query()->create([
            'action' => 'auth.login',
            'actor_type' => 'user',
            'actor_label' => 'Someone',
            'created_at' => now(),
        ]);

        $this->expectException(\LogicException::class);

        $entry->update(['action' => 'auth.logout']);
    }

    #[Test]
    public function an_audit_entry_cannot_be_deleted(): void
    {
        $entry = AuditLog::query()->create([
            'action' => 'odoo.key_installed',
            'actor_type' => 'user',
            'actor_label' => 'Someone',
            'created_at' => now(),
        ]);

        $this->expectException(\LogicException::class);

        $entry->delete();
    }

    #[Test]
    public function there_is_no_endpoint_that_writes_to_the_audit_log(): void
    {
        // A legal audit is a review somebody runs over an entity's past periods, and the audit of
        // its books is one the platform runs. Both keep their own records and share only the word
        // with this trail, so their paths are named here one prefix at a time: any other writable
        // path with "audit" in it still has to answer for itself.
        $reviews = ['audit-runs', 'audit-findings', 'books-audit/findings/', 'books-audit/sweeps', 'books-audit/export'];

        $writable = collect(app('router')->getRoutes())
            ->filter(fn ($route) => str_contains($route->uri(), 'audit'))
            ->reject(fn ($route) => Str::startsWith($route->uri(), array_map(
                static fn (string $review): string => 'api/v1/legal/entities/{entity}/'.$review,
                $reviews,
            )))
            ->reject(fn ($route) => $route->methods() === ['GET', 'HEAD'])
            ->map(fn ($route) => implode('|', $route->methods()).' '.$route->uri())
            ->values()
            ->all();

        $this->assertSame([], $writable, 'the audit trail is read-only over HTTP');
    }

    #[Test]
    public function the_logger_records_who_did_what_rather_than_only_that_it_happened(): void
    {
        $this->seedCompanies();
        $user = $this->userWith([]);

        app(AuditLogger::class)->log('auth.login', actor: $user, context: ['ip' => '203.0.113.9']);

        $entry = AuditLog::query()->latest('id')->firstOrFail();

        $this->assertSame('auth.login', $entry->action);
        $this->assertSame($user->id, $entry->user_id);
        $this->assertSame('203.0.113.9', $entry->context['ip'] ?? null);
    }

    #[Test]
    public function every_nginx_block_that_sets_a_header_sets_the_security_ones_too(): void
    {
        // nginx does not merge `add_header` across levels. A `location` that sets one of its
        // own inherits none of the server's, `always` or not, so the /build/ block's
        // Cache-Control silently dropped nosniff from every script the dashboard loads
        // (ARC-06). This reads the file because nginx is not installed in CI; it is a check
        // that the two lists stayed in step, not a substitute for running the server.
        $path = base_path('../infrastructure/nginx/premier.conf');
        self::assertFileExists($path);

        $required = [
            'Strict-Transport-Security',
            'X-Content-Type-Options',
            'X-Frame-Options',
            'Referrer-Policy',
            'X-Robots-Tag',
        ];

        $depth = 0;
        $blocks = [];      // depth => opening line, for naming an offender
        $headers = [];     // depth => headers set at that depth

        foreach (file($path) ?: [] as $number => $raw) {
            $line = trim(preg_replace('/#.*$/', '', $raw) ?? '');

            if (str_contains($line, '{')) {
                $depth++;
                $blocks[$depth] = trim(str_replace('{', '', $line)).' (line '.($number + 1).')';
                $headers[$depth] = [];
            }

            if (preg_match('/^add_header\s+(\S+)/', $line, $match) === 1) {
                $headers[$depth][] = $match[1];
            }

            if (str_contains($line, '}')) {
                $set = $headers[$depth] ?? [];

                if ($set !== []) {
                    $missing = array_values(array_diff($required, $set));

                    self::assertSame([], $missing, sprintf(
                        '%s sets %s and so inherits none of the server headers; missing %s',
                        $blocks[$depth] ?? 'a block',
                        implode(', ', $set),
                        implode(', ', $missing),
                    ));
                }

                unset($headers[$depth], $blocks[$depth]);
                $depth--;
            }
        }
    }

    #[Test]
    public function no_browser_origin_is_invited_to_read_the_api(): void
    {
        // Without `config/cors.php` the framework default applied, and every API response
        // carried `Access-Control-Allow-Origin: *` while the preflight offered the
        // `Authorization` header to any site that asked (SEC-04). The dashboard is served by
        // this same application from this same origin and never makes a cross-origin request,
        // so the right answer is no CORS headers at all.
        self::assertSame([], config('cors.paths'), 'the CORS middleware was given paths to act on');
        self::assertSame([], config('cors.allowed_origins'));
        self::assertSame([], config('cors.allowed_origins_patterns'));
        self::assertFalse(config('cors.supports_credentials'));

        foreach ([
            $this->getJson('/api/v1/companies', ['Origin' => 'https://evil.example']),
            $this->call('OPTIONS', '/api/v1/companies', server: [
                'HTTP_ORIGIN' => 'https://evil.example',
                'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
                'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization',
            ]),
        ] as $response) {
            $headers = $response->headers->all();

            foreach (array_keys($headers) as $name) {
                self::assertStringStartsNotWith(
                    'access-control-',
                    mb_strtolower($name),
                    "the API answered a cross-origin request with {$name}",
                );
            }
        }
    }

    #[Test]
    public function the_privacy_policy_is_the_only_page_served_without_a_token(): void
    {
        // Both app stores require a policy at a URL their reviewer can open, and a
        // reviewer has no account here. It is a page of its own rather than a route in
        // the single-page application, so it works with no bundle and no API call.
        foreach (['ar' => 'سياسة الخصوصية', 'en' => 'Privacy policy'] as $language => $heading) {
            $response = $this->get('/legal/privacy?lang='.$language);

            $response->assertOk();
            $response->assertSee($heading, false);
            $response->assertSee('dir="'.($language === 'ar' ? 'rtl' : 'ltr').'"', false);
        }
    }

    #[Test]
    public function the_privacy_page_reads_only_the_two_documents_it_knows_about(): void
    {
        // The language picks a filename, so it has to come off a list rather than out of
        // the query string. Without that, `?lang=../../.env` is a file read.
        foreach (['../../backend/.env', '../../../etc/passwd', 'ar/../../README', 'fr'] as $attempt) {
            $response = $this->get('/legal/privacy?lang='.urlencode($attempt));

            $response->assertOk();
            $response->assertDontSee('APP_KEY', false);
            $response->assertDontSee('root:', false);
        }
    }

    #[Test]
    public function the_privacy_page_carries_no_data_and_no_identity(): void
    {
        $this->seedPermissions();
        $this->actingAs($this->userWithEverything());

        $body = $this->get('/legal/privacy')->assertOk()->getContent();

        // The shell hands the client a boot payload; this page is a document and should
        // hand it nothing at all, signed in or not.
        $this->assertStringNotContainsString('apiBase', (string) $body);
        $this->assertStringNotContainsString('<script', (string) $body);
    }

    #[Test]
    public function no_worker_may_outlive_the_request_nginx_has_already_abandoned(): void
    {
        // Three timeouts have to stay in step and lived in three files that knew nothing of
        // each other. nginx gives up at 120s and answers 504; PHP's own limit stops the script
        // at 120s; and FPM had no terminate timeout at all, so a worker blocked in a socket
        // read — which `max_execution_time` does not count — carried on with a request whose
        // reader had left, holding one of twelve slots (GW-03). Read from the files, because
        // neither nginx nor php-fpm is installed in CI: this checks the three numbers still
        // agree, not that the servers run.
        $pool = base_path('../infrastructure/php/www.conf');
        $nginx = base_path('../infrastructure/nginx/premier.conf');
        $ini = base_path('../infrastructure/php/php.ini');

        foreach ([$pool, $nginx, $ini] as $path) {
            self::assertFileExists($path);
        }

        $seconds = static function (string $path, string $pattern): int {
            self::assertSame(1, preg_match($pattern, (string) file_get_contents($path), $match), $path.' no longer sets '.$pattern);

            return (int) $match[1];
        };

        $terminate = $seconds($pool, '/^\s*request_terminate_timeout\s*=\s*(\d+)s?\s*$/m');
        $read = $seconds($nginx, '/fastcgi_read_timeout\s+(\d+)s/');
        $execution = $seconds($ini, '/^\s*max_execution_time\s*=\s*(\d+)\s*$/m');

        // The backstop sits *after* nginx, so the ordinary slow request still gets nginx's own
        // clean 504 rather than a connection cut from underneath it.
        self::assertGreaterThan($read, $terminate, 'FPM would kill the worker before nginx gives up');
        self::assertLessThanOrEqual($read + 60, $terminate, 'the backstop is so far out it is not one');
        self::assertLessThanOrEqual($read, $execution, 'PHP would run past the reader');

        // And the AI answer deadline sits under all of them, so a long answer ends in this
        // application's own sentence about running out of time (AIA-01).
        self::assertLessThan($read, (int) config('premier.ai.answer_deadline_seconds'));
    }
}
