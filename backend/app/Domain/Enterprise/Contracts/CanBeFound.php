<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Contracts;

use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\User;

/** Records of the center the search of the platform finds. */
interface CanBeFound
{
    public const TAG = 'enterprise.found';

    /** What they are called together in an answer, `procedures`. */
    public function type(): string;

    public function label(): Said;

    /** What a reader has to hold at a company to find any there. */
    public function permission(): string;

    /**
     * Asked inside the scope of these companies. What the reader may not open is left out, in the count too.
     *
     * @param  non-empty-list<LegalEntity>  $companies
     * @return array{total: int, results: list<array{id: int, title: string, subtitle: ?string, to: string, company: int}>} the best first
     */
    public function find(User $reader, array $companies, string $words, int $most): array;
}
