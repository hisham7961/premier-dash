<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Access\AuditLogger;
use App\Domain\Strategy\Contracts\Proposal;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\TheBoard;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Domain\Strategy\Ports\TaskAsk;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyBrief;
use App\Models\User;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Cache;

/** What comes out of a brief: work for somebody, or a question for the people who decide. Neither approves anything. */
final readonly class BriefWork
{
    public const KIND = 'strategy.office.follow';

    /** The same request again within this long is the same request. */
    private const SENT_TWICE_SECONDS = 120;

    public function __construct(private StrategyTasks $tasks, private AuditLogger $audit, private Container $parts) {}

    /** @return array{0: int|null, 1: list<string>, 2: bool} the number, what stands in the way, and whether it was there already */
    public function task(StrategyBrief $brief, TaskAsk $ask, User $by, ?User $for): array
    {
        $same = 'strategy-brief-task:'.hash('sha256', json_encode([$brief->id, $by->id, $for?->id, $ask->title, $ask->detail, $ask->targetOn], JSON_THROW_ON_ERROR));

        return Cache::lock($same.':held', 20)->block(10, function () use ($same, $brief, $ask, $by, $for): array {
            $before = Cache::get($same);

            if (is_int($before)) {
                return [$before, [], true];
            }

            [$number, $problems] = $this->tasks->open($brief, self::KIND, $ask, $by, $for);

            if ($number !== null) {
                Cache::put($same, $number, self::SENT_TWICE_SECONDS);
            }

            return [$number, $problems, false];
        });
    }

    /**
     * Bring a question to the people who decide. The same fact of the same brief is one question.
     *
     * @param  array<string, mixed>|null  $fact  as this reader may read it
     * @param  list<string>  $needs  what it takes to read that fact
     * @return array{0: int|null, 1: list<string>}
     */
    public function decision(Knowledge $who, StrategyBrief $brief, ?string $question, string $kind, ?array $fact, array $needs, ?string $decideBy, User $by): array
    {
        if (! $this->parts->bound(TheBoard::class)) {
            return [null, ['nobody_takes_decisions']];
        }

        $about = $fact === null ? substr(hash('sha256', (string) $question), 0, 24) : $fact['key'];
        $number = $this->parts->make(TheBoard::class)->propose($who, new Proposal(
            kind: $kind, asked: $question === null ? Said::of('strategy_office.asks.about', ['fact' => $fact['said']]) : Said::of('strategy_office.asks.typed', ['question' => $question]),
            severity: $fact['severity'] ?? Severity::MEDIUM, origin: "office.brief:{$brief->id}:{$about}", link: OfficePages::brief($brief), decideBy: $decideBy, needs: $needs,
        ), $by);

        $this->audit->log('strategy.brief.decision_brought', $brief, [], ['decision_id' => $number, 'fact' => $fact['key'] ?? null], actor: $by);

        return [$number, []];
    }
}
