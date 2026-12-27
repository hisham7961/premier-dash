<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Access\AuditLogger;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Models\EnterpriseHypothesis;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * What somebody thinks is behind something: with what speaks for it, what speaks against it and what would show it. It is
 * a thought until it was tried. Then it held up there and then, or it did not; "the cause" is no state of it.
 */
final readonly class Hypotheses
{
    public const FOR = 'for';

    public const AGAINST = 'against';

    private const MOST_SAID = 40;

    public function __construct(private Processes $processes, private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>|null  $seen  what goes together, as the page of the process told it
     *
     * @throws DecisionRefused
     */
    public function say(LegalEntity $company, string $process, string $thought, string $test, ?array $seen, User $by): EnterpriseHypothesis
    {
        isset($this->processes->openTo($by, $company)[$process]) || throw new DecisionRefused('no_such_process', 404);

        return DB::transaction(function () use ($company, $process, $thought, $test, $seen, $by): EnterpriseHypothesis {
            $made = EnterpriseHypothesis::query()->create(['legal_entity_id' => $company->id, 'process' => $process, 'thought' => $thought, 'test' => $test, 'seen' => $seen, 'evidence' => [], 'said_by' => $by->id])->refresh();
            $this->audit->log('enterprise.hypothesis.said', $made, [], ['process' => $process], $by);

            return $made;
        });
    }

    /** @throws DecisionRefused */
    public function evidence(EnterpriseHypothesis $one, int $version, string $side, string $said, User $by): EnterpriseHypothesis
    {
        return $this->moved($one, $version, static function (EnterpriseHypothesis $now) use ($side, $said, $by): array {
            count($now->evidence) < self::MOST_SAID || throw new DecisionRefused('enough_said');

            return ['evidence' => [...$now->evidence, ['side' => $side, 'said' => $said, 'by' => (int) $by->id, 'at' => now('UTC')->toIso8601ZuluString()]]];
        }, 'evidence', $by);
    }

    /**
     * @param  'held_up'|'refuted'  $came
     *
     * @throws DecisionRefused
     */
    public function tested(EnterpriseHypothesis $one, int $version, string $came, string $result, string $on, User $by): EnterpriseHypothesis
    {
        return $this->moved($one, $version, static fn (): array => ['state' => $came, 'result' => $result, 'tested_on' => $on, 'decided_by' => $by->id], $came, $by);
    }

    /** @throws DecisionRefused */
    public function drop(EnterpriseHypothesis $one, int $version, User $by): EnterpriseHypothesis
    {
        return $this->moved($one, $version, static fn (): array => ['state' => EnterpriseHypothesis::DROPPED, 'decided_by' => $by->id], 'dropped', $by);
    }

    /** @param  callable(EnterpriseHypothesis): array<string, mixed>  $change */
    private function moved(EnterpriseHypothesis $one, int $version, callable $change, string $word, User $by): EnterpriseHypothesis
    {
        return DB::transaction(function () use ($one, $version, $change, $word, $by): EnterpriseHypothesis {
            $now = EnterpriseHypothesis::query()->lockForUpdate()->findOrFail($one->id);
            $now->state === EnterpriseHypothesis::OPEN && $now->lock_version === $version || throw new DecisionRefused('changed_meanwhile', 409);
            $now->forceFill([...$change($now), 'lock_version' => $version + 1])->save();
            $this->audit->log('enterprise.hypothesis.'.$word, $now, [], ['process' => $now->process], $by);

            return $now;
        });
    }
}
