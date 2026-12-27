<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Work\TaskKind;
use App\Domain\Legal\Work\TaskSubject;
use App\Models\EnterpriseImprovement;
use Illuminate\Database\Eloquent\Model;

/** What people do about an improvement stands on the one board of tasks: look into it, or carry it out outside. */
final readonly class ImprovementWork implements TaskSubject
{
    public const string LOOK = 'enterprise.improvement_look';

    public const string DO = 'enterprise.improvement_do';

    /** @return list<TaskKind> */
    public static function kinds(): array
    {
        return [
            new TaskKind(self::LOOK, 'Look into an improvement', 'دراسة تحسين مقترح', permission: Permissions::ENTERPRISE_VIEW_OPERATIONS, givenWith: Permissions::ENTERPRISE_IMPROVE, namesSomebody: true, opensAgain: true),
            new TaskKind(self::DO, 'Carry out an improvement', 'تنفيذ تحسين معتمد', permission: Permissions::ENTERPRISE_VIEW_OPERATIONS, givenWith: Permissions::ENTERPRISE_IMPROVE, namesSomebody: true, opensAgain: true),
        ];
    }

    public function scope(Model $record): array
    {
        /** @var EnterpriseImprovement $record */
        return ['legal_entity_id' => (int) $record->legal_entity_id];
    }

    public function title(Model $record): array
    {
        /** @var EnterpriseImprovement $record */
        $title = ImprovementTold::title($record);

        return ['en' => mb_substr($title->in('en'), 0, 255), 'ar' => mb_substr($title->in('ar'), 0, 255)];
    }
}
