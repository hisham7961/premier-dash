<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Papers;

use App\Domain\Access\AuditLogger;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Consolidation\Holding;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationGroup;
use App\Models\ConsolidationStructure;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Drafting what a group rests on, putting it up for approval and dropping it.
 *
 * Nothing here approves anything. That is the shared gate's, and what follows from it is
 * `PaperDecision`'s.
 */
final readonly class PaperDesk
{
    public function __construct(
        private Papers $papers,
        private Holding $holding,
        private ApprovalGate $gate,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  class-string<Model>  $model
     * @param  array<string, mixed>  $given
     * @param  array<string, mixed>  $also  what is not anybody's to send, such as the entry this one reverses
     * @return array{0: Model|null, 1: list<string>}
     */
    public function draft(string $model, ConsolidationGroup $group, array $given, User $by, array $also = []): array
    {
        $kind = $this->papers->of(new $model);

        if (! $this->holding->whole($group)) {
            return [null, ['unknown:consolidation_group']];
        }

        if ($group->archived_at !== null) {
            return [null, ['group_is_put_away']];
        }

        $problems = $kind->refuses($group, $given);

        if ($problems !== []) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($kind, $model, $group, $given, $by, $also): array {
            // One at a time in a group: the number is the last one and one more.
            ConsolidationGroup::query()->whereKey($group->id)->lockForUpdate()->first();
            $isEntry = $model === ConsolidationAdjustment::class;
            $number = $isEntry ? 'number' : 'version';

            // Several entries may be in hand at once. Of a version there is one, or nobody would know
            // which of two the other was drafted against.
            if (! $isEntry && $model::query()->where('consolidation_group_id', $group->id)->whereIn('status', ConsolidationStructure::OPEN)->exists()) {
                return [null, ['one_is_in_hand']];
            }

            /** @var Model $paper */
            $paper = new $model([
                'consolidation_group_id' => $group->id,
                $number => (int) $model::query()->where('consolidation_group_id', $group->id)->max($number) + 1,
                'status' => ConsolidationStructure::DRAFT,
                'prepared_by' => $by->id,
                'written_by' => [(int) $by->id],
                ...$also,
            ]);
            $kind->write($paper, $given);
            $this->note('finance.consolidation.paper_drafted', $kind, $paper, $by);

            return [$paper, []];
        });
    }

    /**
     * @param  array<string, mixed>  $given
     * @return array{0: Model|null, 1: list<string>}
     */
    public function change(Model $paper, array $given, User $by): array
    {
        return $this->whileOpen($paper, function (Paper $kind, Model $paper) use ($given, $by): array {
            $problems = $kind->refuses($paper->group, $given);

            if ($problems !== []) {
                return [null, $problems];
            }

            $kind->write($paper, $given);
            $this->touched($kind, $paper, $by);

            return [$paper, []];
        });
    }

    /**
     * A change to what a draft holds that is not the whole of it.
     *
     * @param  callable(Model): list<string>  $change
     * @return array{0: Model|null, 1: list<string>}
     */
    public function amend(Model $paper, User $by, callable $change): array
    {
        return $this->whileOpen($paper, function (Paper $kind, Model $paper) use ($by, $change): array {
            $problems = $change($paper);

            if ($problems !== []) {
                return [null, $problems];
            }

            $this->touched($kind, $paper, $by);

            return [$paper, []];
        });
    }

    /** @return array{0: Model|null, 1: list<string>} */
    public function putUp(Model $paper, User $by, ?string $note): array
    {
        return $this->whileOpen($paper, function (Paper $kind, Model $paper) use ($by, $note): array {
            $problems = $kind->missing($paper);

            if ($problems !== []) {
                return [null, $problems];
            }

            $payload = $kind->payload($paper);
            [$request, $problems] = $this->gate->request(
                $kind->operation(), $by, $payload,
                subjectType: $kind->model(), subjectId: (int) $paper->id,
                subjectVersion: (string) ($paper->version ?? $paper->number), note: $note,
                consolidationGroupId: (int) $paper->consolidation_group_id,
            );

            if ($request === null) {
                return [null, $problems];
            }

            $paper->forceFill([
                'status' => ConsolidationStructure::WAITING, 'approval_id' => $request->id, 'digest' => ApprovalDigest::of($payload),
            ])->save();

            return [$paper->unsetRelation('approval'), []];
        });
    }

    /** Dropped and kept. One that is waiting takes its request back with it. @return array{0: Model|null, 1: list<string>} */
    public function drop(Model $paper, User $by): array
    {
        if (! in_array($paper->status, ConsolidationStructure::OPEN, true)) {
            return [null, ['it_is_decided']];
        }

        return DB::transaction(function () use ($paper, $by): array {
            if (self::standingOf($paper) === ConsolidationStructure::WAITING) {
                [$taken, $problems] = $this->gate->withdraw((int) $paper->approval_id, $by);

                if ($taken === null) {
                    return [null, $problems];
                }
            } else {
                $this->note('finance.consolidation.paper_dropped', $this->papers->of($paper), $paper, $by);
            }

            $paper->forceFill(['status' => ConsolidationStructure::DISCARDED])->save();

            return [$paper, []];
        });
    }

    /** Where a paper stands. One whose request was taken back somewhere else is a draft again. */
    public static function standingOf(Model $paper): string
    {
        return $paper->isWaiting() && $paper->approval?->isPending() !== true ? ConsolidationStructure::DRAFT : (string) $paper->status;
    }

    /**
     * @param  callable(Paper, Model): array{0: Model|null, 1: list<string>}  $do
     * @return array{0: Model|null, 1: list<string>}
     */
    private function whileOpen(Model $paper, callable $do): array
    {
        return DB::transaction(function () use ($paper, $do): array {
            /** @var Model|null $now */
            $now = $paper->newQuery()->whereKey($paper->getKey())->lockForUpdate()->first();

            return match (true) {
                $now === null => [null, ['unknown:paper']],
                $now->group->archived_at !== null => [null, ['group_is_put_away']],
                self::standingOf($now) === ConsolidationStructure::WAITING => [null, ['it_is_waiting']],
                self::standingOf($now) !== ConsolidationStructure::DRAFT => [null, ['it_is_decided']],
                default => $do($this->papers->of($now), $now),
            };
        });
    }

    /** Whoever changed it last prepared it. Nobody who ever wrote in it approves it. */
    private function touched(Paper $kind, Model $paper, User $by): void
    {
        $paper->forceFill([
            'prepared_by' => $by->id, 'written_by' => $paper->preparers($by), 'status' => ConsolidationStructure::DRAFT, 'approval_id' => null, 'digest' => null,
        ])->save();
        $paper->unsetRelations();
        $this->note('finance.consolidation.paper_changed', $kind, $paper, $by);
    }

    private function note(string $act, Paper $kind, Model $paper, User $by): void
    {
        $context = ['paper' => $kind->called(), 'number' => (int) ($paper->version ?? $paper->number), 'group' => (int) $paper->consolidation_group_id];
        $head = (int) $paper->group->company_id;

        match ($act) {
            'finance.consolidation.paper_drafted' => $this->audit->log('finance.consolidation.paper_drafted', $paper, [], $context, $by, $head),
            'finance.consolidation.paper_changed' => $this->audit->log('finance.consolidation.paper_changed', $paper, [], $context, $by, $head),
            default => $this->audit->log('finance.consolidation.paper_dropped', $paper, [], $context, $by, $head),
        };
    }
}
