<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Models\Approval;
use App\Models\Scopes\ApprovalScope;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOfficeMember;

/** Tells whoever can decide what an office asks that it waits, once, and nobody else. What it is about is read on its page. */
final readonly class ApprovalNotices
{
    /** Longer ago and it was told, or nobody could decide it then. */
    private const MINUTES = 60;

    public function __construct(private NotificationDispatcher $dispatcher, private ApprovalGate $gate, private WorkforceSwitch $switch, private OfficeContext $offices) {}

    /** @return int how many requests were gone over */
    public function tell(): int
    {
        if (! $this->switch->isOn()) {
            return 0;
        }

        $asked = Approval::query()->withoutGlobalScope(ApprovalScope::class)->pending()->whereIn('operation', ApprovalOperation::OF_THE_WORKFORCE)
            ->where('requested_at', '>=', now()->subMinutes(self::MINUTES))->orderBy('id')->get();
        $people = $asked->isEmpty() ? collect() : User::query()->where('is_active', true)->with(['role.permissions', 'permissionOverrides', 'companyAccess'])->get();

        foreach ($asked as $one) {
            $office = $this->officeOf($one);

            foreach ($office === null ? [] : $people as $person) {
                if (OfficesInReach::whyNot($person, (int) $office->id) === null && $this->gate->mayAnswer($person, $one)) {
                    $this->tellOne($one, $office, $person);
                }
            }
        }

        return $asked->count();
    }

    private function officeOf(Approval $one): ?WorkforceOffice
    {
        return $this->offices->upkeep(static fn (): ?WorkforceOffice => WorkforceOffice::query()->with('members')->find($one->workforce_office_id ?? $one->payload['office'] ?? WorkforceOfficeMember::query()
            ->whereIn('office_id', WorkforceOffice::query()->where('legal_entity_id', $one->legal_entity_id)->select('id'))->value('office_id')));
    }

    private function tellOne(Approval $one, WorkforceOffice $office, User $person): void
    {
        $companies = $office->companyIds();
        $said = static fn (string $language): string => (string) (__('legal.approval_operation', [], $language)[$one->operation] ?? $one->operation);

        $this->dispatcher->dispatch(new Candidate(
            type: NotificationTypes::WORKFORCE_WAITS, companyId: null, dedupeKey: 'workforce_approval:'.$one->id, severity: 'info',
            title: (string) __('workforce_gov.a_decision_waits', [], 'en'), titleAr: (string) __('workforce_gov.a_decision_waits', [], 'ar'), body: $said('en'), bodyAr: $said('ar'),
            data: ['approval_id' => (int) $one->id, 'office_id' => (int) $office->id], deepLink: '/workforce/approvals/'.$one->id.'?office='.$office->id,
            onlyForUserId: (int) $person->id, ageExempt: true, announceOnFirstRun: true, legalEntityId: $companies[0],
            needsCompanies: array_values(array_unique(array_merge(...array_map(CompanyAuthority::companiesBehind(...), $companies)))),
        ), new DetectionWindow(null, now()->toImmutable()));
    }
}
