<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;

/** Details a company's own record has to hold and does not, and what holds its last close back. */
final class LegalRecordsReady extends LegalRecords
{
    /** How many missing details are named before the rest are only counted. */
    private const NAMED = 6;

    public function key(): string
    {
        return 'legal_readiness';
    }

    protected function label(): string
    {
        return 'Readiness of the legal records';
    }

    protected function labelAr(): string
    {
        return 'جاهزية السجلات القانونية';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Fill in the missing details on the company\'s page in the Legal Center, and finish the steps and questions its last close still waits for.',
            'ar' => 'أكمل البيانات الناقصة في صفحة الشركة في مركز الشؤون القانونية، وأنجز الخطوات والأسئلة التي ما زال إقفالها الأخير ينتظرها.',
        ];
    }

    protected function gaps(array $lacking): array
    {
        $found = [];

        foreach ($lacking['companies'] as $company) {
            $missing = count($company['record']['missing']);

            if ($missing > 0) {
                $found[] = $this->of(
                    Finding::MEDIUM, $company, $missing > self::NAMED ? 'legal_readiness.details_some' : 'legal_readiness.details', $missing,
                    ['details_asked' => $company['record']['asked'], 'details_missing' => $missing],
                    $company['record']['link'],
                    self::names(array_slice($company['record']['missing'], 0, self::NAMED)),
                );
            }

            $closing = $company['closing'];

            if ($closing === null) {
                continue;
            }

            $evidence = ['held_back' => $closing['held_back'], 'not_known' => $closing['not_known']];
            $found[] = match (true) {
                $closing['held_back'] > 0 => $this->of(Finding::MEDIUM, $company, 'legal_readiness.closing', $closing['held_back'], $evidence, $closing['link']),
                $closing['not_known'] > 0 => $this->notKnown($company, 'legal_readiness.closing_not_known', $evidence, $closing['link']),
                default => null,
            };
        }

        return $found;
    }
}
