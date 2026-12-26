<?php

declare(strict_types=1);

namespace App\Providers\Enterprise\Runs;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Connect\Contracts\HearsOfASource;
use App\Domain\Connect\Contracts\SourceNews;
use App\Domain\Enterprise\Center\OpenCompanies;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Models\ConnectAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** The right of an account ended: whoever may give a new one for its company hears of it, once for this end of it. */
final readonly class TellsWhoMayRenew implements HearsOfASource
{
    public function __construct(private NotificationDispatcher $dispatcher) {}

    public function hear(SourceNews $news): void
    {
        if ($news->kind === SourceNews::AUTHORITY_ENDED) {
            $account = ConnectAccount::query()->findOrFail($news->account);
            // A notice that cannot be sent is no reason to lose what was written down.
            DB::afterCommit(fn () => rescue(fn () => $this->tell($news, $account)));
        }
    }

    private function tell(SourceNews $news, ConnectAccount $account): void
    {
        $people = User::query()->where('is_active', true)->with(['role.permissions', 'permissionOverrides', 'companyAccess'])->orderBy('id')->get()
            ->filter(static fn (User $one): bool => OpenCompanies::whyNot($one, $news->company, Permissions::ENTERPRISE_CONNECT) === null);
        $said = static fn (string $key, string $language): string => (string) __('enterprise_runs.notice.'.$key, ['name' => $account->name], $language);

        foreach ($people as $person) {
            $this->dispatcher->dispatch(new Candidate(
                type: NotificationTypes::ENTERPRISE_SOURCE, companyId: null, dedupeKey: "enterprise_source:right:{$account->id}:{$account->lock_version}", severity: 'warning',
                title: $said('right_ended', 'en'), titleAr: $said('right_ended', 'ar'), body: $said('right_ended_says', 'en'), bodyAr: $said('right_ended_says', 'ar'),
                data: ['account_id' => (int) $account->id], deepLink: '/enterprise/integrations?companies='.$news->company,
                onlyForUserId: (int) $person->id, ageExempt: true, announceOnFirstRun: true, legalEntityId: $news->company, needsCompanies: CompanyAuthority::companiesBehind($news->company),
            ), new DetectionWindow(null, now()->toImmutable()));
        }
    }
}
