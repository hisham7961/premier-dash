<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Domain\Workforce\Costs\Named;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Models\Approval;
use App\Models\WorkforceBudget;

/** What an office is to be allowed to spend, in the words that were signed and, while they still hold, in both languages. */
final class AboutAnOfficeBudget implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        $said->words('about', self::title($request, $asked))
            ->money('budget', $asked['budget'] ?? null, $asked['currency'] ?? null)
            ->items('assumptions', AboutABudget::bounds(array_map(strval(...), array_values((array) ($asked['assumptions'] ?? [])))))
            ->person('responsible', $asked['responsible_id'] ?? null)
            ->day('until', $asked['until'] ?? null)
            ->typed('version', $asked['version'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $asked
     * @return array{en: string, ar: string}|null
     */
    private static function title(Approval $request, array $asked): ?array
    {
        $signed = trim((string) ($asked['title'] ?? ''));

        if ($signed === '') {
            return null;
        }

        // Whoever may read the request may read these words. Nothing else of the office comes with them.
        $now = app(OfficeContext::class)->upkeep(static function () use ($request): ?array {
            $budget = WorkforceBudget::query()->find($request->subject_id);
            $work = $budget === null ? null : app(Named::class)->budget($budget);

            return $work === null ? null : ['en' => (string) __('workforce_cost.approval.title', ['work' => $work['en']], 'en'), 'ar' => (string) __('workforce_cost.approval.title', ['work' => $work['ar']], 'ar')];
        });

        return $now !== null && $now['ar'] === $signed ? $now : ['en' => $signed, 'ar' => $signed];
    }
}
