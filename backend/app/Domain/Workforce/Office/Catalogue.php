<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

use App\Domain\Workforce\Staff\TemplateCatalogue;

/**
 * What an office can be put together from: the furniture, the sets of rooms and the measures of a house. The same
 * files the engine of the web reads (`resources/office`), so that what is planned here is what is drawn there.
 */
final class Catalogue
{
    public const ROOM_KINDS = ['open', 'executive', 'meeting', 'board', 'reception', 'lounge', 'shared', 'audit', 'corridor'];

    /** From the weakest: where two rooms meet, the stronger stands. */
    public const WALL_KINDS = ['open', 'half', 'glass', 'solid'];

    public const SIDES = ['n', 'e', 's', 'w'];

    public const FINISHES = ['oak', 'walnut', 'stone', 'carpet_navy', 'carpet_sand', 'carpet_grey'];

    public const TINTS = ['navy', 'teal', 'sand', 'stone', 'walnut', 'green'];

    /** What tells the building of one office from that of another. */
    public const CHARACTER = ['stone' => ['warm', 'grey', 'white'], 'wood' => ['walnut', 'oak'], 'accent' => ['brass', 'teal', 'navy']];

    /** @var array<string, array<string, mixed>> */
    private static array $files = [];

    /** @var array<string, array<string, mixed>> */
    private static array $sets = [];

    /** @return array<string, array<string, mixed>> */
    public static function furniture(): array
    {
        return self::$files['furniture'] ??= array_diff_key(self::file('furniture'), ['_' => 0]);
    }

    /** @return array<string, mixed> */
    public static function house(): array
    {
        return self::rooms()['house'];
    }

    /** @return array<string, array{tall: string, hang: string, table: string, tint: string}> */
    public static function trades(): array
    {
        return self::rooms()['trades'];
    }

    /** @return list<string> */
    public static function setNames(): array
    {
        return array_keys(self::rooms()['sets']);
    }

    /** @return array<string, mixed> a set as it is, also where it is like another */
    public static function set(string $name): array
    {
        if (! isset(self::$sets[$name])) {
            $own = self::rooms()['sets'][$name];
            self::$sets[$name] = isset($own['like']) ? $own + self::rooms()['sets'][$own['like']] : $own;
        }

        return self::$sets[$name];
    }

    /** The smallest set of a family with so many desks, or its largest. */
    public static function setFor(string $family, int $people): string
    {
        $largest = null;

        foreach (self::family($family) as $name => $desks) {
            if ($desks >= $people) {
                return $name;
            }

            $largest = $name;
        }

        return (string) $largest;
    }

    /** @return array<string, int> the sets of a family by how many desks they have */
    public static function family(string $family): array
    {
        $sets = [];

        foreach (self::setNames() as $name) {
            if (preg_match('/^'.$family.'_\d+$/', $name) === 1) {
                $sets[$name] = (int) self::set($name)['for'];
            }
        }

        asort($sets);

        return $sets;
    }

    /** What a department is furnished for, by its key; one of an own name is furnished as that it stands under. */
    public static function tradeOf(string $key): string
    {
        return isset(TemplateCatalogue::DEPARTMENTS[$key], self::trades()[$key]) ? $key : 'people';
    }

    /** @return array<string, mixed> */
    public static function rooms(): array
    {
        return self::$files['roomsets'] ??= self::file('roomsets');
    }

    /** @return array<string, mixed> */
    public static function cast(): array
    {
        return self::$files['cast'] ??= self::file('cast');
    }

    /** @return array<string, mixed> */
    private static function file(string $name): array
    {
        return json_decode((string) file_get_contents(resource_path("office/{$name}.json")), true, flags: JSON_THROW_ON_ERROR);
    }
}
