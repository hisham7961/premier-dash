<?php

declare(strict_types=1);

namespace App\Domain\Quality;

use App\Models\User;

/**
 * What the legal records lack, asked by this page and counted by the legal centre.
 *
 * This module does not read the legal one, so the question is put here and answered where the two
 * are joined, out of the same readings the centre's own pages show. Counts and names of places and
 * details come back, and nothing out of a paper.
 */
interface LegalReadiness
{
    /** The permission the legal centre itself is behind. Whoever lacks it is told nothing of this. */
    public const PERMISSION = 'legal.view';

    /**
     * Each company of the legal centre this reader was given whose books are among these companies,
     * or who has no books yet.
     *
     * `closing` is null where that part of the centre is turned off for the company. A null `waiting`
     * is a number nobody could give, with the reason in both languages. `books` is null where the company
     * keeps none here, and closed where this reader may not know how they stand.
     *
     * @param  list<int>  $companyIds
     * @return array{
     *     companies: list<array{
     *         id: int, name: string, name_ar: string,
     *         duties: array{on_record: int, unproved: int, undecided: int, link: string, unproved_link: string, undecided_link: string},
     *         places: array{all: int, without_rules: list<array{name: string, name_ar: string}>, link: string},
     *         record: array{asked: int, missing: list<array{name: string, name_ar: string}>, link: string},
     *         books: array{is_closed: bool, months: int, short: int, unverified: int, link: string}|null,
     *         closing: array{held_back: int, not_known: int, link: string}|null,
     *     }>,
     *     changes: array{waiting: int|null, because: array{en: string, ar: string}|null, link: string},
     * }
     */
    public function lacking(User $reader, array $companyIds): array;

    /** Moves when the companies in view or anything recorded about them does. */
    public function fingerprint(): string;
}
