<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Studio;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Domain\Workforce\Skills\Ability;
use App\Domain\Workforce\Staff\StaffDesk;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceStaffingProposal as Answer;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What people answer to proposals. One that was put aside stays aside until something else speaks for it than did then.
 * One is taken up by whoever makes the employee, and by nothing else.
 */
final readonly class ProposalAnswers
{
    public function __construct(private Proposals $proposals, private OfficeTrail $trail, private StaffDesk $staff, private SkillCatalogue $skills) {}

    /** @return Collection<int, Answer> put aside and not taken back, by key */
    public function aside(WorkforceOffice $office): Collection
    {
        return Answer::query()->where(['office_id' => $office->id, 'answer' => Answer::PUT_ASIDE])->whereNull('taken_back_at')->with('answerer')->orderByDesc('answered_at')->get()->keyBy('key');
    }

    /** @param  array<string, mixed>  $proposal */
    public static function isAside(array $proposal, ?Answer $answer): bool
    {
        return $answer !== null && array_diff(array_column($proposal['reasons'], 'key'), $answer->reasons) === [];
    }

    /** @return list<string> */
    public function putAside(WorkforceOffice $office, string $key, string $because, User $by): array
    {
        return DB::transaction(function () use ($office, $key, $because, $by): array {
            [$proposal, $problems] = $this->standing($office, $key, $by);
            trim($because) === '' && $problems[] = 'say_why';

            if ($problems === [] && $proposal !== null) {
                $this->open($office)->where('key', $key)->update(['taken_back_by' => $by->id, 'taken_back_at' => now()]);
                $this->keep($office, $proposal, Answer::PUT_ASIDE, $by, ['because' => trim($because)]);
            }

            return $problems;
        });
    }

    /** Looks at one again that was put aside. @return list<string> */
    public function takeBack(WorkforceOffice $office, Answer $answer, User $by): array
    {
        return DB::transaction(function () use ($office, $answer, $by): array {
            $row = Answer::query()->lockForUpdate()->findOrFail($answer->id);
            $problems = array_keys(array_filter([
                'not_permitted' => ! OfficesInReach::holdsFor($by, Permissions::WORKFORCE_STAFF, $office),
                'is_not_put_aside' => $row->answer !== Answer::PUT_ASIDE || $row->taken_back_at !== null,
            ]));

            if ($problems === []) {
                $row->fill(['taken_back_by' => $by->id, 'taken_back_at' => now()])->save();
                $this->trail->write('workforce.proposal.taken_back', $office, $row, $by, ['key' => $row->key]);
            }

            return $problems;
        });
    }

    /** What a proposal says now. @return array{0: array<string, mixed>|null, 1: list<string>} */
    private function standing(WorkforceOffice $office, string $key, User $by): array
    {
        WorkforceOffice::query()->whateverTheOffice()->whereKey($office->id)->lockForUpdate()->first();
        $proposal = array_find($this->proposals->in($office, $by), static fn (array $one): bool => $one['key'] === $key);

        return [$proposal, array_keys(array_filter([
            'not_permitted' => ! OfficesInReach::holdsFor($by, Permissions::WORKFORCE_STAFF, $office),
            'proposal_is_gone' => $proposal === null,
        ]))];
    }

    /**
     * Makes the employee a proposal asks for, by the hand of whoever takes it up: the draft and the answer are written
     * together or not at all.
     *
     * @param  string|null  $role  of the employee that is made
     * @param  Closure(): array{0: WorkforceDeployment|null, 1: list<string>}  $make
     * @return array{0: WorkforceDeployment|null, 1: list<string>}
     */
    public function takeUp(WorkforceOffice $office, string $key, ?string $role, User $by, Closure $make): array
    {
        return DB::transaction(function () use ($office, $key, $role, $by, $make): array {
            [$proposal, $problems] = $this->standing($office, $key, $by);

            if ($problems === [] && ($proposal['kind'] !== Proposals::APPOINT || $proposal['role'] !== $role)) {
                $problems = ['proposal_asks_for_another'];
            }

            [$made, $problems] = $problems === [] ? $make() : [null, $problems];

            if ($made !== null) {
                $this->takenUp($office, $proposal, $made, $by);
            }

            return [$made, $problems];
        });
    }

    /**
     * Drafts the version that one who is there would work by with what its role has learned: its own terms, and beside them
     * the skills that are new and the rights the role has. It works by the terms it had until somebody has tested, reviewed
     * and approved that draft.
     *
     * @return list<string>
     */
    public function renew(WorkforceOffice $office, string $key, User $by): array
    {
        return DB::transaction(function () use ($office, $key, $by): array {
            [$proposal, $problems] = $this->standing($office, $key, $by);

            if ($problems === [] && $proposal['kind'] !== Proposals::RENEW) {
                $problems = ['proposal_asks_for_another'];
            }

            if ($problems !== []) {
                return $problems;
            }

            $employee = WorkforceDeployment::query()->with('version')->where('office_id', $office->id)->findOrFail($proposal['deployments'][0]);
            $terms = (array) $employee->version?->terms;
            $role = TemplateCatalogue::get($proposal['role']);
            [, $problems] = $this->staff->newVersion($employee, [
                'skills' => [...array_values((array) ($terms['skills'] ?? [])), ...array_map(fn (string $one): array => ['key' => $one, 'version' => $this->skills->get($one)?->definition()->version], $proposal['skills'])],
                'permissions' => array_values(array_unique([...(array) ($terms['permissions'] ?? []), ...array_intersect($role->permissions ?? [], $this->rightsOf($proposal['skills']))])),
            ], $by, __('workforce_studio.renewed', ['version' => $role?->version]));

            if ($problems === []) {
                $this->takenUp($office, $proposal, $employee, $by);
            }

            return $problems;
        });
    }

    /**
     * @param  list<string>  $skills
     * @return list<string> what these may ask for, and nothing the role has for something else
     */
    private function rightsOf(array $skills): array
    {
        return array_merge(...array_map(fn (string $one): array => ($its = $this->skills->get($one)) instanceof Ability ? $its->mayUse() : (array) $its?->definition()->permissions, $skills));
    }

    /** @param  array<string, mixed>  $proposal */
    private function takenUp(WorkforceOffice $office, array $proposal, WorkforceDeployment $employee, User $by): void
    {
        $this->open($office)->where('key', $proposal['key'])->update(['taken_back_by' => $by->id, 'taken_back_at' => now()]);
        $this->keep($office, $proposal, Answer::TAKEN_UP, $by, ['deployment_id' => $employee->id]);
    }

    /** @return Builder<Answer> */
    private function open(WorkforceOffice $office): Builder
    {
        return Answer::query()->where(['office_id' => $office->id, 'answer' => Answer::PUT_ASIDE])->whereNull('taken_back_at');
    }

    /**
     * @param  array<string, mixed>  $proposal
     * @param  array<string, mixed>  $with
     */
    private function keep(WorkforceOffice $office, array $proposal, string $answer, User $by, array $with): void
    {
        $row = Answer::query()->create([
            'office_id' => $office->id, 'key' => $proposal['key'], 'answer' => $answer, 'reasons' => array_column($proposal['reasons'], 'key'),
            'said' => ['kind' => $proposal['kind'], 'role' => $proposal['role'], 'deployments' => $proposal['deployments'], 'reasons' => $proposal['reasons']],
            'answered_by' => $by->id, 'answered_at' => now(),
        ] + $with);
        $this->trail->write($answer === Answer::PUT_ASIDE ? 'workforce.proposal.put_aside' : 'workforce.proposal.taken_up', $office, $row, $by, ['key' => $proposal['key']]);
    }
}
