<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiSettings;
use App\Models\AppSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The gateway's configuration, its four states, and what it refuses to call.
 *
 * Three things are being protected here and each has its own group of tests.
 *
 * The **key** must not reach a screen. The **states** must stay apart, so that "configured"
 * cannot be read as "working" and "answers a health check" cannot be read as "a model
 * generated something" — and so that a tick earned against one gateway is not shown for
 * another. And the **outbound call** must go to the configured gateway or nowhere, which is
 * where most of these tests are, because that guard is the one an attacker would attack.
 */
final class AiGatewayTest extends TestCase
{
    use RefreshDatabase;

    private function configure(string $url = 'http://127.0.0.1:4000', string $key = 'sk-premier-test-key-1234'): void
    {
        AiSettings::put(AiSettings::URL, $url);
        AiSettings::put(AiSettings::KEY, $key, true);
    }

    // ─── The key ──────────────────────────────────────────────────────────────────────────

    #[Test]
    public function the_key_is_stored_encrypted_and_read_back_whole(): void
    {
        $this->configure(key: 'sk-premier-abcdef123456');

        $row = AppSetting::query()->where('key', AiSettings::KEY)->firstOrFail();

        $this->assertTrue($row->is_secret);
        $this->assertStringNotContainsString('sk-premier', json_encode($row->value));
        $this->assertSame('sk-premier-abcdef123456', AiGateway::key());
    }

    #[Test]
    public function the_mask_shows_four_characters_and_hides_the_length(): void
    {
        $this->configure(key: 'sk-premier-abcdef123456');
        $short = AiGateway::mask();

        $this->configure(key: 'sk-'.str_repeat('x', 200).'3456');
        $long = AiGateway::mask();

        $this->assertSame('••••••••3456', $short);
        // A longer key must not produce a longer mask, or the mask publishes the length.
        $this->assertSame($short, $long);
        $this->assertStringNotContainsString('abcdef', $short);
    }

    #[Test]
    public function an_unset_key_masks_to_nothing_rather_than_to_dots(): void
    {
        $this->assertSame('', AiGateway::mask());
    }

    #[Test]
    public function a_key_shorter_than_the_tail_is_not_partly_revealed(): void
    {
        $this->configure(key: 'sk-x');

        $this->assertSame('••••', AiGateway::mask());
    }

    #[Test]
    public function a_value_that_is_not_a_gateway_key_is_recognised(): void
    {
        // A browser's autofill will drop the owner's own login password into a field like
        // this one. Without the check the working key is replaced by it without a word.
        $this->assertTrue(AiGateway::looksLikeKey('sk-premier-123'));
        $this->assertTrue(AiGateway::looksLikeKey('  sk-premier-123  '));
        $this->assertFalse(AiGateway::looksLikeKey('hunter2'));
        $this->assertFalse(AiGateway::looksLikeKey('sk-'));
        $this->assertFalse(AiGateway::looksLikeKey(''));
    }

    // ─── The four states ──────────────────────────────────────────────────────────────────

    #[Test]
    public function the_ai_is_off_until_the_owner_turns_it_on(): void
    {
        $this->configure();

        $this->assertTrue(AiGateway::configured());
        $this->assertFalse(AiGateway::enabled());
        $this->assertSame(
            'The AI integration is switched off.',
            AiGateway::whyNotReady()['en'],
        );
    }

    #[Test]
    public function a_half_configured_gateway_is_not_configured(): void
    {
        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4000');

        $this->assertFalse(AiGateway::configured());
        $this->assertSame('The gateway key has not been saved.', AiGateway::whyNotReady()['en']);
    }

    #[Test]
    public function nothing_is_configured_until_an_address_is_saved(): void
    {
        $why = AiGateway::whyNotReady();

        $this->assertNotNull($why);
        $this->assertSame('The gateway address has not been set.', $why['en']);
        $this->assertSame('لم يُضبط عنوان البوابة.', $why['ar']);
    }

    #[Test]
    public function being_configured_is_not_being_checked(): void
    {
        $this->configure();
        AiSettings::put(AiSettings::ENABLED, true);

        $this->assertTrue(AiGateway::enabled());
        $this->assertFalse(AiGateway::probePassed());
        $this->assertStringContainsString('has not been checked', AiGateway::whyNotReady()['en']);
    }

    #[Test]
    public function a_passed_check_makes_the_gateway_ready(): void
    {
        $this->configure();
        AiSettings::put(AiSettings::ENABLED, true);
        AiGateway::rememberProbe(true);

        $this->assertTrue(AiGateway::probePassed());
        $this->assertNull(AiGateway::whyNotReady());
        $this->assertNotNull(AiGateway::probedAt());
    }

    #[Test]
    public function a_check_passed_against_another_gateway_is_not_evidence_about_this_one(): void
    {
        $this->configure();
        AiSettings::put(AiSettings::ENABLED, true);
        AiGateway::rememberProbe(true);
        $this->assertTrue(AiGateway::probePassed());

        // The same gateway, a rotated key. The stored tick was earned by the old one.
        $this->configure(key: 'sk-premier-rotated-999');

        $this->assertFalse(AiGateway::probePassed());
        $this->assertNull(AiGateway::probedAt());
    }

