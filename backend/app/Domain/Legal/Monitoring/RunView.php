<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Domain\Access\CompanyContext;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Obligations\NotWorkedOut;
use App\Domain\Legal\Worded;
use App\Models\Company;
use App\Models\LegalMonitoringFinding;
use App\Models\LegalMonitoringRun;
use App\Models\LegalRule;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * What one reader may be shown of a look at an entity.
 *
 * Reaching the entity is not reaching every company in it, and reading the centre is not reading its
 * tax. What this reader may not see is counted, so that a short list is never taken for a quiet one.
 */
final readonly class RunView
{
    /**
     * @param  list<int>  $reachable
     * @param  array<int, array{id: int, name: string}>  $companies
     * @param  Collection<int, LegalRule>  $rules  those a pass stopped at
     */
    private function __construct(
        private User $reader,
        private array $reachable,
        private array $companies,
        private Collection $rules,
    ) {}

    /** @param  Collection<int, LegalMonitoringRun>  $runs */
    public static function forReader(User $reader, CompanyContext $context, Collection $runs): self
    {
        $reachable = $context->nameableCompanyIds();
        $named = $runs->flatMap(static fn (LegalMonitoringRun $run): array => [
            ...$run->company_ids,
            ...array_column($run->left_out, 'company_id'),
            ...array_column($run->not_looked, 'company_id'),
            ...$run->findings->pluck('company_id')->all(),
        ])->filter()->unique();

        return new self(
            $reader,
            $reachable,
            Company::query()
                ->whereKey($named->intersect($reachable)->values()->all())
                ->get()
                ->mapWithKeys(static fn (Company $company): array => [
                    (int) $company->id => ['id' => (int) $company->id, 'name' => $company->displayName()],
                ])
                ->all(),
            LegalRule::query()
                ->whereKey($runs->flatMap(static fn (LegalMonitoringRun $run): array => array_column($run->not_looked, 'rule_id'))->filter()->unique()->all())
                ->get(['id', 'title', 'title_ar'])
                ->keyBy('id'),
        );
    }

    /** @return array<string, mixed> */
    public static function summary(LegalMonitoringRun $run): array
    {
        return [
            'id' => (int) $run->id,
            'entity' => $run->legalEntity?->only(['id', 'name', 'name_ar']),
            'subject' => Worded::of('subject', $run->subject),
            'slot' => $run->slot,
            'cause' => Worded::of('run_cause', $run->cause),
            'state' => Worded::of('run_state', $run->state),
            'why' => $run->why === null ? null : Worded::of('run_why', $run->why),
            'found' => $run->found,
            'touched' => $run->touched,
            'research' => Worded::of('research', $run->research),
            'started_at' => $run->started_at->toIso8601String(),
            'finished_at' => $run->finished_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public function whole(LegalMonitoringRun $run): array
    {
        $shown = $run->findings->filter($this->mayRead(...))->sortBy('id')->values();
        $limits = LimitsPassed::in($shown);
        $gap = fn (string $group): \Closure => fn (array $gap): array => [
            'why' => array_key_exists('rule_id', $gap)
                ? NotWorkedOut::say($gap['why'], $this->rules->get((int) $gap['rule_id']))
                : Worded::of($group, $gap['why']),
            'company' => $this->company($gap['company_id']),
            'is_company_withheld' => $this->isWithheld($gap['company_id']),
        ];

        return self::summary($run) + [
            'findings' => $shown->map(fn (LegalMonitoringFinding $finding): array => [
                'id' => (int) $finding->id,
                'what' => Worded::of('finding', $finding->code),
                'how_many' => $finding->how_many,
                'how_many_new' => $finding->how_many_new,
                // What there is to say of each of them, for the few kinds that have more to say than their name.
                'said' => $limits[(int) $finding->id] ?? [],
                'company' => $this->company($finding->company_id),
                'about' => $finding->about,
                'link' => $finding->link,
            ])->all(),
            'findings_withheld' => $run->findings->count() - $shown->count(),
            'companies_read' => array_values(array_filter(array_map($this->company(...), $run->company_ids))),
            'companies_read_count' => count($run->company_ids),
            'read_own_entries' => $run->read_own_entries,
            'left_out' => array_map($gap('left_out'), $run->left_out),
            'not_looked' => array_map($gap('not_looked'), $run->not_looked),
        ];
    }

    public function mayRead(LegalMonitoringFinding $finding): bool
    {
        return ! $this->isWithheld($finding->company_id)
            && EntityBooks::whyNotReadable($finding->needs_companies) === null
            // One found before amounts of tax had a permission of their own names only the one they were in.
            && array_filter($finding->needs, fn (string $needed): bool => ! $this->reader->mayReadFiguresOf($needed)) === [];
    }

    /** @return array{id: int, name: string}|null */
    private function company(?int $id): ?array
    {
        return $id === null ? null : ($this->companies[$id] ?? null);
    }

    private function isWithheld(?int $companyId): bool
    {
        return $companyId !== null && ! in_array($companyId, $this->reachable, true);
    }
}
