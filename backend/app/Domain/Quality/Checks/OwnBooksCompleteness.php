<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;

/**
 * Months of the books a company keeps here that are short of something, or that nobody has shown to be all
 * there. How many entries a month has is no part of it.
 */
final class OwnBooksCompleteness extends LegalRecords
{
    public function key(): string
    {
        return 'own_books';
    }

    protected function label(): string
    {
        return 'Completeness of the books kept here';
    }

    protected function labelAr(): string
    {
        return 'اكتمال الدفاتر المحفوظة هنا';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Open the months on the company\'s page in the Legal Center. Enter what the papers show, name what is missing, and have each month approved.',
            'ar' => 'افتح الأشهر في صفحة الشركة في مركز الشؤون القانونية. أدخل ما تبيّنه المستندات، وسجّل ما هو ناقص، ثم قدّم كل شهر للاعتماد.',
        ];
    }

    protected function gaps(array $lacking): array
    {
        $found = [];

        foreach ($lacking['companies'] as $company) {
            $books = $company['books'];

            if ($books === null) {
                continue;
            }

            if ($books['is_closed']) {
                $found[] = $this->notKnown($company, 'own_books.closed', [], $books['link']);

                continue;
            }

            $evidence = ['months' => $books['months'], 'months_short' => $books['short'], 'months_not_verified' => $books['unverified']];
            $found[] = $books['short'] > 0 ? $this->of(Finding::MEDIUM, $company, 'own_books.short', $books['short'], $evidence, $books['link']) : null;
            $found[] = $books['unverified'] > 0 ? $this->of(Finding::LOW, $company, 'own_books.unverified', $books['unverified'], $evidence, $books['link']) : null;
        }

        return $found;
    }
}
