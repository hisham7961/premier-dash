<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Domain\Support\Redactor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The one place credentials are stripped before anything is written down.
 *
 * Everything that reaches the audit trail, a `sync_errors` row or an exception context passes
 * through here, so a weakening of this class is a leak everywhere at once. The tests are therefore
 * written as the two halves of one claim: **a secret never survives**, and **a checksum always
 * does** — because V4 §30's audit trail has to be able to say which text an act was about, and a
 * digest masked as a possible credential makes it unable to.
 */
final class RedactorTest extends TestCase
{
    // ── Secrets never survive ────────────────────────────────────────────────────────

    #[Test]
    public function a_sensitive_key_is_masked_whatever_its_value_looks_like(): void
    {
        $out = Redactor::array([
            'authorization' => 'Bearer abcdefghijklmnop',
            'password' => 'hunter2',
            'api_key' => 'short',
            'two_factor_secret' => 'NOT-A-REAL-TOTP-SEED',
            'session_id' => 'abc',
            'spoken_number' => '482 715',
            'name' => 'Federal Tax Authority',
        ]);

        foreach (['authorization', 'password', 'api_key', 'two_factor_secret', 'session_id', 'spoken_number'] as $key) {
            self::assertSame('[redacted]', $out[$key], $key);
        }

        self::assertSame('Federal Tax Authority', $out['name'], 'and nothing else is touched');
    }

    #[Test]
    #[DataProvider('secretsInFreeText')]
    public function a_secret_inside_free_text_is_masked(string $what, string $text, string $mustNotRemain): void
    {
        self::assertStringNotContainsString($mustNotRemain, Redactor::string($text), $what);
    }

    /** @return iterable<string, array{0: string, 1: string, 2: string}> */
    public static function secretsInFreeText(): iterable
    {
        yield 'a bearer token in an error body' => [
            'a bearer token in an error body',
            'Request failed: Authorization: Bearer eyJhbGciOiJIUzI1NiJ9abcdef',
            'eyJhbGciOiJIUzI1NiJ9abcdef',
        ];

        yield 'a gateway key quoted back in a refusal' => [
            'a gateway key quoted back in a refusal',
            'Incorrect API key provided: sk-abcdefghijklmnopqrstuvwx',
            'sk-abcdefghijklmnopqrstuvwx',
        ];

        yield 'a key=value pair' => [
            'a key=value pair',
            'connect failed with api_key=0PENSESAME-1234',
            '0PENSESAME-1234',
        ];

        yield 'credentials in a URL' => [
            'credentials in a URL',
            'could not reach https://odoo-user:s3cr3t@erp.example.com/jsonrpc',
            's3cr3t',
        ];

        yield 'a long opaque hex blob' => [
            'a long opaque hex blob',
            'rejected session 9f8e7d6c5b4a39281706f5e4d3c2b1a0',
            '9f8e7d6c5b4a39281706f5e4d3c2b1a0',
        ];
    }

    #[Test]
    public function a_token_hiding_under_a_digest_s_name_is_still_masked(): void
    {
        // The allowlist is a key *and* a shape. Were it the key alone, naming a field
        // `payload_digest` would be all it took to carry a credential into the audit trail.
        $out = Redactor::array([
            'content_digest' => 'Bearer eyJhbGciOiJIUzI1NiJ9abcdef',
            'payload_digest' => 'sk-abcdefghijklmnopqrstuvwx',
            'prompt_digest' => 'not-a-digest-at-all',
        ]);

        self::assertStringNotContainsString('eyJhbGciOiJIUzI1NiJ9abcdef', (string) $out['content_digest']);
        self::assertStringNotContainsString('sk-abcdefghijklmnopqrstuvwx', (string) $out['payload_digest']);

        // Not hex, so it is not let through as a digest; what happens to it after that is the
        // free-text rules' business, and this asserts only that the allowlist did not claim it.
        self::assertSame('not-a-digest-at-all', $out['prompt_digest']);
    }

    #[Test]
    public function an_unlisted_key_holding_a_digest_is_still_masked(): void
    {
        // The list is deliberately short. A new field that carries a digest has to be added to it
        // by somebody who looked, rather than letting every hex-shaped value through by default.
        $out = Redactor::array(['some_other_hash' => str_repeat('a1b2c3d4', 8)]);

        self::assertSame('[redacted]', $out['some_other_hash']);
    }

