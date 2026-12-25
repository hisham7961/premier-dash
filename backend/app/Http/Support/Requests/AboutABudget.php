<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Domain\Strategy\Spend\BudgetDesk;
use App\Models\Approval;
use App\Models\ResearchBudget;

/**
 * A budget of research. Its bounds are signed in both languages one after the other (`BudgetDesk::inLines`),
 * and whoever answers reads them in one.
 */
final class AboutABudget implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        $said->words('about', self::title($request, $asked))
            ->money('budget', $asked['budget'] ?? null, $asked['currency'] ?? null)
            ->words('reaches', self::work($asked['scope'] ?? null))
            ->items('assumptions', self::bounds(array_map(strval(...), array_values((array) ($asked['assumptions'] ?? [])))))
            ->person('responsible', $asked['responsible_id'] ?? null)
            ->day('until', $asked['until'] ?? null)
            ->typed('version', $asked['version'] ?? null);
    }

    /**
     * What was signed is in Arabic. Where the budget still says the same, it is said in either language.
     *
     * @param  array<string, mixed>  $asked
     * @return array{en: string, ar: string}|null
     */
    public static function title(Approval $request, array $asked): ?array
    {
        $signed = trim((string) ($asked['title'] ?? ''));

        if ($signed === '') {
            return null;
        }

        $budget = ResearchBudget::query()->find($request->subject_id);
        $now = $budget === null ? null : self::inBoth(static fn (string $language): string => (string) __('strategy_spend.approval.title', ['work' => BudgetDesk::workOf($budget, $language)], $language));

        return $now !== null && $now['ar'] === $signed ? $now : ['en' => $signed, 'ar' => $signed];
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
        $half = intdiv(count($lines), 2);

        // The same bounds in the same order twice, or not of this desk: then each as it was signed.
        return $half * 2 !== count($lines)
            ? array_map(static fn (string $line): array => ['en' => $line, 'ar' => $line], $lines)
            : array_map(static fn (string $arabic, string $english): array => ['en' => $english, 'ar' => $arabic], array_slice($lines, 0, $half), array_slice($lines, $half));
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
