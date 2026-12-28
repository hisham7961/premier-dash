<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Contracts;

/** Another place that holds digests of persons, as the links between customers. Tag `fabric.forgets`. */
interface ForgetsAPerson
{
    /**
     * In the transaction in which the facts forget them.
     *
     * @param  list<string>  $digests  all that stand for one person of this company
     * @param  string  $instead  what stands for nobody from now on
     * @return int rows changed
     */
    public function forget(int $company, array $digests, string $instead): int;
}
