<?php

declare(strict_types=1);

namespace App\Http\Support;

use Illuminate\Http\JsonResponse;

/**
 * What somebody had in front of them and what the request holds, where a decision was refused because
 * the two are not the same.
 *
 * Both are given, under the names they have everywhere else, so that the refusal can be checked against
 * what was shown instead of being taken on trust.
 */
final class BothDigests
{
    public static function beside(JsonResponse $refusal, ?string $seen, ?string $stands): JsonResponse
    {
        $said = (array) $refusal->getData(true);

        return in_array('digest_mismatch', (array) ($said['problems'] ?? []), true)
            ? $refusal->setData([...$said, 'seen_digest' => $seen, 'payload_digest' => $stands])
            : $refusal;
    }
}
