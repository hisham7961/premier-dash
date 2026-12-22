<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace\Memory;

use App\Domain\Access\CompanyContext;
use App\Domain\Legal\RecordPage;
use App\Domain\Support\PeriodName;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalFilingSubmission;
use App\Models\User;

/**
 * What was prepared for an authority, when it was handed in and what came back.
 *
 * Three days and not one, because a return prepared in March and answered in July was neither
 * finished in March nor late in July. A filing is one company's, so whoever has lost that company
 * keeps the place of it and nothing else.
 */
final readonly class FilingsInMemory implements MemoryStore
{
    public function __construct(private CompanyContext $companies) {}

    public function kind(): string
    {
        return self::FILING;
    }

    public function events(LegalEntity $entity, User $reader, string $zone): array
    {
        $handed = static fn () => LegalFilingSubmission::query()->withoutCompanyScope()->where('legal_filing_submissions.legal_entity_id', $entity->id);

        return [
            'filing_prepared' => LegalFiling::query()->withoutCompanyScope()
                ->where('legal_filings.legal_entity_id', $entity->id)
                ->selectRaw('legal_filings.id as id, (legal_filings.created_at at time zone ?)::date as day, legal_filings.created_at as moment, true as stated', [$zone]),
            'filing_submitted' => $handed()
                ->selectRaw('legal_filing_submissions.id as id, (legal_filing_submissions.submitted_at at time zone ?)::date as day, legal_filing_submissions.submitted_at as moment, true as stated', [$zone]),
            'filing_answered' => $handed()->whereNotNull('legal_filing_submissions.outcome')
                ->selectRaw(
                    'legal_filing_submissions.id as id, '
                    .'coalesce(legal_filing_submissions.outcome_on, (legal_filing_submissions.outcome_recorded_at at time zone ?)::date) as day, '
                    .'legal_filing_submissions.outcome_recorded_at as moment, legal_filing_submissions.outcome_on is not null as stated',
                    [$zone],
                ),
        ];
    }

    public function read(string $event, array $ids, LegalEntity $entity, User $reader): array
    {
        return $event === 'filing_prepared' ? $this->filings($ids, $entity) : $this->handedIn($event, $ids, $entity);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function filings(array $ids, LegalEntity $entity): array
    {
        $out = [];

        foreach (LegalFiling::query()->withoutCompanyScope()->with(['obligation.rule', 'creator:id,name'])->whereKey($ids)->get() as $filing) {
            if ($this->companies->isGranted((int) $filing->company_id)) {
                $out[(int) $filing->id] = MemoryEntry::of(
                    title: $filing->obligation?->called(),
                    detail: self::period($filing),
                    state: MemoryEntry::state((string) $filing->status, LegalFiling::describe((string) $filing->status)),
                    by: $filing->creator?->name,
                    href: RecordPage::of(RecordPage::about($filing), (int) $entity->id),
                );
            }
        }

        return $out;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array<string, mixed>>
     */
    private function handedIn(string $event, array $ids, LegalEntity $entity): array
    {
        $answered = $event === 'filing_answered';
        $rows = LegalFilingSubmission::query()->withoutCompanyScope()
            ->with(['filing' => static fn ($query) => $query->withoutCompanyScope()->with('obligation.rule'), 'submitter:id,name', 'outcomeRecorder:id,name'])
            ->whereKey($ids)->get();
        $out = [];

        foreach ($rows as $row) {
            if ($row->filing === null || ! $this->companies->isGranted((int) $row->company_id)) {
                continue;
            }

            $out[(int) $row->id] = MemoryEntry::of(
                title: $row->filing->obligation?->called(),
                detail: self::period($row->filing),
                state: $answered ? MemoryEntry::state((string) $row->outcome, LegalFiling::describe((string) $row->outcome)) : null,
                by: ($answered ? $row->outcomeRecorder : $row->submitter)?->name,
                href: RecordPage::of(RecordPage::about($row->filing), (int) $entity->id),
            );
        }

        return $out;
    }

    /** @return array{en: string, ar: string} */
    private static function period(LegalFiling $filing): array
    {
        $days = [$filing->period_from->toDateString(), $filing->period_to->toDateString()];

        return ['en' => PeriodName::between($days[0], $days[1], 'en'), 'ar' => PeriodName::between($days[0], $days[1], 'ar')];
    }
}
