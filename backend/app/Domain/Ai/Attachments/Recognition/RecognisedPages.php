<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Recognition;

/**
 * What text recognition read, page by page, and how sure it was of each page.
 *
 * Words out of a picture are a guess, and an engine says how good a guess. That number stays with the
 * page wherever its words go, so that whoever relies on a figure knows which page to compare.
 */
final readonly class RecognisedPages
{
    /** In a hundred. Below this a page is named to whoever reads what came out of it. */
    public const FAINT = 70;

    /**
     * @param  list<string>  $texts  one for each page that was looked at, in order, empty where nothing was found
     * @param  list<int|null>  $confidence  in a hundred, beside each. Null where no word was found
     * @param  int  $left  how many pages at the end nobody looked at
     */
    public function __construct(
        public array $texts,
        public array $confidence,
        public int $left = 0,
    ) {}

    /** Whether any page gave a word. */
    public function saySomething(): bool
    {
        return trim(implode('', $this->texts)) !== '';
    }

    /**
     * The numbers as they are kept with a file, with the page each belongs to.
     *
     * @param  array<array-key, mixed>  $confidence
     * @return list<array{page: int, confidence: int|null}>
     */
    public static function named(array $confidence): array
    {
        $pages = [];

        foreach (array_values($confidence) as $i => $sure) {
            $pages[] = ['page' => $i + 1, 'confidence' => is_numeric($sure) ? (int) $sure : null];
        }

        return $pages;
    }

    /**
     * The pages to compare with the file before anything on them is relied on.
     *
     * @param  array<array-key, mixed>  $pages  as {@see self::named()} gives them
     * @return list<int>
     */
    public static function faint(array $pages): array
    {
        return array_values(array_map(
            static fn (array $one): int => (int) $one['page'],
            array_filter($pages, static fn (array $one): bool => $one['confidence'] !== null && $one['confidence'] < self::FAINT),
        ));
    }
}
