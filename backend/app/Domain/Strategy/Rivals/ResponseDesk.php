<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Domain\Strategy\Ports\TaskAsk;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyRivalChange;
use App\Models\StrategyRivalOutlook;
use App\Models\StrategyRivalResponse;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Which answer a person chose, that people carried it out, and what was seen afterwards.
 *
 * Choosing one changes nothing anywhere. It opens a piece of work, and what came of it is measured over as
 * many days before as after, without saying that the one caused the other.
 */
final readonly class ResponseDesk
{
    public const TASK = 'strategy.rival_response';

    public const WATCH = 'strategy.rival_watch';

    /** What an outcome may be measured by. */
    public const METRICS = ['revenue', 'gross_profit', 'margin_percent', 'qty_ordered', 'recurring_revenue'];

    private const LEAST_DAYS = 14;

    private const MOST_DAYS = 90;

    public function __construct(private EffectOnUs $effects, private OurOffers $offers, private StrategyTasks $tasks, private EntityClock $clock, private AuditLogger $audit) {}

    /**
     * @param  array{chosen: string, because: string, success?: ?string, metric?: ?string, review_on: string, suppose?: list<array{volume: int, price: int}>}  $says
     * @return array{?StrategyRivalResponse, list<string>}
     */
    public function choose(Knowledge $who, StrategyRivalChange|StrategyRivalOutlook $about, array $says, User $by): array
    {
        ['effect' => $effect, 'needs' => $needs] = $this->effects->of($who, $about, $by, $says['suppose'] ?? EffectOnUs::SUPPOSED);

        if (! in_array($says['chosen'], array_column($effect['responses'], 'key'), true)) {
            return [null, ['not_an_answer_to_this']];
        }

        if ($says['review_on'] <= $this->clock->today($who->company)->toDateString()) {
            return [null, ['review_is_not_ahead']];
        }

        if (StrategyRivalResponse::query()->whateverItNeeds()->where($about instanceof StrategyRivalChange ? 'strategy_rival_change_id' : 'strategy_rival_outlook_id', $about->id)
            ->whereIn('state', [StrategyRivalResponse::CHOSEN, StrategyRivalResponse::CARRIED_OUT])->where('chosen', $says['chosen'])->exists()) {
            return [null, ['chosen_already']];
        }

        $kept = json_decode(json_encode($effect, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), true, 512, JSON_THROW_ON_ERROR);
        // Whoever may not read the figures was told that, and what is kept then holds none.
        $holds = array_all($needs, static fn (string $one): bool => CompanyAuthority::holdsForEntity($by, $one, (int) $who->company->id));

        return [DB::transaction(function () use ($who, $about, $says, $by, $kept, $needs, $holds): StrategyRivalResponse {
            $response = StrategyRivalResponse::query()->create([
                'legal_entity_id' => $who->company->id, 'strategy_party_id' => $about->strategy_party_id,
                'strategy_rival_change_id' => $about instanceof StrategyRivalChange ? $about->id : null, 'strategy_rival_outlook_id' => $about instanceof StrategyRivalOutlook ? $about->id : null,
                'effect' => $kept, 'effect_digest' => hash('sha256', json_encode($kept, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
                'chosen' => $says['chosen'], 'because' => $says['because'], 'success' => $says['success'] ?? null, 'metric' => $says['metric'] ?? null, 'review_on' => $says['review_on'],
                'chosen_by' => $by->id, 'profile_version_id' => $who->versionId, 'needs' => $holds ? $needs : array_values(array_filter($needs, static fn (string $one): bool => CompanyAuthority::holdsForEntity($by, $one, (int) $who->company->id))),
            ]);
            $this->audit->log('strategy.rival.response_chosen', $response, ['chosen' => ['from' => null, 'to' => $response->chosen]], actor: $by);

            if ($says['chosen'] !== Responses::DO_NOTHING) {
                $this->tasks->open($response, self::TASK, new TaskAsk(
                    Said::of('strategy_rivals.responses.'.$says['chosen'].'.title')->in($by->locale ?? 'ar').': '.$about->party->name, targetOn: $says['review_on'],
                ), $by);
            }

            return $response;
        }), []];
    }

    /** @return list<string> problems */
    public function carriedOut(Knowledge $who, StrategyRivalResponse $response, string $on, ?string $note, User $by): array
    {
        return $this->move($response, [StrategyRivalResponse::CHOSEN], StrategyRivalResponse::CARRIED_OUT, $by, fn (): array => match (true) {
            $on > $this->clock->today($who->company)->toDateString() => ['day_to_come'],
            default => [],
        }, ['carried_out_on' => $on, 'carried_out_by' => $by->id, 'carried_out_note' => $note]);
    }

    /** What was seen since, beside the same number of days before. @return list<string> problems */
    public function lookAt(Knowledge $who, StrategyRivalResponse $response, string $lesson, User $by): array
    {
        $today = CarbonImmutable::parse($this->clock->today($who->company)->toDateString());

        if ($response->carried_out_on === null) {
            return ['nobody_carried_it_out'];
        }

        $days = min(self::MOST_DAYS, (int) $response->carried_out_on->diffInDays($today, true));

        if ($days < self::LEAST_DAYS) {
            return ['too_soon_to_look'];
        }

        $outcome = $this->measured($who, $response, CarbonImmutable::parse($response->carried_out_on->toDateString()), $days);

        return $this->move($response, [StrategyRivalResponse::CARRIED_OUT], StrategyRivalResponse::LOOKED_AT, $by, static fn (): array => [], [
            'looked_at_on' => $today->toDateString(), 'looked_at_by' => $by->id, 'lesson' => $lesson, 'outcome' => json_decode(json_encode($outcome, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), true, 512, JSON_THROW_ON_ERROR),
        ]);
    }

    /** @return list<string> problems */
    public function drop(StrategyRivalResponse $response, string $because, User $by): array
    {
        return $this->move($response, [StrategyRivalResponse::CHOSEN], StrategyRivalResponse::DROPPED, $by, static fn (): array => [], ['lesson' => $because]);
    }

    /** Somebody keeps an eye on what is not known enough yet. @return array{0: ?int, 1: list<string>} */
    public function watch(StrategyRivalOutlook $outlook, ?string $on, User $by): array
    {
        $said = Said::fromKept($outlook->said);

        return $this->tasks->open($outlook, self::WATCH, new TaskAsk(mb_substr($said->in($by->locale ?? 'ar'), 0, 200), targetOn: $on), $by);
    }

    /** @return array<string, mixed> */
    private function measured(Knowledge $who, StrategyRivalResponse $response, CarbonImmutable $on, int $days): array
    {
        $offer = $this->offers->of($who)[$response->effect['offer']['key'] ?? ''] ?? null;

        if ($response->metric === null || $offer === null) {
            return ['days' => $days, 'accounts' => [], 'why_none' => Said::of('strategy_rivals.outcome.nothing_to_measure')];
        }

        $spans = ['before' => DateRange::of($on->subDays($days), $on->subDay()), 'after' => DateRange::of($on, $on->addDays($days - 1))];
        $read = fn (DateRange $span): array => $response->metric === 'recurring_revenue'
            ? [['company_id' => null, 'name' => null, 'figures' => [$response->metric => $this->offers->figure($who, $response->metric, $span)->metric]]]
            : $this->offers->ofTheProduct($who, $offer, [$response->metric], $span);
        [$before, $after] = [$read($spans['before']), $read($spans['after'])];

        return [
            'days' => $days, 'metric' => $response->metric, 'spans' => $spans, 'why_none' => null, 'said' => Said::of('strategy_rivals.outcome.no_cause'),
            'accounts' => array_map(static fn (array $was, array $is): array => [
                'company_id' => $was['company_id'], 'name' => $was['name'], 'before' => $was['figures'][$response->metric], 'after' => $is['figures'][$response->metric],
                'percent' => self::moved($was['figures'][$response->metric], $is['figures'][$response->metric]),
            ], $before, $after),
        ];
    }

    private static function moved(Metric $was, Metric $is): Metric
    {
        [$from, $to] = [$was->isRange() ? null : $was->decimal(), $is->isRange() ? null : $is->decimal()];

        if ($from === null || $to === null || BigDecimal::of($from)->isLessThanOrEqualTo(0)) {
            return Metric::unavailable(Unavailable::WORKED_OUT_FROM_AN_UNKNOWN);
        }

        return Metric::ok(BigDecimal::of($to)->minus($from)->multipliedBy(100)->dividedBy($from, 1, RoundingMode::HalfUp))->asSureAs($was, $is);
    }

    /**
     * @param  list<string>  $from
     * @param  array<string, mixed>  $with
     * @return list<string>
     */
    private function move(StrategyRivalResponse $response, array $from, string $to, User $by, \Closure $problems, array $with): array
    {
        return DB::transaction(function () use ($response, $from, $to, $by, $problems, $with): array {
            $held = StrategyRivalResponse::query()->lockForUpdate()->findOrFail($response->id);

            if (! in_array($held->state, $from, true)) {
                return ['not_from_here'];
            }

            $found = $problems();

            if ($found === []) {
                $was = $held->state;
                $held->update(['state' => $to] + $with);
                $this->audit->log('strategy.rival.response_moved', $held, ['state' => ['from' => $was, 'to' => $to]], actor: $by);
                $response->setRawAttributes($held->getAttributes(), true);
            }

            return $found;
        });
    }
}
