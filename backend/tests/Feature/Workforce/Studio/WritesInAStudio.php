<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Studio;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Staff\EmployeeDraft;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Domain\Workforce\Studio\Beginnings;
use App\Models\User;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceDeployment as D;
use App\Models\WorkforceDeploymentVersion as V;
use App\Models\WorkforceOffice;
use Illuminate\Testing\TestResponse;
use Tests\Support\WorkforceWorld;

/** The offices, with one person who writes employees and one who approves them, in our office alone. All of it is invented. */
trait WritesInAStudio
{
    use WorkforceWorld;

    private User $writes;

    private User $appoints;

    private User $governs;

    private function openTheStudio(): void
    {
        $this->openTheOffices([P::WORKFORCE_STAFF, P::WORKFORCE_REVIEW]);
        $books = [$this->books['ours']->id];
        $this->writes = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_STAFF], $books);
        $this->appoints = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_APPOINT], $books);
        $this->governs = $this->userWith([P::WORKFORCE_VIEW, P::WORKFORCE_APPOINT, P::WORKFORCE_GOVERN], $books);
        $this->skillsAreThere();
        $this->testsSay(true);
    }

    /** @param  array<string, mixed>  $asked  as it is sent to the address of employees */
    private function begun(array $asked, ?User $by = null, ?WorkforceOffice $office = null): array
    {
        $office ??= $this->oursOffice;
        $by ??= $this->writes;

        return $this->inOffice($office, $by, static function () use ($office, $asked, $by): array {
            [$draft, $problems] = app(Beginnings::class)->asked($office, $asked);

            return $problems === [] ? app(StaffDesk::class)->draft($office, $draft, $by) : [null, $problems];
        });
    }

    private function made(array $asked, ?User $by = null): D
    {
        [$made, $problems] = $this->begun($asked + ['place' => ['responsible_user_id' => (int) $this->owner->id, 'reviewer_user_id' => (int) $this->insider->id, 'department_id' => $this->department($asked['in'] ?? 'finance')]], $by);
        $this->assertSame([], $problems);

        return $made;
    }

    private function department(string $key): int
    {
        return (int) $this->pastTheDoors(fn () => WorkforceDepartment::query()->firstOrCreate(['office_id' => $this->oursOffice->id, 'key' => $key], ['name_en' => ucfirst($key), 'name_ar' => 'قسم'])->id);
    }

    private function last(D $one): V
    {
        return $this->pastTheDoors(static fn (): V => V::query()->where('deployment_id', $one->id)->orderByDesc('number')->firstOrFail());
    }

    /** @return list<string> */
    private function moved(D $one, string $to, ?User $by = null, ?string $why = null): array
    {
        $by ??= $this->writes;

        return $this->inOffice($this->oursOffice, $by, static fn (): array => app(StaffDesk::class)->move(D::query()->findOrFail($one->id), $to, $by, $why));
    }

    /** @return list<string> */
    private function approved(D $one, User $by): array
    {
        $version = $this->last($one);

        return $this->inOffice($this->oursOffice, $by, static fn (): array => app(StaffDesk::class)->moveVersion($version, V::APPROVED, $by, D::query()->findOrFail($one->id), null, ['seen' => trim((string) $version->digest)]));
    }

    private function toReview(D $one): D
    {
        $this->assertSame([[], []], [$this->moved($one, D::TESTING), $this->moved($one, D::IN_REVIEW)]);

        return $one;
    }

    private function asks(User $who, string $how, string $where, array $with = [], ?WorkforceOffice $office = null): TestResponse
    {
        return $this->callAs($who, $how, '/api/v1/workforce/offices/'.($office ?? $this->oursOffice)->id.'/'.$where, $with);
    }
}
