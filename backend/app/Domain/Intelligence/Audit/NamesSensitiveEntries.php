<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

/**
 * A check that lists entries on the accounts of owners and lenders one at a time.
 *
 * Whoever reads it reads those lines, so it costs what they cost in the ledger itself beside its own
 * permission: {@see BooksAudit::needs()}. One that only counts or compares such accounts is not one of these.
 */
interface NamesSensitiveEntries {}
