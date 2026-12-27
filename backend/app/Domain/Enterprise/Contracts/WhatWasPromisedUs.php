<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Contracts;

use App\Models\User;

/**
 * What agreements promise a company in numbers, as far as somebody verified them: what a payer or a channel may take, how
 * many days a bill may wait, and what is owed back. Whoever keeps agreements answers; until then nothing is known, and what
 * is not known is compared with nothing.
 */
interface WhatWasPromisedUs
{
    /** Whether anybody keeps such numbers for this company at all. False is "not known" and not "nothing was agreed". */
    public function isKnown(int $company): bool;

    /** @return list<array{source: int, percent: string, each: string, currency: string|null, from: string, until: string|null, where: string}> what each source may take of a payment, in percent and besides for each one; the currency of what is besides, or null where nothing is */
    public function commissions(int $company): array;

    /** @return array<int, int> for how many days after a period began a bill may still be missing, by source */
    public function graceDays(int $company): array;

    /** @return list<array{key: string, amount: string, currency: string, credited: string, on_day: string, due_on: string|null, where: string}> what is owed to the company by a contract, and how much of it was credited */
    public function credits(int $company): array;

    /** The clause behind a `where`, in words for this reader; null where they may not open what it stands in. */
    public function said(string $where, User $reader): ?string;
}
