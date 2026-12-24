<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Scoring;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Strategy\Approval\ApprovedRecord;
use App\Domain\Strategy\Approval\HearsItIsNotAskedAnyMore;
use App\Domain\Strategy\Approval\WhatIsApproved;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\StrategyScoreModel;
use App\Models\StrategyScoreProposal;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * How the weights of a score change: somebody proposes them with a reason, somebody who may approves them,
 * and from then on they are the next version. Scores of before keep the version they were worked out by.
 */
final readonly class ChangeOfWeights implements ApprovedRecord, HearsItIsNotAskedAnyMore
{
    public const TABLE = 'strategy_score_proposals';

    /** Enough to say that one part counts a thousand times another. */
    private const HEAVIEST = '1000';

    public function __construct(private ScoreModels $models, private ScoreDesk $desk, private ApprovalGate $gate) {}

    /**
     * Ask for other weights. One is asked at a time: a new one takes the place of what still waits.
     *
     * @param  array<string, string>  $weights  by the key of the part, one for each part the score has
     * @return array{0: StrategyScoreProposal|null, 1: list<string>} and what stands in the way
     */
    public function propose(LegalEntity $company, string $model, array $weights, string $leastCoverage, string $because, User $by): array
    {
        [$now, $version] = $this->desk->inForce($model, $company);
        $declared = $this->models->get($model)->weights;
        $weights = array_map(self::plain(...), $weights);
        $problems = $this->whyNot($company, $by, $declared, $weights, $leastCoverage);

        // In the order the parts were declared in, whatever order they were sent in.
        $weights = [...array_intersect_key($declared, $weights), ...$weights];
        $changes = $problems === [] ? self::whatChanges($now, $weights, self::plain($leastCoverage)) : [];

        if ($problems === [] && $changes === []) {
            $problems[] = 'nothing_changes';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        DB::beginTransaction();

        try {
            LegalEntity::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();
            $this->letGoOfWhatWaits($company, $model, $by);

            $proposal = StrategyScoreProposal::query()->create([
                'legal_entity_id' => $company->id, 'model' => $model, 'instead_of' => $version, 'weights' => $weights,
                'least_coverage' => $leastCoverage, 'title' => mb_substr($now->nameIn(app()->getLocale()), 0, 255), 'changes' => $changes,
                'because' => $because, 'proposed_by' => $by->id, 'made_against' => self::fingerprint($now, $declared),
            ])->refresh();
            [$request, $problems] = $this->gate->request(
                ApprovalOperation::STRATEGY_SCORE_MODEL_CHANGE, $by, $this->whatIsApproved($proposal)->payload(),
                legalEntityId: (int) $company->id, subjectType: self::TABLE, subjectId: (int) $proposal->id,
                subjectVersion: (string) ($version + 1), note: $because,
            );

            if ($request === null) {
                DB::rollBack();

                return [null, $problems];
            }

            $proposal->forceFill(['approval_id' => $request->id])->save();
            DB::commit();

            return [$proposal, []];
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }
    }

    public function find(Approval $request, bool $lock = false): ?Model
    {
        return StrategyScoreProposal::query()->when($lock, static fn ($proposals) => $proposals->lockForUpdate())->find($request->subject_id);
    }

    public function whatIsApproved(Model $record): WhatIsApproved
    {
        return new WhatIsApproved(
            title: $record->title,
            version: $record->instead_of + 1,
            contentDigest: hash('sha256', json_encode([
                $record->model, $record->instead_of, $record->weights, (string) $record->least_coverage, $record->because, $record->state,
            ], JSON_THROW_ON_ERROR)),
            assumptions: $record->changes,
        );
    }

    public function preparers(Model $record): array
    {
        return [(int) $record->proposed_by];
    }

    public function objections(Model $record, User $by): array
    {
        if ($this->latestVersion($record) !== $record->instead_of) {
            return ['other_weights_hold'];
        }

        $declared = ($this->models->all()[$record->model] ?? null)?->weights;

        if ($declared === null) {
            return ['state_moved'];
        }

        [$now] = $this->desk->inForce($record->model, LegalEntity::query()->findOrFail($record->legal_entity_id));

        // Approved now, they would leave out a part the score has got since, or take the place of others than were shown.
        return array_diff_key($declared, $record->weights) === [] && array_diff_key($record->weights, $declared) === []
            && in_array($record->made_against, [null, self::fingerprint($now, $declared)], true) ? [] : ['state_moved'];
    }

    /**
     * The parts of a score and the weights that hold for them.
     *
     * @param  array<string, string>  $declared
     */
    private static function fingerprint(ScoreModel $now, array $declared): string
    {
        $parts = array_keys($declared);
        $weights = array_map(self::plain(...), $now->weights);
        sort($parts);
        ksort($weights);

        return hash('sha256', json_encode([$parts, $weights, self::plain($now->leastCoverage)], JSON_THROW_ON_ERROR));
    }

    public function decided(Model $record, Approval $decided, User $by): void
    {
        if ($decided->status !== Approval::APPROVED) {
            $record->forceFill(['state' => StrategyScoreProposal::REFUSED])->save();

            return;
        }

        StrategyScoreModel::query()->create([
            'legal_entity_id' => $record->legal_entity_id, 'model' => $record->model, 'version' => $record->instead_of + 1,
            'weights' => $record->weights, 'least_coverage' => $record->least_coverage, 'because' => $record->because,
            'changed_by' => $record->proposed_by, 'approval_id' => $decided->id,
        ]);
        $record->forceFill(['state' => StrategyScoreProposal::ADOPTED])->save();
    }

    public function notAskedAnyMore(Model $record, Approval $request, ?User $by): void
    {
        $record->forceFill(['state' => StrategyScoreProposal::WITHDRAWN])->save();
    }

    private function letGoOfWhatWaits(LegalEntity $company, string $model, User $by): void
    {
        $waits = StrategyScoreProposal::query()->where('legal_entity_id', $company->id)->where('model', $model)
            ->where('state', StrategyScoreProposal::PROPOSED)->lockForUpdate()->first();

        if ($waits !== null) {
            $this->gate->supersede((int) $waits->approval_id, $by);
            // Also where the gate could not reach it any more.
            $waits->refresh()->forceFill(['state' => StrategyScoreProposal::WITHDRAWN])->save();
        }
    }

    private function latestVersion(StrategyScoreProposal $proposal): int
    {
        return (int) (StrategyScoreModel::query()->where('legal_entity_id', $proposal->legal_entity_id)->where('model', $proposal->model)->max('version') ?? 1);
    }

    /**
     * @param  array<string, string>  $declared
     * @param  array<string, string>  $weights
     * @return list<string>
     */
    private function whyNot(LegalEntity $company, User $by, array $declared, array $weights, string $leastCoverage): array
    {
        return array_values(array_filter([
            CompanyAuthority::holdsForEntity($by, Permissions::STRATEGY_ADMINISTER, (int) $company->id) ? null : 'not_permitted',
            array_diff_key($declared, $weights) === [] && array_diff_key($weights, $declared) === [] ? null : 'every_part_a_weight',
            array_filter($weights, static fn (string $one): bool => bccomp($one, '0', 6) <= 0 || bccomp($one, self::HEAVIEST, 6) > 0) === [] ? null : 'weight_out_of_range',
            bccomp($leastCoverage, '0', 6) >= 0 && bccomp($leastCoverage, '100', 6) <= 0 ? null : 'coverage_out_of_range',
        ]));
    }

    /**
     * Each part that weighs something else, as a line for whoever is asked.
     *
     * @param  array<string, string>  $weights
     * @return list<string>
     */
    private static function whatChanges(ScoreModel $now, array $weights, string $leastCoverage): array
    {
        $lines = [];

        foreach ($weights as $part => $weight) {
            $was = $now->weights[$part] ?? null;

            if ($was === null || bccomp($was, $weight, 6) !== 0) {
                $lines[] = (string) __('strategy_core.score.changes.weight', [
                    'part' => $now->partIn($part, app()->getLocale()), 'was' => $was === null ? '0' : self::plain($was), 'now' => $weight,
                ]);
            }
        }

        if (bccomp($now->leastCoverage, $leastCoverage, 6) !== 0) {
            $lines[] = (string) __('strategy_core.score.changes.coverage', ['was' => self::plain($now->leastCoverage), 'now' => $leastCoverage]);
        }

        return $lines;
    }

    private static function plain(string $number): string
    {
        return str_contains($number, '.') ? rtrim(rtrim($number, '0'), '.') : $number;
    }
}
