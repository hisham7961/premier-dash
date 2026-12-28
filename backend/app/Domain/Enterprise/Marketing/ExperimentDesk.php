<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Contracts\Proposal;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\TheBoard;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseExperiment;
use App\Models\LegalEntity;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * What a company tries: written before it begins, begun, ended and read, in this order and by people. Nothing here reaches
 * a platform. What follows from it is asked on the board, where decisions, their outcome and their lessons already are.
 */
final readonly class ExperimentDesk
{
    /** What a person can be counted for: once, in one of the groups. */
    public const MEASURES = ['bought', 'bought_again', 'visited', 'filled_a_cart', 'signed_up', 'got_in_touch'];

    /** What is said before it begins and does not change while it runs. */
    private const PLAN = ['title', 'question', 'expected', 'changed', 'place', 'language', 'starts_on', 'ends_on', 'control', 'control_how', 'left_out_percent', 'measure'];

    public function __construct(private AuditLogger $trail, private TheBoard $board, private CompanyKnowledge $knowledge, private StrategySwitch $strategy) {}

    /** @param  array<string, mixed>  $plan */
    public function write(LegalEntity $company, array $plan, User $by): EnterpriseExperiment
    {
        self::judge($plan);
        $one = EnterpriseExperiment::query()->create(array_intersect_key($plan, array_flip(self::PLAN)) + ['legal_entity_id' => $company->id, 'written_by' => $by->id, 'planned_at' => now()]);
        $this->trail->log('enterprise.experiment.written', $one, [], ['legal_entity_id' => (int) $company->id, 'control' => $one->control], actor: $by);

        return $one->refresh();
    }

    /** @param  array<string, mixed>  $plan */
    public function change(EnterpriseExperiment $experiment, array $plan, int $seen, User $by): EnterpriseExperiment
    {
        self::judge($plan);

        return $this->move($experiment, [EnterpriseExperiment::DRAFTED], $seen, 'enterprise.experiment.changed', $by, static fn (): array => array_intersect_key($plan, array_flip(self::PLAN)) + ['planned_at' => now()]);
    }

    public function begin(EnterpriseExperiment $experiment, int $seen, User $by): EnterpriseExperiment
    {
        return $this->move($experiment, [EnterpriseExperiment::DRAFTED], $seen, 'enterprise.experiment.begun', $by, static function (EnterpriseExperiment $its): array {
            $its->starts_on === null && throw new DecisionRefused('needs_a_first_day');
            $its->starts_on->toDateString() > BusinessTime::today()->toDateString() && throw new DecisionRefused('has_not_begun');
            // Afterwards everybody remembers a rule that fits. So it is said before anything is seen.
            in_array($its->control, [EnterpriseExperiment::CHOSEN, EnterpriseExperiment::CHANCE], true) && blank($its->control_how) && throw new DecisionRefused($its->control === EnterpriseExperiment::CHANCE ? 'say_how_by_chance' : 'say_who_was_left_out');

            return ['state' => EnterpriseExperiment::RUNNING];
        });
    }

    public function end(EnterpriseExperiment $experiment, string $lastDay, int $seen, User $by): EnterpriseExperiment
    {
        return $this->move($experiment, [EnterpriseExperiment::RUNNING], $seen, 'enterprise.experiment.ended', $by, static function (EnterpriseExperiment $its) use ($lastDay): array {
            $lastDay < $its->starts_on->toDateString() && throw new DecisionRefused('ends_before_it_starts');
            $lastDay > BusinessTime::today()->toDateString() && throw new DecisionRefused('ends_in_the_future');

            return ['state' => EnterpriseExperiment::ENDED, 'ends_on' => $lastDay, 'planned_until' => $its->ends_on?->toDateString()];
        });
    }

    /**
     * What was counted, held against each other by the one engine. What it is called follows from how people were left out
     * and is not the reader's to choose.
     *
     * @param  list<array{key: string, name: string, people: int, results: int}>  $groups
     */
    public function read(EnterpriseExperiment $experiment, array $groups, ?string $conclusion, string $limits, int $seen, User $by): EnterpriseExperiment
    {
        return $this->move($experiment, [EnterpriseExperiment::ENDED], $seen, 'enterprise.experiment.read', $by, static function (EnterpriseExperiment $its) use ($groups, $conclusion, $limits, $by): array {
            $keys = array_column($groups, 'key');
            sort($keys);
            $must = $its->control === EnterpriseExperiment::NONE ? ['shown'] : ['left_out', 'shown'];
            $keys !== $must && throw new DecisionRefused($its->control === EnterpriseExperiment::NONE ? 'one_group_left_out' : 'needs_its_groups');
            array_any($groups, static fn (array $one): bool => $one['results'] > $one['people']) && throw new DecisionRefused('more_than_people');
            $told = ExperimentReading::of($groups, $its->control, $its->left_out_percent, self::wasWrittenBefore($its));

            return [
                'state' => EnterpriseExperiment::READ, 'groups' => $groups, 'measured' => ($told->measured ?? []) + ['draw_held' => $told->drawHeld, 'why_observed' => $told->whyObserved], 'result' => $told->result, 'verdict' => $told->verdict,
                'conclusion' => $conclusion, 'limits' => $limits, 'read_by' => $by->id, 'read_at' => now(),
            ];
        });
    }

    /** Whether the plan stood, as it was carried out, by the end of its first day. Of one whose moment nobody kept it cannot be said. */
    private static function wasWrittenBefore(EnterpriseExperiment $its): bool
    {
        return $its->planned_at !== null && $its->starts_on !== null && $its->planned_at->setTimezone(BusinessTime::zone())->toDateString() <= $its->starts_on->toDateString();
    }

    /** What follows from it is a question to the board. Asked twice, it is the same question. */
    public function ask(EnterpriseExperiment $experiment, LegalEntity $company, int $seen, User $by): EnterpriseExperiment
    {
        if (! $this->strategy->isOnFor($company) || ! CompanyAuthority::holdsForEntity($by, Permissions::STRATEGY_VIEW, (int) $company->id)) {
            throw new DecisionRefused('strategy_is_closed');
        }

        return $this->move($experiment, [EnterpriseExperiment::ENDED, EnterpriseExperiment::READ], $seen, 'enterprise.experiment.asked', $by, fn (EnterpriseExperiment $its): array => ['decision_id' => $this->board->propose($this->knowledge->of($company), new Proposal(
            'other', self::question($its), Severity::MEDIUM, 'enterprise.experiment:'.$its->id, '/enterprise/marketing/experiments/'.$its->id.'?entity='.$company->id, needs: [Permissions::ENTERPRISE_VIEW_MARKETING],
        ), $by)]);
    }

    private static function question(EnterpriseExperiment $its): Said
    {
        return $its->hasEndedEarly()
            ? Said::of('enterprise_marketing.board.asked_early', ['title' => $its->title, 'last' => $its->ends_on->toDateString(), 'planned' => $its->planned_until->toDateString()])
            : Said::of('enterprise_marketing.board.asked', ['title' => $its->title]);
    }

    /**
     * @param  list<string>  $from
     * @param  Closure(EnterpriseExperiment): array<string, mixed>  $what
     */
    private function move(EnterpriseExperiment $experiment, array $from, int $seen, string $name, User $by, Closure $what): EnterpriseExperiment
    {
        return DB::transaction(function () use ($experiment, $from, $seen, $name, $by, $what): EnterpriseExperiment {
            $its = EnterpriseExperiment::query()->lockForUpdate()->findOrFail($experiment->id);
            in_array($its->state, $from, true) || throw new DecisionRefused('not_in_this_state', 409);
            $its->lock_version === $seen || throw new DecisionRefused('moved_meanwhile', 409);
            $new = $what($its);
            $before = array_intersect_key($its->attributesToArray(), $new);
            $its->update($new + ['lock_version' => $seen + 1]);
            $this->trail->log($name, $its, array_intersect_key($before, ['state' => 1]), ['legal_entity_id' => (int) $its->legal_entity_id, 'state' => $its->state], actor: $by);

            return $its->refresh();
        });
    }

    /** @param  array<string, mixed>  $plan */
    private static function judge(array $plan): void
    {
        ($plan['starts_on'] ?? null) !== null && ($plan['ends_on'] ?? null) !== null && $plan['ends_on'] < $plan['starts_on'] && throw new DecisionRefused('ends_before_it_starts');
    }
}
