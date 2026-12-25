<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Approval;

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Strategy\Board\BoardPages;
use App\Domain\Strategy\Board\DecisionApproval;
use App\Domain\Strategy\Board\Packet;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Strategy\Said;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\StrategyDecisionVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The requests of the center that wait for a yes or a no. They are the rows of the one gate, read and never
 * copied: whoever may not see what a request is about is not told that it waits.
 */
final readonly class RequestsWaiting implements SaysWhatWaits
{
    public const KIND = 'board.approval';

    private const AT_MOST = 200;

    public function __construct(private ApprovalGate $gate, private ApprovedRecords $records) {}

    public function waiting(LegalEntity $company, User $reader, PutOff $putOff): array
    {
        // Whose a request is stands in no column, so they are gone through until enough are found.
        $all = $this->pending($company)->lazyById(self::AT_MOST)->map(function (Approval $one) use ($company, $reader): ?Waiting {
            $isTheirs = $this->gate->mayAnswer($reader, $one);
            $isTheirOwn = (int) $one->requested_by === (int) $reader->id;

            return (! $isTheirs && ! $isTheirOwn) || ! $this->maySee($one, $reader) ? null : new Waiting(
                self::KIND, (int) $one->id, Said::of('strategy_board.waits.'.($isTheirs ? 'approval' : 'your_request'), ['what' => self::operation((string) $one->operation), 'title' => (string) ($one->payload['title'] ?? '')]),
                $this->severityOf($one), $one->requested_at->toDateString(), BoardPages::request((int) $one->id, (int) $company->id), isTheirs: $isTheirs,
            );
        })->filter()->remember();

        // Each for itself: those a reader asked for must not push out those they are to answer.
        return [
            ...Waiting::atMost(self::AT_MOST, $all->filter(static fn (Waiting $one): bool => $one->isTheirs), $putOff),
            ...Waiting::atMost(self::AT_MOST, $all->reject(static fn (Waiting $one): bool => $one->isTheirs), $putOff),
        ];
    }

    /** @return Builder<Approval> */
    public function pending(LegalEntity $company): Builder
    {
        return self::ofTheCenter($company)->where('status', Approval::PENDING);
    }

    /** @return Builder<Approval> */
    public static function ofTheCenter(LegalEntity $company): Builder
    {
        return Approval::query()->where('legal_entity_id', $company->id)->whereIn('operation', ApprovalOperation::OF_STRATEGY);
    }

    /** What a request is about says who may read it, where its record says so. */
    public function maySee(Approval $request, User $reader): bool
    {
        $record = $this->recordOf($request);
        $needs = self::needsOf($record);

        return $record === null || ! is_array($needs) || Packet::mayRead($reader, (int) $request->legal_entity_id, $needs);
    }

    /** @return list<string>|null null for a record that keeps no permissions of its own, as a mandate */
    public static function needsOf(?Model $record): ?array
    {
        $needs = $record !== null && array_key_exists('needs', $record->getAttributes()) ? $record->getAttribute('needs') : null;

        return is_array($needs) ? array_values($needs) : null;
    }

    public function recordOf(Approval $request): ?Model
    {
        return $this->records->for((string) $request->operation)?->find($request);
    }

    /** @return array{en: string, ar: string} */
    public static function operation(string $operation): array
    {
        $name = static fn (string $locale): string => (string) (__('legal.approval_operation', [], $locale)[$operation] ?? $operation);

        return ['en' => $name('en'), 'ar' => $name('ar')];
    }

    private function severityOf(Approval $request): string
    {
        $record = $request->operation === DecisionApproval::OPERATION ? $this->recordOf($request) : null;

        return $record instanceof StrategyDecisionVersion ? (string) $record->decision()->whateverItNeeds()->value('severity') : Severity::MEDIUM;
    }
}
