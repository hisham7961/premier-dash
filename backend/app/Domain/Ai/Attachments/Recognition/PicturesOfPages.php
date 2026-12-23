<?php

declare(strict_types=1);

namespace App\Domain\Ai\Attachments\Recognition;

use App\Domain\Ai\Attachments\Extraction;
use App\Domain\Ai\Attachments\Limits;
use App\Domain\Ai\Attachments\Readers\Text;
use App\Models\AiAttachment;

/**
 * What becomes of the pages on which the reader for a file found no words.
 *
 * The one place that asks the engine, so that a photograph, a scanned PDF and a contract with a scanned
 * page in the middle are recorded in the same way: which engine, how sure of each page, and what was
 * left out.
 */
final readonly class PicturesOfPages
{
    /** Where a reader names the pages it found hardly anything on, in a file that has words on others. */
    public const BARE = 'bare_pages';

    public function __construct(private TextRecognition $engine) {}

    public function areRead(): bool
    {
        return $this->engine->available();
    }

    /** @param  Extraction  $read  how the reader for its kind left it */
    public function after(Extraction $read, string $path, string $extension, Pictures $when): Extraction
    {
        $only = self::toLookAt($read);

        if ($only === []) {
            return $read;
        }

        if ($when === Pictures::Never || ! $this->engine->available()) {
            return $read->noting(['recognition' => $this->identity(false)]);
        }

        if ($when === Pictures::Later && $this->engine instanceof ReadsPageByPage) {
            return Extraction::unread(AiAttachment::WAITING, AiAttachment::READING_QUEUED, $read->summary, pages: $read->pages);
        }

        try {
            $seen = $this->engine instanceof ReadsPageByPage
                ? $this->engine->recognise($path, $extension, $only)
                : RecognisedPages::ofTexts($this->engine->pages($path, $extension), $only);
        } catch (RecognitionFailed $failed) {
            return $this->notSeen($read, $only, $failed->reason);
        }

        return $this->joined($read, $only, $seen);
    }

    /**
     * @return list<int>|null the pages, null for every page, or none where the reader found words on all
     */
    private static function toLookAt(Extraction $read): ?array
    {
        return match ($read->state) {
            // Characters that are no words are what a font without a character map leaves. The page
            // itself can still be looked at.
            AiAttachment::NO_TEXT_LAYER, AiAttachment::UNREADABLE_TEXT => null,
            AiAttachment::EXTRACTED => $read->truncated ? [] : array_values((array) ($read->summary[self::BARE] ?? [])),
            default => [],
        };
    }

    /**
     * @param  list<int>|null  $only
     */
    private function joined(Extraction $read, ?array $only, RecognisedPages $seen): Extraction
    {
        $summary = [...$read->summary, 'recognition' => [...$this->identity(), 'whole' => $only === null, 'pages' => $seen->kept()]];

        if (! $seen->saySomething()) {
            return $read->state === AiAttachment::NO_TEXT_LAYER
                ? Extraction::unread(AiAttachment::NO_TEXT_LAYER, 'nothing_recognised', $summary, pages: $read->pages)
                : $read->noting($summary);
        }

        // The words of each page go where that page is, so that a passage is cited by the right one. A
        // line the page has of its own stays, and what was recognised comes under it.
        $own = $only === null ? [] : explode("\f", (string) $read->text);
        $most = max(count($own), ...array_keys($seen->pages));
        $pages = [];

        for ($number = 1; $number <= $most; $number++) {
            $has = trim($own[$number - 1] ?? '');
            $words = Text::normalise($seen->pages[$number]->text ?? '');
            $pages[] = mb_strlen($words) > mb_strlen($has) ? trim($has."\n".$words) : $has;
        }

        [$text, $cut] = Text::cap(implode("\f", $pages), Limits::storedCharacters());

        return Extraction::read(
            text: $text,
            summary: [...$summary, 'paged' => true],
            pages: max((int) $read->pages, $only === null ? $most + $seen->left : $most),
            truncated: $cut || $seen->left > 0,
        );
    }

    /**
     * The engine did not get through. What the reader itself could say of the file stands.
     *
     * @param  list<int>|null  $only
     */
    private function notSeen(Extraction $read, ?array $only, string $why): Extraction
    {
        if ($read->state !== AiAttachment::NO_TEXT_LAYER) {
            $lost = array_fill_keys($only ?? [], new RecognisedPage('', finished: false));

            return $read->noting(['recognition' => [...$this->identity(), 'whole' => false, 'pages' => (new RecognisedPages($lost))->kept()]]);
        }

        return Extraction::unread(
            $why === RecognitionFailed::NOT_THROUGH ? AiAttachment::FAILED : AiAttachment::NO_TEXT_LAYER,
            $why,
            [...$read->summary, 'recognition' => $this->identity()],
            pages: $read->pages,
        );
    }

    /** @return array{available: bool, engine: string, version: ?string} */
    private function identity(bool $asked = true): array
    {
        return $asked
            ? ['available' => true, 'engine' => $this->engine->engine(), 'version' => $this->engine->version()]
            : ['available' => false, 'engine' => 'none', 'version' => null];
    }
}