    #[Test]
    public function moving_the_gateway_invalidates_the_check_too(): void
    {
        $this->configure();
        AiGateway::rememberProbe(true);

        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4001');

        $this->assertFalse(AiGateway::probePassed());
    }

    #[Test]
    public function answering_a_health_check_is_not_generating_anything(): void
    {
        $this->configure();
        AiSettings::put(AiSettings::ENABLED, true);
        AiGateway::rememberProbe(true);

        // A gateway that answers /health has proved it is running, not that a model behind it
        // will produce a word. The brief refuses to let a model be called verified because a
        // catalogue listed it, and these are the two facts that would be collapsed.
        $this->assertTrue(AiGateway::probePassed());
        $this->assertFalse(AiGateway::generationVerified());
        $this->assertNull(AiGateway::generatedAt());
    }

    #[Test]
    public function a_real_generation_is_recorded_against_the_configuration_that_produced_it(): void
    {
        $this->configure();
        AiGateway::rememberProbe(true);
        AiGateway::rememberGeneration(true);

        $this->assertTrue(AiGateway::generationVerified());
        $this->assertNotNull(AiGateway::generatedAt());

        $this->configure(key: 'sk-premier-rotated-999');

        $this->assertFalse(AiGateway::generationVerified());
    }

    #[Test]
    public function a_failed_check_withdraws_the_generation_claim_as_well(): void
    {
        $this->configure();
        AiGateway::rememberProbe(true);
        AiGateway::rememberGeneration(true);

        // The gateway stopped answering. Whatever a model did through it last week is no
        // longer a statement about the gateway as it stands.
        AiGateway::rememberProbe(false);

        $this->assertFalse(AiGateway::probePassed());
        $this->assertFalse(AiGateway::generationVerified());
    }

    #[Test]
    public function generation_cannot_stand_without_a_passing_check_beneath_it(): void
    {
        $this->configure();
        AiSettings::put(AiSettings::GENERATION_OK, true);
        AiSettings::put(AiSettings::GENERATION_FINGERPRINT, AiGateway::fingerprint());

        $this->assertFalse(AiGateway::generationVerified());
    }

    #[Test]
    public function the_fingerprint_does_not_disclose_the_key(): void
    {
        $this->configure(key: 'sk-premier-abcdef123456');
        $print = AiGateway::fingerprint();

        $this->assertSame(32, strlen($print));
        $this->assertStringNotContainsString('abcdef', $print);
        // It is an HMAC under the application key, not a plain hash, so a stored fingerprint
        // cannot be run backwards against a guessed key to confirm it.
        $this->assertNotSame(substr(hash('sha256', 'http://127.0.0.1:4000|sk-premier-abcdef123456'), 0, 32), $print);
    }

    // ─── What may be called ───────────────────────────────────────────────────────────────

    #[Test]
    public function the_configured_gateway_may_be_called(): void
    {
        $this->configure();

        $this->assertTrue(AiGateway::mayCall('http://127.0.0.1:4000/v1/chat/completions')['ok']);
        $this->assertSame('http://127.0.0.1:4000/v1/models', AiGateway::url('/v1/models'));
        $this->assertSame('http://127.0.0.1:4000/v1/models', AiGateway::url('v1/models'));
    }

    #[Test]
    public function nothing_may_be_called_before_a_gateway_is_configured(): void
    {
        $answer = AiGateway::mayCall('http://127.0.0.1:4000/v1/models');

        $this->assertFalse($answer['ok']);
        $this->assertSame('no gateway is configured', $answer['why']);
    }

    #[Test]
    public function another_port_on_the_same_host_is_refused(): void
    {
        $this->configure();

        // The loopback exception exists for one service. Without the exact-port check it would
        // also reach the database, the cache and the container daemon on the same host.
        $answer = AiGateway::mayCall('http://127.0.0.1:5432/v1/models');

        $this->assertFalse($answer['ok']);
        $this->assertSame('that is not the configured gateway', $answer['why']);
    }

    #[Test]
    public function a_host_that_merely_starts_the_same_is_refused(): void
    {
        $this->configure();

        // Compared component by component, each of these defeating a different shortcut,
        // measured: `127.0.0.1.attacker.test` passes a prefix test on the host, the second
        // puts the loopback address in the credentials where a careless read mistakes it for
        // the host, and the third puts it in the path.
        foreach ([
            'http://127.0.0.1.attacker.test:4000/v1/models',
            'http://127.0.0.1@attacker.test:4000/v1/models',
            'http://attacker.test/127.0.0.1:4000/v1/models',
        ] as $url) {
            $this->assertFalse(AiGateway::mayCall($url)['ok'], $url);
        }
    }

