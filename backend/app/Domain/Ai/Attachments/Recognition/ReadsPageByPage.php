<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Recognition;

/**
 * An engine that takes seconds over every page and says how sure it was of each.
 *
 * Nobody waits for one in front of a screen: a file whose pages are pictures is taken in at once and
 * read in the background. An engine without this is asked while the file is being uploaded.
 */
interface ReadsPageByPage extends TextRecognition
{
    /**
     * @param  list<int>|null  $only  the pages to look at, counted from 1, or null for every page
     *
     * @throws RecognitionFailed where not one page was got through
     */
    public function recognise(string $path, string $extension, ?array $only = null): RecognisedPages;
}
