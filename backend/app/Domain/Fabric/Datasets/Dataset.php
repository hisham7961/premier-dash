<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Datasets;

/** One kind of thing a source can tell: its fields, the one that says when, what belongs to it and who may read it. */
final readonly class Dataset
{
    /**
     * @param  array<string, Field>  $fields
     * @param  array<string, Dataset>  $children  rows that go in, change and leave with it
     */
    private function __construct(public string $key, public string $permission, public string $moment, public array $fields, public array $children) {}

    /**
     * @param  array<string, string>  $fields  as `Field::read` takes them
     * @param  array<string, array<string, string>>  $children
     */
    public static function of(string $key, string $permission, string $moment, array $fields, array $children = []): self
    {
        $read = static fn (array $told): array => array_combine(array_keys($told), array_map(Field::read(...), array_keys($told), array_values($told)));
        $below = [];

        foreach ($children as $name => $theirs) {
            $below[$name] = new self($name, $permission, $moment, $read($theirs), []);
        }

        return new self($key, $permission, $moment, $read($fields), $below);
    }

    public function table(): string
    {
        return 'fabric_'.$this->key;
    }

    /** @return list<string> */
    public function required(): array
    {
        return array_keys(array_filter($this->fields, static fn (Field $field): bool => $field->isRequired));
    }
}
