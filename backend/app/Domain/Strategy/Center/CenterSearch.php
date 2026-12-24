<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Center;

use App\Domain\Strategy\Contracts\Found;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * One search over the records of the center, for one company: every part looks through its own and answers
 * only what this reader may open.
 *
 * A part names each kind of record it finds in its own sentences, `strategy_<part>.found.<kind>`, in the plural.
 */
final readonly class CenterSearch
{
    /**
     * @param  iterable<IsFoundBySearch>  $parts
     * @param  list<string>  $names  of every part of the center, in whose sentences a kind of record has its name
     */
    public function __construct(private iterable $parts, private array $names) {}

    /** @return list<array{type: string, label: string, label_ar: string, total: int, results: list<array<string, mixed>>}> */
    public function find(LegalEntity $company, User $reader, string $words, int $ofEach): array
    {
        $kinds = [];

        foreach ($this->parts as $part) {
            foreach ($part->find($company, $reader, $words, $ofEach) as $found) {
                $kinds[$found->kind][$found->id] ??= self::told($found);
            }
        }

        return array_map(fn (string $kind, array $rows): array => [
            'type' => $kind,
            'label' => $this->nameOf($kind, 'en'),
            'label_ar' => $this->nameOf($kind, 'ar'),
            'total' => count($rows),
            'results' => array_slice(array_values($rows), 0, $ofEach),
        ], array_keys($kinds), $kinds);
    }

    /** @return array<string, mixed> */
    private static function told(Found $found): array
    {
        return ['id' => $found->id, 'title' => $found->title, 'to' => $found->link, 'subtitle' => $found->about?->in(app()->getLocale())];
    }

    /** @return array{key: string, text: string, text_ar: string} what records of this kind are called */
    public function called(string $kind): array
    {
        return ['key' => $kind, 'text' => $this->nameOf($kind, 'en'), 'text_ar' => $this->nameOf($kind, 'ar')];
    }

    private function nameOf(string $kind, string $language): string
    {
        foreach ($this->names as $part) {
            $key = 'strategy_'.strtolower($part).'.found.'.$kind;

            if (trans()->has($key, $language, false)) {
                return (string) trans($key, [], $language);
            }
        }

        return (string) trans('strategy_web.found', [], $language);
    }
}
