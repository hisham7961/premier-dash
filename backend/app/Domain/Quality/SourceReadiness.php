<?php

declare(strict_types=1);

namespace App\Domain\Quality;

use App\Models\User;

/**
 * What the connected sources of a company lack, asked by this page and counted where they are known.
 *
 * This module knows no source, so the question is put here and answered where the two are joined, out of the same readings
 * the pages of trust show.
 */
interface SourceReadiness
{
    /** Whoever lacks it is told nothing of this. */
    public const PERMISSION = 'enterprise.view_trust';

    /**
     * Each company this reader may ask about whose books are among these, or who has no books.
     *
     * By the key of a condition how many there are: null is that nobody could tell. `at` is where it is mended.
     *
     * @param  list<int>  $companyIds
     * @return list<array{id: int, name: string, name_ar: string, is_read: bool, found: array<string, ?int>, at: array<string, string>}>
     */
    public function lacking(User $reader, array $companyIds): array;

    /** Whether the connectivity center is used here at all. */
    public function isAsked(): bool;

    /** Moves when anything of it does. */
    public function fingerprint(): string;
}
