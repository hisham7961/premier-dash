<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

use App\Models\LegalEntity;

interface BooksOfACompany
{
    public function of(LegalEntity $company): CompanyBooks;
}
