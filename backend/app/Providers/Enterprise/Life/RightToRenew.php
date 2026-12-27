<?php

declare(strict_types=1);

namespace App\Providers\Enterprise\Life;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\TaskKind;
use App\Domain\Legal\Work\TaskSubject;
use App\Models\ConnectAccount;
use Illuminate\Database\Eloquent\Model;

/** Somebody has to give an account its right to read again. It stands on the board where every other piece of work stands. */
final readonly class RightToRenew implements TaskSubject
{
    public const KIND = 'enterprise.renew_right';

    public static function kind(): TaskKind
    {
        return new TaskKind(self::KIND, 'Give a source its right to read again', 'منح مصدر صلاحية القراءة من جديد', permission: Permissions::ENTERPRISE_CONNECT, givenWith: Permissions::ENTERPRISE_CONNECT, opensAgain: true);
    }

    public function scope(Model $record): array
    {
        /** @var ConnectAccount $record */
        return ['legal_entity_id' => (int) $record->legal_entity_id];
    }

    public function title(Model $record): array
    {
        /** @var ConnectAccount $record */
        return ['en' => self::said($record, 'en'), 'ar' => self::said($record, 'ar')];
    }

    private static function said(ConnectAccount $record, string $language): string
    {
        return mb_substr((string) __('enterprise_wire.life.task', ['name' => $record->name], $language), 0, 255);
    }
}
