<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

use InvalidArgumentException;

/**
 * One thing where it is told: what it is, whose number it carries and the number. `source:12` is a source of the
 * connections, `odoo:3` an account of the mirror. A number means nothing without its origin.
 */
final readonly class Reference
{
    /** @param  string  $kind  a dataset for a fact, otherwise a kind of thing */
    public function __construct(public string $kind, public string $origin, public string $key)
    {
        if (preg_match('/^(source|odoo):[1-9]\d*$/', $origin) !== 1 || $key === '') {
            throw new InvalidArgumentException('A reference names its origin and its key.');
        }
    }

    public static function toSource(int $source, string $dataset, string $key): self
    {
        return new self($dataset, 'source:'.$source, $key);
    }

    /** The source it stands in, or null for one of the mirror. */
    public function source(): ?int
    {
        return str_starts_with($this->origin, 'source:') ? (int) substr($this->origin, 7) : null;
    }
}
