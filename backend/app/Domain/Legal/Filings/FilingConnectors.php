<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Models\LegalFilingEndpoint;
use Illuminate\Contracts\Container\Container;

/**
 * The connections to authorities this installation has. It is shipped with none.
 */
final class FilingConnectors
{
    /** Nobody has recorded an address, or nobody has confirmed the one that is recorded. */
    public const NO_VERIFIED_ENDPOINT = 'no_verified_endpoint';

    public const HOST_NOT_APPROVED = 'host_not_approved';

    public const NO_CONNECTOR = 'no_connector';

    /** Everything that is recorded once is in place. Each submission still needs its own approval. */
    public const CONNECTED = 'connected';

    /** @var array<string, class-string<FilingConnector>> */
    private array $connectors = [];

    public function __construct(private readonly Container $container) {}

    /** @param  class-string<FilingConnector>  $connector */
    public function register(string $name, string $connector): void
    {
        $this->connectors[$name] = $connector;
    }

    public function has(string $name): bool
    {
        return isset($this->connectors[$name]);
    }

    public function get(string $name): FilingConnector
    {
        return $this->container->make($this->connectors[$name]);
    }

    public function stateOf(?LegalFilingEndpoint $endpoint): string
    {
        return match (true) {
            $endpoint === null, ! $endpoint->isVerified() => self::NO_VERIFIED_ENDPOINT,
            ! $endpoint->hostIsApproved() => self::HOST_NOT_APPROVED,
            ! $this->has((string) $endpoint->connector) => self::NO_CONNECTOR,
            default => self::CONNECTED,
        };
    }

    /** @return array{en: string, ar: string} */
    public static function describe(string $state): array
    {
        return match ($state) {
            self::NO_VERIFIED_ENDPOINT => ['en' => 'No verified address', 'ar' => 'لا عنوان مؤكد'],
            self::HOST_NOT_APPROVED => ['en' => 'Address verified, connection not allowed', 'ar' => 'العنوان مؤكد والاتصال غير مسموح'],
            self::NO_CONNECTOR => ['en' => 'No connection built', 'ar' => 'لا ربط مبني'],
            self::CONNECTED => ['en' => 'Connected', 'ar' => 'مربوط'],
        };
    }
}
