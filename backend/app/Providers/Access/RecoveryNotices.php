<?php

declare(strict_types=1);

namespace App\Providers\Access;

use App\Domain\Access\Permissions;
use App\Domain\Access\Recovery\RecoveryNews;
use App\Domain\Legal\RecordPage;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\Detectors\BidiText;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Models\AccountRecovery;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;

/**
 * Tells the person whose account it is, and the owner with whoever else may recover accounts.
 *
 * Two notices for each move, because the two need different sentences and different things to do. The
 * one to the person names no page: they are signed out, and what they can do is on the sign-in page.
 */
final class RecoveryNotices implements RecoveryNews
{
    use BidiText;

    private const SEVERITY = [
        self::OPENED => 'warning',
        self::APPROVED => 'info',
        self::BEGUN => 'warning',
        AccountRecovery::FINISHED => 'warning',
        AccountRecovery::CONTESTED => 'danger',
        AccountRecovery::WITHDRAWN => 'info',
        AccountRecovery::REFUSED => 'info',
        AccountRecovery::EXPIRED => 'info',
    ];

    public function __construct(private readonly Container $container) {}

    public function tell(AccountRecovery $recovery, string $moment): void
    {
        $id = (int) $recovery->id;

        // Once it is written. A notice of something that was then taken back would be untrue, and one
        // that cannot be sent takes nothing back.
        DB::afterCommit(fn () => rescue(fn () => $this->send($id, $moment)));
    }

    private function send(int $id, string $moment): void
    {
        $recovery = AccountRecovery::query()->with(['user', 'openedBy', 'endedBy'])->find($id);

        if ($recovery === null) {
            return;
        }

        $dispatcher = $this->container->make(NotificationDispatcher::class);
        $window = new DetectionWindow(since: null, now: CarbonImmutable::now());

        foreach ($this->said($recovery, $moment) as $candidate) {
            $dispatcher->dispatch($candidate, $window);
        }
    }

    /** @return list<Candidate> */
    private function said(AccountRecovery $recovery, string $moment): array
    {
        // Only whoever opened it can go on from there, so it is news to nobody else.
        if ($moment === self::APPROVED) {
            return [$this->notice($recovery, $moment, 'others', toUser: (int) $recovery->opened_by)];
        }

        $toOthers = $moment === self::OPENED && $recovery->state === AccountRecovery::WAITING ? 'waiting' : 'others';

        return [$this->notice($recovery, $moment, 'yours', toUser: (int) $recovery->user_id), $this->notice($recovery, $moment, $toOthers)];
    }

    /** @param  int|null  $toUser  nobody in particular: everybody who may recover accounts, less the person it is about */
    private function notice(AccountRecovery $recovery, string $moment, string $to, ?int $toUser = null): Candidate
    {
        $yours = $to === 'yours';
        $said = fn (string $part, string $locale): string => (string) __("account_recovery.notice.{$moment}.{$to}.{$part}", [
            'whose' => self::isolated($recovery->user?->name),
            'by' => self::isolated(($moment === self::OPENED ? $recovery->openedBy : $recovery->endedBy)->name ?? __('account_recovery.notice.somebody', locale: $locale)),
            'opener' => self::isolated($recovery->openedBy->name ?? __('account_recovery.notice.somebody', locale: $locale)),
        ], $locale);

        return new Candidate(
            type: NotificationTypes::ACCOUNT_RECOVERY,
            companyId: null,
            // A second link that is used is told again. Everything else happens once.
            dedupeKey: 'account_recovery:'.$recovery->id.':'.$moment.($moment === self::BEGUN ? ':'.$recovery->links_made : ''),
            severity: self::SEVERITY[$moment],
            title: $said('title', 'en'),
            titleAr: $said('title', 'ar'),
            body: $said('body', 'en'),
            bodyAr: $said('body', 'ar'),
            data: ['recovery_id' => (int) $recovery->id, 'moment' => $moment],
            deepLink: $yours ? null : RecordPage::about($recovery),
            onlyForUserId: $toUser,
            ageExempt: true,
            announceOnFirstRun: true,
            alsoRequires: $yours ? [] : [Permissions::ADMIN_RECOVER_ACCOUNTS],
            notForUserIds: $yours ? [] : [(int) $recovery->user_id],
        );
    }
}
