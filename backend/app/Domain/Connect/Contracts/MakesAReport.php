<?php

declare(strict_types=1);

namespace App\Domain\Connect\Contracts;

/**
 * A provider that writes a report first and hands it out later. It names the questions in their order and reads the
 * answers; the gate asks them.
 */
interface MakesAReport
{
    /** @param  array<string, string>  $settings */
    public function order(string $dataset, Wanted $wanted, array $settings): Call;

    /** @return Call|null the question whether it is ready, null where the first answer already holds it */
    public function look(string $dataset, Reply $ordered): ?Call;

    /**
     * Where the provider first tells the address of a finished report, that question goes out as `<dataset>.address`
     * and its answer comes in here once more.
     *
     * @return Call|null where it is taken once it is ready, null while it is not
     */
    public function take(string $dataset, Reply $looked): ?Call;

    /** @return iterable<array<string, mixed>> the rows as the manifest maps them */
    public function rows(string $dataset, Reply $taken): iterable;
}
