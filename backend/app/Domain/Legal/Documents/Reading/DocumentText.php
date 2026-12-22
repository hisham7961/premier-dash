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

    /** @param  list<string>  $flags  what the pipeline's scan of the words found */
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
    ) {}

    public function hasWords(): bool
    {
        return $this->state === self::EXTRACTED && ($this->text ?? '') !== '';
    }
}
