<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Platform\ErrorCapture;
use App\Domain\Platform\IntegrationProvider;
use App\Domain\Platform\IntegrationVault;
use App\Domain\Platform\SentryForwarder;
use App\Models\PlatformErrorEvent;
use App\Models\PlatformErrorGroup;
use App\Models\PlatformIntegration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What actually leaves the building — V4-OPS.
 *
 * This is the class the owner's standing rules bear on most directly. Their platform holds customer
 * names, invoice numbers, commercial quantities, prices and a production Odoo hostname, and they
 * have said repeatedly that none of it leaves or appears anywhere public. A monitoring integration
 * is the one feature whose whole purpose is to send things out, so every case here is about what
 * does NOT go.
 */
final class SentryForwarderTest extends TestCase
{
    use RefreshDatabase;

    private ?User $owner = null;

    #[Test]
    public function nothing_is_sent_until_the_owner_turns_it_on(): void
    {
        /*
         * Configured and off is the default state after pasting a key. An integration that started
         * sending the moment a DSN was saved would have made the decision for them.
         */
        Http::fake();

        $this->configure(enable: false);
        [$group, $event] = $this->aFault();

        self::assertNull($this->forwarder()->forward($group, $event));

        Http::assertNothingSent();
    }

    #[Test]
    public function nothing_is_sent_when_nothing_is_configured(): void
    {
        Http::fake();

        [$group, $event] = $this->aFault();

        self::assertNull($this->forwarder()->forward($group, $event));

        Http::assertNothingSent();
    }

