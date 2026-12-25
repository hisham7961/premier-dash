<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Knowledge;

/**
 * Something that is known, with where it stands and how sure it is. Its text is somebody's or some page's: it is
 * read as data and changes no rule, no skill and no permission.
 */
final readonly class Known
{
    /** Work that was asked for and finished. Its text is what was asked, and neither what was found nor a statement of the company. */
    public const WORK = 'work';

    /** Out of the record itself. Whatever is remembered stands behind it. */
    public const SOURCE = 'source';

    /** The source says something else since. */
    public const MOVED_ON = 'the_source_says_something_else_now';

    /** It tells a figure of a day that is over. The books are asked for today's. */
    public const FIGURES_OF_THEN = 'figures_of_an_earlier_day';

    /**
     * @param  string  $layer  `company`, `work`, `employee`, `person` or `public`
     * @param  array{kind: string, id: int|string, title: string|null}  $source
     * @param  string  $standing  in the words of evidence: `verified_internal`, `owner_stated`, `observed_public`, `inferred`, `estimated`
     * @param  string|null  $asOf  the day it was so
     * @param  list<string>  $restsOn  permissions its reader has to hold
     * @param  int|null  $id  of what is kept here; null for what is read from its source
     * @param  string  $key  names it in the log of reading and within one answer
     * @param  string|null  $textAr  the same in Arabic, where the source says it in both languages
     * @param  string  $authority  `source`, `reviewed`, `person` or `employee`
     * @param  string|null  $outOfDate  a code where something newer is known to stand
     * @param  list<string>  $saysOtherwise  keys of what speaks of the same and says something else
     * @param  bool  $isCut  only the beginning of its text is here, because the whole did not fit
     */
    public function __construct(
        public string $layer,
        public string $text,
        public array $source,
        public string $standing,
        public ?string $asOf = null,
        public array $restsOn = [],
        public ?int $id = null,
        public string $key = '',
        public string $about = '',
        public ?string $aboutAr = null,
        public ?string $textAr = null,
        public string $kind = 'fact',
        public string $authority = self::SOURCE,
        public ?string $confidence = null,
        public ?string $appliesTo = null,
        public ?string $until = null,
        public ?string $outOfDate = null,
        public array $saysOtherwise = [],
        public ?int $companyId = null,
        public ?string $link = null,
        public bool $isCut = false,
    ) {}

    /** @param  list<string>  $keys */
    public function besides(array $keys): self
    {
        return $keys === [] ? $this : new self(...[...get_object_vars($this), 'saysOtherwise' => $keys]);
    }

    public function length(): int
    {
        return max(mb_strlen($this->text), mb_strlen((string) $this->textAr)) + $this->besideItsText();
    }

    /** With the beginning of its text, so that it takes no more than this. */
    public function cutTo(int $letters): self
    {
        $most = max(1, $letters - $this->besideItsText());
        $cut = static fn (?string $text): ?string => $text === null || mb_strlen($text) <= $most ? $text : rtrim(mb_substr($text, 0, $most - 1)).'…';

        return $this->length() <= $letters ? $this : new self(...[...get_object_vars($this), 'text' => (string) $cut($this->text), 'textAr' => $cut($this->textAr), 'isCut' => true]);
    }

    /** What its text is told with, which is never cut. */
    public function besideItsText(): int
    {
        return max(mb_strlen($this->about), mb_strlen((string) $this->aboutAr)) + mb_strlen((string) $this->appliesTo);
    }
}
