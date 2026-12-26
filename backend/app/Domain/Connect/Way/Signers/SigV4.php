<?php

declare(strict_types=1);

namespace App\Domain\Connect\Way\Signers;

use App\Domain\Connect\Contracts\Call;
use App\Domain\Connect\Contracts\SignsARequest;
use App\Domain\Connect\Way\Written;

/**
 * The signature of Amazon's services, version 4: over the method, the path, the query, the host, the moment and the
 * body. Under `with` stand `service` and `region`; the secrets are `access_key`, `secret_key` and, for a short right, `session`.
 */
final class SigV4 implements SignsARequest
{
    public function headers(Call $call, array $secrets, array $settings): array
    {
        $moment = now('UTC')->format('Ymd\THis\Z');
        $day = substr($moment, 0, 8);
        [$region, $service] = [(string) ($settings['region'] ?? 'us-east-1'), (string) ($settings['service'] ?? '')];
        $body = hash('sha256', Written::body($call->body, $call->bodyAs));
        $headers = array_filter(['host' => $call->host, 'x-amz-content-sha256' => $body, 'x-amz-date' => $moment, 'x-amz-security-token' => $secrets['session'] ?? null]);
        ksort($headers);
        $names = implode(';', array_keys($headers));
        $pairs = $call->query === [] ? [] : explode('&', Written::query($call->query));
        sort($pairs, SORT_STRING);
        // The path was escaped once for the line and is escaped once more for the signature, as every service but the storage has it.
        $path = implode('/', array_map(rawurlencode(...), explode('/', $call->path)));
        $asked = implode("\n", [
            strtoupper($call->method), $path, implode('&', $pairs),
            ...array_map(static fn (string $name, string $value): string => $name.':'.$value, array_keys($headers), $headers), '', $names, $body,
        ]);
        $scope = "{$day}/{$region}/{$service}/aws4_request";
        $key = 'AWS4'.($secrets['secret_key'] ?? '');

        foreach ([$day, $region, $service, 'aws4_request'] as $part) {
            $key = hash_hmac('sha256', $part, $key, true);
        }

        $signature = hash_hmac('sha256', implode("\n", ['AWS4-HMAC-SHA256', $moment, $scope, hash('sha256', $asked)]), $key);
        unset($headers['host']);

        return [...$headers, 'Authorization' => 'AWS4-HMAC-SHA256 Credential='.($secrets['access_key'] ?? '')."/{$scope}, SignedHeaders={$names}, Signature={$signature}"];
    }
}
