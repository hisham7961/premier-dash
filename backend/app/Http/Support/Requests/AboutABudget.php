<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Domain\Research\Limits\RunAllowance;
use App\Models\Approval;

/**
 * A budget of research. Its bounds are signed in both languages one after the other (`BudgetDesk::inLines`),
 * and whoever answers reads them in one, with the names of what it is for and of what may be paid.
 */
final class AboutABudget implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        $said->words('about', self::title($asked))
            ->money('budget', $asked['budget'] ?? null, $asked['currency'] ?? null)
            ->words('reaches', self::work($asked['scope'] ?? null))
            ->items('assumptions', self::bounds(array_map(strval(...), array_values((array) ($asked['assumptions'] ?? [])))))
            ->person('responsible', $asked['responsible_id'] ?? null)
            ->day('until', $asked['until'] ?? null)
            ->typed('version', $asked['version'] ?? null);
    }

    /**
     * What was signed is in Arabic. Where it is the title such a budget is always given, it is said in either language.
     *
     * @return array{en: string, ar: string}|null
     */
    private static function title(array $asked): ?array
    {
        $signed = (string) ($asked['title'] ?? '');
        $work = self::work($asked['scope'] ?? null);

        if ($signed === '' || $work === null) {
            return $signed === '' ? null : ['en' => $signed, 'ar' => $signed];
        }

        $usual = self::inBoth(static fn (string $language): string => (string) __('strategy_spend.approval.title', ['work' => $work[$language]], $language));

        return $usual['ar'] === $signed ? $usual : ['en' => $signed, 'ar' => $signed];
    }

    /** @return array{en: string, ar: string}|null */
    private static function work(mixed $scope): ?array
    {
        return match (true) {
            ! is_string($scope) || $scope === '' => null,
            $scope === 'all' => self::inBoth(static fn (string $language): string => (string) __('strategy_spend.all_research', [], $language)),
            default => Said::listed('strategy_spend.modules', $scope),
        };
    }

    /**
     * @param  list<string>  $lines
     * @return list<array{en: string, ar: string}>
     */
    private static function bounds(array $lines): array
    {
        $paid = self::inBoth(static fn (string $language): string => (string) __('strategy_spend.paid_search', [], $language));
        $named = static fn (string $line, string $language): string => str_replace(RunAllowance::PAID_SEARCH, $paid[$language], $line);
        $half = intdiv(count($lines), 2);

        // The same bounds in the same order twice, or not of this desk: then each as it was signed.
        if ($half * 2 !== count($lines)) {
            return array_map(static fn (string $line): array => ['en' => $named($line, 'en'), 'ar' => $named($line, 'ar')], $lines);
        }

        return array_map(
            static fn (string $arabic, string $english): array => ['en' => $named($english, 'en'), 'ar' => $named($arabic, 'ar')],
            array_slice($lines, 0, $half),
            array_slice($lines, $half),
        );
    }

    /**
     * @param  callable(string): string  $say
     * @return array{en: string, ar: string}
     */
    private static function inBoth(callable $say): array
    {
        return ['en' => $say('en'), 'ar' => $say('ar')];
    }
}
