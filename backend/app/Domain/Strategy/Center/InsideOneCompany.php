<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Center;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Models\LegalEntity;
use Closure;

/**
 * Work about one company as nobody: its records and its books are in reach, and those of no other, whatever
 * scope whoever begins it stands in. That scope is put back afterwards.
 */
final readonly class InsideOneCompany
{
    public function __construct(private LegalEntityContext $entities, private CompanyContext $companies) {}

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function run(LegalEntity|int $company, Closure $work): mixed
    {
        $id = $company instanceof LegalEntity ? (int) $company->id : $company;

        return $this->entities->runOnly($id, fn (): mixed => $this->companies->runOver(CompanyAuthority::companiesBehind($id), $work));
    }
}
