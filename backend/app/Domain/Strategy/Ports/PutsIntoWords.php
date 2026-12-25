<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

use App\Models\User;

interface PutsIntoWords
{
    /**
     * @param  object  $finished  a brief, a paper, a finding: worked out already, and whole without any words
     * @param  string  $language  `en` or `ar`
     * @return Words|null null without a provider, without a budget, or where the reader may not use a model
     *
     * @throws WordsNotKept where a text came and held a number the record does not hold
     */
    public function about(object $finished, User $reader, string $language): ?Words;
}
