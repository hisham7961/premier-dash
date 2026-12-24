<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Planning;

use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\StrategyPlan;

/** What is done about the plans of a company without anybody asking. It decides nothing and approves nothing. */
final readonly class PlansAtWork
{
    public function __construct(private PlanProgress $progress, private PlanReviewing $reviews, private StrategicHealth $health) {}

    /** @return array{plans: int, read: int, unknown: int, failed?: int, left?: int} */
    public function read(Knowledge $who, Turn|\DateTimeInterface $until): array
    {
        $told = ['plans' => 0, 'read' => 0, 'unknown' => 0];

        foreach (self::inForce() as $plan) {
            if (Turn::isOver($until)) {
                $told['left'] = 1;

                break;
            }

            $read = self::orNone(fn (): array => $this->progress->read($who, $plan, $until));

            if ($read === null) {
                $told['failed'] = ($told['failed'] ?? 0) + 1;

                continue;
            }

            isset($read['is_over']) && $told['left'] = 1;
            $told = [...$told, 'plans' => $told['plans'] + 1, 'read' => $told['read'] + $read['read'], 'unknown' => $told['unknown'] + $read['unknown']];
        }

        return $told;
    }

    /** @return array{plans: int, open: int, drafts: int, failed?: int, left?: int} */
    public function review(Knowledge $who, Turn|\DateTimeInterface $until): array
    {
        $told = ['plans' => 0, 'open' => 0, 'drafts' => 0];

        foreach (self::inForce() as $plan) {
            if (Turn::isOver($until)) {
                $told['left'] = 1;

                break;
            }

            $looked = self::orNone(fn (): array => [$this->reviews->look($who, $plan)]);

            if ($looked === null) {
                $told['failed'] = ($told['failed'] ?? 0) + 1;

                continue;
            }

            [$review] = $looked;
            $told = [...$told, 'plans' => $told['plans'] + 1, 'open' => $told['open'] + ($review === null ? 0 : 1), 'drafts' => $told['drafts'] + ($review?->draft_version_id === null ? 0 : 1)];
        }

        return $told;
    }

    public function weigh(Knowledge $who): bool
    {
        return $this->health->keep($who)->value !== null;
    }

    /**
     * One plan that cannot be worked out is told and reported, and the ones after it have their turn all the same.
     *
     * @param  \Closure(): array<array-key, mixed>  $work
     * @return array<array-key, mixed>|null
     */
    private static function orNone(\Closure $work): ?array
    {
        try {
            return $work();
        } catch (\Throwable $why) {
            report($why);

            return null;
        }
    }

    /** @return iterable<StrategyPlan> */
    private static function inForce(): iterable
    {
        return StrategyPlan::query()->whateverItNeeds()->where('state', StrategyPlan::IN_FORCE)->orderBy('id')->get();
    }
}
