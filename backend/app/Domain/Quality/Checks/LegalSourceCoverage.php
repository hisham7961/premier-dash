<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;

/** Places a company is in that have no approved rules, and changes in the official texts nobody has settled. */
final class LegalSourceCoverage extends LegalRecords
{
    public function key(): string
    {
        return 'legal_source_coverage';
    }

    protected function label(): string
    {
        return 'Rules and official sources';
    }

    protected function labelAr(): string
    {
        return 'القواعد والمصادر الرسمية';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Register the official source of each place in the Legal Center and have its rules reviewed and approved. Until then nothing can be said about what is owed there.',
            'ar' => 'سجّل المصدر الرسمي لكل مكان في مركز الشؤون القانونية واعرض قواعده على المراجعة والاعتماد. وإلى ذلك الحين لا يمكن قول شيء عمّا يستحق فيه.',
        ];
    }

    protected function gaps(array $lacking): array
    {
        $found = [];

        foreach ($lacking['companies'] as $company) {
            $places = $company['places'];
            $without = count($places['without_rules']);
            $evidence = ['places' => $places['all'], 'places_without_rules' => $without];

            $found[] = match (true) {
                $places['all'] === 0 => $this->notKnown($company, 'legal_source_coverage.no_place', $evidence, $company['record']['link']),
                $without > 0 => $this->of(Finding::HIGH, $company, 'legal_source_coverage.without_rules', $without, $evidence, $places['link'], self::names($places['without_rules'])),
                default => null,
            };
        }

        $changes = $lacking['changes'];
        $waiting = $changes['waiting'];
        $found[] = match (true) {
            $waiting === null => $this->unknown($changes['because'])->opens($changes['link']),
            $waiting > 0 => $this->warning(
                Finding::MEDIUM,
                self::said('legal_source_coverage.changes.title', count: $waiting),
                self::said('legal_source_coverage.changes.detail', count: $waiting),
                ['changes_waiting' => $waiting],
            )->opens($changes['link']),
            default => null,
        };

        return $found;
    }
}
