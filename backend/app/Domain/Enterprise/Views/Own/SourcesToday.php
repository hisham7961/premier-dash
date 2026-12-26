<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Own;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\ProvenanceLine;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Blocks\Trust;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Legal\EntityBooks;
use App\Domain\Strategy\Said;
use App\Models\Company;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * What these companies are read from today: which sources there are, when each last answered, and what is missing.
 *
 * The example every other view is written after. It works nothing out: it says how the sources stand.
 */
final class SourcesToday implements OffersItsOwn, View
{
    public const KEY = 'integrations.sources_today';

    /** Longer without an answer, and what a source says is of another day. */
    private const FRESH_HOURS = 26;

    private const ANSWERS = 'answers';

    private const OLD = 'old';

    private const NEVER = 'never';

    private const STANDS_STILL = 'stands_still';

    private const STATES = [self::ANSWERS, self::OLD, self::STANDS_STILL, self::NEVER];

    public function __construct(private readonly ProvenanceLine $odoo) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(
            self::KEY, 'integrations', self::say('title'), self::say('about'), permissions: [], asks: ['S3.3.3', 'S15.4.2', 'S15.4.3'], datasets: ['connect', 'odoo:sales'],
            filters: [Filter::SEARCH, Filter::PROVIDER, Filter::STATE],
            sorts: [['key' => 'name', 'title' => self::say('name')], ['key' => 'seen', 'title' => self::say('seen')]], isOfDays: false,
        );
    }

    public function choices(User $reader, array $companies): array
    {
        return [Filter::STATE => array_map(static fn (string $one): array => ['value' => $one, 'title' => self::say('states.'.$one)], self::STATES)];
    }

    public function answer(Ask $ask): Answer
    {
        $sources = $this->sources($ask->companies);
        $found = $this->narrowed($sources, $ask);
        $silent = LegalEntity::query()->whereKey(array_diff($ask->companies, array_column($sources, 'company')))->orderBy('id')->get();
        $coverage = array_map(static fn (array $one): Covered => $one['covered'], $found);

        // Asked for one of them alone, the others are not missing.
        if ($ask->only === []) {
            foreach ($silent as $company) {
                $coverage[] = new Covered((int) $company->id, 'connect', null, Said::of('enterprise_ground.sources_today.nothing_of', ['company' => self::nameOf($company)]), Covered::UNAVAILABLE, why: self::say('nothing_connected'));
            }
        }

        return Building::for($ask)
            ->add(self::say('at_a_glance'), static fn (): Figures => self::figures($found))
            ->block('sources', self::say('table'), fn (): ?Table => $sources === [] ? null : $this->table($found, $ask))
            ->add(self::say('rests_on'), static fn (): ?Trust => $found === [] ? null : new Trust('rests_on', self::say('rests_on'), array_column($found, 'covered')))
            ->answer($coverage, method: self::say('method', ['hours' => self::FRESH_HOURS]), state: self::standing($sources, $found));
    }

    /**
     * Null is as the coverage says. Asked for the silent ones alone it is about sources that are there, and beside others that answer.
     *
     * @param  list<array<string, mixed>>  $sources
     * @param  list<array<string, mixed>>  $found
     */
    private static function standing(array $sources, array $found): ?string
    {
        $isHeard = static fn (array $one): bool => $one['stands'] !== self::NEVER;

        return $found !== [] && ! array_any($found, $isHeard) && array_any($sources, $isHeard) ? Answer::PARTIAL : null;
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @return list<array{key: string, company: int, whose: string, told: Said, name: string, provider: string, stands: string, seen: ?CarbonImmutable, covered: Covered}>
     */
    private function sources(array $companies): array
    {
        $names = LegalEntity::query()->whereKey($companies)->get()->mapWithKeys(static fn (LegalEntity $one): array => [(int) $one->id => $one])->all();
        $told = ConnectSource::query()->whereIn('legal_entity_id', $companies)->where('state', ConnectSource::GIVEN)->with(['account' => static fn (object $account): object => $account->withoutGlobalScopes()])
            ->orderBy('name')->orderBy('id')->get()
            ->map(static fn (ConnectSource $one): array => self::row(
                'source-'.$one->id, $names[(int) $one->legal_entity_id], $one->name, $one->account->provider, $one->account->answered_at?->toImmutable(),
                $one->account->state !== 'active' || $one->account->failing_since !== null, (int) $one->id, 'connect',
            ))->values()->all();

        foreach ($names as $company) {
            $books = EntityBooks::verifiedCompanies($company);

            if ($books !== [] && Company::query()->whereKey($books)->exists()) {
                $at = $this->odoo->iso($books);
                array_unshift($told, self::row('odoo-'.$company->id, $company, 'Odoo', 'odoo', $at === null ? null : CarbonImmutable::parse($at), false, null, 'odoo:sales'));
            }
        }

        return $told;
    }

    /** @return array{key: string, company: int, whose: string, told: Said, name: string, provider: string, stands: string, seen: ?CarbonImmutable, covered: Covered} */
    private static function row(string $key, LegalEntity $company, string $name, string $provider, ?CarbonImmutable $seen, bool $standsStill, ?int $source, string $dataset): array
    {
        $stands = match (true) {
            $seen === null => self::NEVER,
            $standsStill => self::STANDS_STILL,
            $seen->lessThan(now()->subHours(self::FRESH_HOURS)) => self::OLD,
            default => self::ANSWERS,
        };

        return [
            'key' => $key, 'company' => (int) $company->id, 'whose' => $company->displayName('en').' '.$company->displayName('ar'), 'told' => Said::of('enterprise_ground.as_told', ['name' => self::nameOf($company)]), 'name' => $name, 'provider' => $provider, 'stands' => $stands, 'seen' => $seen,
            'covered' => new Covered((int) $company->id, $dataset, $source, Said::of('enterprise_ground.sources_today.named', ['source' => $name, 'company' => self::nameOf($company)]), match ($stands) {
                self::NEVER => Covered::UNAVAILABLE,
                self::ANSWERS => Covered::COMPLETE,
                default => Covered::STALE,
            }, seenAt: $seen, why: $stands === self::ANSWERS ? null : self::say('why.'.$stands)),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $sources
     * @return list<array<string, mixed>>
     */
    private function narrowed(array $sources, Ask $ask): array
    {
        [$search, $state, $provider] = [$ask->only(Filter::SEARCH), $ask->only(Filter::STATE), $ask->only(Filter::PROVIDER)];

        return array_values(array_filter($sources, static fn (array $one): bool => ($search === null || mb_stripos($one['name'].' '.$one['whose'], (string) $search) !== false)
            && ($state === null || $one['stands'] === $state) && ($provider === null || $one['provider'] === $provider)));
    }

    /** @param  list<array<string, mixed>>  $found */
    private static function figures(array $found): Figures
    {
        $of = static fn (string ...$states): Metric => Metric::ok(count(array_filter($found, static fn (array $one): bool => in_array($one['stands'], $states, true))));

        return new Figures('at_a_glance', self::say('at_a_glance'), $found === [] ? [] : [
            new Tile('answering', self::say('tiles.answering'), $of(self::ANSWERS), says: self::say('tiles.of_all', ['all' => count($found)])),
            new Tile('old', self::say('tiles.old'), $of(self::OLD, self::STANDS_STILL)),
            new Tile('never', self::say('tiles.never'), $of(self::NEVER)),
        ]);
    }

    /** @param  list<array<string, mixed>>  $found */
    private function table(array $found, Ask $ask): Table
    {
        // The usual way of a name is from its beginning, that of a moment from the newest.
        $turned = str_starts_with((string) $ask->sort, '-') ? -1 : 1;
        ltrim((string) $ask->sort, '-') === 'seen'
            ? usort($found, static fn (array $one, array $other): int => $turned * (($other['seen']?->getTimestamp() ?? 0) <=> ($one['seen']?->getTimestamp() ?? 0)))
            : ($ask->sort === null ?: usort($found, static fn (array $one, array $other): int => $turned * strnatcasecmp($one['name'], $other['name'])));

        return new Table('sources', self::say('table'), array_values(array_filter([
            new Column('name', self::say('name'), Column::WORDS, true, 'name'),
            $ask->isAboutOne() ? null : new Column('company', self::say('company')),
            new Column('stands', self::say('stands'), Column::STATE),
            new Column('seen', self::say('seen'), Column::MOMENT, sort: 'seen'),
        ])), array_map(static fn (array $one): array => [
            'key' => $one['key'], 'link' => null, 'tone' => null, 'cells' => array_filter([
                'name' => $one['name'], 'company' => $ask->isAboutOne() ? null : $one['told'], 'seen' => $one['seen']?->toIso8601String(),
                'stands' => Column::state(self::say('states.'.$one['stands']), match ($one['stands']) {
                    self::ANSWERS => Block::GOOD,
                    self::NEVER => Block::UNKNOWN,
                    default => Block::WATCH,
                }),
            ], static fn (mixed $cell): bool => $cell !== null) + ['seen' => null],
        ], array_slice($found, ($ask->page - 1) * $ask->size, $ask->size)), $ask->page, max(1, (int) ceil(count($found) / $ask->size)), count($found));
    }

    /** @return array{en: string, ar: string} */
    private static function nameOf(LegalEntity $company): array
    {
        return ['en' => $company->displayName('en'), 'ar' => $company->displayName('ar')];
    }

    /** @param  array<string, string|int>  $with */
    private static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_ground.sources_today.'.$what, $with);
    }
}
