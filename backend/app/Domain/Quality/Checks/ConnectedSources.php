<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use App\Domain\Quality\SourceReadiness;

/**
 * What the conditions about connected sources share: each says how many there are in which company, who answers for it, what
 * was expected and how it is mended. Mending is a step on the page it leads to, never a second button here.
 */
abstract class ConnectedSources extends MirrorCheck
{
    /** What the connected sources are called among the datasets of this page. */
    public const DATASET = 'connected_sources';

    /** One of `enterprise_trust.quality`. */
    abstract protected function about(): string;

    /** Who answers for it: one of `enterprise_trust.owners`. */
    abstract protected function owner(): string;

    protected function severity(): string
    {
        return Finding::MEDIUM;
    }

    final public function key(): string
    {
        return 'sources_'.$this->about();
    }

    final public function permission(): string
    {
        return SourceReadiness::PERMISSION;
    }

    final public function dataset(): string
    {
        return self::DATASET;
    }

    /** The figure itself says what stands in its way, and only the one that rests on it. */
    final public function affectedMetrics(): array
    {
        return [];
    }

    final public function run(QualityScope $scope): array
    {
        if ($scope->isEmpty()) {
            return [];
        }

        $companies = array_values(array_filter(app(SourceReadiness::class)->lacking($scope->user, $scope->companyIds), static fn (array $one): bool => $one['is_read']));

        if ($companies === []) {
            return [$this->unknown(self::both('quality_no_source'))];
        }

        $found = [];

        foreach ($companies as $company) {
            $many = $company['found'][$this->about()] ?? null;
            $found[] = match (true) {
                $many === null => $this->unknown(self::both('quality_not_looked'), ['company' => $company['name']]),
                $many === 0 => null,
                default => $this->warning($this->severity(), self::both('quality_title', $this->words($company, $many)), self::both('quality_detail', $this->words($company, $many)), ['found' => $many, 'expected' => 0])->opens($company['at'][$this->about()]),
            };
        }

        $found = array_values(array_filter($found));

        return $found === [] ? [$this->clean(self::both('quality_clean'))] : $found;
    }

    protected function label(): string
    {
        return (string) __('enterprise_trust.quality.'.$this->about().'.name', [], 'en');
    }

    protected function labelAr(): string
    {
        return (string) __('enterprise_trust.quality.'.$this->about().'.name', [], 'ar');
    }

    protected function remediation(): array
    {
        return self::both('quality.'.$this->about().'.mend');
    }

    /**
     * @param  array{name: string, name_ar: string, ...}  $company
     * @return array{en: array<string, string>, ar: array<string, string>}
     */
    private function words(array $company, int $many): array
    {
        $in = fn (string $locale, string $name): array => [
            'company' => $name, 'count' => (string) $many, 'name' => (string) __('enterprise_trust.quality.'.$this->about().'.name', [], $locale), 'why' => (string) __('enterprise_trust.quality.'.$this->about().'.why', [], $locale),
            'owner' => (string) __('enterprise_trust.owners.'.$this->owner(), [], $locale),
        ];

        return ['en' => $in('en', $company['name']), 'ar' => $in('ar', $company['name_ar'])];
    }

    /**
     * @param  array{en: array<string, string>, ar: array<string, string>}  $with
     * @return array{en: string, ar: string}
     */
    private static function both(string $key, array $with = ['en' => [], 'ar' => []]): array
    {
        return ['en' => (string) __('enterprise_trust.'.$key, $with['en'], 'en'), 'ar' => (string) __('enterprise_trust.'.$key, $with['ar'], 'ar')];
    }
}
