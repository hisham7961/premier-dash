<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

/**
 * What a company keeps on file about where its products may be marketed.
 *
 * A port, because the files belong to the legal module and the books are read here. It says what is on
 * file and on which days, and never whether a country asks for a file at all.
 */
interface ProductPapers
{
    /** @return list<ProductOnFile> the products this company keeps a file of, for any country */
    public function of(int $companyId): array;
}
