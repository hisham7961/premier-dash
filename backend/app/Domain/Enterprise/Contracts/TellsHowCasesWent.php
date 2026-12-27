<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Contracts;

/** Something that knows how single cases of a process went, step by step: a table that was told, or records made into cases. */
interface TellsHowCasesWent
{
    public const TAG = 'enterprise.cases';

    /** @return array<string, list<string>> the steps it knows, by the code of the process */
    public function processes(int $company): array;

    /**
     * The cases that did anything on these days, each with all of its steps, also those before and after.
     *
     * @return list<CaseWent> the newest first and no more than asked for
     */
    public function cases(int $company, string $process, string $from, string $to, int $most): array;
}
