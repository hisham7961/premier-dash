<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Domain\Analytics\Support\Metric;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * The figures a form or a taxonomy may name, and what each comes to.
 *
 * This module may not read the ledger or the reports, so whoever puts the application together
 * answers. A name is `kind.figure`, and it means the same thing in every form that uses it.
 */
interface FilingFigures
{
    /**
     * `period_type` is there where the figure is what was held on a day, or what happened over several,
     * and cannot be the other. A tax can be stated as either.
     *
     * @return array<string, array{label: string, label_ar: string, group: string, group_ar: string, period_type?: string}>
     */
    public function catalogue(): array;

    /**
     * Where a tax is charged by several places, a form is one place's and states that place's tax.
     *
     * `days` names every figure that is of other days than the ones asked for: the year before, or
     * what was there before the first day.
     *
     * @param  list<string>  $names
     * @param  Company|LegalEntity  $book  a company on Odoo, or the entity itself where its books are its own
     * @param  Jurisdiction|null  $place  whose form it is, or null for a statement of no one place
     * @return array{figures: array<string, Metric>, currency: ?string, rule_version_ids: list<int>, days?: array<string, array{from: string, to: string}>}
     */
    public function of(array $names, Company|LegalEntity $book, string $from, string $to, ?Jurisdiction $place = null): array;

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

    /**
     * Whether somebody may be shown a filing that states these figures. It takes more than the reports
     * they are on, and whoever answers for a filing is asked the same.
     *
     * @param  list<string>  $names
     */
    public function mayReadAFiling(User $reader, array $names): bool;
}
