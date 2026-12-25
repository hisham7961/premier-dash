<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Search;

use App\Domain\Support\Reading\Folded;
use App\Domain\Workforce\Contracts\Searched;
use App\Domain\Workforce\Who;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;
use Illuminate\Support\Collection;

/** The employees, the people and the departments of an office, by their names and titles in either language. */
final readonly class FindsWhoWorksHere implements Searched
{
    public function find(WorkforceOffice $office, User $reader, string $words, int $most): array
    {
        $arabic = app()->getLocale() === 'ar';
        $say = static fn (?string $en, ?string $ar): string => (string) ($arabic ? ($ar ?? $en) : ($en ?? $ar));

        return array_values(array_filter([
            self::group('employees', $words, $most, WorkforceDeployment::query()->where('office_id', $office->id)->where('state', '!=', WorkforceDeployment::RETIRED)->with('employee')->orderBy('id')->get()
                ->filter(static fn (WorkforceDeployment $one): bool => $one->employee !== null)
                ->map(static fn (WorkforceDeployment $one): array => [
                    [$one->employee->name_en, $one->employee->name_ar, $one->employee->title_en, $one->employee->title_ar],
                    ['id' => (int) $one->id, 'title' => $say($one->employee->name_en, $one->employee->name_ar), 'to' => Who::pageOfEmployee($one), 'subtitle' => $say($one->employee->title_en, $one->employee->title_ar)],
                ])),
            self::group('people', $words, $most, WorkforcePerson::query()->where('office_id', $office->id)->with('user:id,name,is_active,deleted_at')->orderBy('id')->get()
                ->filter(static fn (WorkforcePerson $one): bool => $one->user !== null && $one->user->is_active && ! $one->user->trashed())
                ->map(static fn (WorkforcePerson $one): array => [
                    [$one->user->name, $one->title_en, $one->title_ar],
                    ['id' => (int) $one->user_id, 'title' => (string) $one->user->name, 'to' => Who::pageOfPerson((int) $one->user_id), 'subtitle' => $say($one->title_en, $one->title_ar) ?: null],
                ])),
            self::group('departments', $words, $most, WorkforceDepartment::query()->where('office_id', $office->id)->whereNull('archived_at')->orderBy('position')->orderBy('id')->get()
                ->map(static fn (WorkforceDepartment $one): array => [
                    [$one->name_en, $one->name_ar],
                    ['id' => (int) $one->id, 'title' => $say($one->name_en, $one->name_ar), 'to' => '/workforce/organisation?department='.$one->id.'&office='.$one->office_id, 'subtitle' => null],
                ])),
        ]));
    }

    /** @param  Collection<int, array{0: list<string|null>, 1: array<string, mixed>}>  $rows */
    private static function group(string $type, string $words, int $most, Collection $rows): ?FoundGroup
    {
        $found = $rows->filter(static fn (array $row): bool => str_contains(mb_strtolower(Folded::text(implode(' ', array_filter($row[0])))), $words))->values();

        return $found->isEmpty() ? null : new FoundGroup($type, ['en' => (string) __('workforce_board.found.'.$type, locale: 'en'), 'ar' => (string) __('workforce_board.found.'.$type, locale: 'ar')], $found->count(), $found->take($most)->pluck(1)->values()->all());
    }
}
