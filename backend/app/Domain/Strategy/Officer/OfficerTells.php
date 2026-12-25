<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Officer;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\Found;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyOfficerMandate;
use App\Models\StrategyOfficerRun;
use App\Models\StrategyOfficerStep;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** What the officer says of itself where everybody looks: whether it works, what it waits for, what it could not do. */
final readonly class OfficerTells implements IsFoundBySearch, SaysWhatWaits, SpeaksInABrief, TellsTheTower
{
    public const SECTION = 'officer';

    /** So many days before a mandate ends somebody has to know. */
    private const ENDS_SOON = 7;

    private const IN_A_BRIEF = 6;

    private const UNDONE = [StrategyOfficerStep::PARTLY, StrategyOfficerStep::REFUSED, StrategyOfficerStep::FAILED];

    public function __construct(private Mandates $mandates, private EntityClock $clock) {}

    public function waiting(LegalEntity $company, User $reader, PutOff $putOff): array
    {
        $id = (int) $company->id;
        $administers = CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_ADMINISTER, $id);
        $answers = Rounds::mayAnswer($reader, $id) && HowItStands::of($id, $this->mandates, $this->clock)->takesAnswers();
        $waiting = StrategyOfficerMandate::query()->where('legal_entity_id', $id)->where('state', StrategyOfficerMandate::PROPOSED)->with('approval')->get()
            ->map(fn (StrategyOfficerMandate $one): Waiting => new Waiting(
                'cso.mandate', (int) $one->id, Said::of('strategy_cso.waits.mandate', ['version' => $one->version]), Severity::MEDIUM, $this->dayOf($company, $one->created_at),
                OfficerPages::mandate($id, (int) $one->id), $one->approval?->expires_at === null ? null : $this->dayOf($company, $one->approval->expires_at),
                $administers && ($reader->actsAsOwner() || (int) $one->proposed_by !== (int) $reader->id),
            ))->all();

        $steps = StrategyOfficerStep::query()->where('legal_entity_id', $id)->where('state', StrategyOfficerStep::WAITS_FOR_A_YES)->orderBy('due_on')->orderBy('id')->get()
            ->map(fn (StrategyOfficerStep $one): Waiting => new Waiting(
                'cso.step', (int) $one->id, Said::of('strategy_cso.waits.step', ['work' => TermsInWords::part($one->part)]), Severity::LOW, $this->dayOf($company, $one->created_at),
                OfficerPages::officer($id), isTheirs: $answers,
            ))->all();

        return [...$waiting, ...$this->aboutItsMandate($company, $administers), ...$steps];
    }

    public function cards(TowerAsk $ask): array
    {
        $id = (int) $ask->who->company->id;
        $stands = HowItStands::of($id, $this->mandates, $this->clock);
        $run = StrategyOfficerRun::query()->where('legal_entity_id', $id)->orderByDesc('on_day')->first();
        $steps = $run === null ? collect() : StrategyOfficerStep::query()->where('run_id', $run->id)->where('state', '!=', StrategyOfficerStep::LEFT_OUT)->get(['state', 'ended_at']);
        $undone = $steps->whereIn('state', self::UNDONE)->count();
        $asks = $steps->where('state', StrategyOfficerStep::WAITS_FOR_A_YES)->count();
        $over = $steps->whereNotIn('state', StrategyOfficerStep::OWED)->count();

        [$state, $said] = match (true) {
            $stands->state === HowItStands::STOPPED => [TowerCard::WATCH, Said::of('strategy_cso.tower.stopped')],
            $stands->state === HowItStands::PAUSED => [TowerCard::WATCH, self::paused($stands)],
            $stands->state === HowItStands::MANDATE_ENDED => [TowerCard::ACT, Said::of('strategy_cso.tower.mandate_ended')],
            $run === null => [TowerCard::UNKNOWN, Said::of('strategy_cso.tower.never_worked')],
            $asks > 0 => [TowerCard::ACT, Said::of('strategy_cso.tower.asks', ['count' => (string) $asks])],
            $undone > 0 => [TowerCard::WATCH, Said::of('strategy_cso.tower.not_all_done', ['count' => (string) $undone, 'all' => (string) $steps->count()])],
            default => [TowerCard::GOOD, Said::of('strategy_cso.tower.works', ['done' => (string) $over, 'all' => (string) $steps->count()])],
        };

        return [new TowerCard('cso.officer', Said::of('strategy_cso.tower.title'), $state, $said, asOf: ($steps->max('ended_at') ?? $run?->created_at)?->toIso8601String(), link: OfficerPages::officer($id))];
    }

    public function find(LegalEntity $company, User $reader, string $words, int $limit): array
    {
        $like = '%'.addcslashes(trim($words), '%_\\').'%';

        return trim($words) === '' ? [] : StrategyOfficerMandate::query()->where('legal_entity_id', $company->id)->whereLike('because', $like)->orderByDesc('version')->limit($limit)->get()
            ->map(static fn (StrategyOfficerMandate $one): Found => new Found(
                'cso.mandate', (int) $one->id, Said::of('strategy_cso.mandate', ['version' => $one->version])->in(app()->getLocale()), OfficerPages::mandate((int) $company->id, (int) $one->id),
                Said::of('strategy_cso.states.'.$one->state),
            ))->all();
    }

    /** What was not done in these days, which every other part of a brief is silent about. */
    public function part(BriefAsk $ask): ?BriefPart
    {
        $id = (int) $ask->who->company->id;
        $steps = StrategyOfficerStep::query()->where('legal_entity_id', $id)->where('ended_at', '>=', $ask->days->utcStart())->where('ended_at', '<', $ask->days->utcEndExclusive())
            ->orderByDesc('ended_at')->get();
        $title = Said::of('strategy_cso.brief.title');
        $undone = $steps->whereIn('state', self::UNDONE)->unique('part');

        return $undone->isEmpty() ? null : BriefPart::of(self::SECTION, $title, $this->facts($ask->who->company, $undone));
    }

    /**
     * @param  Collection<int, StrategyOfficerStep>  $undone
     * @return list<BriefFact>
     */
    private function facts(LegalEntity $company, Collection $undone): array
    {
        return $undone->take(self::IN_A_BRIEF)->map(fn (StrategyOfficerStep $one): BriefFact => new BriefFact(
            Said::of('strategy_cso.brief.'.$one->state, ['work' => TermsInWords::part($one->part)]), $one->state === StrategyOfficerStep::FAILED ? Severity::MEDIUM : Severity::LOW,
            $this->dayOf($company, $one->ended_at), link: OfficerPages::officer((int) $company->id),
        ))->values()->all();
    }

    /** @return list<Waiting> */
    private function aboutItsMandate(LegalEntity $company, bool $administers): array
    {
        $approved = $this->mandates->of((int) $company->id)->approved;

        if ($approved === null) {
            return [];
        }

        $today = $this->clock->today($company);
        $say = fn (string $kind, string $severity, string $since, ?string $dueOn = null): Waiting => new Waiting(
            'cso.'.$kind, (int) $approved->id, Said::of('strategy_cso.waits.'.$kind, ['day' => $dueOn ?? '']), $severity,
            $since,
            OfficerPages::mandate((int) $company->id, (int) $approved->id), $dueOn, $administers,
        );
        $ends = $approved->until?->toDateString();

        return array_values(array_filter([
            $ends !== null && $ends <= $today->addDays(self::ENDS_SOON)->toDateString()
                ? $say('mandate_ends', Severity::HIGH, CarbonImmutable::parse($ends)->subDays(self::ENDS_SOON)->toDateString(), $ends) : null,
            MandateDesk::mayAnswerForIt((int) $approved->responsible_id, (int) $company->id) ? null : $say('nobody_answers', Severity::HIGH, $this->dayOf($company, $approved->decided_at)),
        ]));
    }

    public static function paused(HowItStands $stands): Said
    {
        return $stands->pausedUntil === null ? Said::of('strategy_cso.tower.paused') : Said::of('strategy_cso.tower.paused_until', ['day' => $stands->pausedUntil]);
    }

    private function dayOf(LegalEntity $company, \DateTimeInterface $at): string
    {
        return CarbonImmutable::parse($at)->setTimezone($this->clock->zoneOf($company)['zone'])->toDateString();
    }
}
