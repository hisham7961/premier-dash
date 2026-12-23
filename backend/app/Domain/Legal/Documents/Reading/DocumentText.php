<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Reading;

/**
 * One reading of one file, as the upload pipeline hands it over.
 *
 * A plain carrier, so that this module can keep readings without knowing anything about how files
 * are read. The job and the controller that sit between the two modules fill it in.
 */
final readonly class DocumentText
{
    /** The state a reading ends in when words came out. The pipeline's own word for it. */
    public const EXTRACTED = 'extracted';

    /**
     * What stands where a figure was seen in a picture and could not be read. A label that speaks of it
     * speaks of nothing known, and never of the next figure on the line.
     */
    public const LEFT_OUT = '[?]';

    /**
     * @param  list<string>  $flags  what the pipeline's scan of the words found
     * @param  array<string, mixed>|null  $recognition  which pages are pictures and how sure each was read. Null where none is
     */
    public function __construct(
        public string $state,
        public string $sourceSha256,
        public ?string $text = null,
        public ?string $failure = null,
        public ?string $reader = null,
        public ?string $readerVersion = null,
        public ?string $recogniser = null,
        public ?string $recogniserVersion = null,
        public ?int $pages = null,
        public bool $paged = false,
        public bool $truncated = false,
        public array $flags = [],
        public ?array $recognition = null,
    ) {}

    public function hasWords(): bool
    {
        return $this->state === self::EXTRACTED && ($this->text ?? '') !== '';
    }

    /**
     * How sure anything read off a page can be at most, where its words were recognised from a picture.
     *
     * Null for a page with words of its own. An engine that does not say how sure it was leaves a value
     * no surer than one whose label says little.
     */
    public function ceilingOn(?int $page): ?string
    {
        foreach ($this->recognition['pages'] ?? [] as $seen) {
            if ($seen['page'] === $page && $seen['words']) {
                return $seen['confidence'] === null ? ProposedValue::LIKELY : bcdiv((string) $seen['confidence'], '100', 4);
            }
        }

        return $this->recogniser !== null && $this->recognition === null ? ProposedValue::LIKELY : null;
    }
}
