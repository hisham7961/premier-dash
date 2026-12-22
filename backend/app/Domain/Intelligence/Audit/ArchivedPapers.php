<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

/**
 * Which documents of a company have their paper in this platform's own archive.
 *
 * A port, because the archive belongs to the legal module and the documents are read here. Only what
 * somebody recorded counts: nothing is matched by a number, a name or an amount.
 */
interface ArchivedPapers
{
    /** @return list<int> the documents' Odoo ids */
    public function of(int $companyId): array;
}
