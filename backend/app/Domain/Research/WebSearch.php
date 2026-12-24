<?php

declare(strict_types=1);

namespace App\Domain\Research;

interface WebSearch
{
    public function find(SearchRequest $request, Allowance $allowance): SearchAnswer;
}
