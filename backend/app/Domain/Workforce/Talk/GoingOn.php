<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Models\WorkforceMeeting;
use App\Models\WorkforceMeetingPerson;
use App\Models\WorkforceOffice;
use Carbon\CarbonImmutable;

/**
 * Which meetings really run now, for the picture of the office: in which room, and who takes part in this moment. A
 * person does who joined and has not left, and did something in it lately. An employee does while its part is worked
 * on. One that is planned or over has nobody in it, and whoever was only invited stands nowhere.
 *
 * It says who and where, and nothing of what it is about. That is for those who may open the meeting.
 */
final readonly class GoingOn
{
    /** @return list<array{meeting: int, room: string|null, kind: string, since: string, people: list<int>, employees: list<int>}> people by user, employees by deployment; one query however many there are */
    public static function in(WorkforceOffice $office): array
    {
        $lately = now()->subMinutes((int) config('premier.workforce.talk.present_minutes'));
        $takesPart = WorkforceMeetingPerson::query()->withoutGlobalScopes()->from('workforce_meeting_people as part')
            ->leftJoin('workforce_orders as work', 'work.id', '=', 'part.order_id')
            ->whereColumn('part.meeting_id', 'workforce_meetings.id')
            ->where(static fn ($any) => $any
                ->where(static fn ($person) => $person->whereNotNull('part.user_id')->whereNotNull('part.joined_at')->whereNull('part.left_at')->where('part.last_did_at', '>=', $lately))
                ->orWhere(static fn ($employee) => $employee->whereNotNull('part.deployment_id')->whereIn('work.stage', ['running', 'stopping'])));
        $collect = static fn (string $column) => (clone $takesPart)->toBase()->selectRaw("coalesce(jsonb_agg(part.{$column} order by part.id) filter (where part.{$column} is not null), '[]'::jsonb)");

        return WorkforceMeeting::query()->where('office_id', $office->id)->where('state', WorkforceMeeting::OPEN)->orderBy('id')
            ->select(['id', 'room', 'kind', 'opened_at'])->selectSub($collect('user_id'), 'present_people')->selectSub($collect('deployment_id'), 'present_employees')->toBase()->get()
            ->map(static fn (object $one): array => [
                'meeting' => (int) $one->id, 'room' => $one->room, 'kind' => (string) $one->kind, 'since' => CarbonImmutable::parse($one->opened_at)->utc()->toIso8601ZuluString(),
                'people' => array_map(intval(...), json_decode((string) $one->present_people, true, 4, JSON_THROW_ON_ERROR)), 'employees' => array_map(intval(...), json_decode((string) $one->present_employees, true, 4, JSON_THROW_ON_ERROR)),
            ])->all();
    }
}
