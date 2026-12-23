<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

/**
 * One product a company keeps files of, as it is known in its own Odoo account.
 *
 * A country without a file is not named. One with a file and no day on which it let the product be
 * marketed is named without any stretch of days.
 *
 * @phpstan-type Stretch array{since: ?string, until: ?string, whole: bool}
 */
final readonly class ProductOnFile
{
    /**
     * @param  array<string, list<Stretch>>  $countries  by country code: the days on which a file let it be marketed
     *                                                   there, earliest first and none of them twice. Null is no
     *                                                   beginning or no end, and `whole` is false where what held was
     *                                                   for a part of the country.
     */
    public function __construct(public int $odooId, public array $countries) {}

    /** The last day before this one on which a file held in that country, if there was one. */
    public function heldUntil(string $country, string $day): ?string
    {
        $ended = array_filter(
            array_column($this->countries[$country] ?? [], 'until'),
            static fn (?string $until): bool => $until !== null && $until < $day,
        );

        return $ended === [] ? null : max($ended);
    }
}
