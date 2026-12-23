<?php

declare(strict_types=1);

namespace App\Domain\Support\Faults;

use App\Domain\Support\Redactor;
use PDOException;

/**
 * What the database said went wrong, without what it quoted of the row.
 *
 * It takes the place of the fault it was made from and does not carry it along: a fault that names the
 * one before it is printed with both.
 */
final class DatabaseFault extends PDOException
{
    public function __construct(PDOException $fault)
    {
        parent::__construct(Redactor::string($fault->getMessage()));

        // A state such as 23505, which is read to tell one refusal from another.
        $this->code = $fault->getCode();
        $this->file = $fault->getFile();
        $this->line = $fault->getLine();
        $this->errorInfo = $fault->errorInfo === null
            ? null
            : array_map(static fn (mixed $part): mixed => is_string($part) ? Redactor::string($part) : $part, $fault->errorInfo);
    }
}
