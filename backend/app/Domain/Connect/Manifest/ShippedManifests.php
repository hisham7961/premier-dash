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

            if ($name !== self::CATALOGUE && preg_match('/^[a-z][a-z0-9_]+$/D', $name) === 1) {
                $all[] = require $file;
            }
        }

        return $all;
    }

    public function find(string $provider, ?int $version, int $company): ?array
    {
        if (preg_match('/^[a-z][a-z0-9_]{1,62}$/D', $provider) !== 1 || $provider === self::CATALOGUE) {
            return null;
        }

        foreach (["{$this->folder}/{$provider}.php", ...($version === null ? [] : ["{$this->folder}/{$provider}.v{$version}.php"])] as $file) {
            $told = is_file($file) ? require $file : null;

            if (is_array($told) && ($version === null || ($told['version'] ?? null) === $version)) {
                return $told;
            }
        }

        return null;
    }
}
