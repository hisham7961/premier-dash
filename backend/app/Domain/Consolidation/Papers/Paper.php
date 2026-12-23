<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Papers;

use App\Models\ConsolidationGroup;
use Illuminate\Database\Eloquent\Model;

/**
 * One kind of thing that is drafted for a group and decided by somebody else.
 *
 * The four differ in what they hold and what makes them fit to be put up. How they are drafted, put
 * up, decided and dropped is the same for all of them, and is written once.
 */
interface Paper
{
    /** @return class-string<Model> */
    public function model(): string;

    public function operation(): string;

    /** What it is called on the trail and in the addresses. */
    public function called(): string;

    /**
     * Why what somebody sent cannot be kept, even as a draft.
     *
     * @param  array<string, mixed>  $given
     * @return list<string>
     */
    public function refuses(ConsolidationGroup $group, array $given): array;

    /**
     * Keeps what somebody sent in place of what the draft held.
     *
     * @param  array<string, mixed>  $given
     */
    public function write(Model $paper, array $given): void;

    /**
     * What still stands in the way of putting it up, and of approving it.
     *
     * @return list<string>
     */
    public function missing(Model $paper): array;

    /** @return array<string, mixed> what is signed */
    public function payload(Model $paper): array;
}
