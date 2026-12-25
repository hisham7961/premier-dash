<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Rhythm;

use App\Domain\Strategy\Contracts\Change;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Domain\Workforce\Contracts\Triggers;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Models\LegalEntity;
use App\Models\WorkforceOffice;

/**
 * What the older centers tell each other of a company, told on to the offices it belongs to. That books were read is
 * not taken from here: {@see WhatIsLookedFor} sees it also where the strategic center is off.
 */
final readonly class HearsForTheWorkforce implements HearsOfAChange
{
    private const AS = [
        Change::LAW => TriggerCatalogue::LAW_CHANGED, Change::PUBLIC => TriggerCatalogue::PUBLIC_CHANGED, Change::PROFILE => TriggerCatalogue::FACT_NEW, Change::EVIDENCE => TriggerCatalogue::FACT_NEW,
    ];

    public function __construct(private Triggers $triggers, private OfficeContext $offices) {}

    public function changed(LegalEntity $company, Change $change): void
    {
        $trigger = self::AS[$change->kind] ?? null;

        if ($trigger === null) {
            return;
        }

        foreach (self::officesOf($this->offices, (int) $company->id) as $office) {
            $this->triggers->heard(new Heard($office, $trigger, implode(':', [$change->kind, $company->id, $change->recordType, $change->recordId, $change->at->format('U')]), $change->at, $change->recordType, $change->recordId, ['kind' => $change->kind]));
        }
    }

    /** @return list<WorkforceOffice> on, and of this company alone or of a group with it */
    public static function officesOf(OfficeContext $offices, int $company): array
    {
        return $offices->upkeep(static fn (): array => WorkforceOffice::query()->with('members')->where('state', WorkforceOffice::ON)->orderBy('id')->get()->filter(static fn (WorkforceOffice $one): bool => in_array($company, $one->companyIds(), true))->values()->all());
    }
}
