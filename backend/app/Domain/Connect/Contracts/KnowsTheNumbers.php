<?php

declare(strict_types=1);

namespace App\Domain\Connect\Contracts;

use App\Models\ConnectSource;

/**
 * Which numbers a source is asked about that hands out nothing by itself: a carrier tells of a parcel only to whoever
 * names it. The numbers come from what the company was told elsewhere, by its shops, its own systems and its files.
 */
interface KnowsTheNumbers
{
    /**
     * Those still open or closed only just now, in the order of their text, those after `$after`.
     *
     * @return list<string>
     */
    public function toAsk(ConnectSource $source, WhichNumbers $which, ?string $after, int $most): array;

    /** Whether the company knows any number of this source at all, open or not. */
    public function hasAny(ConnectSource $source, WhichNumbers $which): bool;
}
