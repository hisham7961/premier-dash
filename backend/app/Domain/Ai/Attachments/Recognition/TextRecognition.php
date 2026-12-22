<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Recognition;

/**
 * Something that can read the words in a picture of a page.
 *
 * A photograph of a letter and a scanned PDF both end here. The application ships
 * {@see NoTextRecognition}; an engine installed later is bound in a provider, and the readers do
 * not change.
 */
interface TextRecognition
{
    /** Whether an engine is connected at all. False is not a failure to read: nothing tried. */
    public function available(): bool;

    /** The engine's name, for the record of who read what. */
    public function engine(): string;

    public function version(): ?string;

    /**
     * The text of each page in order, or an empty list where the engine found none.
     *
     * @param  string  $path  an absolute path to the picture or the PDF
     * @return list<string>
     */
    public function pages(string $path, string $extension): array;
}
