<?php

declare(strict_types=1);

namespace App\Domain\Connect\Way\Signers;

use App\Domain\Connect\Contracts\Call;
use App\Domain\Connect\Contracts\SignsARequest;

/** A claim made anew for each question. The manifest says under `with` what stands in it, and under `key` which secret signs it. */
final class JwtEs256 implements SignsARequest
{
    public function headers(Call $call, array $secrets, array $settings): array
    {
        $with = array_intersect_key($settings, array_flip(['iss', 'sub', 'aud', 'scope', 'lasts']));

        return ['Authorization' => 'Bearer '.Jwt::make('ES256', $with, $secrets[$settings['key'] ?? 'private_key'] ?? '', isset($settings['kid']) ? ['kid' => $settings['kid']] : [])];
    }
}
