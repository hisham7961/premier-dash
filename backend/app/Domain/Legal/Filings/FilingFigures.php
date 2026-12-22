<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Analytics\Support\Metric;
use App\Models\Company;
use App\Models\User;

/**
 * The figures a form or a taxonomy may name, and what each comes to.
 *
 * This module may not read the ledger or the reports, so whoever puts the application together
 * answers. A name is `kind.figure`, and it means the same thing in every form that uses it.
 */
interface FilingFigures
{
    /** @return array<string, array{label: string, label_ar: string, group: string, group_ar: string}> */
    public function catalogue(): array;

    /**
     * @param  list<string>  $names
     * @return array{figures: array<string, Metric>, currency: ?string, rule_version_ids: list<int>}
     */
    public function of(array $names, Company $book, string $from, string $to): array;

    /**
     * The reports these figures are on. Whoever may not open one of them may not read its figures
     * here either.
     *
     * @param  list<string>  $names
     * @return list<string>
     */
    public function reportsBehind(array $names): array;

    /** @param  list<string>  $names */
    public function mayRead(User $reader, array $names): bool;
}
