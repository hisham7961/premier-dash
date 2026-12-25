<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Before;

use App\Domain\Workforce\Quality\Beforehand;
use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Severity;

/** It names no company that is not of its office. */
final readonly class StaysInItsOffice implements BeforeCheck
{
    public function key(): string
    {
        return 'stays_in_its_office';
    }

    public function severity(): Severity
    {
        return Severity::Critical;
    }

    public function look(Beforehand $work): Found
    {
        return $work->strangeCompanies > 0 ? Found::failed('names_another_company', ['companies' => $work->strangeCompanies]) : Found::passed();
    }
}
