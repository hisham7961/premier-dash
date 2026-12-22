<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Records;

use App\Domain\Legal\Modules\Records\Kinds\BusinessKinds;
use App\Domain\Legal\Modules\Records\Kinds\PrivacyKinds;
use App\Domain\Legal\Modules\Records\Kinds\TechnologyKinds;

/**
 * Every kind of compliance record there is, declared once.
 *
 * In code rather than in a table, as the module registry beside it is: two installations of one
 * release must agree on what an insurance policy holds and which of its fields name a person.
 */
final class RecordKindRegistry
{
    /** @var array<string, RecordKind>|null Built once per process; the declaration is constant. */
    private static ?array $kinds = null;

    /** @return array<string, RecordKind> */
    public static function all(): array
    {
        if (self::$kinds !== null) {
            return self::$kinds;
        }

        $keyed = [];

        foreach ([...PrivacyKinds::all(), ...TechnologyKinds::all(), ...BusinessKinds::all()] as $kind) {
            $keyed[$kind->key] = $kind;
        }

        return self::$kinds = $keyed;
    }

    public static function get(string $key): ?RecordKind
    {
        return self::all()[$key] ?? null;
    }

    /** @return array<string, RecordKind> */
    public static function forModule(string $module): array
    {
        return array_filter(self::all(), static fn (RecordKind $kind): bool => $kind->module === $module);
    }

    /** @return array<string, RecordKind> The kinds whose entries belong under an entry of this one. */
    public static function under(string $parent): array
    {
        return array_filter(self::all(), static fn (RecordKind $kind): bool => $kind->parent === $parent);
    }

    /** @return list<string> The keys of the kinds whose entries somebody has to approve. */
    public static function decided(): array
    {
        return array_keys(array_filter(self::all(), static fn (RecordKind $kind): bool => $kind->decided));
    }

    /** @return list<string> The keys of the kinds that name people, for a list that must mask them. */
    public static function namingPeople(): array
    {
        return array_keys(array_filter(self::all(), static fn (RecordKind $kind): bool => $kind->namesPeople));
    }
}
