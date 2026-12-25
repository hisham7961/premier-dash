<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Access\CompanyContext;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Orders\Stage;
use App\Models\Approval;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;

/**
 * What a request of an office is about, by the name it has. Whoever may read the request may read these words, but
 * for work about a record that is kept from them, which is told without its title.
 */
final class WhatIsAsked
{
    /** @return array{en: string, ar: string}|null */
    public static function title(Approval $request): ?array
    {
        $says = match ($request->operation) {
            ApprovalOperation::WORKFORCE_VERSION_APPROVE => 'version',
            ApprovalOperation::WORKFORCE_GRANT_GIVE => 'grant',
            ApprovalOperation::WORKFORCE_WORK_APPROVE => 'work',
            default => null,
        };

        if ($says === null) {
            $given = trim((string) ($request->payload['title'] ?? ''));

            return $given === '' ? null : ['en' => $given, 'ar' => $given];
        }

        [$employee, $order] = self::read($request);
        $title = $order === null ? '' : (self::isKept($order) ? null : (string) $order->task()->withoutGlobalScopes()->value('title'));
        $said = static fn (string $language): string => trim((string) __('workforce_gov.about.'.($says === 'work' && $employee === null ? 'work_of_nobody' : $says),
            ['name' => $employee?->employee?->getAttribute('name_'.$language) ?? '', 'number' => (string) $request->subject_version, 'title' => $title ?? __('workforce_gov.about.kept', [], $language)], $language));

        return ['en' => $said('en'), 'ar' => $said('ar')];
    }

    public static function purpose(Approval $request): ?string
    {
        $order = self::read($request)[1];

        return $order === null || self::isKept($order) ? null : $order->purpose;
    }

    /** @return list<array{id: int, title: string|null, stage: string, employee: int|null}> open work of the office in scope, what runs first. A title that is kept from the reader is null */
    public static function openWork(WorkforceOffice $office, int $most): array
    {
        $settled = array_map(static fn (Stage $one): string => $one->value, array_filter(Stage::cases(), static fn (Stage $one): bool => $one->isSettled()));
        $open = WorkforceOrder::query()->where('office_id', $office->id)->whereNotIn('stage', $settled)
            ->orderByRaw('case when stage in (?, ?) then 0 else 1 end', [Stage::Running->value, Stage::Stopping->value])->orderByDesc('id')->limit($most)->get();

        return array_values($open->map(static fn (WorkforceOrder $one): array => [
            'id' => (int) $one->id, 'title' => self::isKept($one) ? null : (string) $one->task()->withoutGlobalScopes()->value('title'), 'stage' => $one->stage->value, 'employee' => $one->deployment_id,
        ])->all());
    }

    /** @return array{0: WorkforceDeployment|null, 1: WorkforceOrder|null} */
    private static function read(Approval $request): array
    {
        return app(OfficeContext::class)->upkeep(static function () use ($request): array {
            $office = (int) ($request->payload['office'] ?? 0);
            $employee = WorkforceDeployment::query()->where('office_id', $office)->with('employee')->find($request->payload['deployment'] ?? 0);
            $order = $request->operation === ApprovalOperation::WORKFORCE_WORK_APPROVE ? WorkforceOrder::query()->where('office_id', $office)->find($request->subject_id) : null;

            return [$employee, $order];
        });
    }

    private static function isKept(WorkforceOrder $order): bool
    {
        $reader = app(CompanyContext::class)->user();
        $task = $order->task()->withoutGlobalScopes()->first();

        return $reader === null || $task === null || TaskBoard::keepsFrom($task, $reader) !== [];
    }
}