    #[Test]
    public function the_gateway_may_be_a_container_name_because_that_is_how_it_is_deployed(): void
    {
        // `docker-compose.prod.yml` reaches the gateway as `http://litellm:4000` over a private
        // Docker network. An earlier version of this guard demanded a literal loopback address
        // and would have refused the repository's own deployment.
        $this->configure(url: 'http://litellm:4000');

        $this->assertTrue(AiGateway::mayCall('http://litellm:4000/v1/chat/completions')['ok']);
        $this->assertTrue(AiGateway::onPrivateNetwork());
        // Still reported as not a literal address, because a name is resolved again at
        // connection time and the owner should be able to see which kind they configured.
        $this->assertFalse(AiGateway::isLoopback());
    }

    #[Test]
    public function private_addresses_and_private_suffixes_are_accepted(): void
    {
        foreach ([
            'http://127.0.0.1:4000',
            'http://127.0.0.53:4000',
            'http://localhost:4000',
            'http://10.0.0.5:4000',
            'http://172.16.4.9:4000',
            'http://192.168.1.20:4000',
            'http://ai.premier.internal:4000',
            'http://gateway.lan:4000',
        ] as $url) {
            $this->configure(url: $url);
            $this->assertTrue(AiGateway::mayCall($url.'/v1/models')['ok'], $url);
            $this->assertTrue(AiGateway::onPrivateNetwork(), $url);
        }
    }

    #[Test]
    public function a_gateway_configured_at_a_public_address_is_refused_and_flagged(): void
    {
        // A LiteLLM instance holds every provider key the owner owns. One on the open internet
        // puts the lot behind a single password.
        foreach ([
            'http://203.0.113.9:4000',
            'http://gateway.example.com:4000',
            // The cloud metadata address, which is link-local rather than private, and is the
            // first thing anyone probing a server-side fetcher reaches for.
            'http://169.254.169.254:4000',
        ] as $url) {
            $this->configure(url: $url);

            $answer = AiGateway::mayCall($url.'/v1/models');

            $this->assertFalse($answer['ok'], $url);
            $this->assertSame('the gateway must be on a private network', $answer['why']);
            $this->assertFalse(AiGateway::onPrivateNetwork(), $url);
            $this->assertFalse(AiGateway::isLoopback(), $url);
        }
    }

    #[Test]
    public function a_scheme_that_is_not_http_is_refused(): void
    {
        $this->configure();

        foreach (['file:///etc/passwd', 'gopher://127.0.0.1:4000/', 'ftp://127.0.0.1:4000/'] as $url) {
            $answer = AiGateway::mayCall($url);
            $this->assertFalse($answer['ok'], $url);
            $this->assertSame('only http and https are allowed', $answer['why']);
        }
    }

    #[Test]
    public function a_gateway_configured_on_an_infrastructure_port_is_refused(): void
    {
        // Even an exact match is refused when the port belongs to something else, because the
        // owner typing 6379 into the address field is a mistake, not an instruction.
        foreach ([22, 5432, 6379, 2375, 8200] as $port) {
            $this->configure(url: "http://127.0.0.1:{$port}");

            $answer = AiGateway::mayCall("http://127.0.0.1:{$port}/v1/models");

            $this->assertFalse($answer['ok'], (string) $port);
            $this->assertSame('that port belongs to other infrastructure', $answer['why']);
        }
    }

    #[Test]
    public function an_unreadable_address_is_refused_rather_than_guessed_at(): void
    {
        $this->configure();

        $this->assertFalse(AiGateway::mayCall('http://')['ok']);
        $this->assertFalse(AiGateway::mayCall('not a url at all')['ok']);
    }

    #[Test]
    public function the_port_is_derived_from_the_address_rather_than_assumed(): void
    {
        $this->configure(url: 'http://127.0.0.1:4000');
        $this->assertSame(4000, AiGateway::port());

        $this->configure(url: 'https://127.0.0.1');
        $this->assertSame(443, AiGateway::port());

        $this->configure(url: 'http://127.0.0.1');
        $this->assertSame(80, AiGateway::port());

        AiSettings::forget([AiSettings::URL]);
        $this->assertNull(AiGateway::port());
    }

    #[Test]
    public function a_trailing_slash_in_the_address_does_not_double_up(): void
    {
        $this->configure(url: 'http://127.0.0.1:4000/');

        $this->assertSame('http://127.0.0.1:4000', AiGateway::baseUrl());
        $this->assertSame('http://127.0.0.1:4000/v1/models', AiGateway::url('/v1/models'));
    }

    // ─── Timeouts ─────────────────────────────────────────────────────────────────────────

    #[Test]
    public function timeouts_are_bounded_rather_than_trusted(): void
    {
        $this->assertSame(['connect' => 3, 'read' => 60], AiGateway::timeouts());

        AiSettings::put(AiSettings::CONNECT_TIMEOUT, 0);
        AiSettings::put(AiSettings::READ_TIMEOUT, 99999);

        // A mistyped setting must not be able to hang a worker, nor to make every call fail.
        $this->assertSame(['connect' => 1, 'read' => 300], AiGateway::timeouts());
    }
}
