<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools;

use App\Models\LegalEntity;
use App\Models\User;

/**
 * What a pack for an advisor is, as far as an assistant needs to know in order to offer one.
 *
 * The pack is put together where the legal module, the books and the exports meet, which is not here.
 */
interface AdvisorPackOffer
{
    /** @return array<string, array{en: string, ar: string}> */
    public function purposes(): array;

    public function mostDays(): int;

    /** @return array{en: string, ar: string} */
    public function label(): array;

    /** @return list<array{en: string, ar: string}> what is in it, table by table */
    public function holds(): array;

    /** Where it is made, as the clients call it. */
    public function pathFor(LegalEntity $entity): string;

    /** @return array{en: string, ar: string}|null why this reader may not have one */
    public function whyNot(User $reader): ?array;
}
