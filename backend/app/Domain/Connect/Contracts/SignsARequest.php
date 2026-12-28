<?php

declare(strict_types=1);

namespace App\Domain\Connect\Contracts;

/** A signature over a request that no manifest can say as data. It hands back headers and has no way out of its own. */
interface SignsARequest
{
    /**
     * @param  array<string, string>  $secrets
     * @param  array<string, string>  $settings
     * @return array<string, string> headers to add
     */
    public function headers(Call $call, array $secrets, array $settings): array;
}
