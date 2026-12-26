<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use App\Domain\Ai\Budget\Bound;
use App\Domain\Ai\Budget\ChargedTo;
use App\Domain\Ai\Budget\NamesTheAccount;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Models\AiBudget;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforcePurse;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Log\Context\Repository;
use Illuminate\Support\Facades\Context;

/**
 * On whose account a model is asked at this moment: that of the office in scope, of the employee and the order it is
 * acting for, and of the purse that is open. No engine hands it on, so none can lose it. A job that such work puts in
 * the queue carries the numbers along ({@see handOver()}) and is charged like the work it came from.
 */
final class AccountInView implements NamesTheAccount
{
    private const CARRIED = 'workforce.account';

    /** @var list<WorkforcePurse> */
    private array $purses = [];

    private ?string $skill = null;

    /** @var array<int, array{why: string|null, again: CarbonImmutable|null}> what a purse answered last, for whoever opened it further out */
    private array $answered = [];

    public function __construct(private readonly OfficeContext $offices, private readonly WorkLimits $limits, private readonly WorkforceSwitch $switch) {}

    public function now(): ?ChargedTo
    {
        $office = $this->offices->office();

        if ($office !== null) {
            return $this->of($office, $this->offices->acting()?->deployment, $this->offices->acting()?->order, $this->purseOf($office), $this->skill);
        }

        $carried = Context::getHidden(self::CARRIED);

        return is_array($carried) && ! $this->offices->isUpkeepOfAll() ? $this->carried($carried) : null;
    }

    public function models(): ?array
    {
        $office = $this->offices->office();
        $carried = $office === null && ! $this->offices->isUpkeepOfAll() ? Context::getHidden(self::CARRIED) : null;

        return match (true) {
            $office !== null => $this->limits->modelsOf($this->offices->acting()?->deployment, $this->offices->acting()?->order),
            // Read anew: the version in force may be another than when the job was put in the queue.
            is_array($carried) => $this->limits->modelsOf(self::kept(WorkforceDeployment::class, $carried, 'deployment'), self::kept(WorkforceOrder::class, $carried, 'order')),
            default => null,
        };
    }

    /** The account of a piece of work before it is begun, or while it is looked at. */
    public function ofWork(ActingFor $acting): ChargedTo
    {
        $purse = $this->purseOf($acting->office);

        return ReadOnce::of('account of '.implode('.', [$acting->office->id, $acting->deployment?->id, $acting->order?->id, $purse?->id]), fn (): ChargedTo => $this->of($acting->office, $acting->deployment, $acting->order, $purse, $acting->order?->skill_key));
    }

    /** The purse that is open for this very work, so that one opened inside another is the same. */
    public function openFor(ActingFor $acting, ?int $run): ?WorkforcePurse
    {
        return array_find(array_reverse($this->purses), static fn (WorkforcePurse $one): bool => $one->office_id === (int) $acting->office->id && $one->deployment_id === $acting->deployment?->id
            && $one->order_id === $acting->order?->id && $one->user_id === (int) $acting->user->id && ($run === null || $one->run_id === $run));
    }

    public function opened(WorkforcePurse $purse): void
    {
        $this->purses[] = $purse;
    }

    /** A skill opens the purse of its run once more. What it is told there is what stopped the run. */
    public function answered(WorkforcePurse $purse, ?string $why, ?CarbonImmutable $again = null): void
    {
        $this->answered[(int) $purse->id] = ['why' => $why, 'again' => $again];
    }

    /** A limit that had no room for one call of the work under way. */
    public function refusedBy(AiBudget|Bound|string $full): void
    {
        ($purse = $this->purse()) === null || $this->answered($purse, is_string($full) ? $full : WhyNot::of($full));
    }

    /** @return array{why: string|null, again: CarbonImmutable|null} */
    public function answerOf(WorkforcePurse $purse): array
    {
        return $this->answered[(int) $purse->id] ?? ['why' => null, 'again' => null];
    }

    public function closed(WorkforcePurse $purse): void
    {
        unset($this->answered[(int) $purse->id]);
        $this->purses = array_values(array_filter($this->purses, static fn (WorkforcePurse $one): bool => $one->id !== $purse->id));
    }

    /** The purse pages are counted in now. */
    public function purse(): ?WorkforcePurse
    {
        $office = $this->offices->office();
        $number = $office === null ? (Context::getHidden(self::CARRIED)['purse'] ?? null) : null;

        return $office !== null ? $this->purseOf($office) : ($number === null ? null : WorkforcePurse::query()->whateverTheOffice()->find($number));
    }

