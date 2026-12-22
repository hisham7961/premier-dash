<?php

declare(strict_types=1);

namespace App\Http\Guardrails;

use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Domain\Reporting\Definition\ReportCatalogue;

/**
 * The thing an operation was about, by the name people know it under.
 *
 * A decision keeps codes and numbers, because a name can change. Whoever reads "held" wants to know
 * which report or which month, in their own language, and the words for that are kept in four
 * places. Null where there is nothing more to say than the operation itself.
 */
final class WhatItWasAbout
{
    /**
     * @param  array<string, mixed>  $summary  what a decision or a past operation says of itself
     * @return array{en: string, ar: string}|null
     */
    public static function named(string $operation, array $summary): ?array
    {
        return match ($operation) {
            GuardedOperation::EXPORT => self::report((string) ($summary['report'] ?? '')),
            GuardedOperation::APPROVAL => self::word('legal.approval_operation', (string) ($summary['approved_operation'] ?? '')),
            GuardedOperation::DRAFT => self::letter((string) ($summary['draft'] ?? '')),
            GuardedOperation::CLOSING, GuardedOperation::REOPENING => self::period($summary),
            default => null,
        };
    }

    /** @return array{en: string, ar: string}|null */
    private static function report(string $report): ?array
    {
        if (in_array($report, ReportCatalogue::ids(), true)) {
            $known = ReportCatalogue::get($report);

            return ['en' => $known->label, 'ar' => $known->labelAr];
        }

        // A file made from what is on a screen, which no report defines.
        return self::word('guardrails.view', $report);
    }

    /** @return array{en: string, ar: string}|null */
    private static function letter(string $draft): ?array
    {
        [$kind, $number] = [...explode(':', $draft, 2), ''];

        return $kind === 'correspondence' && $number !== '' ? self::sentence('guardrails.what.letter', ['number' => $number]) : null;
    }

    /**
     * @param  array<string, mixed>  $summary
     * @return array{en: string, ar: string}|null
     */
    private static function period(array $summary): ?array
    {
        $period = (string) ($summary['closing_period'] ?? '');

        if ($period === '') {
            return null;
        }

        $to = (string) ($summary['state'] ?? '');
        $moved = trans('guardrails.what.closing', [], 'en');

        return is_array($moved) && isset($moved[$to])
            ? self::sentence('guardrails.what.closing.'.$to, ['period' => $period])
            : ['en' => $period, 'ar' => $period];
    }

    /**
     * Looked up in the list and not by its path, because an operation's key has dots of its own.
     *
     * @return array{en: string, ar: string}|null
     */
    private static function word(string $list, string $key): ?array
    {
        $words = [];

        foreach (['en', 'ar'] as $locale) {
            $known = trans($list, [], $locale);

            if (! is_array($known) || ! is_string($known[$key] ?? null)) {
                return null;
            }

            $words[$locale] = $known[$key];
        }

        return ['en' => $words['en'], 'ar' => $words['ar']];
    }

    /**
     * @param  array<string, string>  $with
     * @return array{en: string, ar: string}
     */
    private static function sentence(string $key, array $with): array
    {
        return ['en' => (string) __($key, $with, 'en'), 'ar' => (string) __($key, $with, 'ar')];
    }
}
