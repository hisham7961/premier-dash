<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\AuditLogger;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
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

        // The boot payload rides on the mount element. It used to be an inline <script>,
        // which the policy above silently blocked and left the dashboard blank.
        $response->assertSee('id="app" data-boot="', false);
        $this->assertStringNotContainsString('window.__PREMIER__', (string) $response->getContent());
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
        $writable = collect(app('router')->getRoutes())
            ->filter(fn ($route) => str_contains($route->uri(), 'audit'))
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
}
