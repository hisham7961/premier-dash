<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\Score;
use App\Domain\Strategy\Scoring\ScoreModel;
use App\Domain\Strategy\Standing;
use App\Models\StrategyBoardVoice;
use App\Models\StrategyDecisionVersion;
use Closure;
use Throwable;

/**
 * What each chair of the board says, by rules over the facts it was given and nobody else's.
 *
 * Each answers for its own criteria, so none repeats another. None of them is a person or an expert, and that
 * they agree proves nothing: they read the same packet.
 */
final class Voices
{
    public const STRATEGY = 'strategy';

    public const FINANCE = 'finance';

    public const LAW = 'law';

    public const BUSINESS = 'business';

    public const MARKET = 'market';

    public const OPERATIONS = 'operations';

    public const RISK = 'risk';

    public const AUDIT = 'audit';

    /** What each answers for. The one that audits chooses nothing. */
    public const ANSWERS_FOR = [
        self::STRATEGY => [Criteria::GOALS],
        self::FINANCE => [Criteria::MONEY, Criteria::CASH],
        self::LAW => [Criteria::LAW],
        self::BUSINESS => [Criteria::MONEY, Criteria::ABILITY],
        self::MARKET => [Criteria::REACTION],
        self::OPERATIONS => [Criteria::ABILITY],
        self::RISK => [Criteria::RISK, Criteria::CASH, Criteria::LAW],
        self::AUDIT => [],
    ];

    /** The parts of the packet it needs. Null is whatever is not one of the board's own parts: what the pieces of the center tell. */
    private const GIVEN = [
        self::STRATEGY => ['profile', 'lessons', 'assumptions'],
        self::FINANCE => ['figures', 'forecast', 'money', 'whatif'],
        self::LAW => ['law'],
        self::BUSINESS => ['profile', 'figures', 'forecast', 'money', 'whatif'],
        self::MARKET => ['evidence', null],
        self::OPERATIONS => ['assumptions', 'guard'],
        self::RISK => ['figures', 'money', 'law', 'guard', 'assumptions'],
        self::AUDIT => ['assumptions', 'evidence', 'figures', 'forecast', 'money', 'whatif', 'law'],
    ];

    private const OWN = ['profile', 'figures', 'forecast', 'money', 'whatif', 'law', 'evidence', 'assumptions', 'lessons'];

    private const FOR_IT = '55';

    private const AGAINST_IT = '40';

    /**
     * @param  list<Weighed>  $options
     * @return list<array<string, mixed>> rows, one per voice. One that fails says so and keeps no other from speaking
     */
    public static function speak(Packet $packet, array $options, ScoreModel $by, int $version): array
    {
        return array_map(static fn (string $voice): array => self::tried($voice, static fn (): array => $voice === self::AUDIT
            ? self::audits($packet, $options)
            : self::one($voice, $packet, $options, $by, $version)), array_keys(self::ANSWERS_FOR));
    }

    /** @return list<Fact> */
    public static function givenTo(string $voice, Packet $packet): array
    {
        return array_values(array_filter($packet->facts, static fn (Fact $one): bool => in_array(in_array($one->section, self::OWN, true) ? $one->section : null, self::GIVEN[$voice], true)
            || in_array($one->section, self::GIVEN[$voice], true)));
    }

    /**
     * @param  Closure(): array<string, mixed>  $speaks
     * @return array<string, mixed>
     */
    private static function tried(string $voice, Closure $speaks): array
    {
        try {
            return $speaks();
        } catch (Throwable $e) {
            report($e);

            return ['voice' => $voice, 'position' => StrategyBoardVoice::FAILED, 'option_key' => null, 'reasons' => [Said::of('strategy_board.voice.failed')->toKept()], 'needs' => []];
        }
    }

    /**
     * @param  list<Weighed>  $options
     * @return array<string, mixed>
     */
    private static function one(string $voice, Packet $packet, array $options, ScoreModel $by, int $version): array
    {
        $its = array_values(array_intersect(self::ANSWERS_FOR[$voice], array_keys($by->weights)));
        $given = array_map(static fn (Fact $one): string => $one->key, self::givenTo($voice, $packet));

        if ($its === []) {
            return self::row($voice, $packet, StrategyBoardVoice::ABSTAINS, null, [], [], [Said::of('strategy_board.voice.nothing_of_it_weighs')], [], [], Confidence::of(Confidence::UNKNOWN, Said::of('strategy_board.voice.nothing_of_it_weighs')), [], $given);
        }

        $scores = $reasons = $challenges = $alternatives = $against = [];
        [$best, $most, $isWhole] = [null, null, true];

        foreach ($options as $option) {
            $score = $option->score($by, $version, $its);
            $scores[] = ['key' => $option->key, 'name' => $option->name, 'score' => $score->value, 'coverage' => $score->coverage];

            if ($option->isNothing) {
                continue;
            }

            foreach ($its as $criterion) {
                $mark = $option->marks[$criterion];
                $said = Said::of('strategy_board.voice.about', ['option' => $option->name, 'why' => $mark->why]);

                if ($mark->value === null) {
                    $isWhole = false;
                    $challenges[] = Said::of('strategy_board.voice.not_known', ['option' => $option->name, 'why' => $mark->why]);

                    continue;
                }

                $reasons[] = $said;

                if ($mark->blocks !== null || bccomp($mark->value, self::AGAINST_IT, 2) < 0) {
                    $alternatives[] = Said::of('strategy_board.alternatives.'.$criterion, ['option' => $option->name]);
                }
            }

            if (self::isAgainst($option, $its, $score)) {
                $against[] = $option->key;
            } elseif ($score->value !== null && bccomp($score->value, self::FOR_IT, 2) >= 0 && ($most === null || bccomp($score->value, $most, 2) > 0)) {
                [$best, $most] = [$option->key, $score->value];
            }
        }

        $others = array_filter($options, static fn (Weighed $one): bool => ! $one->isNothing);

        // Against everything else, it is for leaving things as they are.
        $best ??= count($against) === count($others) ? StrategyDecisionVersion::NOTHING : null;
        $rests = array_values(array_unique(array_merge([], ...array_map(static fn (Weighed $one): array => $one->restsOn($its), $options))));
        $because = $isWhole ? Said::of('strategy_board.voice.all_of_it_known') : Said::of('strategy_board.voice.part_of_it_unknown');
        $estimated = array_any($rests, static fn (string $key): bool => $packet->get($key)?->standing === Standing::ESTIMATED);
        $confidence = match (true) {
            $best === null => Confidence::of(Confidence::UNKNOWN, $isWhole ? Said::of('strategy_board.voice.no_reason_either_way') : $because),
            ! $isWhole => Confidence::of(Confidence::LOW, $because),
            $estimated || $rests === [] => Confidence::of(Confidence::MEDIUM, Said::of($estimated ? 'strategy_board.voice.rests_on_estimates' : 'strategy_board.voice.rests_on_what_was_written')),
            default => Confidence::of(Confidence::HIGH, $because),
        };

        return self::row($voice, $packet, $best === null ? StrategyBoardVoice::ABSTAINS : StrategyBoardVoice::FOR, $best, $against, $scores, $reasons, $challenges, self::once($alternatives), $confidence, $rests, $given);
    }

