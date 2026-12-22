<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationTypes;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * A date in a compliance register is near, or has passed: a permit, a visa, a trademark, a breach.
 *
 * What is due is worked out by the registers and handed in, already in words that name nobody. This
 * decides whom it reaches, the way the risk alert does: through one company the entity is verified
 * against, because that is the grant the dispatcher can check. An entity with none raises nothing.
 */
final class ComplianceDateDetector implements Detector
{
    /** @param  Closure(CarbonImmutable): iterable<array{key: string, entity: int, days: int, title: string, title_ar: string, body: string, body_ar: string, link: string, data: array<string, mixed>, requires: string|null}>  $due */
    public function __construct(private readonly Closure $due) {}

    public function type(): string
    {
        return NotificationTypes::LEGAL_DEADLINE_APPROACHING;
    }

    public function detect(DetectionWindow $window): iterable
    {
        $companies = $this->companiesByEntity();

        foreach (($this->due)($window->now) as $date) {
            $company = $companies[$date['entity']] ?? null;

            if ($company === null) {
                continue;
            }

            yield new Candidate(
                type: $this->type(),
                companyId: $company,
                dedupeKey: $date['key'],
                severity: $date['days'] <= 7 ? 'danger' : 'warning',
                title: $date['title'],
                titleAr: $date['title_ar'],
                body: $date['body'],
                bodyAr: $date['body_ar'],
                data: $date['data'],
                deepLink: $date['link'],
                days: $date['days'],
                daysComparison: 'at_most',
                ageExempt: true,
                announceOnFirstRun: true,
                legalEntityId: $date['entity'],
                // A register only some may open is announced to them and to nobody else.
                alsoRequires: $date['requires'],
            );
        }
    }

    /** @return array<int, int> The lowest verified company of each, so tomorrow answers with the same one. */
    private function companiesByEntity(): array
    {
        return DB::table('legal_entity_companies')
            ->where('link_state', 'verified')
            ->groupBy('legal_entity_id')
            ->selectRaw('legal_entity_id, min(company_id) as company_id')
            ->pluck('company_id', 'legal_entity_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }
}
