<?php

declare(strict_types=1);

namespace App\Providers\Enterprise\Life;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Connect\Contracts\HearsOfASource;
use App\Domain\Connect\Contracts\SourceNews;
use App\Domain\Connect\Runs\Its;
use App\Domain\Enterprise\Center\OpenCompanies;
use App\Domain\Enterprise\Trust\LooksAround;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Whoever may do something about it hears a month, a week and a day before a right ends, and once that a source says what
 * its connector does not describe. However often it is said again, each is told once.
 */
final readonly class TellsOfALife implements HearsOfASource
{
    public function __construct(private NotificationDispatcher $dispatcher, private Its $its) {}

    public function hear(SourceNews $news): void
    {
        $key = match ($news->kind) {
            SourceNews::AUTHORITY_ENDS => 'right_ends:'.($news->facts['right'] ?? 0).':'.($news->facts['days'] ?? 0),
            SourceNews::SHAPE_CHANGED => 'not_described:'.$news->account.':'.substr(hash('sha256', (string) json_encode([$news->dataset, $news->facts['words'] ?? [], $news->facts['missing'] ?? []])), 0, 20),
            default => null,
        };

        if ($key !== null) {
            $account = $this->accountOf($news);
            // A notice that cannot be sent is no reason to lose what was written down.
            DB::afterCommit(fn () => rescue(fn () => $this->tell($news, $account, $key)));
        }
    }

    /** What a source tells is news of the company it stands in, and its account may be held by another one. */
    private function accountOf(SourceNews $news): ConnectAccount
    {
        return $news->source === null ? ConnectAccount::query()->findOrFail($news->account) : $this->its->account(ConnectSource::query()->findOrFail($news->source));
    }

    private function tell(SourceNews $news, ConnectAccount $account, string $key): void
    {
        $isEnding = $news->kind === SourceNews::AUTHORITY_ENDS;
        $people = User::query()->where('is_active', true)->with(['role.permissions', 'permissionOverrides', 'companyAccess'])->orderBy('id')->get()
            ->filter(static fn (User $one): bool => OpenCompanies::whyNot($one, (int) $account->legal_entity_id, Permissions::ENTERPRISE_CONNECT) === null && ($isEnding || ! self::hearsItAnyway($one, $news->company)));
        $said = static fn (string $which, string $language): string => (string) trans_choice('enterprise_wire.life.'.($isEnding ? 'ends' : 'not_described').$which, (int) ($news->facts['days'] ?? 1), ['name' => $account->name], $language);

        foreach ($people as $person) {
            $this->dispatcher->dispatch(new Candidate(
                type: NotificationTypes::ENTERPRISE_SOURCE, companyId: null, dedupeKey: "enterprise_source:{$key}", severity: 'warning',
                title: $said('', 'en'), titleAr: $said('', 'ar'), body: $said('_says', 'en'), bodyAr: $said('_says', 'ar'),
                data: ['account_id' => (int) $account->id], deepLink: '/enterprise/integrations?companies='.$account->legal_entity_id,
                onlyForUserId: (int) $person->id, ageExempt: true, announceOnFirstRun: true, legalEntityId: (int) $account->legal_entity_id, needsCompanies: CompanyAuthority::companiesBehind((int) $account->legal_entity_id),
            ), new DetectionWindow(null, now()->toImmutable()));
        }
    }

    /** Whoever looks after the trust in the data of that company is told of the same word there, by {@see LooksAround}. */
    private static function hearsItAnyway(User $one, int $company): bool
    {
        return OpenCompanies::whyNot($one, $company, Permissions::ENTERPRISE_VIEW_TRUST) === null && OpenCompanies::whyNot($one, $company, Permissions::ENTERPRISE_CONNECT) === null;
    }
}
