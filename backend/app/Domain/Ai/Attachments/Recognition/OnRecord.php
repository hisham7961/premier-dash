<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Recognition;

use App\Models\AiAttachment;
use App\Models\LegalDocumentExtraction;

/**
 * What is on record of the pages of a file that are pictures: who read them, how sure of each, and
 * which gave nothing.
 *
 * Asked by everything that speaks of a file, to a person or to a model, so that none of them counts
 * the pages its own way.
 */
final readonly class OnRecord
{
    /** @param  list<array{page: int, words: bool, confidence: int|null, left_out: int, finished: bool, arabic_digits?: bool}>  $pages */
    private function __construct(
        public ?string $engine,
        public ?string $version,
        /** Whether every page was read this way, and not only some in a file with text of its own. */
        public bool $whole,
        public array $pages,
        /** @var list<int> pages with hardly any text, or with something that could not be opened, that nothing looked at */
        public array $notLookedAt,
        /** Its words were recognised before anybody kept which pages they came from. */
        private bool $pagesUnknown = false,
    ) {}

    /** Of a file nobody has read, which says nothing of its pages. */
    public static function ofNothing(): self
    {
        return new self(null, null, true, [], []);
    }

    public static function of(AiAttachment $file): self
    {
        $summary = (array) ($file->summary ?? []);
        $said = (array) ($summary['recognition'] ?? []);
        $looked = ($said['available'] ?? false) === true;

        return new self(
            engine: $looked ? (string) $said['engine'] : null,
            version: $looked ? $said['version'] ?? null : null,
            whole: (bool) ($said['whole'] ?? true),
            pages: $looked ? array_values((array) ($said['pages'] ?? [])) : [],
            notLookedAt: $looked ? [] : array_values(array_map(intval(...), (array) ($summary[PicturesOfPages::BARE] ?? []))),
        );
    }

    /** One reading of a legal paper, which keeps the same account beside its words. */
    public static function ofReading(LegalDocumentExtraction $reading): self
    {
        $said = (array) ($reading->recognition ?? []);

        return new self(
            engine: $reading->recogniser,
            version: $reading->recogniser_version,
            whole: (bool) ($said['whole'] ?? true),
            pages: array_values((array) ($said['pages'] ?? [])),
            notLookedAt: array_values(array_map(intval(...), (array) ($said['not_looked_at'] ?? []))),
            pagesUnknown: $reading->recogniser !== null && $reading->recognition === null,
        );
    }

    /**
     * As a reading of a legal paper keeps it, or null where no page was a picture.
     *
     * @return array{whole: bool, pages: list<array{page: int, words: bool, confidence: int|null, left_out: int, finished: bool, arabic_digits?: bool}>, not_looked_at: list<int>}|null
     */
    public function kept(): ?array
    {
        return $this->pages === [] && $this->notLookedAt === []
            ? null
            : ['whole' => $this->whole, 'pages' => $this->pages, 'not_looked_at' => $this->notLookedAt];
    }

    /**
     * The same for a paper made from these words, in which that many pages of its own stand before them.
     *
     * @return array{whole: bool, pages: list<array{page: int, words: bool, confidence: int|null, left_out: int, finished: bool, arabic_digits?: bool}>, not_looked_at: list<int>}|null
     */
    public function keptBehind(int $pages): ?array
    {
        $kept = $this->kept();

        return $kept === null ? null : [
            'whole' => false,
            'pages' => array_map(static fn (array $page): array => [...$page, 'page' => $page['page'] + $pages], $kept['pages']),
            'not_looked_at' => array_map(static fn (int $page): int => $page + $pages, $kept['not_looked_at']),
        ];
    }

    /**
     * What a model has to be told of words that came out of a picture, and of pages that gave none.
     *
     * @return list<string>
     */
    public function toAModel(): array
    {
        $said = [];
        $some = $this->whole ? [] : $this->withWords();

        if ($this->gaveWords()) {
            $said[] = ($some === [] ? 'These words' : 'The words on '.PagesInWords::en($some)).' were recognised from a picture by '
                .$this->engine.' and some may be wrong or missing, figures and names above all. Say so when you quote one.';
        }

        if ($this->withFiguresLeftOut() !== []) {
            $said[] = 'Where '.RecognisedPage::LEFT_OUT.' stands, a figure is on the page and could not be read. Never guess it, and tell '
                .'the reader to look it up in the file itself.';
        }

        if (($arabic = $this->withArabicDigits()) !== []) {
            $said[] = 'Figures in the digits ٠ to ٩ were not read, and some on '.PagesInWords::en($arabic).' may be missing without a mark, so '
                .'do not say of any figure that the file does not give it.';
        }

        if (($faint = $this->faint()) !== []) {
            $said[] = 'Hard to read: '.PagesInWords::en($faint).'.';
        }

        if (($unread = $this->unread()) !== []) {
            $said[] = 'Not everything on '.PagesInWords::en($unread).' was read: it is a picture, or packed in a way that cannot be opened here. So do not say of anything that the file '
                .'does not mention it.';
        }

        return $said;
    }

    public function wasLookedAt(): bool
    {
        return $this->engine !== null;
    }

    /** Whether any words of the file came out of a picture. */
    public function gaveWords(): bool
    {
        return $this->pagesUnknown || $this->withWords() !== [];
    }

    /** @return list<int> */
    public function withWords(): array
    {
        return $this->numbers(static fn (array $page): bool => $page['words']);
    }

    /** @return list<int> pages whose words are more likely wrong than those of others */
    public function faint(): array
    {
        return $this->numbers(static fn (array $page): bool => $page['words'] && ($page['confidence'] ?? 100) < RecognisedPages::FAINT);
    }

    /** @return list<int> pages on which a figure was seen that could not be read */
    public function withFiguresLeftOut(): array
    {
        return $this->numbers(static fn (array $page): bool => $page['left_out'] > 0);
    }

    /** @return list<int> pages with figures in the digits ٠ to ٩, of which some may be missing without a mark */
    public function withArabicDigits(): array
    {
        return $this->numbers(static fn (array $page): bool => $page['arabic_digits'] ?? false);
    }

    public function figuresLeftOut(): int
    {
        return array_sum(array_column($this->pages, 'left_out'));
    }

    /** @return list<int> pages that could not be got through, about which nothing is known */
    public function notFinished(): array
    {
        return $this->numbers(static fn (array $page): bool => ! $page['finished']);
    }

    /** @return list<int> pages that may say something nobody has read */
    public function unread(): array
    {
        return [...$this->notFinished(), ...$this->notLookedAt];
    }

    /** @return list<int> pages that were looked at and gave no word */
    public function withoutWords(): array
    {
        return $this->numbers(static fn (array $page): bool => $page['finished'] && ! $page['words']);
    }

    /**
     * @param  callable(array{page: int, words: bool, confidence: int|null, left_out: int, finished: bool, arabic_digits?: bool}): bool  $which
     * @return list<int>
     */
    private function numbers(callable $which): array
    {
        return array_column(array_filter($this->pages, $which), 'page');
    }
}
