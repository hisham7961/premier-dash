<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Domain\Legal\Monitoring\Watch\LimitWatcher;
use App\Domain\Support\PeriodName;
use App\Models\LegalMonitoringFinding;
use App\Models\LegalRuleVersion;

/**
 * What is said of each limit a look found to be passed: which one it is, on which day it was passed, and
 * the last day to register where a rule sets one.
 *
 * Never how much was sold. Whoever may read that opens the page about limits.
 */
final class LimitsPassed
{
    /** More of them than this are counted and not named. */
    private const NAMED = 3;

    /**
     * @param  iterable<LegalMonitoringFinding>  $findings
     * @return array<int, list<array{en: string, ar: string}>> by the finding, for those about limits that were passed
     */
    public static function in(iterable $findings): array
    {
        $about = [];

        foreach ($findings as $finding) {
            if ($finding->code === LimitWatcher::PASSED && count($finding->about) <= self::NAMED) {
                $about[(int) $finding->id] = $finding->about;
            }
        }

        if ($about === []) {
            return [];
        }

        $versions = LegalRuleVersion::query()->with('rule:id,title,title_ar')->whereKey(array_column(array_merge(...array_values($about)), 'id'))->get()->keyBy('id');

        return array_map(static fn (array $limits): array => array_values(array_filter(array_map(static function (array $limit) use ($versions): ?array {
            $rule = $versions->get($limit['id'])?->rule;

            return $rule === null ? null : [
                'en' => self::said($limit, (string) $rule->title, 'en'),
                'ar' => self::said($limit, (string) ($rule->title_ar ?: $rule->title), 'ar'),
            ];
        }, $limits))), $about);
    }

    /** @param  array<string, mixed>  $limit */
    private static function said(array $limit, string $title, string $locale): string
    {
        $on = $limit['passed_on'] ?? null;
        $by = $limit['register_by'] ?? null;
        $passed = $on === null ? $title : (string) __('monitoring.limit_passed.'.(($limit['is_exact'] ?? false) === true ? 'on' : 'by'), [
            'limit' => $title, 'day' => PeriodName::day((string) $on, $locale),
        ], $locale);

        return $by === null ? $passed : (string) __('monitoring.limit_passed.register', ['passed' => $passed, 'day' => PeriodName::day((string) $by, $locale)], $locale);
    }
}
