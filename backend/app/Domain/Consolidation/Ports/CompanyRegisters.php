<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Ports;

/**
 * What the registers of legal entities already know about companies of a group.
 *
 * A consolidation asks and never writes. Whatever is asked names the companies it is about, and the
 * answer names no other.
 */
interface CompanyRegisters
{
    /**
     * The last day of the financial year each company is in on a day, or null where nobody recorded
     * when its year opens.
     *
     * @param  list<int>  $companyIds
     * @return array<int, string|null>
     */
    public function yearEnds(array $companyIds, string $on): array;

    /**
     * The pairs among these companies that somebody verified to be one legal person, lower number first.
     *
     * @param  list<int>  $companyIds
     * @return list<array{0: int, 1: int}>
     */
    public function oneLegalPerson(array $companyIds): array;

    /**
     * The partners each company keeps that are another of these companies, as somebody recorded.
     *
     * @param  list<int>  $companyIds
     * @return list<array{company: int, partner: int, is: int}>
     */
    public function relatedPartners(array $companyIds): array;

    /**
     * The pairs among these companies whose legal persons somebody recorded as related to each other,
     * lower number first.
     *
     * @param  list<int>  $companyIds
     * @return list<array{0: int, 1: int}>
     */
    public function related(array $companyIds): array;
}
