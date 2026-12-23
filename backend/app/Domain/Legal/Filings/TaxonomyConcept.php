<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Models\LegalTaxonomyMapping;

/** One thing a taxonomy has a name for, as its schema declares it. */
final readonly class TaxonomyConcept
{
    public const MONETARY = 'monetary';

    public const NUMERIC = 'numeric';

    public const DATE = 'date';

    public const TEXT = 'text';

    public function __construct(
        public string $namespace,
        public string $name,
        public string $id,
        // One of the four above: which kind of value it takes.
        public string $holds,
        // instant or duration
        public string $periodType,
        // A heading, which nothing can be reported under.
        public bool $abstract,
    ) {}

    public static function key(string $namespace, string $name): string
    {
        return $namespace.'#'.$name;
    }

    /** @return array{namespace: string, name: string} the two halves of a key, which a namespace may itself hold a # in */
    public static function named(string $key): array
    {
        $at = (int) strrpos($key, '#');

        return ['namespace' => substr($key, 0, $at), 'name' => substr($key, $at + 1)];
    }

    /** The unit a value of this kind is stated in. */
    public function unit(): string
    {
        return match ($this->holds) {
            self::MONETARY => LegalTaxonomyMapping::CURRENCY,
            self::NUMERIC => LegalTaxonomyMapping::PURE,
            default => LegalTaxonomyMapping::NONE,
        };
    }
}
