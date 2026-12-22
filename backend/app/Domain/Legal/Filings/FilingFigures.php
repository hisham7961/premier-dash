<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Analytics\Support\Metric;
use App\Models\Company;
use App\Models\Jurisdiction;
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
     * Where a tax is charged by several places, a form is one place's and states that place's tax.
     *
     * @param  list<string>  $names
     * @param  Jurisdiction|null  $place  whose form it is, or null for a statement of no one place
     * @return array{figures: array<string, Metric>, currency: ?string, rule_version_ids: list<int>}
     */
    public function of(array $names, Company $book, string $from, string $to, ?Jurisdiction $place = null): array;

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
