<?php

declare(strict_types=1);

namespace App\Domain\Approvals;

use App\Domain\Support\CanonicalJson;

/**
 * The one place a payload becomes a digest.
 *
 * V4 §4: "Bind approvals to exact immutable payload hashes; changes invalidate approval." That
 * sentence only holds if the same payload always produces the same hash, which PHP's `json_encode`
 * does not guarantee on its own: `['b' => 1, 'a' => 2]` and `['a' => 2, 'b' => 1]` are the same
 * payload and encode to different strings. An approval bound to the second digest would be
 * invalidated by a caller that happened to build its array in the other order — and worse, a
 * caller could re-order keys to make a *changed* payload look unchanged if the comparison were
 * ever done on anything but a canonical form.
 *
 * So: keys are sorted, recursively, at every depth; lists keep their order, because the order of a
 * list is part of its meaning; floats are refused outright, because a figure that matters is a
 * decimal string in this codebase (V2.1's rule, and `Money` in `Domain\Money`) and a float that round-trips differently would silently invalidate an approval; and the encoding pins every
 * flag that could otherwise vary with the PHP build.
 */
final class ApprovalDigest
{
    /**
     * The canonical JSON encoding of a payload. The encoding itself is shared: a stored calculation
     * is digested the same way, so an approval and the figures it was given on can be compared.
     *
     * @param  array<array-key, mixed>  $payload
     */
    public static function canonical(array $payload): string
    {
        return CanonicalJson::encode($payload);
    }

    /**
     * The digest of a payload: lowercase hex SHA-256 of its canonical encoding.
     *
     * @param  array<array-key, mixed>  $payload
     */
    public static function of(array $payload): string
    {
        return hash('sha256', self::canonical($payload));
    }

    /**
     * Does this payload still match the digest an approver saw?
     *
     * @param  array<array-key, mixed>  $payload
     */
    public static function matches(array $payload, string $digest): bool
    {
        return hash_equals(strtolower($digest), self::of($payload));
    }
}