    #[Test]
    public function the_report_carries_the_fault_and_not_the_business(): void
    {
        /*
         * The central case. A fault whose message names an invoice, a figure, a host and an address
         * is forwarded with the fault intact and all four gone.
         */
        Http::fake(['*' => Http::response(['id' => 'abc'], 200)]);

        $this->configure();

        $this->capture()->fromClient(
            surface: 'web',
            kind: 'TypeError',
            message: 'Cannot read total 665,756.004 of INV/2099/00017 from erp.synthetic-example.test for somebody@synthetic-example.test',
            trace: ['resources/js/screens/Finance.vue:42 renderTotals'],
            user: $this->someone(),
        );

        [$group, $event] = $this->latestFault();

        self::assertNotNull($this->forwarder()->forward($group, $event));

        Http::assertSent(function (Request $request): bool {
            $body = json_encode($request->data(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';

            self::assertStringNotContainsString('665,756.004', $body);
            self::assertStringNotContainsString('INV/2099/00017', $body);
            self::assertStringNotContainsString('synthetic-example', $body);
            self::assertStringNotContainsString('somebody@', $body);

            // And still worth having: the kind, the shape of the message, and the frame.
            self::assertStringContainsString('TypeError', $body);
            self::assertStringContainsString('Cannot read total', $body);
            self::assertStringContainsString('Finance.vue', $body);

            return true;
        });
    }

    #[Test]
    public function who_hit_it_does_not_travel_unless_the_owner_allows_it_and_then_only_as_an_id(): void
    {
        /*
         * The switch is about correlating a report to a person who can be asked what they were
         * doing — not about publishing a staff directory to a third party. So even on, it is an id.
         */
        Http::fake(['*' => Http::response(['id' => 'abc'], 200)]);

        $this->configure();
        $person = $this->someone();
        $this->capture()->fromClient('web', 'TypeError', 'Broke', user: $person);
        [$group, $event] = $this->latestFault();

        $this->forwarder()->forward($group, $event);

        $sent = Http::recorded();

        self::assertCount(1, $sent);
        self::assertArrayNotHasKey('user', $sent[0][0]->data());

        // The COUNT still travels, because "how many people" is what tells somebody whether to
        // look tonight.
        self::assertSame('1', $sent[0][0]->data()['tags']['affected_users'] ?? null);

        // Now the owner turns the identity on.
        $this->vault()->setPrivacy(IntegrationProvider::SENTRY, ['send_user_identity' => true], $this->owner());

        $this->forwarder()->forward($group->fresh(), $event->fresh());

        $sent = Http::recorded();

        self::assertCount(2, $sent);
        self::assertSame((string) $person->id, $sent[1][0]->data()['user']['id'] ?? null);

        // Never the name, never the address, even with the switch on: the switch is about
        // correlating a report to somebody who can be asked, not about publishing a staff
        // directory to a third party.
        $body = json_encode($sent[1][0]->data()) ?: '';

        self::assertStringNotContainsString((string) $person->email, $body);
        self::assertStringNotContainsString((string) $person->name, $body);
    }

    #[Test]
    public function the_fingerprint_this_platform_computed_is_the_one_sentry_groups_by(): void
    {
        // Two tools that group the same faults differently are two tools nobody can reconcile, and
        // the owner would be the one doing the reconciling.
        Http::fake(['*' => Http::response(['id' => 'abc'], 200)]);

        $this->configure();
        [$group, $event] = $this->aFault();

        $this->forwarder()->forward($group, $event);

        Http::assertSent(fn (Request $request): bool => ($request->data()['fingerprint'][0] ?? null) === $group->fingerprint);
    }

    #[Test]
    public function a_dsn_that_is_not_https_is_refused(): void
    {
        // A DSN over http sends the report, and whatever is in it, in the clear.
        Http::fake();

        $this->configure(dsn: 'http://abc123@o1.ingest.example.test/42');
        [$group, $event] = $this->aFault();

        self::assertNull($this->forwarder()->forward($group, $event));

        Http::assertNothingSent();
    }

    #[Test]
    public function a_dsn_pointing_at_a_private_address_is_refused(): void
    {
        /*
         * The owner's own rule: *"Never automatically authorize arbitrary user-provided URLs"* and
         * *"Private or internal self-hosted endpoints must require an explicitly approved security
         * policy."* A monitoring DSN is not an exception to it — a self-hosted Sentry is a
         * legitimate wish and a decision for the host allowlist, where a person approves it.
         */
        Http::fake();

        foreach ([
            'https://abc123@127.0.0.1/42',
            'https://abc123@localhost/42',
            'https://abc123@10.0.0.5/42',
            'https://abc123@192.168.1.10/42',
            'https://abc123@169.254.169.254/42',
            'https://abc123@sentry.internal/42',
        ] as $dsn) {
            $this->configure(dsn: $dsn);
            [$group, $event] = $this->aFault();

            self::assertNull($this->forwarder()->forward($group, $event), $dsn.' was not refused');
        }

        Http::assertNothingSent();
    }

    #[Test]
    public function a_url_that_is_not_a_dsn_is_refused(): void
    {
        // The path of a DSN is the project id and nothing else. Anything else is a URL pointed at a
        // server that is not Sentry — and this platform would be posting its faults to it.
        Http::fake();

        foreach ([
            'https://abc123@o1.ingest.example.test/not-a-project',
            'https://o1.ingest.example.test/42',
            'https://abc123@o1.ingest.example.test/',
            'not a url at all',
        ] as $dsn) {
            $this->configure(dsn: $dsn);
            [$group, $event] = $this->aFault();

            self::assertNull($this->forwarder()->forward($group, $event), $dsn.' was not refused');
        }

        Http::assertNothingSent();
    }

    #[Test]
    public function a_redirect_is_not_followed_with_the_auth_header_attached(): void
    {
        /*
         * Exactly the mistake the owner called out on the Odoo connection. A monitoring endpoint
         * answering 3xx is one whose new location this platform has not authorised.
         */
        Http::fake(['*' => Http::response('', 303, ['Location' => 'https://somewhere-else.example.test/'])]);

        $this->configure();
        [$group, $event] = $this->aFault();

        self::assertNull($this->forwarder()->forward($group, $event), 'a 303 is not a success');

        Http::assertSentCount(1);
    }

    #[Test]
    public function the_group_is_stamped_only_when_the_provider_actually_took_it(): void
    {
        /*
         * A `forwarded_at` written optimistically would tell the owner their monitoring is
         * receiving faults it never got — the failure they have already been shown once, in the
         * connection that reported itself healthy while every dataset under it failed.
         */
        // A refusal, then an acceptance. A sequence rather than two `fake()` calls, because the
        // second registration does not replace the first stub — it queues behind it.
        Http::fakeSequence()
            ->push('', 500)
            ->push(['id' => 'abc'], 200);

        $this->configure();
        [$group, $event] = $this->aFault();

        self::assertNull($this->forwarder()->forwardAndRecord($group, $event));
        self::assertNull($group->fresh()?->forwarded_at);
        self::assertNull($group->fresh()?->forwarded_event_id);

        $id = $this->forwarder()->forwardAndRecord($group->fresh(), $event);

        self::assertNotNull($id);
        self::assertSame($id, $group->fresh()?->forwarded_event_id);
        self::assertNotNull($group->fresh()?->forwarded_at);
    }

    #[Test]
    public function a_provider_that_is_down_is_not_an_outage_here(): void
    {
        // The fault is already in the store and on the explorer; a forwarder that threw would turn
        // a reporting problem into one the user sees.
        Http::fake(fn () => throw new ConnectionException('No route to host'));

        $this->configure();
        [$group, $event] = $this->aFault();

        self::assertNull($this->forwarder()->forward($group, $event));
    }

    // ── fixtures ──────────────────────────────────────────────────────────────────────────────

    private function configure(
        string $dsn = 'https://abc123@o1.ingest.example.test/42',
        bool $enable = true,
    ): void {
        PlatformIntegration::query()->where('provider', IntegrationProvider::SENTRY)->delete();
        PlatformIntegration::forgetCachedSentry();

        [$row, $problems] = $this->vault()->save(
            IntegrationProvider::SENTRY,
            ['dsn' => $dsn, 'environment' => 'test'],
            null,
            $this->owner(),
        );

        self::assertSame([], $problems);

        if ($enable) {
            [, $enableProblems] = $this->vault()->enable(IntegrationProvider::SENTRY, $this->owner());
            self::assertSame([], $enableProblems);
        }

        PlatformIntegration::forgetCachedSentry();
    }

    /** @return array{0: PlatformErrorGroup, 1: PlatformErrorEvent} */
    private function aFault(): array
    {
        $this->capture()->fromClient('api', 'RuntimeException', 'Something broke', ['app/Foo.php:12 bar']);

        return $this->latestFault();
    }

    /** @return array{0: PlatformErrorGroup, 1: PlatformErrorEvent} */
    private function latestFault(): array
    {
        /** @var PlatformErrorGroup $group */
        $group = PlatformErrorGroup::query()->latest('id')->firstOrFail();
        /** @var PlatformErrorEvent $event */
        $event = PlatformErrorEvent::query()->latest('id')->firstOrFail();

        return [$group, $event];
    }

    private function forwarder(): SentryForwarder
    {
        return app(SentryForwarder::class);
    }

    private function capture(): ErrorCapture
    {
        return app(ErrorCapture::class);
    }

    private function vault(): IntegrationVault
    {
        return app(IntegrationVault::class);
    }

    private function someone(): User
    {
        $this->seedPermissions();

        return $this->userWith([]);
    }

    private function owner(): User
    {
        if ($this->owner !== null) {
            return $this->owner;
        }

        $this->seedPermissions();

        return $this->owner = $this->userWith([], [], true);
    }
}
