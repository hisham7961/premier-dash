<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

/**
 * A ledger check that reads one company's books at a time.
 *
 * Every check does. A total across two companies would add two sets of books, and a join across
 * two Odoo accounts would match records that share a number and nothing else, so the loop over
 * the scope lives here once and a check is only ever handed one company.
 */
abstract class CompanyCheck implements LedgerCheck
{
    final public function examine(AuditScope $scope): CheckResult
    {
        $results = [];

        foreach (CompanyBooks::inScope($scope) as $books) {
            $results[$books->companyId] = $this->examineBooks($books);
        }

        return CheckResult::together($results, $scope->evidenceLimit);
    }

    abstract protected function examineBooks(CompanyBooks $books): CheckResult;

    /** @return array{en: string, ar: string} */
    protected static function said(string $en, string $ar): array
    {
        return ['en' => $en, 'ar' => $ar];
    }
}
