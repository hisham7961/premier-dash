<?php

declare(strict_types=1);

namespace App\Domain\Research\Extraction;

use App\Domain\Research\Way\Door;
use DOMXPath;

/**
 * What a page asks of whoever reads it by machine: not to keep it, not to quote it or only so much, not to
 * follow its links, and whether its text is reserved from being evaluated at all.
 */
final readonly class SiteWishes
{
    private function __construct(public bool $mayKeep, public ?int $longestExcerpt, public bool $mayFollow, public bool $isReserved) {}

    /** @param  array<string, string>  $headers */
    public static function of(array $headers, ?DOMXPath $page): self
    {
        $said = [];
        $reserved = trim($headers['tdm-reservation'] ?? '') === '1';

        // "x-robots-tag: otherbot: noindex" speaks to another reader.
        foreach (explode(',', $headers['x-robots-tag'] ?? '') as $part) {
            $one = strtolower(trim($part));
            $isToSomebody = preg_match('/^([a-z0-9_-]+)\s*:\s*(.*)$/', $one, $to) === 1 && ! in_array($to[1], ['max-snippet', 'max-image-preview', 'max-video-preview', 'unavailable_after'], true);

            if (! $isToSomebody || $to[1] === strtolower(Door::reader())) {
                $said[] = $isToSomebody ? $to[2] : $one;
            }
        }

        foreach ($page === null ? [] : SchemaTree::elements($page, '//meta[@name and @content]') as $meta) {
            $name = strtolower(trim($meta->getAttribute('name')));

            if (in_array($name, ['robots', strtolower(Door::reader())], true)) {
                array_push($said, ...array_map(trim(...), explode(',', strtolower($meta->getAttribute('content')))));
            }

            $reserved = $reserved || ($name === 'tdm-reservation' && trim($meta->getAttribute('content')) === '1');
        }

        $length = null;

        foreach ($said as $one) {
            if (preg_match('/^max-snippet\s*:\s*(\d{1,6})$/', $one, $found) === 1) {
                $length = min($length ?? PHP_INT_MAX, (int) $found[1]);
            }
        }

        $wants = static fn (string $one): bool => in_array($one, $said, true) || in_array('none', $said, true);

        return new self(! $wants('noarchive'), $wants('nosnippet') ? 0 : $length, ! $wants('nofollow'), $reserved);
    }
}
