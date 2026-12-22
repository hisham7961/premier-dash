<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\LegalReadiness;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;

/**
 * What the three conditions about the legal records share.
 *
 * Every gap is a warning and none is a confirmed fault: a duty nobody has shown to be met is not a
 * breach, and a place without approved rules is not a company in order. No figure out of the books is
 * wrong because of one, so none names a metric.
 */
abstract class LegalRecords extends MirrorCheck
{
    /** What the legal records are called among the datasets of this page. */
    public const DATASET = 'legal_records';

    final public function permission(): string
    {
        return LegalReadiness::PERMISSION;
    }

    final public function dataset(): string
    {
        return self::DATASET;
    }

    final public function affectedMetrics(): array
    {
        return [];
    }

    final public function run(QualityScope $scope): array
    {
        if ($scope->isEmpty()) {
            return [];
        }

        $lacking = app(LegalReadiness::class)->lacking($scope->user, $scope->companyIds);

        if ($lacking['companies'] === []) {
            return [$this->unknown(self::said('nobody_on_record'))];
        }

        $found = array_values(array_filter($this->gaps($lacking)));

        return $found === [] ? [$this->clean(self::said($this->key().'.clean'))] : $found;
    }

    /**
     * @param  array{companies: list<array<string, mixed>>, changes: array{waiting: int|null, because: array{en: string, ar: string}|null, link: string}}  $lacking
     * @return list<Finding|null>
     */
    abstract protected function gaps(array $lacking): array;

    /**
     * A gap in one company's records, named after the company in the language it is read in.
     *
     * @param  array<string, mixed>  $company
     * @param  array<string, mixed>  $evidence
     * @param  array{0: string, 1: string}  $names  what is missing, in both languages
     */
    protected function of(string $severity, array $company, string $words, int $count, array $evidence, string $link, array $names = ['', '']): Finding
    {
        return $this->warning(
            $severity,
            self::said($words.'.title', $company, $count, $names),
            self::said($words.'.detail', $company, $count, $names),
            $evidence,
        )->opens($link);
    }

    /**
     * Something about one company nobody could tell.
     *
     * @param  array<string, mixed>  $company
     * @param  array<string, mixed>  $evidence
     */
    protected function notKnown(array $company, string $words, array $evidence, string $link, ?int $count = null): Finding
    {
        return $this->unknown(self::said($words, $company, $count), $evidence)->opens($link);
    }

    /**
     * @param  array<string, mixed>|null  $about  the company it is about
     * @param  array{0: string, 1: string}  $listed
     * @return array{en: string, ar: string}
     */
    protected static function said(string $key, ?array $about = null, ?int $count = null, array $listed = ['', '']): array
    {
        $in = static function (string $locale, ?string $company, string $names) use ($key, $count): string {
            return $count === null
                ? (string) __('quality_legal.'.$key, compact('company', 'names'), $locale)
                : trans_choice('quality_legal.'.$key, $count, compact('company', 'names', 'count'), $locale);
        };

        return ['en' => $in('en', $about['name'] ?? null, $listed[0]), 'ar' => $in('ar', $about['name_ar'] ?? null, $listed[1])];
    }

    /**
     * Names one after another, as each language writes a list.
     *
     * @param  list<array{name: string, name_ar: string}>  $named
     * @return array{0: string, 1: string}
     */
    protected static function names(array $named): array
    {
        return [implode(', ', array_column($named, 'name')), implode('، ', array_column($named, 'name_ar'))];
    }
}
