<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Legal\Tower\References;
use App\Models\User;

/**
 * What an amount of the control tower is made of, with every record it names called by its name and led to.
 *
 * The tower gives them by number. What a record may be called to this reader and where it is read is said
 * in one place for the whole platform, and that is asked once for each kind.
 */
final readonly class AmountInWords
{
    /** What each kind of reference is named as. Evidence has a name where it is a paper on file. */
    private const NAMED_AS = [
        References::JURISDICTIONS => 'jurisdiction',
        References::OBLIGATIONS => 'duty',
        References::EVIDENCE => 'document',
        References::RULE_VERSIONS => 'rule_version',
    ];

    public function __construct(private RecordNames $names) {}

    /**
     * @param  array<string, mixed>  $made  as `ControlTower::behind()` gives it
     * @return array<string, mixed> the same, with `about` and each block of references holding `rows`
     */
    public function of(array $made, User $reader): array
    {
        $asked = [];

        foreach ($made['parts'] as $part) {
            foreach ([...$part['about'], ...self::numbersIn($part['references'])] as $kind => $ids) {
                $asked[$kind] = [...$asked[$kind] ?? [], ...$ids];
            }
        }

        $named = [];

        foreach ($asked as $kind => $ids) {
            $named[$kind] = $this->names->of($kind, $ids, $reader);
        }

        return ['parts' => array_map(static function (array $part) use ($named): array {
            $about = [];

            foreach ($part['about'] as $kind => $ids) {
                array_push($about, ...self::rows($kind, $ids, $named));
            }

            foreach (self::numbersIn($part['references']) as $kind => $ids) {
                $which = array_search($kind, self::NAMED_AS, true);
                $part['references'][$which]['rows'] = self::rows($kind, $ids, $named);
                unset($part['references'][$which]['papers']);
            }

            return ['about' => $about] + $part;
        }, $made['parts'])] + $made;
    }

    /**
     * @param  array<string, array<string, mixed>>  $references
     * @return array<string, list<int>> by the kind of record they are named as
     */
    private static function numbersIn(array $references): array
    {
        $numbers = [];

        foreach (self::NAMED_AS as $which => $kind) {
            $numbers[$kind] = $references[$which][$which === References::EVIDENCE ? 'papers' : 'ids'] ?? [];
        }

        return array_filter($numbers);
    }

    /**
     * Those this reader may open. One whose name is kept from them is there, without it.
     *
     * @param  list<int>  $ids
     * @param  array<string, array<int, array{title: ?string, title_ar: ?string, to: ?string}>>  $named
     * @return list<array{kind: string, id: int, title: ?string, title_ar: ?string, to: ?string}>
     */
    private static function rows(string $kind, array $ids, array $named): array
    {
        return array_values(array_map(
            static fn (int $id): array => ['kind' => $kind, 'id' => $id, ...$named[$kind][$id]],
            array_filter($ids, static fn (int $id): bool => isset($named[$kind][$id])),
        ));
    }
}
