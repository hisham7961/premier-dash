<?php

declare(strict_types=1);

namespace App\Domain\Business;

use App\Domain\Support\Reading\Folded;
use App\Models\Partner;

/**
 * Whether a text names somebody the companies in view buy from or sell to.
 *
 * Asked before words leave the platform, and answered with yes or no only: which name it was and what they are to
 * the company is told on the pages that ask for the permission. The scope of the companies is the model's own.
 */
final class NamesInTheBooks
{
    /** A shorter name is found inside half of all sentences. */
    private const SHORTEST = 4;

    private const LETTERS = ['أإآٱىئؤة', 'ااااييوه'];

    public function areIn(string $text): bool
    {
        $words = self::folded($text);

        if ($words === '') {
            return false;
        }

        $name = "translate(lower(name), '".self::LETTERS[0]."', '".self::LETTERS[1]."')";

        // The database finds the few names the letters of which are in the text, and the rule on whole words is applied to those.
        foreach (Partner::query()->whereRaw('length(name) >= ?', [self::SHORTEST])->whereRaw("strpos(?, trim({$name})) > 0", [$words])->limit(200)->pluck('name') as $found) {
            $one = self::folded((string) $found);

            // A single common word is a name only where it is all that was written.
            if ($one === $words || (str_contains($one, ' ') && str_contains(' '.$words.' ', ' '.$one.' '))) {
                return true;
            }
        }

        return false;
    }

    private static function folded(string $text): string
    {
        return trim((string) preg_replace('/[\s,;:"\'()\[\]|]+/u', ' ', mb_strtolower(Folded::text($text))));
    }
}
