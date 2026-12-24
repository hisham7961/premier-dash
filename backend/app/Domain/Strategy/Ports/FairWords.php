<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

use App\Models\User;

/**
 * Stands before whoever puts things into words. A text that says one of the things in {@see NotToBeSaid} is
 * dropped as a whole, and what it was about stands without words, as it does without a provider.
 */
final readonly class FairWords implements PutsIntoWords
{
    public function __construct(private PutsIntoWords $writer) {}

    public function about(object $finished, User $reader, string $language): ?Words
    {
        $words = $this->writer->about($finished, $reader, $language);

        return $words === null || NotToBeSaid::in($words->text) !== [] ? null : $words;
    }
}
