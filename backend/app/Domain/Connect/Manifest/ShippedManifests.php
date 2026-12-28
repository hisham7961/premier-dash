<?php

declare(strict_types=1);

namespace App\Domain\Connect\Manifest;

use App\Domain\Connect\Contracts\GivesManifests;
use App\Models\ConnectAccount;

/**
 * The manifests that come with the platform, one file for each provider: `shopify.php` is the version in force, and
 * `shopify.v3.php` an older one that accounts may still run on.
 */
final readonly class ShippedManifests implements GivesManifests
{
    /** What is only known of a provider, and no manifest. */
    public const CATALOGUE = 'catalogue';

    /** Files of this folder that are no connector: the catalogue, and what `Connect\Files` knows of files. */
    public const NO_CONNECTOR = [self::CATALOGUE, 'files', 'headings', 'words'];

    public function __construct(public string $folder) {}

    public function origin(): string
    {
        return ConnectAccount::SHIPPED;
    }

    public function all(?int $company = null): array
    {
        $all = [];

        foreach (glob($this->folder.'/*.php') ?: [] as $file) {
            $name = basename($file, '.php');

            if (! in_array($name, self::NO_CONNECTOR, true) && preg_match('/^[a-z][a-z0-9_]+$/D', $name) === 1) {
                $all[] = self::told($file);
            }
        }

        return $all;
    }

    public function find(string $provider, ?int $version, int $company): ?array
    {
        if (preg_match('/^[a-z][a-z0-9_]{1,62}$/D', $provider) !== 1 || in_array($provider, self::NO_CONNECTOR, true)) {
            return null;
        }

        foreach (["{$this->folder}/{$provider}.php", ...($version === null ? [] : ["{$this->folder}/{$provider}.v{$version}.php"])] as $file) {
            $told = is_file($file) ? self::told($file) : null;

            if (is_array($told) && ($version === null || ($told['version'] ?? null) === $version)) {
                return $told;
            }
        }

        return null;
    }

    /** Read apart, because what a manifest calls its own words would otherwise be written over those of whoever reads it. */
    private static function told(string $file): mixed
    {
        return (static fn (): mixed => require func_get_arg(0))($file);
    }
}
