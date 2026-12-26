<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Datasets;

use InvalidArgumentException;

/**
 * One field of a dataset. `person` is taken in as a digest made for the company and as nothing else; `private` is
 * text of a bank that is read with a right of its own and never handed to a model.
 */
final readonly class Field
{
    public const TYPES = ['text', 'code', 'key', 'country', 'currency', 'money', 'rate', 'quantity', 'decimal', 'integer', 'flag', 'moment', 'day', 'one_of', 'person', 'private', 'list', 'map'];

    /** @param  list<string>  $words  what a `one_of` may be */
    private function __construct(public string $key, public string $type, public bool $isRequired, public array $words) {}

    /** `money!` is an amount that has to be there, `one_of:a,b` one of these words. */
    public static function read(string $key, string $told): self
    {
        [$type, $words] = [...explode(':', $told, 2), ''];
        $isRequired = str_ends_with($type, '!');
        $type = rtrim($type, '!');

        if (! in_array($type, self::TYPES, true) || ($type === 'one_of') === ($words === '')) {
            throw new InvalidArgumentException("The field {$key} is told as {$told}.");
        }

        return new self($key, $type, $isRequired, $words === '' ? [] : explode(',', $words));
    }

    public function isAboutAPerson(): bool
    {
        return $this->type === 'person';
    }
}
