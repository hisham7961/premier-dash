<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;

/** Duties whose day has passed while nothing on file shows they were met, and duties nobody could decide. */
final class LegalEvidenceCoverage extends LegalRecords
{
    public function key(): string
    {
        return 'legal_evidence_coverage';
    }

    protected function label(): string
    {
        return 'Evidence behind legal duties';
    }

    protected function labelAr(): string
    {
        return 'الأدلة على الالتزامات القانونية';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Open the duties in the Legal Center and attach what shows each one was met. A duty counts as met once somebody entitled to has accepted the evidence.',
            'ar' => 'افتح الالتزامات في مركز الشؤون القانونية وأرفق ما يثبت الوفاء بكل منها. ويُحسب الالتزام مستوفى بعد أن يقبل الدليلَ من له الصلاحية.',
        ];
    }

    protected function gaps(array $lacking): array
    {
        $found = [];

        foreach ($lacking['companies'] as $company) {
            $duties = $company['duties'];
            $evidence = [
                'duties' => $duties['on_record'],
                'past_their_day' => $duties['unproved'],
                'could_not_be_decided' => $duties['undecided'],
            ];

            $found[] = $duties['unproved'] > 0
                ? $this->of(Finding::HIGH, $company, 'legal_evidence_coverage.unproved', $duties['unproved'], $evidence, $duties['unproved_link'])
                : null;
            $found[] = match (true) {
                $duties['on_record'] === 0 => $this->notKnown($company, 'legal_evidence_coverage.no_duty', $evidence, $duties['link']),
                $duties['undecided'] > 0 => $this->notKnown($company, 'legal_evidence_coverage.undecided', $evidence, $duties['undecided_link'], $duties['undecided']),
                default => null,
            };
        }

        return $found;
    }
}
