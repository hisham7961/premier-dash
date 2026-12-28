<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files\Kinds;

use App\Domain\Connect\Files\Sentences;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Datasets\Field;

/** An empty table of one kind to fill in: the names of its columns in the language of whoever asks, and one invented line. */
final class Template
{
    /** @return list<list<string>> the names of the columns, then a line that shows how each is written */
    public static function of(Kind $kind, string $language): array
    {
        [$names, $example] = [[], []];

        if ($kind->number !== null) {
            $names[] = $kind->number === 'line' ? (string) __('enterprise_files.whole.line', locale: $language) : (string) __('enterprise_files.whole.number', locale: $language);
            $example[] = 'ABC-1';
        }

        foreach ($kind->columns as $field => $shows) {
            $names[] = Sentences::field($field, $language);
            $example[] = $shows;
        }

        foreach ($kind->children as $child) {
            foreach ($child['columns'] as $field => [$called, $shows]) {
                // Prepared tables say themselves how a column is called; the first Arabic name follows the English ones.
                $name = $kind->isPrepared ? self::called($called, $language) : Sentences::field($child['dataset'].'.'.$field, $language);

                if (! in_array($name, $names, true)) {
                    [$names[], $example[]] = [$name, $shows];
                }
            }
        }

        return [$names, $example];
    }

    /**
     * What each field of a kind is, for whoever says which column holds it.
     *
     * @return list<array<string, mixed>>
     */
    public static function fields(Kind $kind): array
    {
        $dataset = Datasets::get($kind->dataset);
        $told = [];

        foreach ([['', $dataset], ...array_map(static fn (string $name): array => [$name.'.', $dataset->children[$name]], array_keys($dataset->children))] as [$before, $one]) {
            foreach ($one->fields as $key => $field) {
                if ($field->type === 'map') {
                    continue;
                }

                $told[] = [
                    'key' => $before.$key, ...Sentences::named($before.$key), 'type' => $field->type, 'is_required' => $field->isRequired && $field->type !== 'currency',
                    'words' => self::words($field),
                ];
            }
        }

        return $told;
    }

    /**
     * The words a field knows, each in both languages.
     *
     * @return list<array{key: string, name: string, name_ar: string}>
     */
    public static function words(Field $field): array
    {
        return array_map(static fn (string $word): array => ['key' => $word, 'name' => (string) __("enterprise_facts.words.{$word}", locale: 'en'), 'name_ar' => (string) __("enterprise_facts.words.{$word}", locale: 'ar')], $field->words);
    }

    /**
     * What a line of a kind can bring besides itself, each with what is the same for all of its kind.
     *
     * @return list<array<string, mixed>>
     */
    public static function parts(Kind $kind): array
    {
        return array_map(static function (array $child): array {
            $word = $child['fixed']['kind'] ?? null;
            $named = static fn (string $language): string => __("enterprise_facts.datasets.{$child['dataset']}", locale: $language).($word === null ? '' : ': '.__("enterprise_facts.words.{$word}", locale: $language));

            return ['dataset' => $child['dataset'], 'fixed' => (object) $child['fixed'], 'name' => $named('en'), 'name_ar' => $named('ar')];
        }, $kind->children);
    }

    /** @param  list<string>  $names */
    private static function called(array $names, string $language): string
    {
        $isArabic = static fn (string $name): bool => preg_match('/\p{Arabic}/u', $name) === 1;

        return (string) (array_find($names, static fn (string $name): bool => $isArabic($name) === ($language === 'ar')) ?? $names[0]);
    }
}
