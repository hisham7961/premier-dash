<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Operations\OperationalScore;
use App\Domain\Legal\ControlTower;
use App\Domain\Legal\EntityBooks;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Planning\PlanPages;
use App\Domain\Strategy\Planning\StrategicHealth;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\Score;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Domain\Strategy\Scoring\ScoreModel;
use App\Domain\Strategy\Scoring\ScoreModels;
use App\Domain\Strategy\Scoring\ScorePart;
use App\Domain\Support\ReadOnce;
use App\Models\ConsolidationGroup;
use App\Models\LegalEntity;
use App\Models\StrategyScore;
use App\Models\User;

/**
 * How a company does as a whole, out of seven dimensions. Those that have a score of their own bring it: the strategy,
 * the affairs of law and the work. The others are read from the figures of their area. By the kind of business it is
 * decided which of them fit at all, and the weights are those of the company, changed by proposal and approval.
 *
 * What does not fit is out and named. What fits and is not known lowers what is covered, and under the least there is no
 * value. What counts in two dimensions is said. The affairs of law are what is known of the papers and no certificate.
 */
final readonly class EnterpriseHealth
{
    public const FINANCE = 'finance';

    public const LAW = 'law';

    public const STRATEGY = 'strategy';

    public const MARKETING = 'marketing';

    public const COMMERCE = 'commerce';

    public const OPERATIONS = 'operations';

    public const TECHNOLOGY = 'technology';

    public const DIMENSIONS = [self::FINANCE, self::LAW, self::STRATEGY, self::MARKETING, self::COMMERCE, self::OPERATIONS, self::TECHNOLOGY];

    public const HOLDING = 'tower.health.holding';

    /** What each dimension weighs to begin with, by the kind of business. */
    private const WEIGHTS = [
        'tower.health.goods' => [self::FINANCE => '3', self::LAW => '2', self::STRATEGY => '1', self::MARKETING => '2', self::COMMERCE => '3', self::OPERATIONS => '3', self::TECHNOLOGY => '1'],
        'tower.health.software' => [self::FINANCE => '3', self::LAW => '2', self::STRATEGY => '2', self::MARKETING => '2', self::OPERATIONS => '2', self::TECHNOLOGY => '3'],
        'tower.health.services' => [self::FINANCE => '3', self::LAW => '2', self::STRATEGY => '2', self::MARKETING => '1', self::OPERATIONS => '3', self::TECHNOLOGY => '1'],
        'tower.health.mixed' => [self::FINANCE => '3', self::LAW => '2', self::STRATEGY => '2', self::MARKETING => '2', self::COMMERCE => '2', self::OPERATIONS => '2', self::TECHNOLOGY => '2'],
        self::HOLDING => [self::FINANCE => '3', self::LAW => '3', self::STRATEGY => '2'],
    ];

    private const LEAST = '50';

    private const OWN = [self::FINANCE => HealthParts::FINANCE, self::MARKETING => HealthParts::MARKETING, self::COMMERCE => HealthParts::COMMERCE, self::TECHNOLOGY => HealthParts::TECHNOLOGY];

    private const PAGES = [self::FINANCE => '/enterprise/treasury', self::LAW => ControlTower::PAGE, self::MARKETING => '/enterprise/marketing', self::COMMERCE => '/enterprise/commerce', self::OPERATIONS => '/enterprise/excellence', self::TECHNOLOGY => '/enterprise/technology'];

    /** So old may the last score of the strategy be and still speak for today. */
    private const STRATEGY_HOLDS_DAYS = 45;

    public function __construct(private ScoreDesk $desk, private HealthParts $parts, private OperationalScore $operations, private AffairsOfLaw $law, private EntityClock $clock, private StrategySwitch $switch) {}

    public static function declare(ScoreModels $models): void
    {
        foreach (HealthParts::models() as $one) {
            $models->register($one);
        }

        foreach (self::WEIGHTS as $key => $weights) {
            $models->register(new ScoreModel($key, $weights, self::LEAST, 'enterprise_tower.areas', 'enterprise_tower.health.kinds.'.substr($key, strlen('tower.health.'))));
        }
    }

    /** By which kind a company is judged, or null while nobody told its business. */
    public function modelOf(LegalEntity $company): ?string
    {
        $kind = $this->operations->modelOf($company);

        return match (true) {
            $kind !== null => 'tower.health.'.substr($kind, strlen('operations.')),
            self::headsAGroup($company) => self::HOLDING,
            default => null,
        };
    }

    /** It stands at the head of a group and has told no business of its own. That is so whoever asks. */
    private static function headsAGroup(LegalEntity $company): bool
    {
        $books = EntityBooks::verifiedCompanies($company);

        return $books !== [] && ConsolidationGroup::query()->withoutGlobalScopes()->whereIn('company_id', $books)->whereNull('archived_at')->exists();
    }

    public function of(LegalEntity $company, DateRange $days, User $reader): ?HealthTold
    {
        $model = $this->modelOf($company);

        if ($model === null) {
            return null;
        }

        return ReadOnce::of("the health of {$company->id} for {$reader->id} in ".$days->key(), function () use ($company, $days, $reader, $model): HealthTold {
            [$inputs, $dimensions, $needs, $isWhole] = [[], [], [], true];

            foreach (array_keys(self::WEIGHTS[$model]) as $one) {
                $told = match ($one) {
                    self::LAW => $this->ofLaw($company, $reader),
                    self::STRATEGY => $this->ofStrategy($company, $reader),
                    self::OPERATIONS => $this->ofOperations($company, $days, $reader),
                    default => $this->ownPart(self::OWN[$one], $company, $days, $reader),
                };
                $inputs[$one] = $told['value'];
                $dimensions[$one] = ['score' => $told['score'] ?? null, 'link' => $told['link'] ?? self::PAGES[$one], 'as_of' => $told['as_of'] ?? null, 'coverage' => $told['coverage'] ?? null, 'doubts' => $told['doubts'] ?? []];
                $needs = [...$needs, ...$told['needs']];
                $isWhole = $isWhole && ! ($told['hidden'] ?? false);
            }

            return new HealthTold($company, $model, $this->desk->work($model, $inputs, $company, $this->blockers($company, $reader, $inputs)), $dimensions, array_values(array_diff(self::DIMENSIONS, array_keys($dimensions))),
                self::twice($dimensions, $inputs), array_values(array_unique($needs)), $isWhole);
        });
    }

    /** @return array{value: string|Said, score?: Score, needs: list<string>, hidden: bool, coverage?: string, doubts: array<string, Said>} */
    private function ownPart(string $model, LegalEntity $company, DateRange $days, User $reader): array
    {
        $told = $this->parts->of($model, $company, $days, $reader);
        $score = $this->desk->work($model, $told['inputs'], $company);

        return ['value' => $score->value ?? $score->whyNone, 'score' => $score, 'needs' => $told['needs'], 'hidden' => $told['hidden'], 'coverage' => $score->coverage, 'doubts' => $told['doubts']];
    }

    /** @return array<string, mixed> */
    private function ofLaw(LegalEntity $company, User $reader): array
    {
        if (! CompanyAuthority::holdsForEntity($reader, P::LEGAL_VIEW, (int) $company->id)) {
            return ['value' => self::say('health.closed'), 'needs' => [], 'hidden' => true];
        }

        $told = $this->law->of($reader, (int) $company->id);
        /** @var Metric $health */
        $health = $told['figures']['legal_health'];

        return ['value' => $health->decimal() === null || $health->isRange() ? self::say('health.law_not_told') : $health->decimal(), 'needs' => [P::LEGAL_VIEW], 'as_of' => $told['as_of']];
    }

    /** The one that was worked out last by the plans of the company. It is never worked out here a second time. @return array<string, mixed> */
    private function ofStrategy(LegalEntity $company, User $reader): array
    {
        if (! $this->switch->isOnFor((int) $company->id)) {
            return ['value' => self::say('health.strategy_off'), 'needs' => []];
        }

        if (! CompanyAuthority::holdsForEntity($reader, P::STRATEGY_VIEW, (int) $company->id)) {
            return ['value' => self::say('health.closed'), 'needs' => [], 'hidden' => true];
        }

        $all = static fn () => StrategyScore::query()->where('legal_entity_id', $company->id)->where('model', StrategicHealth::MODEL)->whereNull('subject_id')->orderByDesc('worked_on')->orderByDesc('id');
        $last = $all()->first();

        if ($last === null) {
            $isHidden = $all()->whateverItNeeds()->exists();

            return ['value' => self::say($isHidden ? 'health.closed' : 'health.strategy_never'), 'needs' => [], 'hidden' => $isHidden, 'link' => PlanPages::HEALTH];
        }

        $isOld = $last->worked_on->toDateString() < $this->clock->today($company)->subDays(self::STRATEGY_HOLDS_DAYS)->toDateString();

        return [
            'value' => match (true) {
                $isOld => Said::of('enterprise_tower.health.strategy_old', ['day' => $last->worked_on->toDateString()]),
                $last->value === null => self::say('health.strategy_unknown'),
                default => (string) $last->value,
            }, 'needs' => [P::STRATEGY_VIEW, ...$last->needs], 'as_of' => $last->worked_on->toDateString(), 'coverage' => (string) $last->coverage, 'link' => PlanPages::HEALTH,
        ];
    }

    /** @return array<string, mixed> */
    private function ofOperations(LegalEntity $company, DateRange $days, User $reader): array
    {
        $told = $this->operations->of($company, $days, $reader);

        return $told === null ? ['value' => self::say('health.no_kind'), 'needs' => []]
            : ['value' => $told['score']->value ?? $told['score']->whyNone, 'score' => $told['score'], 'needs' => [P::ENTERPRISE_VIEW_OPERATIONS], 'coverage' => $told['score']->coverage,
                'doubts' => array_filter(array_map(static fn (Metric $one): ?Said => HealthParts::doubtOf($one, $days), $told['figures']))];
    }

    /**
     * What no number may cover up.
     *
     * @param  array<string, string|Said>  $inputs
     * @return list<Said>
     */
    private function blockers(LegalEntity $company, User $reader, array $inputs): array
    {
        if (! isset($inputs[self::LAW]) || ! CompanyAuthority::holdsForEntity($reader, P::LEGAL_VIEW, (int) $company->id)) {
            return [];
        }

        $confirmed = (int) $this->law->of($reader, (int) $company->id)['confirmed_critical']['count'];

        return $confirmed === 0 ? [] : [Said::of('enterprise_tower.health.confirmed', ['n' => $confirmed])];
    }

    /**
     * What is weighed in two dimensions that both have a value.
     *
     * @param  array<string, array{score: ?Score}>  $dimensions
     * @param  array<string, string|Said>  $inputs
     * @return list<Said>
     */
    private static function twice(array $dimensions, array $inputs): array
    {
        $isKnown = static fn (string ...$some): bool => array_all($some, static fn (string $one): bool => is_string($inputs[$one] ?? null));
        $has = static fn (string $one, string $part): bool => array_any($dimensions[$one]['score'] ?? null ? $dimensions[$one]['score']->parts : [], static fn (ScorePart $its): bool => $its->key === $part && $its->value !== null);

        return array_values(array_filter([
            $isKnown(self::STRATEGY, self::LAW) ? self::say('health.twice.law') : null,
            $isKnown(self::STRATEGY, self::FINANCE) ? self::say('health.twice.profit') : null,
            $isKnown(self::STRATEGY, self::OPERATIONS) ? self::say('health.twice.delivery') : null,
            $isKnown(self::FINANCE, self::MARKETING) && $has(self::MARKETING, 'in_budget') ? self::say('health.twice.budget') : null,
            $isKnown(self::OPERATIONS, self::TECHNOLOGY) && $has(self::OPERATIONS, 'service_up') && $has(self::TECHNOLOGY, 'up') ? self::say('health.twice.uptime') : null,
        ]));
    }

    private static function say(string $what): Said
    {
        return Said::of('enterprise_tower.'.$what);
    }
}
