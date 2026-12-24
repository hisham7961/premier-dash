<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Access\AuditLogger;
use App\Domain\Intelligence\Feasibility\ProjectEngine;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Domain\Strategy\Scoring\ScoreModel;
use App\Models\StrategyBoardResult;
use App\Models\StrategyBoardSession;
use App\Models\StrategyBoardVoice;
use App\Models\StrategyDecision;
use App\Models\StrategyDecisionVersion;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Calls the board together about one version of a decision, and holds the meeting. */
final readonly class BoardRoom
{
    /** So often it is tried before it is told to have failed. */
    public const TRIES = 3;

    /** Whoever held it has died by then. */
    public const MINUTES = 10;

    public function __construct(private PacketMaker $maker, private ScoreDesk $scores, private Calibrations $calibrations, private Lifecycle $lifecycle, private AuditLogger $audit) {}

    /**
     * @param  string  $because  one of `StrategyBoardSession::BECAUSE`
     * @return array{0: StrategyBoardSession|null, 1: list<string>} the one that sits already is given back with why
     */
    public function convene(StrategyDecision $decision, ?User $by, string $because = 'person'): array
    {
        return DB::transaction(function () use ($decision, $by, $because): array {
            $held = Lifecycle::hold($decision);
            $version = DecisionDesk::lastOf($held);

            if ($version?->state !== StrategyDecisionVersion::DRAFT || ! in_array($held->state, [StrategyDecision::DRAFT, StrategyDecision::UNDER_REVIEW, StrategyDecision::REOPENED], true)) {
                return [null, ['not_in_this_state']];
            }

            $sits = $version->sessions()->whateverItNeeds()->whereIn('state', [StrategyBoardSession::ASKED, StrategyBoardSession::SITTING])->first();

            if ($sits !== null) {
                return [$sits, ['the_board_is_sitting']];
            }

            $problems = DecisionWriting::notReadyForTheBoard($version);

            if ($problems !== []) {
                return [null, $problems];
            }

            $session = StrategyBoardSession::query()->create([
                'legal_entity_id' => $held->legal_entity_id, 'decision_id' => $held->id, 'decision_version_id' => $version->id, 'because' => $because, 'called_by' => $by?->id,
                'state' => StrategyBoardSession::ASKED, 'asked_digest' => DecisionDigest::ofTheQuestion($version), 'needs' => $held->needs ?? [],
            ]);

            if ($held->state !== StrategyDecision::UNDER_REVIEW) {
                $this->lifecycle->move($held, StrategyDecision::UNDER_REVIEW, 'board_called', $by, $version->version);
            } else {
                Lifecycle::step($held, 'board_called', $by, $version->version);
            }

            $this->audit->log('strategy.board.called', $session, [], ['because' => $because, 'version' => $version->version], actor: $by);
            $decision->setRawAttributes($held->refresh()->getAttributes(), true);

            return [$session, []];
        });
    }

    /** Take a meeting that waits, or one whose holder died. Null where somebody else has it or it is over. */
    public function claim(int $session): ?StrategyBoardSession
    {
        $free = StrategyBoardSession::query()->whateverItNeeds()->whereKey($session)->where('attempts', '<', self::TRIES)->where(static fn ($rows) => $rows
            ->where('state', StrategyBoardSession::ASKED)
            ->orWhere(static fn ($sits) => $sits->where('state', StrategyBoardSession::SITTING)->where('started_at', '<', now()->subMinutes(self::MINUTES))))
            ->update(['state' => StrategyBoardSession::SITTING, 'started_at' => now(), 'attempts' => DB::raw('attempts + 1'), 'updated_at' => now()]);

        return $free === 0 ? null : StrategyBoardSession::query()->whateverItNeeds()->find($session);
    }

    /** Everything is worked out first and written at once, so that a meeting is there whole or not at all. */
    public function hold(Knowledge $who, StrategyBoardSession $session): void
    {
        $version = $session->version()->whateverItNeeds()->firstOrFail();
        $kind = (string) $session->decision()->whateverItNeeds()->value('kind');
        [$model, $number] = $this->scores->inForce(Criteria::MODEL, $who->company);

        // The weights this question was given, with why, go before those of the company.
        if ($version->weights !== []) {
            $weights = array_filter([...$model->weights, ...$version->weights], static fn (string $one): bool => bccomp($one, '0', 6) > 0);
            $model = $weights === [] ? $model : new ScoreModel($model->key, $weights, $model->leastCoverage, $model->words, $model->name);
        }

        $packet = $this->maker->make($who, $version);
        $options = Criteria::weigh($packet, $version);
        $told = Recommendation::from($options, $model, $number, $packet, $version, $this->calibrations->isLessSure((int) $who->company->id, $kind));
        $voices = Voices::speak($packet, $options, $model, $number, $version);
        $audit = array_find($voices, static fn (array $one): bool => $one['voice'] === Voices::AUDIT);

        DB::transaction(static function () use ($who, $session, $version, $packet, $told, $voices, $audit, $model, $number): void {
            $held = StrategyBoardSession::query()->whateverItNeeds()->lockForUpdate()->findOrFail($session->id);

            // Somebody else held it to its end while this one was given up for dead.
            if ($held->state !== StrategyBoardSession::SITTING || $held->attempts !== $session->attempts) {
                return;
            }

            $of = ['legal_entity_id' => $held->legal_entity_id, 'session_id' => $held->id];
            $every = Packet::together([$held->needs ?? []]);

            foreach ($voices as $one) {
                StrategyBoardVoice::query()->create([...$of, ...$one, 'needs' => Packet::together([$one['needs'], $every])]);
            }

            StrategyBoardResult::query()->create([
                ...$of, 'matrix' => $told->matrix, 'weights' => $model->weights, 'weights_version' => $number, 'sensitivity' => $told->sensitivity, 'checks' => $audit['challenges'] ?? [],
                'recommended' => $told->option, 'why' => Said::allToKept($told->why), 'gaps' => array_map(static fn (array $one): array => [...$one, 'said' => $one['said']->toKept()], $told->gaps),
                'confidence' => $told->confidence->toKept(), 'rests_on' => $told->restsOn, 'needs' => Packet::together([$packet->needsOf($told->restsOn), $every]),
                'digest' => Fact::markOf($told->matrix, $told->option, $packet->digest()),
            ]);
            $held->forceFill([
                'state' => StrategyBoardSession::HEARD, 'finished_at' => now(), 'packet' => $packet->toKept(), 'packet_digest' => $packet->digest(),
                'missing' => array_map(static fn (array $one): array => ['part' => $one['part'], 'said' => $one['said']->toKept()], $packet->missing),
                'versions' => ['profile' => $who->digest, 'weights' => $number, 'engine' => ProjectEngine::VERSION, 'rules' => 1], 'profile_version_id' => $who->versionId,
            ])->save();
            $decision = $held->decision()->whateverItNeeds()->firstOrFail();
            Lifecycle::step($decision, 'board_heard', null, $version->version);
        });
    }

    /** It is over for now: somebody can call the board again. */
    public function failed(int $session): void
    {
        DB::transaction(static function () use ($session): void {
            $held = StrategyBoardSession::query()->whateverItNeeds()->lockForUpdate()->find($session);

            if ($held !== null && in_array($held->state, [StrategyBoardSession::ASKED, StrategyBoardSession::SITTING], true)) {
                $held->forceFill(['state' => StrategyBoardSession::FAILED, 'finished_at' => now()])->save();
                Lifecycle::step($held->decision()->whateverItNeeds()->firstOrFail(), 'board_failed', null);
            }
        });
    }
}
