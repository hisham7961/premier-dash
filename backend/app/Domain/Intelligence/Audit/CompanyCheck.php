<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Audit;

use App\Models\OdooCapability;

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

    /** The dataset exists in Odoo and has never been read for this company. */
    protected static function unread(string $en, string $ar): CheckResult
    {
        return CheckResult::notChecked(self::said($en, $ar), CheckResult::NEVER_SYNCHRONISED);
    }

    /**
     * Why a dataset an Odoo account may do without is not here, as the beginning of a sentence.
     *
     * @param  ?string  $obstacle  from `CompanyBooks::obstacleTo()`
     * @param  string  $en  what is missing, a plural beginning with a capital: `Bank statements`
     * @param  string  $ar  the same, a plural Arabic treats as feminine: `كشوف البنك`
     * @return array{en: string, ar: string}
     */
    protected static function whyNotHeld(?string $obstacle, string $en, string $ar): array
    {
        return match ($obstacle) {
            OdooCapability::NOT_INSTALLED => self::said(
                $en.' do not exist in this Odoo database',
                'لا توجد '.$ar.' في قاعدة بيانات أودو هذه',
            ),
            OdooCapability::NOT_PERMITTED => self::said(
                $en.' may not be read by the Odoo user this platform connects with',
                'لا يملك مستخدم أودو الذي تتصل به المنصة صلاحية قراءة '.$ar,
            ),
            OdooCapability::FIELDS_MISSING => self::said(
                $en.' are offered by this Odoo database without every field they are copied with',
                'لا تعرض قاعدة بيانات أودو هذه كل الحقول اللازمة لنسخ '.$ar,
            ),
            default => self::said(
                $en.' have not been read from Odoo for this company yet',
                'لم تُقرأ '.$ar.' من أودو لهذه الشركة بعد',
            ),
        };
    }

    /**
     * The dataset is still being read for the first time, so what is missing here may only be on
     * its way. A check about something absent has nothing to say until it is all in.
     */
    protected static function stillReading(): CheckResult
    {
        return CheckResult::notChecked(self::said(
            'Odoo is still being read for the first time, and a record missing here may only not have arrived yet.',
            'ما زالت بيانات أودو تُقرأ للمرة الأولى، وقد يكون السجل الناقص هنا لم يصل بعد فحسب.',
        ), CheckResult::OUTSIDE_COVERAGE);
    }

    /** The period holds no record of the kind this check reads. Not a clean result. */
    protected static function nothing(string $en, string $ar): CheckResult
    {
        return CheckResult::nothingToExamine(self::said($en, $ar));
    }

    /**
     * Records the check met and could not decide about, counted and explained.
     *
     * @return array{count: ?int, en: string, ar: string}
     */
    protected static function unjudged(int $count, string $en, string $ar): array
    {
        return ['count' => $count, 'en' => $en, 'ar' => $ar];
    }

    /**
     * Something the whole check did not look at, which is not a number of records.
     *
     * @return array{count: ?int, en: string, ar: string}
     */
    protected static function leftOut(bool $applies, string $en, string $ar): array
    {
        return ['count' => $applies ? null : 0, 'en' => $en, 'ar' => $ar];
    }

    /** @return array{en: string, ar: string} */
    protected static function said(string $en, string $ar): array
    {
        return ['en' => $en, 'ar' => $ar];
    }
}
