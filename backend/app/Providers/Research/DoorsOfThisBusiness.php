<?php

declare(strict_types=1);

namespace App\Providers\Research;

use App\Domain\Research\Rules\OwnSystems;
use App\Models\OdooConnection;

/**
 * This application, and the way into each Odoo it is joined to.
 *
 * An Odoo can stand under the same name as the shop of the business, whose pages are public and worth
 * reading. So only the parts of it are closed where somebody signs in or a program asks for records.
 */
final class DoorsOfThisBusiness implements OwnSystems
{
    private const OF_ODOO = ['/web', '/odoo', '/jsonrpc', '/xmlrpc', '/json', '/my'];

    public function doors(): array
    {
        $doors = [];

        foreach (OdooConnection::query()->pluck('base_url')->all() as $address) {
            $doors[self::hostOf($address)] = self::OF_ODOO;
        }

        $doors[self::hostOf(config('app.url'))] = ['/'];
        unset($doors['']);

        return $doors;
    }

    private static function hostOf(mixed $address): string
    {
        return mb_strtolower((string) parse_url((string) $address, PHP_URL_HOST));
    }
}
