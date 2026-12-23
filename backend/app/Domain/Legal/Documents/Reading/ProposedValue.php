<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Reading;

/**
 * A value read off a document, with the passage it was read from. Not a fact until somebody says so.
 */
final readonly class ProposedValue
{
    /**
     * How sure the pattern is, in three steps and not on a scale.
     *
     * These are not probabilities and nothing measured them. `CLEAR` is a labelled value written one
     * way, `LIKELY` a value whose label says less, `UNSURE` a date that reads two ways. They order a
     * review queue, and the screens show them in words. A value from a page that was recognised from a
     * picture is never surer than that page.
     */
    public const CLEAR = '0.9000';

    public const LIKELY = '0.6000';

    public const UNSURE = '0.3000';

    /** @param  array<string, string|int>  $value */
    public function __construct(
        public string $key,
        public array $value,
        public Passage $passage,
        public string $confidence,
    ) {}

    /** @param  string|null  $ceiling  null where nothing holds it down */
    public function noSurerThan(?string $ceiling): self
    {
        return $ceiling === null || bccomp($this->confidence, $ceiling, 4) <= 0
            ? $this
            : new self($this->key, $this->value, $this->passage, $ceiling);
    }

    /** The same value read twice is one proposal. */
    public function identity(): string
    {
        return self::identityOf($this->key, $this->value);
    }

    /** @param  array<string, mixed>  $value */
    public static function identityOf(string $key, array $value): string
    {
        ksort($value);

        return hash('sha256', $key.json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}
