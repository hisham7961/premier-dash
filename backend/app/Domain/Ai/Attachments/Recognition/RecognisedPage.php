<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Recognition;

use App\Domain\Legal\Documents\Reading\DocumentText;

/** One page as text recognition read it. */
final readonly class RecognisedPage
{
    /** What stands where a figure was seen and not read with enough certainty to be given. */
    public const LEFT_OUT = DocumentText::LEFT_OUT;

    /**
     * @param  int|null  $confidence  in a hundred, over all words of the page. Null where the engine does not say
     * @param  int  $leftOut  how many figures were left out
     * @param  bool  $finished  false where the page could not be got through, which is not an empty page
     * @param  bool  $arabicDigits  whether figures stand on it in the digits ٠ to ٩, which are never given
     */
    public function __construct(
        public string $text,
        public ?int $confidence = null,
        public int $leftOut = 0,
        public bool $finished = true,
        public bool $arabicDigits = false,
    ) {}

    public function saysSomething(): bool
    {
        return trim($this->text) !== '';
    }
}
