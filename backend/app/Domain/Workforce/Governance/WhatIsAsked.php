<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Access\CompanyContext;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Work\TaskBoard;
use App\Domain\Workforce\Academy\LessonDecision;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\Stage;
use App\Models\Approval;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;

/**
 * What a request of an office is about, by the name it has. Whoever may read the request may read these words, but
 * for work that is not open to them: about a record that is kept from them, or resting on a permission they do not
 * hold in its office. Of that it is told that it waits, without a word of what it is, and somebody else answers it.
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

        if (self::isAKeptLesson($request)) {
            return ['en' => (string) __('workforce_gov.about.kept', [], 'en'), 'ar' => (string) __('workforce_gov.about.kept', [], 'ar')];
        }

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

    /** @return array<array-key, array{what: string, why: string}> what the employee wants a person to agree to, as it wrote it */
    public static function questions(Approval $request): array
    {
        $order = self::read($request)[1];

        return $order === null || self::isKept($order) ? [] : (array) ($request->payload['questions'] ?? []);
    }

    /** Whether a request is about work, or about a lesson, that is not open to somebody. What else an office asks is read by whoever may read the request. */
    public static function isKeptFrom(Approval $request, User $reader): bool
    {
        if ($request->operation === ApprovalOperation::WORKFORCE_LESSON_ADOPT) {
            return LessonDecision::rests($request, $reader);
        }

        if ($request->operation !== ApprovalOperation::WORKFORCE_WORK_APPROVE) {
            return false;
        }

        $order = self::read($request)[1];

        return $order !== null && self::keepsFrom($order, $reader);
    }

    /** Whether work is not open to somebody, wherever it is asked from. */
    public static function keepsFrom(WorkforceOrder $order, User $reader): bool
    {
        $task = $order->task()->withoutGlobalScopes()->first();

        return $task === null || (! $reader->actsAsOwner() && array_diff($order->needs, OfficesInReach::heldAt($reader, (int) $order->office_id)) !== [])
            || TaskBoard::keepsFrom($task, $reader) !== [];
    }

    /** @return list<array{id: int, title: string|null, stage: string, employee: int|null}> open work of the office in scope, what runs first and all of it. A title that is kept from the reader is null */
    public static function openWork(WorkforceOffice $office, int $most): array
    {
        $settled = array_map(static fn (Stage $one): string => $one->value, array_filter(Stage::cases(), static fn (Stage $one): bool => $one->isSettled()));
        $running = WorkforceOrder::query()->where('office_id', $office->id)->whereIn('stage', [Stage::Running->value, Stage::Stopping->value])->count();
        $open = WorkforceOrder::query()->where('office_id', $office->id)->whereNotIn('stage', $settled)
            ->orderByRaw('case when stage in (?, ?) then 0 else 1 end', [Stage::Running->value, Stage::Stopping->value])->orderByDesc('id')->limit(max($most, $running))->get();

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

    /** @return string|null what is to be remembered of a lesson, for whom the lesson is open to */
    public static function better(Approval $request): ?string
    {
        return self::isAKeptLesson($request) ? null : ($request->payload['purpose'] ?? null);
    }

    private static function isAKeptLesson(Approval $request): bool
    {
        $reader = app(CompanyContext::class)->user();

        return $request->operation === ApprovalOperation::WORKFORCE_LESSON_ADOPT && ($reader === null || LessonDecision::rests($request, $reader));
    }

    private static function isKept(WorkforceOrder $order): bool
    {
        $reader = app(CompanyContext::class)->user();

        return $reader === null || self::keepsFrom($order, $reader);
    }
}
