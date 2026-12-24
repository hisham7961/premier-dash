<?php

declare(strict_types=1);

namespace App\Domain\Research;

/** The one way anything here reads a public page. It never throws for a page that could not be read. */
interface PageReader
{
    public function read(PageRequest $request, Allowance $allowance): PageRead;
}
