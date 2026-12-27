<?php

declare(strict_types=1);

namespace App\Domain\Connect\Files\Kinds;

use App\Domain\Connect\Files\Shapes\Shape;
use App\Domain\Fabric\Datasets\Dataset;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Datasets\Field;
use App\Domain\Support\Tables\TableFile;

/** The kinds of table there are: those prepared for what many bring, and one for each dataset, so that nothing waits for a preparation. */
final class Kinds
{
    /** What a table of one kind of thing is told from, in an example that is invented. */
    private const EXAMPLES = ['money' => '125.50', 'day' => '2027-01-31', 'moment' => '2027-01-31 14:30', 'currency' => 'KWD', 'country' => 'KW', 'quantity' => '3', 'integer' => '3', 'decimal' => '1.5', 'rate' => '0.05', 'flag' => 'yes', 'person' => 'customer-77', 'list' => 'one, two'];

    /** @var array<string, Kind>|null */
    private static ?array $all = null;

    /** @var array<string, list<string>>|null */
    private static ?array $names = null;

    /** @var array<string, array<string, array<string, string>>>|null */
    private static ?array $words = null;

    /** @return array<string, Kind> */
    public static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }

        $all = [];

        foreach (require resource_path('connect/files.php') as $key => $told) {
            $children = array_map(static fn (array $one): array => ['dataset' => $one['dataset'], 'fixed' => $one['fixed'] ?? [], 'about' => $one['about'] ?? [], 'columns' => $one['columns']], $told['children'] ?? []);
            $all[$key] = new Kind($key, $told['dataset'], $told['source'], $told['key'] ?? null, $told['asks'] ?? [], $told['fixed'] ?? [], $told['columns'], $told['needs'], $children, $told['sums'] ?? [], true);
        }

        foreach (Datasets::all() as $key => $dataset) {
            $all[$key] = self::plain($dataset);
        }

        return self::$all = $all;
    }

    public static function find(?string $key): ?Kind
    {
        return $key === null ? null : self::all()[$key] ?? null;
    }

    /** @return list<string> what a column for a field may be called, as names are compared */
    public static function names(string $field): array
    {
        if (self::$names === null) {
            self::$names = [];

            foreach (require resource_path('connect/headings.php') as $of => $names) {
                self::$names[$of] = array_map(TableFile::plain(...), $names);
            }
        }

        $own = [str_replace('_', ' ', $field), $field];

        foreach (['en', 'ar'] as $language) {
            $label = __("enterprise_facts.fields.{$field}", locale: $language);
            is_string($label) && ! str_starts_with($label, 'enterprise_facts.') && $own[] = $label;
        }

        return array_values(array_unique([...array_map(TableFile::plain(...), $own), ...self::$names[$field] ?? []]));
    }

    /** @return array<string, string> how others say the words of a field, as words are compared => ours */
    public static function wordsOf(string $dataset, string $field): array
    {
        self::$words ??= array_map(static fn (array $fields): array => array_map(static function (array $ours): array {
            $all = [];

            foreach ($ours as $word => $theirs) {
                $all += array_fill_keys(array_map(TableFile::plain(...), $theirs), $word);
            }

            return $all;
        }, $fields), require resource_path('connect/words.php'));

        return self::$words[$dataset][$field] ?? [];
    }

    /** @return list<string> what a template calls the number of a line, or of the whole a line belongs to */
    public static function numbers(bool $isOfALine): array
    {
        return self::said('enterprise_files.whole.'.($isOfALine ? 'line' : 'number'));
    }

    /** @return list<string> words of ours in both languages, joined as a template joins them */
    private static function said(string ...$keys): array
    {
        return array_map(static fn (string $language): string => TableFile::plain(implode(': ', array_map(static fn (string $key): string => (string) __($key, locale: $language), $keys))), ['en', 'ar']);
    }

    private static function plain(Dataset $dataset): Kind
    {
        $columns = static fn (Dataset $one): array => array_map(self::example(...), array_filter($one->fields, static fn (Field $field): bool => $field->type !== 'map'));
        $children = [];

        foreach ($dataset->children as $name => $child) {
            $its = $columns($child);
            $children[] = ['dataset' => $name, 'fixed' => [], 'columns' => array_combine(array_keys($its), array_map(static fn (string $field, string $example): array => [[...self::said('enterprise_facts.datasets.'.$name, 'enterprise_facts.fields.'.$field), ...self::names($field)], $example], array_keys($its), $its))];
        }

        $number = $children === [] && isset(Shape::NATURAL[$dataset->key]) ? null : ($children === [] ? 'line' : 'number');

        return new Kind($dataset->key, $dataset->key, 'table', $number, [], [], $columns($dataset), $dataset->required(), $children, [], false);
    }

    private static function example(Field $field): string
    {
        return match (true) {
            $field->type === 'one_of' => $field->words[0],
            isset(self::EXAMPLES[$field->type]) => self::EXAMPLES[$field->type],
            in_array($field->type, ['key', 'code'], true) => 'abc-1',
            default => 'Invented',
        };
    }
}
