<?php

declare(strict_types=1);

namespace Tests\Feature\Approvals;

use App\Domain\Approvals\ApprovalDigest;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V4 §4: "Bind approvals to exact immutable payload hashes; changes invalidate approval."
 *
 * Everything that sentence promises rests on the digest being a function of the payload's meaning
 * rather than of how a caller happened to build the array. These are the cases where a naive
 * `sha256(json_encode($payload))` would get it wrong.
 */
final class ApprovalDigestTest extends TestCase
{
    #[Test]
    public function the_same_payload_in_another_key_order_has_the_same_digest(): void
    {
        $first = ['recipient' => 'FTA', 'amount' => '1200.000', 'period' => '2026-Q1'];
        $second = ['period' => '2026-Q1', 'recipient' => 'FTA', 'amount' => '1200.000'];

        $this->assertSame(ApprovalDigest::of($first), ApprovalDigest::of($second));
    }

    #[Test]
    public function nesting_is_sorted_at_every_depth(): void
    {
        $first = ['filing' => ['b' => 1, 'a' => ['y' => 2, 'x' => 3]]];
        $second = ['filing' => ['a' => ['x' => 3, 'y' => 2], 'b' => 1]];

        $this->assertSame(ApprovalDigest::of($first), ApprovalDigest::of($second));
    }

    #[Test]
    public function a_list_keeps_its_order_because_the_order_is_part_of_the_meaning(): void
    {
        $this->assertNotSame(
            ApprovalDigest::of(['lines' => ['first', 'second']]),
            ApprovalDigest::of(['lines' => ['second', 'first']]),
        );
    }

    #[Test]
    public function a_changed_figure_changes_the_digest(): void
    {
        $this->assertNotSame(
            ApprovalDigest::of(['amount' => '1200.000']),
            ApprovalDigest::of(['amount' => '1200.001']),
        );
    }

    #[Test]
    public function a_float_is_refused_outright(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ApprovalDigest::of(['amount' => 1200.0]);
    }

    #[Test]
    public function a_nested_float_is_refused_too(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ApprovalDigest::of(['filing' => ['lines' => [['amount' => 0.1]]]]);
    }

    #[Test]
    public function an_object_is_refused_so_a_digest_never_depends_on_a_class(): void
    {
        $this->expectException(InvalidArgumentException::class);

        ApprovalDigest::of(['when' => new \DateTimeImmutable('2026-01-01')]);
    }

    #[Test]
    public function the_digest_is_lowercase_hex_of_the_length_the_column_holds(): void
    {
        $digest = ApprovalDigest::of(['a' => 1]);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $digest);
    }

    #[Test]
    public function matches_is_case_insensitive_about_the_digest_it_is_given(): void
    {
        $payload = ['amount' => '10.000'];
        $digest = ApprovalDigest::of($payload);

        $this->assertTrue(ApprovalDigest::matches($payload, strtoupper($digest)));
        $this->assertFalse(ApprovalDigest::matches(['amount' => '10.001'], $digest));
    }

    #[Test]
    public function the_canonical_encoding_does_not_escape_slashes_or_unicode(): void
    {
        $canonical = ApprovalDigest::canonical(['url' => 'https://tax.gov.ae/x', 'name' => 'ضريبة']);

        $this->assertStringContainsString('https://tax.gov.ae/x', $canonical);
        $this->assertStringContainsString('ضريبة', $canonical);
    }
}