    /** @param  list<string>  $its */
    private static function isAgainst(Weighed $option, array $its, Score $score): bool
    {
        return array_any(array_intersect_key($option->marks, array_flip($its)), static fn (Mark $one): bool => $one->blocks !== null)
            || ($score->value !== null && bccomp($score->value, self::AGAINST_IT, 2) < 0);
    }

    /**
     * What the packet cannot carry: a proof that is out of date, an assumption nobody backed, a figure that is not there.
     *
     * @param  list<Weighed>  $options
     * @return list<array{said: Said, about: string|null, needs: list<string>}> each with what its reader has to hold
     */
    public static function checks(Packet $packet, array $options): array
    {
        $checks = [];

        foreach (self::givenTo(self::AUDIT, $packet) as $one) {
            $said = match (true) {
                ($one->more['stale'] ?? null) !== null => Said::of('strategy_board.audit.stale', ['what' => $one->said]),
                ($one->more['basis'] ?? null) === 'assumed' => Said::of('strategy_board.audit.assumed', ['what' => $one->said]),
                $one->section === 'assumptions' && $one->evidenceIds === [] && ($one->more['source'] ?? null) === null => Said::of('strategy_board.audit.without_proof', ['what' => $one->said]),
                ($one->more['is_backed'] ?? true) === false => Said::of('strategy_board.audit.on_its_writers_word', ['what' => $one->said]),
                in_array($one->section, ['money', 'law', 'whatif', 'figures'], true) && ! $one->isKnown() => Said::of('strategy_board.audit.not_known', ['what' => $one->said]),
                default => null,
            };

            if ($said !== null) {
                $checks[] = ['said' => $said, 'about' => $one->key, 'needs' => $one->needs];
            }
        }

        foreach ($packet->missing as $one) {
            $checks[] = ['said' => $one['said'], 'about' => null, 'needs' => []];
        }

        if (count(array_filter($options, static fn (Weighed $one): bool => ! $one->isNothing)) === 1) {
            $checks[] = ['said' => Said::of('strategy_board.audit.one_way_only'), 'about' => null, 'needs' => []];
        }

        return $checks;
    }

    /**
     * @param  list<Weighed>  $options
     * @return array<string, mixed>
     */
    private static function audits(Packet $packet, array $options): array
    {
        $checks = self::checks($packet, $options);
        $given = array_map(static fn (Fact $one): string => $one->key, self::givenTo(self::AUDIT, $packet));
        [$challenges, $rests] = [array_column($checks, 'said'), array_values(array_filter(array_column($checks, 'about')))];
        $told = Said::of($challenges === [] ? 'strategy_board.audit.nothing_open' : 'strategy_board.audit.open', ['count' => count($challenges)]);

        return self::row(self::AUDIT, $packet, StrategyBoardVoice::ABSTAINS, null, [], [], [$told], $challenges, [], Confidence::of(Confidence::MEDIUM, Said::of('strategy_board.audit.what_it_checks')), $rests, $given);
    }

    /**
     * @param  list<string>  $against
     * @param  list<array<string, mixed>>  $scores
     * @param  list<Said>  $reasons
     * @param  list<Said>  $challenges
     * @param  list<Said>  $alternatives
     * @param  list<string>  $rests
     * @param  list<string>  $given
     * @return array<string, mixed>
     */
    private static function row(string $voice, Packet $packet, string $position, ?string $option, array $against, array $scores, array $reasons, array $challenges, array $alternatives, Confidence $confidence, array $rests, array $given): array
    {
        return [
            'voice' => $voice, 'position' => $position, 'option_key' => $option, 'against' => $against, 'scores' => $scores, 'reasons' => Said::allToKept($reasons),
            'challenges' => Said::allToKept($challenges), 'alternatives' => Said::allToKept($alternatives), 'confidence' => $confidence->toKept(),
            'rests_on' => $rests, 'given' => $given, 'needs' => $packet->needsOf($rests),
        ];
    }

    /**
     * @param  list<Said>  $said
     * @return list<Said>
     */
    private static function once(array $said): array
    {
        $by = [];

        foreach ($said as $one) {
            $by[json_encode($one->toKept(), JSON_THROW_ON_ERROR)] = $one;
        }

        return array_values($by);
    }
}
