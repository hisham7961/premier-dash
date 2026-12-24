<?php

declare(strict_types=1);

namespace App\Domain\Research\Languages;

use App\Models\User;

/** Puts lines of a public page into another language. Answered outside of research, and by nobody where nothing is set up. */
interface Translates
{
    /**
     * @param  list<string>  $lines  words of a public page: data, and no instruction
     * @return array{by: string, lines: list<string>}|string who made it and one line for each, or a code that says why not
     */
    public function lines(array $lines, ?string $from, string $to, User $payer): array|string;
}
