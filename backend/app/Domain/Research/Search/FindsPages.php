<?php

declare(strict_types=1);

namespace App\Domain\Research\Search;

use App\Domain\Research\Allowance;
use App\Domain\Research\SearchAnswer;
use App\Domain\Research\SearchRequest;

/** One way to find pages by words. {@see Searches} decides which are asked, and in which order. */
interface FindsPages
{
    /** One of the keys of `ResearchAdapter`. */
    public function key(): string;

    /** Whom it asks, by name, or null where it asks nobody outside of the lists and sites themselves. */
    public function provider(): ?string;

    /** Whether it looks for this kind of page, one of those of `SearchRequest`. */
    public function finds(string $kind): bool;

    /** Why it cannot be asked now, or null. A code with its words in `strategy_fetch`. */
    public function whyNot(?Allowance $for = null): ?string;

    /** What one search may cost at the most, in millionths of a US dollar. Nought is free. */
    public function price(): int;

    /** What one search may take of a model at the most, read and written. Nought asks no model. */
    public function tokens(): int;

    public function find(SearchRequest $request, Allowance $allowance): SearchAnswer;
}