    /**
     * What is asked within belongs to this skill.
     *
     * @template T
     *
     * @param  Closure(): T  $work
     * @return T
     */
    public function during(string $skill, Closure $work): mixed
    {
        $before = $this->skill;
        $this->skill = $skill;

        try {
            return $work();
        } finally {
            $this->skill = $before;
        }
    }

    /** Numbers of the work under way, for a job it puts in the queue. Somebody who only looks at an office begins no account. */
    public function handOver(Repository $along): void
    {
        $acting = $this->offices->acting();
        $purse = $acting === null ? null : $this->purseOf($acting->office);

        if ($acting !== null) {
            $along->addHidden(self::CARRIED, ['office' => (int) $acting->office->id, 'deployment' => $acting->deployment?->id, 'order' => $acting->order?->id, 'purse' => $purse?->id, 'skill' => $this->skill]);
        }
    }

    private function purseOf(WorkforceOffice $office): ?WorkforcePurse
    {
        $acting = $this->offices->acting();

        return array_find(array_reverse($this->purses), static fn (WorkforcePurse $one): bool => $one->office_id === (int) $office->id
            && ($acting === null || ($one->deployment_id === $acting->deployment?->id && $one->order_id === $acting->order?->id)));
    }

    private function of(WorkforceOffice $office, ?WorkforceDeployment $deployment, ?WorkforceOrder $order, ?WorkforcePurse $purse, ?string $skill): ChargedTo
    {
        $above = $this->limits->upwardsFrom($order);
        // Whoever is at the head of it says how pressing it is. A part cannot make itself more so than the whole.
        $head = array_last($above);
        $projects = array_values(array_unique(array_filter(array_map(static fn (WorkforceOrder $one): ?int => $one->project_id === null ? null : (int) $one->project_id, $above), is_int(...))));
        $bounds = $this->limits->bounds($office, $deployment, $order, $above);

        if ($purse !== null && array_filter([$usd = $purse->most['money'] ?? null, $tokens = $purse->most['tokens'] ?? null, $calls = $purse->most['calls'] ?? null], static fn (mixed $one): bool => $one !== null) !== []) {
            $bounds[] = new Bound(Bound::RUN, (int) $purse->id, $usd, $tokens, $calls);
        }

        return new ChargedTo(
            office: (int) $office->id,
            department: $deployment?->department_id === null ? null : (int) $deployment->department_id,
            deployment: $deployment === null ? null : (int) $deployment->id,
            role: $deployment === null ? null : WorkforceEmployee::query()->withoutGlobalScopes()->whereKey($deployment->employee_id)->value('template_key'),
            project: $projects[0] ?? null,
            order: $order === null ? null : (int) $order->id,
            orders: array_map(static fn (WorkforceOrder $one): int => (int) $one->id, $above),
            run: $purse?->run_id,
            purse: $purse === null ? null : (int) $purse->id,
            skill: $skill ?? $order?->skill_key,
            urgent: in_array($head?->priority, ['high', 'urgent'], true),
            rests: ! $this->switch->worksFor($office),
            bounds: $bounds,
            projects: $projects,
        );
    }

    /**
     * Everything is read anew: between the two the office may have been stopped and a limit lowered.
     *
     * @param  array<string, mixed>  $numbers
     */
    private function carried(array $numbers): ?ChargedTo
    {
        $office = WorkforceOffice::query()->whateverTheOffice()->find($numbers['office'] ?? 0);

        return $office === null ? null : $this->of($office, self::kept(WorkforceDeployment::class, $numbers, 'deployment'), self::kept(WorkforceOrder::class, $numbers, 'order'), self::kept(WorkforcePurse::class, $numbers, 'purse'), $numbers['skill'] ?? null);
    }

    /**
     * One record a job was handed the number of, in the office it was handed with it.
     *
     * @template T of Model
     *
     * @param  class-string<T>  $model
     * @param  array<string, mixed>  $numbers
     * @return T|null
     */
    private static function kept(string $model, array $numbers, string $key): ?Model
    {
        return ($numbers[$key] ?? null) === null ? null : $model::query()->withoutGlobalScopes()->where('office_id', $numbers['office'] ?? 0)->find($numbers[$key]);
    }
}
