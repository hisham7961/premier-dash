<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

/**
 * A check whose every finding says something about a record the legal centre keeps.
 *
 * Its own permission opens the books it reads. What it says of the other side belongs to whoever may read
 * the legal centre, so a reader needs both: {@see BooksAudit::needs()}. A check that only takes a rule or a
 * name from there is not one of these.
 */
interface RestsOnLegalRecords {}
