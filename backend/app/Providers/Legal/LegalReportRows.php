<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Reporting\Definition\LegalReports;
use App\Domain\Reporting\Definition\RuleReports;

/** Every report out of the legal record, each from whoever knows its part of it. */
final readonly class LegalReportRows implements LegalReports
{
    public function __construct(
        private RuleReports $rules,
        private RelatedDealingsRows $dealings,
        private TransferPricingRows $pricing,
        private RegisterRows $registers,
    ) {}

    public function answers(string $report): bool
    {
        return $this->rules->answers($report) || $this->dealings->answers($report)
            || $this->pricing->answers($report) || $this->registers->answers($report);
    }

    public function unmet(string $report, string $from, string $to): ?array
    {
        return $this->whoAnswers($report)->unmet($report, $from, $to);
    }

    public function rows(string $report, string $from, string $to): array
    {
        return $this->whoAnswers($report)->rows($report, $from, $to);
    }

    public function about(string $report, string $from, string $to, bool $arabic): array
    {
        return $this->whoAnswers($report)->about($report, $from, $to, $arabic);
    }

    private function whoAnswers(string $report): LegalReports
    {
        return match (true) {
            $this->dealings->answers($report) => $this->dealings,
            $this->pricing->answers($report) => $this->pricing,
            $this->registers->answers($report) => $this->registers,
            default => $this->rules,
        };
    }
}
