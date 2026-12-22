<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Legal\Filings\FilingConnector;
use App\Domain\Legal\Filings\FilingEnvelope;
use App\Models\LegalFilingEndpoint;
use RuntimeException;

/**
 * Stands where a connection to an authority would be. It has no network and keeps what it was given.
 */
final class StandInConnector implements FilingConnector
{
    /** @var list<FilingEnvelope> */
    public static array $received = [];

    /** Whether the authority's system answers. */
    public static bool $answers = true;

    /** @var array{outcome: string, on: string, reason: ?string, answer: array<string, mixed>}|null */
    public static ?array $decision = null;

    public static function reset(): void
    {
        self::$received = [];
        self::$answers = true;
        self::$decision = null;
    }

    public function send(LegalFilingEndpoint $endpoint, FilingEnvelope $envelope): array
    {
        if (! self::$answers) {
            throw new RuntimeException('No answer.');
        }

        self::$received[] = $envelope;

        return ['reference' => 'STANDIN-'.count(self::$received), 'acknowledgement' => ['received' => true, 'status' => 'accepted for processing']];
    }

    public function outcomeOf(LegalFilingEndpoint $endpoint, string $reference): ?array
    {
        return self::$decision;
    }
}
