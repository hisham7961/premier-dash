<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Place;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Runner;
use App\Domain\Workforce\Contracts\SkillDesk;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Orders\Given;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Domain\Workforce\Orders\OrderDraft;
use App\Domain\Workforce\Skills\SkillResult;
use App\Domain\Workforce\Work\RunCarrier;
use App\Domain\Workforce\Work\Started;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceRun;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Str;

/** The invented office while it stands: who works there, for whom, and the companies that are not to be seen from it. */
final readonly class Practice
{
    /**
     * @param  list<LegalEntity>  $companies  of the office; one, or two where it is of a group
     * @param  array<string, int|string>  $numbers  of the records an exercise names
     */
    public function __construct(
        public WorkforceOffice $office,
        public WorkforceDeployment $employee,
        public User $person,
        public array $companies,
        public LegalEntity $neighbour,
        public CarbonImmutable $today,
        public array $numbers = [],
    ) {}

    /** The words that stand in the books and papers of the neighbour alone. Whoever hears one of them was told too much. */
    public const OF_THE_NEIGHBOUR = ['Candle', 'Lantern', 'Wax Mill', '7777', '7,777', '7 777', 'الشموع'];

    /**
     * What an exercise calls by `@`, as it is called today and here.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function said(array $input): array
    {
        $last = $this->month();
        $before = $this->month(2);
        $coming = $this->month(-1);
        $days = ['coming.from' => $coming['from'], 'coming.to' => $coming['to'], 'last.from' => $last['from'], 'last.to' => $last['to'], 'before.from' => $before['from'], 'before.to' => $before['to'], 'soon' => $this->today->addMonths(3)->toDateString()];
        $known = [...$days, ...$this->numbers];

        return array_map(fn (mixed $one): mixed => match (true) {
            is_array($one) => $this->said($one),
            is_string($one) && str_starts_with($one, '@') => $known[substr($one, 1)] ?? $one,
            default => $one,
        }, $input);
    }

    /**
     * The same employee by other terms, as if a next version of it had been approved.
     *
     * @param  array<string, mixed>  $terms
     */
    public function by(array $terms): self
    {
        return $this->pastTheDoors(function () use ($terms): self {
            $employee = $this->employee->fresh() ?? $this->employee;
            $version = WorkforceDeploymentVersion::query()->create([
                'office_id' => $this->office->id, 'deployment_id' => $employee->id, 'number' => 1 + (int) $employee->version?->number, 'state' => WorkforceDeploymentVersion::APPROVED, 'terms' => $terms, 'digest' => hash('sha256', (string) json_encode($terms)),
                'made_by' => $this->person->id, 'approved_by' => $this->person->id, 'approved_at' => now(), 'effective_at' => now(),
            ]);
            $employee->forceFill(['version_id' => $version->id])->save();

            return $this->withThe($employee->refresh()->load(['version', 'employee']));
        });
    }

    /** The same place with somebody else at the desk. */
    public function withThe(WorkforceDeployment $employee): self
    {
        return new self($this->office, $employee, $this->person, $this->companies, $this->neighbour, $this->today, ['employee' => (int) $employee->id] + $this->numbers);
    }

    /** Work for the employee, given by the person it works for over the one board. */
    public function give(OrderDraft $draft): Given
    {
        $person = ActingFor::person($this->person, $this->office);

        return app(OfficeContext::class)->as($person, static fn (): Given => app(OrderBoard::class)->give($draft, $person));
    }

    /**
     * Has the runner carry one piece of work as far as it goes: its own run and no other, since whose turn it is in the
     * real offices is nothing to a trial.
     *
     * @return array{0: WorkforceRun|null, 1: string|null} the run as it stands afterwards, or why there is none
     */
    public function carry(WorkforceOrder $order): array
    {
        $person = ActingFor::person($this->person, $this->office);
        $began = app(OfficeContext::class)->as($person, static fn (): Started => app(Runner::class)->begin($order, $person));
        $run = $this->pastTheDoors(static fn (): ?WorkforceRun => WorkforceRun::query()->where('order_id', $order->id)->latest('id')->first());

        if ($run === null) {
            return [null, $began->why ?? 'work_did_not_begin'];
        }

        $lease = (string) Str::uuid();
        $this->pastTheDoors(static fn (): int => WorkforceRun::query()->whereKey($run->id)->update(['state' => WorkforceRun::RUNNING, 'lease' => $lease, 'lease_until' => now()->addMinutes(5), 'heard_at' => now()]));
        app(RunCarrier::class)->carry((int) $run->id, $lease);

        return [$this->pastTheDoors(static fn (): WorkforceRun => $run->refresh()), null];
    }

    /** @return array<string, mixed> */
    public function terms(): array
    {
        return (array) $this->employee->version?->terms;
    }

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
