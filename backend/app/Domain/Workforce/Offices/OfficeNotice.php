<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Offices;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Support\ReadOnce;
use App\Models\User;
use App\Models\WorkforceOffice;

/** One person is told one thing of an office, once for its key, and only while the office is open to them. */
final readonly class OfficeNotice
{
    public function __construct(private NotificationDispatcher $dispatcher) {}

    /**
     * @param  array{en: string, ar: string}  $title
     * @param  array{en: string, ar: string}  $body
     * @param  array<string, int>  $data  numbers of records of this office
     */
    public function tell(WorkforceOffice $office, User $to, string $type, string $key, array $title, array $body, string $link, array $data = [], string $severity = 'info'): bool
    {
        if (OfficesInReach::whyNot($to, (int) $office->id) !== null) {
            return false;
        }

        $companies = $office->companyIds();
        $this->dispatcher->dispatch(new Candidate(
            type: $type, companyId: null, dedupeKey: $key, severity: $severity, title: $title['en'], titleAr: $title['ar'], body: $body['en'], bodyAr: $body['ar'],
            data: ['office_id' => (int) $office->id] + $data, deepLink: $link.(str_contains($link, '?') ? '&' : '?').'office='.$office->id, onlyForUserId: (int) $to->id, ageExempt: true, announceOnFirstRun: true, legalEntityId: $companies[0],
            needsCompanies: array_values(array_unique(array_merge(...array_map(CompanyAuthority::companiesBehind(...), $companies)))),
        ), new DetectionWindow(null, now()->toImmutable()));

        return true;
    }

    /** The people of an office who hold one of these. @param  list<string>  $permissions  @return list<User> */
    public static function whoHolds(WorkforceOffice $office, array $permissions): array
    {
        // One question about all of them: who they are and what they hold is read once for it.
        return ReadOnce::during(static fn (): array => User::query()->where('is_active', true)->orderBy('id')->get()
            ->tap(OfficesInReach::ahead(...))
            ->filter(static fn (User $one): bool => OfficesInReach::whyNot($one, (int) $office->id) === null && array_any($permissions, static fn (string $right): bool => OfficesInReach::holdsFor($one, $right, $office)))->values()->all());
    }
}
