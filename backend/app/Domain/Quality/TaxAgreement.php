<?php

declare(strict_types=1);

namespace App\Domain\Quality;

use App\Models\User;

/**
 * Whether the tax in the books, the tax by the approved rules and the tax on the register say the same.
 *
 * This module reads no law and no return, so the question is put here and answered where they are joined,
 * out of the amounts the pages of the legal centre show. Amounts, periods, names and reasons come back,
 * and nothing out of a document.
 */
interface TaxAgreement
{
    /** The permission a recorded amount of tax stands behind. What a rule gives takes others besides. */
    public const PERMISSION = 'finance.view_tax';

    /** How many periods of one tax are looked at, the one that ended last always among them. */
    public const PERIODS_AT_MOST = 4;

    /** What was set beside what. The first is on record, and so is any other that is not the rules'. */
    public const SALES = 'sales';

    public const WITHHELD = 'withheld';

    public const RETURNED = 'returned';

    public const ASSESSED = 'assessed';

    public const ENTERED = 'entered';

    public const BY_THE_RULES = 'rules';

    public const IN_THE_BOOKS = 'books';

    /** Whether this reader may see both what is recorded of a tax and what the rules make of it. */
    public function mayBeToldTo(User $reader): bool;

    /**
     * Every tax of each company in view whose books are among these companies, or who keeps its own.
     *
     * `taxes` has one entry for each set of books and tax. In `apart` stand the pairs of amounts that
     * differ, the latest period first, and in `open` what could not be compared, with the reason. Both can
     * be empty: then whatever was compared agrees. In `without` are the companies nothing could be asked
     * about, `turned_off` counts those of whose taxes one or more were left aside because the page that shows
     * it is turned off, and `left_out` the taxes there was no room for in one answer. `companies` leaves out
     * those with nothing else but what is turned off. `withheld` counts those whose tax this reader may not
     * be told, though they may see it of another: they stand in none of the others.
     *
     * @param  list<int>  $companyIds
     * @return array{
     *     companies: int,
     *     turned_off: int,
     *     withheld: int,
     *     taxes: list<array{
     *         company: array{name: string, name_ar: string}, company_id: int|null,
     *         tax: array{name: string, name_ar: string}, place: array{name: string, name_ar: string},
     *         compared: int,
     *         apart: list<array{
     *             what: string, beside: string, first: string, second: string, apart: string, from: string, to: string,
     *             place: array{name: string, name_ar: string}|null,
     *         }>,
     *         open: list<array{from: string, to: string, because: array{en: string, ar: string}}>,
     *         link: string,
     *     }>,
     *     without: list<array{company: array{name: string, name_ar: string}, company_id: int|null, because: array{en: string, ar: string}|null}>,
     *     left_out: int,
     * }
     */
    public function compared(array $companyIds): array;
}
