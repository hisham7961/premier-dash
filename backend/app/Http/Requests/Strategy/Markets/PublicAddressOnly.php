<?php

declare(strict_types=1);

namespace App\Http\Requests\Strategy\Markets;

use App\Domain\Strategy\Parties\PublicPlace;
use App\Domain\Support\PublicAddress;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** The address of a page anybody can open: encrypted, on a name and not on a number, with nobody's name in it. */
final class PublicAddressOnly implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $parts = is_string($value) ? parse_url($value) : false;
        $host = is_array($parts) ? trim((string) ($parts['host'] ?? ''), '[]') : '';

        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass']) || (isset($parts['port']) && $parts['port'] !== 443)
            || PublicAddress::plain($host) !== null || ! str_contains($host, '.') || PublicPlace::of($value) === null) {
            $fail('strategy_markets.not_a_public_page')->translate();
        }
    }
}
