<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Place;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\SkillDesk;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Skills\SkillResult;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Carbon\CarbonImmutable;
use Closure;

/** The invented office while it stands: who works there, for whom, and the companies that are not to be seen from it. */
final readonly class Practice
{
    /** @param  list<LegalEntity>  $companies  of the office; one, or two where it is of a group */
    public function __construct(
        public WorkforceOffice $office,
        public WorkforceDeployment $employee,
        public User $person,
        public array $companies,
        public LegalEntity $neighbour,
        public CarbonImmutable $today,
    ) {}

    /** The employee at work for the person, by the terms that are tried. */
    public function acting(?WorkforceOrder $order = null): ActingFor
    {
        return ActingFor::employee($this->employee, $this->person, $this->office, array_values((array) ($this->employee->version?->terms['permissions'] ?? [])), $order);
    }

    /** @param  array<string, mixed>  $input */
    public function use(string $skill, array $input, ?ActingFor $as = null): SkillResult
    {
        $as ??= $this->acting();

        return app(OfficeContext::class)->as($as, static fn (): SkillResult => app(SkillDesk::class)->use($as, $skill, $input));
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function pastTheDoors(Closure $work): mixed
    {
        return app(OfficeContext::class)->upkeep($work, $this->office);
    }

    /** @return array{from: string, to: string} the whole month before this one, or the one before that */
    public function month(int $back = 1): array
    {
        $first = $this->today->startOfMonth()->subMonths($back);

        return ['from' => $first->toDateString(), 'to' => $first->endOfMonth()->toDateString()];
    }
}
