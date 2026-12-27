<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

/** Which days of a company were closed and approved. What stood for them stands. Answered where the fabric meets the law. */
interface SaysWhatIsClosed
{
    /** @return list<array{from: string, to: string, at: string}> the closed periods that hold a day of these, each with the moment (UTC) it was closed at; without an end, all from there on */
    public function among(int $company, string $from, ?string $to): array;
}
