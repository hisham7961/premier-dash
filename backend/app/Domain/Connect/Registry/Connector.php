<?php

declare(strict_types=1);

namespace App\Domain\Connect\Registry;

use App\Domain\Connect\Manifest\Manifest;

/** What is known of a provider here: what it can tell, what it asks of the owner, how far it is proven and by what. */
final readonly class Connector
{
    public const CATALOGUED = 'catalogued';

    public const BLOCKED = 'blocked_external';

    public const IMPLEMENTED = 'implemented';

    public const FIXTURE_TESTED = 'fixture_tested';

    public const SANDBOX_VERIFIED = 'sandbox_verified';

    public const LIVE_VERIFIED = 'live_verified';

    public const DEGRADED = 'degraded';

    public const RETIRED = 'retired';

    public const STATES = [self::CATALOGUED, self::BLOCKED, self::IMPLEMENTED, self::FIXTURE_TESTED, self::SANDBOX_VERIFIED, self::LIVE_VERIFIED, self::DEGRADED, self::RETIRED];

    /**
     * @param  array{en: string, ar: string}  $names
     * @param  array<string, mixed>  $evidence  what the state was worked out from
     * @param  array{en: string, ar: string}|null  $why  why it is not built, or no longer used
     * @param  list<string>  $byFile  what can be brought in as a file instead
     */
    public function __construct(public string $key, public array $names, public string $area, public string $origin, public string $state, public array $evidence, public ?Manifest $manifest = null, public ?array $why = null, public array $byFile = []) {}
}
