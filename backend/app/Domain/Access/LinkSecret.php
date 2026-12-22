<?php

declare(strict_types=1);

namespace App\Domain\Access;

/**
 * The word in a link that lets in somebody with no session: an invitation, a room of papers.
 *
 * Drawn from the system's own generator, 48 bytes written as 64 characters, and shown once. What is
 * stored is its digest, which finds the row and opens nothing.
 */
final class LinkSecret
{
    private const BYTES = 48;

    public static function make(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(self::BYTES)), '+/', '-_'), '=');
    }

    public static function digest(string $secret): string
    {
        return hash('sha256', $secret);
    }
}
