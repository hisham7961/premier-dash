<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Access\CompanyContext;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Models\Approval;
use App\Models\WorkforceDeployment;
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
        if (in_array($request->operation, [ApprovalOperation::WORKFORCE_PLAN_START, ApprovalOperation::WORKFORCE_DELIVERABLE_ACCEPT], true)) {
            // A request about a project carries what the project is called.
            $with = ['title' => (string) ($request->payload['purpose'] ?? ''), 'number' => (string) $request->subject_version];
            $key = 'workforce_gov.about.'.($request->operation === ApprovalOperation::WORKFORCE_PLAN_START ? 'plan' : 'result');

            return ['en' => (string) __($key, $with, 'en'), 'ar' => (string) __($key, $with, 'ar')];
        }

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
