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

    /** @var array{reference: ?string, acknowledgement: array<string, mixed>}|null what it answers a document with, where that is what a test is about */
    public static ?array $acknowledgement = null;

    /** @var array{outcome: string, on: string, reason: ?string, answer: array<string, mixed>}|null */
    public static ?array $decision = null;

    /** @var list<array{0: string, 1: string}> through which connection it was asked about what, by the number it gave */
    public static array $asked = [];

    public static function reset(): void
    {
        self::$received = [];
        self::$asked = [];
        self::$answers = true;
        self::$acknowledgement = null;
        self::$decision = null;
    }

    public function send(LegalFilingEndpoint $endpoint, FilingEnvelope $envelope): array
    {
        if (! self::$answers) {
            throw new RuntimeException('No answer.');
        }

        self::$received[] = $envelope;

        return self::$acknowledgement ?? ['reference' => 'STANDIN-'.count(self::$received), 'acknowledgement' => ['received' => true, 'status' => 'accepted for processing']];
    }

    public function outcomeOf(LegalFilingEndpoint $endpoint, string $reference): ?array
    {
        self::$asked[] = [(string) $endpoint->connector, $reference];

        if (! self::$answers) {
            throw new RuntimeException('No answer about '.$reference.'.');
        }

        return self::$decision;
    }
}
