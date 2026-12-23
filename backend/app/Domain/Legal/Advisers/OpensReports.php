<?php

declare(strict_types=1);

namespace App\Domain\Legal\Advisers;

use App\Models\ReportExport;
use App\Models\UserLegalEntityAccess;

/**
 * Whether an engagement opens everything a file holds.
 *
 * What a report holds is known where reports are made, and this module does not read that one. The answer
 * is given from outside.
 */
interface OpensReports
{
    public function opens(ReportExport $file, UserLegalEntityAccess $engagement): bool;
}
