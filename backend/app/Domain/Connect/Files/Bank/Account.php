<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files\Bank;

use App\Domain\Support\KeyedDigest;

/**
 * The number of an account as it is kept: a digest made for one company, and the last digits by which a person knows it.
 * The number itself is nowhere, and two companies that name the same account have nothing in common.
 */
final class Account
{
    private const LAST = 4;

    public static function digest(int $company, string $number, ?string $before = null): string
    {
        $said = "account of a bank\x1f{$company}\x1f".self::plain($number);

        return $before === null ? KeyedDigest::of($said) : KeyedDigest::again($said, $before);
    }

    public static function hint(string $number): ?string
    {
        return ($last = substr((string) preg_replace('/\D/', '', $number), -self::LAST)) === '' ? null : $last;
    }

    private static function plain(string $number): string
    {
        return strtoupper((string) preg_replace('/[\s.\/-]+/', '', $number));
    }
}
