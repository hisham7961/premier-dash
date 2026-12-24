<?php

declare(strict_types=1);

namespace App\Domain\Research\Extraction;

use App\Domain\Research\Observation;
use App\Domain\Research\Reading\PlainWords;
use Carbon\CarbonImmutable;
use Throwable;

/** The facts of one page while they are gathered: cleaned, checked by their kind, bounded, and each once. */
final class Facts
{
    /** What one page may say. A page with more is a list, and a list is read page by page. */
    public const AT_MOST = 1_000;

    /** What the column of numbers holds. A longer one is no number of anything on a page. */
    private const NUMBER = '/^-?\d{1,17}(?:\.\d+)?$/D';

    private int $item = 0;

    /** @var array<string, Fact> */
    private array $found = [];

    public function __construct(private readonly int $excerptLength, public readonly ?string $language = null) {}

    public function newItem(): int
    {
        return ++$this->item;
    }

    /** @param  array<string, mixed>  $more  further parts of a {@see Fact} */
    public function say(int $item, string $about, ?string $named, string $attribute, mixed $said, string $method, array $more = []): void
    {
        $said = PlainWords::line($said, 1_000);

        $number = $more['number'] ?? null;

        if (($said === null && $number === null) || count($this->found) >= self::AT_MOST || ($number !== null && preg_match(self::NUMBER, (string) $number) !== 1)) {
            return;
        }

        $excerpt = $this->excerptLength === 0 ? null : PlainWords::line($more['excerpt'] ?? $said, min(600, $this->excerptLength));
        $one = new Fact(...[
            'language' => $this->language, ...$more,
            'item' => $item, 'about' => $about, 'named' => PlainWords::line($named, 300), 'attribute' => $attribute,
            'said' => $said, 'method' => $method, 'excerpt' => $excerpt,
        ]);

        $this->found[$item."\t".$one->gist()] ??= $one;
    }

    /** @return list<Fact> with a doubt where the same thing is given two values */
    public function all(): array
    {
        $values = [];

        foreach ($this->found as $one) {
            if (in_array($one->attribute, ['price', 'rating'], true)) {
                $values[$one->item.$one->attribute.$one->currency.$one->place][$one->number] = true;
            }
        }

        return array_values(array_map(static fn (Fact $one): Fact => count(
            $values[$one->item.$one->attribute.$one->currency.$one->place] ?? [],
        ) > 1 && in_array($one->attribute, ['price', 'rating'], true) ? $one->doubted(Observation::SAID_TWICE_DIFFERENTLY) : $one, $this->found));
    }

    /** A day a page names in a form that can be read in one way only, and that can be a day of a page. */
    public static function day(mixed $said): ?string
    {
        $said = is_string($said) ? trim($said) : '';

        // 03/04/2026 is two days, one on each side of the sea.
        if (preg_match('/^\d{4}-\d{2}-\d{2}(?:$|[T\s])/', $said) !== 1 && preg_match('/^(?:[A-Z][a-z]{2}, )?\d{1,2} [A-Z][a-z]{2} \d{4}\b/', $said) !== 1) {
            return null;
        }

        try {
            $day = CarbonImmutable::parse($said);
        } catch (Throwable) {
            return null;
        }

        // The day as the page writes it, in its own zone.
        return $day->year >= 1990 && $day->lessThan(now()->addYears(10)) && (! str_starts_with($said, (string) $day->year) || str_starts_with($said, $day->toDateString()))
            ? $day->toDateString() : null;
    }

    /** A number of things, as counted: a whole one. */
    public static function count(mixed $said): ?string
    {
        $said = is_string($said) ? strtr(trim($said), array_combine(['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'], range('0', '9'))) : $said;
        $plain = is_string($said) && preg_match('/^\d{1,3}(?:[,٬]\d{3})+$/u', $said) === 1 ? (string) preg_replace('/\D/', '', $said) : (is_int($said) || is_string($said) ? (string) $said : '');

        return preg_match('/^\d{1,15}$/', $plain) === 1 ? $plain : null;
    }
}
