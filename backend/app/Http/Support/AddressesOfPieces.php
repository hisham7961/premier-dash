<?php

declare(strict_types=1);

namespace App\Http\Support;

use Illuminate\Routing\RouteRegistrar;

/** The addresses of a center whose pieces have one file each, which gives back functions by the door they stand behind. */
final class AddressesOfPieces
{
    /**
     * @param  string  $folder  with the files of the pieces
     * @param  array<string, RouteRegistrar>  $doors
     */
    public static function behind(string $folder, array $doors): void
    {
        $pieces = array_map(static fn (string $file): array => require $file, glob($folder.'/*.php') ?: []);

        foreach ($doors as $door => $group) {
            $group->group(static function () use ($pieces, $door): void {
                foreach (array_column($pieces, $door) as $addresses) {
                    $addresses();
                }
            });
        }
    }
}
