<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Support\CanonicalJson;

/**
 * What a filing says, line by line, from the books, the record and the answers as they are now.
 */
final readonly class FilingContent
{
    /**
     * @param  string  $kind  one of `LegalFilingArtifact::STATEMENT` and `FORM`
     * @param  list<FilingLine>  $lines
     * @param  list<int>  $ruleVersionIds
     * @param  array<string, mixed>|null  $draft  the tax statement, where that is what this is
     * @param  list<FilingLine>  $asks  what a person has to answer before it is handed on, and no document prints
     */
    public function __construct(
        public string $kind,
        public array $lines,
        public ?string $currency,
        public array $ruleVersionIds,
        public ?string $definitionDigest = null,
        public ?array $draft = null,
        public array $asks = [],
    ) {}

    /** @return list<FilingLine> what it says and what is asked beside it */
    public function all(): array
    {
        return [...$this->lines, ...$this->asks];
    }

    /** @return list<FilingLine> */
    public function in(string $state): array
    {
        return array_values(array_filter($this->lines, static fn (FilingLine $line): bool => $line->state === $state));
    }

    /** @return list<FilingLine> */
    public function holding(): array
    {
        return array_values(array_filter($this->all(), static fn (FilingLine $line): bool => $line->holds()));
    }

    /** @return list<string> the figures it names */
    public function figures(): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn (FilingLine $line): ?string => $line->source === FormField::FIGURE ? $line->from : null,
            $this->lines,
        ))));
    }

    /**
     * Of every value and what it came from.
     *
     * The rule versions are in it: the same amount under another version of the law is another
     * filing. How a line is worded is not.
     */
    public function digest(): string
    {
        return CanonicalJson::digest([
            'kind' => $this->kind,
            'definition' => $this->definitionDigest,
            'currency' => $this->currency,
            'rules' => array_map(strval(...), $this->ruleVersionIds),
            'lines' => array_map(static fn (FilingLine $line): array => [
                $line->key, $line->state, $line->from, $line->value, $line->currency,
            ], $this->all()),
        ]);
    }
}
