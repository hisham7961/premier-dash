<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Recognition;

/**
 * What text recognition read, page by page, and how sure it was of each page.
 *
 * Words out of a picture are a guess, and an engine says how good a guess. That number stays with the
 * page wherever its words go, so that whoever relies on them knows which page to compare.
 */
final readonly class RecognisedPages
{
    /**
     * In a hundred. Below this a page is named to whoever reads what came out of it: on the pages
     * this was tried on, at least one word in six was then wrong or missing.
     */
    public const FAINT = 80;

    /**
     * @param  array<int, RecognisedPage>  $pages  by the number of the page, counted from 1
     * @param  int  $left  how many more were to be looked at and were not
     */
    public function __construct(public array $pages, public int $left = 0) {}

    /**
     * @param  list<string>  $texts  of every page, from an engine that says nothing of how sure it was
     * @param  list<int>|null  $only  the pages wanted of them
     */
    public static function ofTexts(array $texts, ?array $only = null): self
    {
        $pages = [];

        foreach ($texts as $i => $text) {
            if ($only === null || in_array($i + 1, $only, true)) {
                $pages[$i + 1] = new RecognisedPage($text);
            }
        }

        return new self($pages);
    }

    /** Whether any page gave a word. */
    public function saySomething(): bool
    {
        return array_filter($this->pages, static fn (RecognisedPage $page): bool => $page->saysSomething()) !== [];
    }

    /**
     * What is kept beside the words, without the words.
     *
     * @return list<array{page: int, words: bool, confidence: int|null, left_out: int, finished: bool, arabic_digits: bool}>
     */
    public function kept(): array
    {
        $kept = [];

        foreach ($this->pages as $number => $page) {
            $kept[] = [
                'page' => $number,
                'words' => $page->saysSomething(),
                'confidence' => $page->confidence,
                'left_out' => $page->leftOut,
                'finished' => $page->finished,
                'arabic_digits' => $page->arabicDigits,
            ];
        }

        return $kept;
    }
}
