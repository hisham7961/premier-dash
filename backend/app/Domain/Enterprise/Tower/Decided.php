<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Tower\Raised\OfTheGuardians;
use App\Domain\Enterprise\Value\Improvements;
use App\Domain\Enterprise\Value\ImprovementTold;
use App\Domain\Strategy\Board\BoardPages;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Guard\GuardPages;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseValue;
use App\Models\StrategyDecision;
use App\Models\StrategyOutcome;
use App\Models\StrategyRemedy;
use App\Models\User;

/**
 * What came of what was proposed: the decisions of the board, the ways out of what the guardians found, and what was
 * improved. Five steps stand apart, because each is another claim: proposed, approved, carried out, seen by a source and
 * verified by a person. Nothing is taken for carried out because it was approved, nor for a result because it was done.
 */
final readonly class Decided
{
    public const STEPS = ['proposed', 'approved', 'carried_out', 'seen', 'verified'];

    private const OF_THE_BOARD = [
        'proposed' => [StrategyDecision::OPEN, StrategyDecision::DRAFT, StrategyDecision::UNDER_REVIEW, StrategyDecision::AWAITING_APPROVAL, StrategyDecision::REOPENED], 'approved' => [StrategyDecision::APPROVED, StrategyDecision::IN_PROGRESS],
        // One is carried out when it is closed, and only where somebody began it.
        'carried_out' => [StrategyDecision::CLOSED], 'seen' => [StrategyDecision::OUTCOME_MEASURED],
    ];

    private const OF_THE_GUARDIANS = ['proposed' => [StrategyRemedy::OFFERED, StrategyRemedy::WAITING], 'approved' => [StrategyRemedy::APPROVED, StrategyRemedy::UNDERWAY], 'carried_out' => [StrategyRemedy::DONE], 'seen' => [StrategyRemedy::MEASURED]];

    private const OF_IMPROVEMENTS = [
        'proposed' => [EnterpriseImprovement::DISCOVERED, EnterpriseImprovement::INVESTIGATED, EnterpriseImprovement::MEASURED, EnterpriseImprovement::SIMULATED, EnterpriseImprovement::RECOMMENDED],
        'approved' => [EnterpriseImprovement::APPROVED, EnterpriseImprovement::ASSIGNED], 'carried_out' => [EnterpriseImprovement::CARRIED_OUT], 'verified' => [EnterpriseImprovement::VERIFIED, EnterpriseImprovement::LEARNED],
    ];

    /** What came out badly is told first, whoever proposed it. */
    private const ORDER = ['worse' => 0, 'lost' => 0, 'missed' => 1, 'nothing' => 1, 'unknown' => 2, 'partly' => 3, 'as_expected' => 4, 'better' => 4, 'reached' => 4, 'won' => 4];

    public function __construct(private StrategySwitch $switch) {}

    /**
     * @param  non-empty-list<int>  $companies
     * @return array{steps: array<string, array<string, int>>, beside: array{refused: int, put_off: int, ended: int}, closed: int, improvements_closed: int} how many stand at each step, by who proposed them, and how many at none
     */
    public function steps(array $companies, User $reader): array
    {
        $open = OfTheGuardians::openTo($reader, $companies, $this->switch);
        $count = static fn ($query, string $column): array => $query->selectRaw("{$column} as at, count(*) as many")->groupBy($column)->toBase()->pluck('many', 'at')->all();
        $under = static fn (array $of, array $counts): array => array_combine(self::STEPS, array_map(static fn (string $step): int => array_sum(array_intersect_key($counts, array_flip($of[$step] ?? []))), self::STEPS));
        [$steps, $beside] = [[], ['refused' => 0, 'put_off' => 0, 'ended' => 0]];

        if ($open !== []) {
            $board = $count(StrategyDecision::query()->whereIn('legal_entity_id', $open), 'state');
            $neverBegun = StrategyDecision::query()->whereIn('legal_entity_id', $open)->where('state', StrategyDecision::CLOSED)->whereNull('began_on')->count();
            $guards = $count(StrategyRemedy::query()->whereIn('legal_entity_id', $open), 'state');
            $steps['board'] = $under(self::OF_THE_BOARD, [...$board, StrategyDecision::CLOSED => ($board[StrategyDecision::CLOSED] ?? 0) - $neverBegun]);
            $steps['guardians'] = $under(self::OF_THE_GUARDIANS, $guards);
            $beside = [
                'refused' => ($board[StrategyDecision::REJECTED] ?? 0) + ($guards[StrategyRemedy::REFUSED] ?? 0), 'put_off' => $board[StrategyDecision::DEFERRED] ?? 0,
                'ended' => $neverBegun + ($guards[StrategyRemedy::DROPPED] ?? 0),
            ];
        }

        $atWork = ChancesNow::improvementsOpenTo($reader, $companies);

        if ($atWork === []) {
            return ['steps' => $steps, 'beside' => $beside, 'closed' => count($companies) - count($open), 'improvements_closed' => count($companies)];
        }

        $stages = $count(EnterpriseImprovement::query()->whereIn('legal_entity_id', $atWork)->whereNull('joined_to_id'), 'stage');
        $steps['improvements'] = $under(self::OF_IMPROVEMENTS, $stages);
        $beside['ended'] += $stages[EnterpriseImprovement::DROPPED] ?? 0;
        // A source has seen something of one that nobody verified: it is told as seen, and no longer as only carried out.
        $seen = EnterpriseImprovement::query()->whereIn('legal_entity_id', $atWork)->where('stage', EnterpriseImprovement::CARRIED_OUT)->whereNull('joined_to_id')
            ->whereExists(static fn ($its) => $its->selectRaw('1')->from('enterprise_values')->whereColumn('enterprise_improvement_id', 'enterprise_improvements.id')->where('kind', EnterpriseValue::MEASURED)->whereNull('ended_at'))->count();
        $steps['improvements']['seen'] = $seen;
        $steps['improvements']['carried_out'] -= $seen;

        return ['steps' => $steps, 'beside' => $beside, 'closed' => count($companies) - count($open), 'improvements_closed' => count($companies) - count($atWork)];
    }

    /**
     * What was measured or verified in these days, and what came of it: the bad first, and none of it left out.
     *
     * @param  non-empty-list<int>  $companies
     * @return list<array{key: string, company: int, title: Said, from: string, outcome: string, said: Said, on: string, link: string}>
     */
    public function outcomes(array $companies, User $reader, string $from, string $until, int $most = 200): array
    {
        $open = OfTheGuardians::openTo($reader, $companies, $this->switch);
        $told = [];
        $days = DateRange::of($from, $until);
        // The day of a result is the day somebody else than whoever did it wrote it down. It ends later, with what was learned.
        $said = static fn ($its) => $its->where('kind', EnterpriseValue::VERIFIED)->whereNull('ended_at')->where('written_at', '>=', $days->utcStart())->where('written_at', '<', $days->utcEndExclusive());
        $asTold = static fn (?array $what): Said => Said::of('enterprise_tower.as_told', ['what' => ['en' => (string) ($what['en'] ?? ''), 'ar' => (string) ($what['ar'] ?? $what['en'] ?? '')]]);

        foreach ($open === [] ? [] : StrategyRemedy::query()->with('incident')->whereIn('legal_entity_id', $open)->where('state', StrategyRemedy::MEASURED)->where('measured_at', '>=', $days->utcStart())->where('measured_at', '<', $days->utcEndExclusive())->orderByDesc('measured_at')->limit($most)->get() as $one) {
            $outcome = (string) ($one->outcome ?? 'unknown');
            $one->incident === null || $told[] = [
                'key' => 'remedy-'.$one->id, 'company' => (int) $one->legal_entity_id, 'title' => $asTold($one->titled), 'from' => 'guardians', 'outcome' => $outcome, 'said' => Said::of('strategy_guard.outcomes.'.$outcome),
                'on' => $one->measured_at->toDateString(), 'link' => GuardPages::incident($one->incident),
            ];
        }

        foreach (EnterpriseImprovement::query()->whereIn('legal_entity_id', ChancesNow::improvementsOpenTo($reader, $companies))->whereNotNull('outcome')->whereNull('joined_to_id')->whereHas('values', $said)->with(['values' => $said])->orderByDesc('id')->limit($most)->get() as $one) {
            $told[] = ['key' => 'improvement-'.$one->id, 'company' => (int) $one->legal_entity_id, 'title' => ImprovementTold::title($one), 'from' => 'improvements', 'outcome' => $one->outcome, 'said' => Said::of('enterprise_assure.outcomes.'.$one->outcome), 'on' => $one->values->first()->written_at->toDateString(), 'link' => Improvements::page($one)];
        }

        foreach ($open === [] ? [] : StrategyOutcome::query()->with('decision')->whereIn('legal_entity_id', $open)->where('created_at', '>=', $days->utcStart())->where('created_at', '<', $days->utcEndExclusive())->orderByDesc('id')->limit($most)->get() as $its) {
            $one = $its->decision;
            $one === null || $told[] = ['key' => 'outcome-'.$its->id, 'company' => (int) $one->legal_entity_id, 'title' => $asTold(['en' => $one->question, 'ar' => $one->question]), 'from' => 'board', 'outcome' => $its->outcome, 'said' => Said::of('strategy_board.outcomes.'.$its->outcome), 'on' => $its->created_at->toDateString(), 'link' => BoardPages::decision($one)];
        }

        usort($told, static fn (array $one, array $other): int => [self::ORDER[$one['outcome']] ?? 2, $other['on'], $one['key']] <=> [self::ORDER[$other['outcome']] ?? 2, $one['on'], $other['key']]);

        return array_slice($told, 0, $most);
    }
}
