<?php

declare(strict_types=1);

namespace App\Domain\Connect\Contracts;

use App\Models\ConnectAccount;
use SensitiveParameter;

/**
 * Fetches a report from the address a provider gave for it. The address opens the report for whoever knows it, so it is
 * asked without a right of ours and stands in no message, no line of the log and no row.
 */
interface FetchesWhatWasMade
{
    /**
     * @param  string  $into  the file it is written to, as it lies there
     *
     * @throws Refused
     */
    public function fetch(ConnectAccount $account, string $dataset, #[SensitiveParameter] string $address, string $into): void;
}