    // ── A checksum always survives ───────────────────────────────────────────────────

    #[Test]
    public function a_named_digest_survives_so_the_audit_trail_can_say_which_text_it_meant(): void
    {
        $sha256 = hash('sha256', 'Article 3. The rate is 5%.');
        $sha1 = hash('sha1', 'Article 3. The rate is 5%.');
        $md5 = hash('md5', 'Article 3. The rate is 5%.');

        $out = Redactor::array([
            'content_digest' => $sha256,
            'normalised_digest' => $sha256,
            'payload_digest' => $sha256,
            'subject_version' => $sha1,
            'answer_digest' => $md5,
            // Which version of a record somebody outside was asked about, read and signed.
            'version_sha256' => $sha256,
            'seen_digest' => $sha256,
        ]);

        self::assertSame($sha256, $out['content_digest']);
        self::assertSame($sha256, $out['normalised_digest']);
        self::assertSame($sha256, $out['payload_digest']);
        self::assertSame($sha1, $out['subject_version']);
        self::assertSame($md5, $out['answer_digest']);
        self::assertSame($sha256, $out['version_sha256']);
        self::assertSame($sha256, $out['seen_digest']);
    }

    #[Test]
    public function the_hash_of_a_filed_document_survives_so_the_trail_can_say_which_file(): void
    {
        $hash = hash('sha256', 'a synthetic licence');
        $keys = ['sha256', 'source_sha256', 'text_sha256', 'value_sha256', 'body_sha256'];

        $out = Redactor::array([...array_fill_keys($keys, $hash), 'token' => $hash]);

        foreach ($keys as $key) {
            self::assertSame($hash, $out[$key], $key);
        }

        self::assertSame('[redacted]', $out['token']);
    }

    #[Test]
    public function a_digest_nested_inside_a_context_survives_too(): void
    {
        $digest = hash('sha256', 'Decree-Law 47 of 2022');

        $out = Redactor::array([
            'version' => ['content_digest' => $digest, 'password' => 'hunter2'],
        ]);

        self::assertSame($digest, $out['version']['content_digest']);
        self::assertSame('[redacted]', $out['version']['password']);
    }

    #[Test]
    public function the_shape_is_checked_exactly_and_not_merely_searched_for(): void
    {
        $digest = hash('sha256', 'Article 3.');

        // A digest with anything either side of it is not a digest; it is a string that contains
        // one, and a string that contains one may contain other things too.
        $out = Redactor::array([
            'content_digest' => 'sha256:'.$digest,
            'payload_digest' => $digest.' and a bearer token',
            'normalised_digest' => mb_strtoupper($digest),
        ]);

        self::assertNotSame('sha256:'.$digest, $out['content_digest']);
        self::assertStringNotContainsString($digest, (string) $out['payload_digest']);
        self::assertSame('[redacted]', $out['normalised_digest'], 'this codebase writes digests lowercase');
    }

    #[Test]
    public function something_too_short_to_be_a_digest_is_not_let_through_as_one(): void
    {
        // 31 hex characters is no digest anyone computes, and the free-text rules would not have
        // masked it either — so this asserts only that the allowlist stayed out of it.
        $out = Redactor::array(['content_digest' => str_repeat('a', 31)]);

        self::assertSame(str_repeat('a', 31), $out['content_digest']);

        // And one character longer is a digest, and passes for that reason rather than by accident.
        $out = Redactor::array(['content_digest' => str_repeat('a', 32)]);

        self::assertSame(str_repeat('a', 32), $out['content_digest']);
    }

    // ── Shape of the whole ───────────────────────────────────────────────────────────

    #[Test]
    public function a_deeply_nested_structure_is_truncated_rather_than_followed_forever(): void
    {
        $deep = 'leaf';

        for ($i = 0; $i < 12; $i++) {
            $deep = ['down' => $deep];
        }

        $out = Redactor::array(['start' => $deep]);

        self::assertStringContainsString('truncated', json_encode($out, JSON_THROW_ON_ERROR));
    }
}
