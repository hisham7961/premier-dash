<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Contracts;

/**
 * For which companies somebody stopped the work, with the stop that stands for the whole platform or for its office.
 * What is on record is read as before; nothing is asked at a provider and nothing goes on by itself. The stop belongs
 * to `Workforce`, which this module does not know, so it is answered in `app/Providers/Enterprise`.
 */
interface SaysWhatIsStopped
{
    /**
     * @param  list<int>  $companies
     * @return list<int> those of them whose work is stopped now
     */
    public function among(array $companies): array;
}
