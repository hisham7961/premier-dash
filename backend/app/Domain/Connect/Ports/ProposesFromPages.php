<?php

declare(strict_types=1);

namespace App\Domain\Connect\Ports;

/**
 * Somebody who reads documentation better than plain rules can: a model, where one is allowed and has a budget. It is
 * given public text and nothing of a company, and what it hands back is held to that text line by line: a line whose
 * words do not stand on the page is thrown away. Nobody answers this by default, and then a person fills in the rest.
 */
interface ProposesFromPages
{
    /**
     * @param  list<DocumentPage>  $pages
     * @param  list<string>  $places  where in a description something may be proposed
     * @return list<array{at: string, value: mixed, passage: string, address: string}>|null null where none may be asked: not allowed, or no budget
     */
    public function propose(int $company, array $pages, array $places): ?array;
}
