<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

use App\Domain\Strategy\Profile\Facts\FactDraft;
use App\Models\LegalEntity;
use App\Models\User;

/** What the registers of the compliance center and of the business say a company is, so that nobody is asked for it twice. */
interface KnowsTheRegister
{
    /**
     * Its names, country, form and currency, what it does and which countries it deals with, as they stand
     * on record. For whoever is in view, or for nobody in unattended work.
     *
     * @return list<FactDraft>
     */
    public function facts(LegalEntity $company, string $today): array;

    /**
     * What on record may prove a right to a brand, for this reader.
     *
     * @return list<ProofOfARight>
     */
    public function proofs(LegalEntity $company, User $reader): array;

    public function proof(LegalEntity $company, string $type, int $id, User $reader): ?ProofOfARight;

    /**
     * Which papers and registrations that were named as proof hold on a day, with the last day of each where it
     * has one. Nothing else is told of them, so that it is the same whoever asks.
     *
     * @param  list<array{0: string, 1: int}>  $named  the kind, as {@see ProofOfARight} names it, and the number
     * @return array<string, string|null> by `kind/number`
     */
    public function holding(LegalEntity $company, array $named, string $day): array;
}
