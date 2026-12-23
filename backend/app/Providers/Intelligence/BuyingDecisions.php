<?php

declare(strict_types=1);

namespace App\Providers\Intelligence;

use App\Domain\Access\AuditLogger;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\WaitingChange;
use App\Domain\Intelligence\Reorder\Decision;
use App\Domain\Intelligence\Reorder\DecisionLog;
use App\Domain\Intelligence\Reorder\ReorderRecommendation;
use App\Models\Approval;
use App\Models\Product;
use App\Models\ReorderDecision;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What to buy and how much of it, decided where every other approval is.
 *
 * What is asked is the quantity, the cost and the stock behind them as the recommendation had them. Where
 * one person decides, asking and answering are one act. Where the business wants a second one, the request
 * waits, and nothing stands in the log before somebody else has answered it.
 *
 * The recommendation goes on moving. A request does not move with it: whoever approves two hundred has
 * approved two hundred, and the page says beside it what is recommended now.
 */
final readonly class BuyingDecisions implements DecisionRule
{
    /** A decision taken back. It is about no figure, so nothing is asked for it. */
    public const CLEARED = 'inventory.reorder.cleared';

    public function __construct(
        private ApprovalGate $gate,
        private DecisionLog $log,
        private AuditLogger $audit,
    ) {}

    /**
     * Decide on one product of the one company in this context.
     *
     * @param  ReorderRecommendation|Decision|null  $against  whose figures it is taken against
     * @param  string|null  $seen  the fingerprint of the request they had in front of them: with it they answer that one
     * @return array{0: ?Decision, 1: list<string>, 2: ?Approval} what was decided, or why not, and the request that waits or was refused
     */
    public function decide(
        MetricContext $context,
        Product $product,
        string $status,
        User $by,
        ReorderRecommendation|Decision|null $against,
        ?string $note = null,
        ?string $reference = null,
        ?string $seen = null,
    ): array {
        return $this->oneAtATime($product, function () use ($context, $product, $status, $by, $against, $note, $reference, $seen): array {
            $companyId = $context->companyIds[0];
            $waiting = $this->waitingAt([$companyId], [(int) $product->id])->first();

            if ($status === ReorderDecision::CLEARED) {
                return $waiting === null
                    ? [$this->clear($context, $product, $by, $note, $reference), [], null]
                    : [null, $this->gate->withdraw((int) $waiting->id, $by, $note)[1], null];
            }

            if ($seen !== null && $waiting === null) {
                return [null, ['not_pending'], null];
            }

            $refused = $status === ReorderDecision::REJECTED;
            // What somebody refuses is that it be bought, and that is what was asked.
            $asked = self::asked($companyId, $product, $refused ? ReorderDecision::APPROVED : $status, $against, $reference);
            $asksAnew = $seen === null && ($waiting === null || (! $refused && ! self::sameAs($asked, $waiting)));

            if ($asksAnew) {
                if ($waiting !== null) {
                    // It was asked over figures that are no longer the ones, and nobody answers it any more.
                    $this->gate->supersede((int) $waiting->id, $by);
                }

                [$waiting, $problems] = $this->gate->request(
                    ApprovalOperation::REORDER_APPROVE, $by, $asked,
                    companyId: $companyId, subjectType: Product::class, subjectId: (int) $product->id,
                    note: $refused ? null : $note,
                );

                if ($waiting === null) {
                    return [null, $problems, null];
                }
            }

            if (! $refused && $seen === null && ! $this->gate->mayAnswer($by, $waiting)) {
                return [null, [], $waiting];
            }

            [$id, $seen] = [(int) $waiting->id, $seen ?? (string) $waiting->payload_digest];
            [$answered, $problems] = $refused
                ? $this->gate->reject($id, $by, $seen, $note)
                : $this->gate->approve($id, $by, $seen, $asksAnew ? null : $note);

            return $answered === null ? [null, $problems, $waiting] : [$this->standing($context, $product), [], null];
        });
    }

    /**
     * Mark what was approved as ordered, on that approval, where there is one nobody has used.
     *
     * Only for the figures it was given for. Another quantity is another decision, and null says so.
     *
     * @param  string|null  $quantity  the one they had in front of them, where their page says
     * @return array{0: ?Decision, 1: list<string>, 2: ?Approval}|null as {@see self::decide()} answers
     */
    public function order(MetricContext $context, Product $product, User $by, ?string $quantity, ?string $note = null, ?string $reference = null): ?array
    {
        return $this->oneAtATime($product, function () use ($context, $product, $by, $quantity, $note, $reference): ?array {
            $stands = $this->standing($context, $product);

            if ($stands?->status !== ReorderDecision::APPROVED || ($quantity !== null && $stands->figures()['quantity'] !== $quantity)) {
                return null;
            }

            $reference ??= $stands->reference;

            if ($stands->approvalId === null) {
                // Approved before there was a gate to ask. It holds for what it was given for, and goes through it now.
                return $this->decide($context, $product, ReorderDecision::ORDERED, $by, $stands, $note, $reference);
            }

            // The figures as the log has them, so that an approval covers what it was given for and nothing else.
            $approval = Approval::query()->usable()->find($stands->approvalId);
            $used = $approval === null ? null : $this->gate->consume(
                ApprovalOperation::REORDER_APPROVE, (int) $approval->id, $by, [...(array) $approval->payload, ...$stands->figures()], 'product:'.$product->id,
            )[0];

            if ($used === null) {
                return null;
            }

            $this->write($used, ReorderDecision::ORDERED, $by, $note, $reference);

            return [$this->standing($context, $product), [], null];
        });
    }

    /**
     * What waits for an answer at these companies, the latest first.
     *
     * @param  list<int>  $companyIds
     * @param  list<int>  $productIds  empty for every product
     * @return Collection<int, Approval>
     */
    public function waitingAt(array $companyIds, array $productIds = []): Collection
    {
        return Approval::query()->pending()->forOperation(ApprovalOperation::REORDER_APPROVE)
            ->where('subject_type', Product::class)
            ->whereIn('company_id', $companyIds)
            ->when($productIds !== [], static fn (Builder $one): Builder => $one->whereIn('subject_id', $productIds))
            ->with('requester:id,name')->orderByDesc('id')->get();
    }

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        // Either answer is written down about the product.
        return Product::query()->whereKey($request->subject_id)->exists() ? [] : [WaitingChange::MOVED_SINCE];
    }

    public function decided(Approval $decided, User $by): void
    {
        $asked = (array) $decided->payload;
        $status = $decided->isApproved() ? (string) $asked['decision'] : ReorderDecision::REJECTED;
        // What whoever asked wrote is theirs, and is repeated under the decision only where that is theirs as well.
        $note = $decided->decision_note ?? ((int) $decided->requested_by === (int) $by->id ? $decided->request_note : null);

        $this->write($decided, $status, $by, $note, $asked['reference'] ?? null);

        if ($status === ReorderDecision::ORDERED) {
            $this->gate->consume(ApprovalOperation::REORDER_APPROVE, (int) $decided->id, $by, $asked, 'product:'.$asked['product_id']);
        }
    }

    /** @return array<string, mixed> */
    private static function asked(int $companyId, Product $product, string $decision, ReorderRecommendation|Decision|null $against, ?string $reference): array
    {
        return [
            'company_id' => $companyId,
            'product_id' => (int) $product->id,
            'product' => (string) $product->name,
            'unit' => $against instanceof ReorderRecommendation ? $against->position->unit : null,
            'decision' => $decision,
            ...($against instanceof Decision ? $against->figures() : Decision::figuresOf($against)),
            'reference' => $reference,
        ];
    }

    /**
     * Whether this is what was asked for already. A reference is part of it only where one is given.
     *
     * @param  array<string, mixed>  $asked
     */
    private static function sameAs(array $asked, Approval $waiting): bool
    {
        $asked['reference'] ??= ((array) $waiting->payload)['reference'] ?? null;

        return ApprovalDigest::matches($asked, (string) $waiting->payload_digest);
    }

    private function write(Approval $answered, string $status, User $by, ?string $note, ?string $reference): void
    {
        $asked = (array) $answered->payload;

        $this->log->keep(
            (int) $answered->id, (int) $asked['company_id'], (int) $asked['product_id'], $status, $by,
            array_intersect_key($asked, Decision::figuresOf(null)), $note, $reference,
        );
    }

    private function clear(MetricContext $context, Product $product, User $by, ?string $note, ?string $reference): ?Decision
    {
        $companyId = $context->companyIds[0];
        $cleared = $this->log->record($context, $companyId, (int) $product->id, ReorderDecision::CLEARED, $by, $note, $reference);

        $this->audit->log(self::CLEARED, $product, context: ['decision_id' => $cleared?->id], actor: $by, companyId: $companyId);

        return $cleared;
    }

    private function standing(MetricContext $context, Product $product): ?Decision
    {
        return $this->log->history($context->companyIds[0], (int) $product->id, $context, 1)[0] ?? null;
    }

    /**
     * Two people deciding on one product at once are taken one after the other.
     *
     * @template T
     *
     * @param  Closure(): T  $act
     * @return T
     */
    private function oneAtATime(Product $product, Closure $act): mixed
    {
        return DB::transaction(static function () use ($product, $act): mixed {
            DB::select('select pg_advisory_xact_lock(hashtext(?), ?)', ['reorder_decisions', $product->id]);

            return $act();
        });
    }
}
