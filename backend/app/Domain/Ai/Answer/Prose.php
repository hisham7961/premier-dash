<?php

declare(strict_types=1);

namespace App\Domain\Ai\Answer;

/**
 * Turning what a model wrote into paragraphs and lists, and nothing else.
 *
 * Everything that is not text is removed rather than escaped. A model that writes `<script>`,
 * `<img onerror=…>`, `[click me](javascript:alert(1))` or a fenced block of HTML gets plain
 * words back, because the client renders a block by its `type` and there is no type that holds
 * markup.
 *
 * Escaping would be the other reasonable choice, but it leaves the attacker's string in the
 * payload for the next thing that handles it — a PDF export, a push notification, a Flutter
 * widget that renders HTML because someone added that later. Removing is final.
 */
final class Prose
{
    /** No answer is a wall of text, and a model asked to be brief sometimes is not. */
    private const MAX_BLOCKS = 40;

    private const MAX_CHARACTERS = 12000;

    /**
     * @return list<array<string, mixed>>
     */
    public static function blocks(string $text): array
    {
        $clean = self::flatten($text);

        if ($clean === '') {
            return [];
        }

        $blocks = [];
        $bullets = [];

        foreach (preg_split('/\R{2,}/u', $clean) ?: [] as $chunk) {
            foreach (preg_split('/\R/u', trim($chunk)) ?: [] as $line) {
                $line = trim($line);

                if ($line === '') {
                    continue;
                }

                if (preg_match('/^(?:[-*•]|\d+[.)])\s+(.*)$/u', $line, $found) === 1) {
                    $bullets[] = trim($found[1]);

                    continue;
                }

                if ($bullets !== []) {
                    $blocks[] = Block::list($bullets);
                    $bullets = [];
                }

                // A heading is a paragraph. There is no heading block, because an answer in a
                // conversation is a few sentences and a table, not a document.
                $blocks[] = Block::paragraph(ltrim($line, '# '));
            }

            if ($bullets !== []) {
                $blocks[] = Block::list($bullets);
                $bullets = [];
            }
        }

        if ($bullets !== []) {
            $blocks[] = Block::list($bullets);
        }

        return array_slice($blocks, 0, self::MAX_BLOCKS);
    }

    /**
     * Reduce anything to plain words.
     *
     * The order matters: fences go first, so their contents cannot be read as markup by what
     * follows; images before links, since a link rule turns an image into one; links before
     * tags, so a `javascript:` target is gone rather than left behind as text.
     */
    public static function flatten(string $text): string
    {
        $text = mb_substr($text, 0, self::MAX_CHARACTERS);

        // Fenced blocks: keep what was inside as words, drop the fence.
        $text = (string) preg_replace('/^```[a-z0-9_-]*\s*$/mi', '', $text);

        // An image loses both its words and its target, and goes first: after the link rule
        // below has run, `![x](u)` is no longer image-shaped.
        $text = (string) preg_replace('/!\[[^\]]*\]\((?:[^()]|\([^()]*\))*\)/u', '', $text);

        // A link keeps its words and loses its target entirely. One level of nesting is
        // allowed inside the target, or `javascript:alert(1)` leaves a stray bracket behind
        // and the reader is shown punctuation that was never in the answer.
        $text = (string) preg_replace('/\[([^\]]*)\]\((?:[^()]|\([^()]*\))*\)/u', '$1', $text);

        // Anything tag-shaped, including a lone `<script>` with no closing tag.
        $text = (string) preg_replace('/<[^>]*>?/u', '', $text);

        // An entity could be re-expanded by something downstream; the ampersand goes.
        $text = (string) preg_replace('/&(#?[a-z0-9]{1,8});/i', '$1', $text);

        // Control characters, including the bidi overrides that make text read backwards and
        // the zero-width joiners that hide one string inside another.
        $text = (string) preg_replace('/[\x{0000}-\x{0008}\x{000B}\x{000C}\x{000E}-\x{001F}\x{007F}\x{200B}-\x{200F}\x{202A}-\x{202E}\x{2066}-\x{2069}\x{FEFF}]/u', '', $text);

        // Markdown emphasis and table pipes: words, not structure.
        $text = (string) preg_replace('/[*_`|]+/u', ' ', $text);

        $text = (string) preg_replace('/[ \t]+/u', ' ', $text);

        return trim((string) preg_replace('/\R[ \t]*/u', "\n", $text));
    }
}
