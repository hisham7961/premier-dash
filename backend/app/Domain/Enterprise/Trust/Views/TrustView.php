<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Trust\Views;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Fabric\Trust\Conflicts;
use App\Domain\Fabric\Trust\Drifts;
use App\Domain\Fabric\Trust\Measure;
use App\Domain\Fabric\Trust\Trust;
use App\Domain\Fabric\Trust\TrustRead;
use App\Domain\Strategy\Said;
use App\Models\FabricTrustTarget;
use App\Models\LegalEntity;
use App\Models\ReportExport;
use App\Models\User;

/** How far the data of these companies can be trusted, kind by kind, and what waits for somebody where it cannot. */
final class TrustView implements OffersItsOwn, View
{
    public const KEY = 'data.trust';

    private const array TONES = [
        TrustRead::VERIFIED => Block::GOOD, TrustRead::ESTIMATED => null, TrustRead::INFERRED => null, TrustRead::INCOMPLETE => Block::WATCH, TrustRead::STALE => Block::WATCH, TrustRead::CONFLICTING => Block::ACT, TrustRead::UNAVAILABLE => Block::UNKNOWN,
    ];

    public function __construct(private readonly Trust $trust) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(
            self::KEY, 'data', self::say('title'), self::say('lead'), permissions: [Permissions::ENTERPRISE_VIEW_TRUST], asks: ['O4.6', 'D02.07', 'D02.08', 'D11.05', 'S15.2.4'], datasets: ['connect'], filters: [Filter::STATE],
            sorts: [['key' => 'state', 'title' => self::column('state')], ['key' => 'whole', 'title' => self::column('whole')]], isOfDays: false,
        );
    }

    public function choices(User $reader, array $companies): array
    {
        return [Filter::STATE => array_map(static fn (string $one): array => ['value' => $one, 'title' => Said::of('enterprise_trust.states.'.$one)], TrustRead::STATES)];
    }

    public function answer(Ask $ask): Answer
    {
        $read = array_merge(...array_map(array_values(...), array_values($this->trust->over($ask->companies))));
        $state = $ask->only(Filter::STATE);
        $found = array_values(array_filter($read, static fn (TrustRead $one): bool => $state === null || $one->state === $state));
        $names = LegalEntity::query()->whereKey($ask->companies)->get()->mapWithKeys(static fn (LegalEntity $one): array => [(int) $one->id => ['en' => $one->displayName('en'), 'ar' => $one->displayName('ar')]])->all();
        $conflicts = array_sum(array_map(static fn (object $one): int => (int) $one->of, Conflicts::lowering($ask->companies)));
        $drifts = count(Drifts::lowering($ask->companies));

        return Building::for($ask)
            ->block('at_a_glance', self::say('tiles'), static fn (): ?Figures => $read === [] ? null : self::tiles($read, $conflicts, $drifts))
            ->block('matrix', self::say('matrix'), static fn (): ?Table => $read === [] ? null : self::matrix($found, $names, $ask))
            ->block('wholes', self::say('of_what'), static fn (): ?Sentences => $read === [] ? null : self::wholes($found))
            ->block('open', self::say('open'), static fn (): ?Sentences => $read === [] ? null : self::open($found, $names, $ask))
            ->block('targets', self::say('targets'), static fn (): ?Table => self::targets($names, $ask))
            ->block('reports', self::say('reports'), static fn (): ?Table => self::reports($ask, $names))
            ->block('leads', self::say('open_how'), static fn (): Leads => self::leads($ask, $conflicts + $drifts))
            ->answer(self::coverage($found, $names), $read === [] ? [self::say('nothing')] : [], method: self::say('method'), asOf: $found === [] ? null : max(array_map(static fn (TrustRead $one): mixed => $one->askedAt, $found)));
    }

    /** @param  list<TrustRead>  $read */
    private static function tiles(array $read, int $conflicts, int $drifts): Figures
    {
        $of = static fn (string ...$states): Metric => Metric::ok(count(array_filter($read, static fn (TrustRead $one): bool => in_array($one->state, $states, true))));

        return new Figures('at_a_glance', self::say('tiles'), [
            new Tile('verified', self::say('tile_verified'), $of(TrustRead::VERIFIED), isMoreBetter: true, says: self::say('tile_verified_how')),
            new Tile('below', self::say('tile_below'), $of(TrustRead::CONFLICTING, TrustRead::STALE, TrustRead::INCOMPLETE, TrustRead::UNAVAILABLE), isMoreBetter: false, says: self::say('tile_below_how')),
            new Tile('conflicts', self::say('tile_conflicts'), Metric::ok($conflicts), isMoreBetter: false, says: self::say('tile_conflicts_how')),
            new Tile('changed', self::say('tile_changed'), Metric::ok($drifts), isMoreBetter: false, says: self::say('tile_changed_how')),
        ]);
    }

    /**
     * @param  list<TrustRead>  $found
     * @param  array<int, array{en: string, ar: string}>  $names
     */
    private static function matrix(array $found, array $names, Ask $ask): Table
    {
        // The worst first, unless somebody asked for another way.
        $turned = str_starts_with((string) $ask->sort, '-') ? -1 : 1;
        $order = array_flip(TrustRead::STATES);
        ltrim((string) $ask->sort, '-') === 'whole'
            ? usort($found, static fn (TrustRead $one, TrustRead $other): int => $turned * (($one->wholeAt?->getTimestamp() ?? 0) <=> ($other->wholeAt?->getTimestamp() ?? 0)))
            : usort($found, static fn (TrustRead $one, TrustRead $other): int => $turned * (($order[$one->state] <=> $order[$other->state]) ?: strcmp($one->dataset, $other->dataset)));

        return new Table('matrix', self::say('matrix'), array_values(array_filter([
            new Column('dataset', self::column('dataset'), isMain: true), $ask->isAboutOne() ? null : new Column('company', self::column('company'), isMain: true), new Column('state', self::column('state'), Column::STATE, true, 'state'), new Column('why', self::column('why')),
            ...array_map(static fn (string $one): Column => new Column($one, Said::of('enterprise_trust.measures.'.$one)), ['completeness', 'validity', 'freshness', 'uniqueness', 'consistency']),
            new Column('facts', self::column('facts')), new Column('asked', self::column('asked'), Column::MOMENT), new Column('whole', self::column('whole'), Column::MOMENT, sort: 'whole'), new Column('told', self::column('told'), Column::MOMENT),
        ])), array_map(static fn (TrustRead $one): array => ['key' => $one->company.'-'.$one->dataset, 'link' => null, 'tone' => self::TONES[$one->state], 'cells' => [
            'dataset' => Said::of('enterprise_facts.datasets.'.$one->dataset), ...($ask->isAboutOne() ? [] : ['company' => self::named($names[$one->company])]), 'state' => Column::state(Said::of('enterprise_trust.states.'.$one->state), self::TONES[$one->state]),
            'why' => self::why($one) ?? Said::of('enterprise_trust.states_say.'.$one->state), ...array_map(self::measured(...), $one->measures()),
            'facts' => (string) $one->facts, 'asked' => $one->askedAt?->toIso8601String(), 'whole' => $one->wholeAt?->toIso8601String(), 'told' => $one->toldAt?->toIso8601String(),
        ]], array_slice($found, ($ask->page - 1) * $ask->size, $ask->size)), $ask->page, max(1, (int) ceil(count($found) / $ask->size)), count($found));
    }

    private static function measured(Measure $one): Said
    {
        return $one->isKnown() ? Said::of('enterprise_trust.share', ['percent' => (string) $one->percent(), 'part' => (string) $one->part, 'whole' => (string) $one->whole]) : Said::of('enterprise_trust.no_share');
    }

    /**
     * What each share is a share of, and why some have none: once below the table and not in every cell.
     *
     * @param  list<TrustRead>  $found
     */
    private static function wholes(array $found): ?Sentences
    {
        $said = [];

        foreach (array_keys($found === [] ? [] : $found[0]->measures()) as $measure) {
            foreach (array_unique(array_map(static fn (TrustRead $one): string => $one->measures()[$measure]->of, $found)) as $of) {
                $said[] = ['said' => Said::of('enterprise_trust.of_what', ['measure' => Said::of('enterprise_trust.measures.'.$measure), 'says' => Said::of('enterprise_trust.of.'.$of)]), 'tone' => null, 'link' => null];
            }
        }

        return $said === [] ? null : new Sentences('wholes', self::say('of_what'), $said);
    }

    /** One contradiction, two of them, eleven: each as its language counts. */
    private static function counted(string $what, int $count): Said
    {
        $in = static fn (string $locale): string => trans_choice('enterprise_trust.'.$what, $count, ['count' => (string) $count], $locale);

        return Said::of('enterprise_ground.as_told', ['name' => ['en' => $in('en'), 'ar' => $in('ar')]]);
    }

    private static function why(TrustRead $one): ?Said
    {
        $first = array_key_first($one->limits);

        return $first === null ? null : self::counted('limits.'.$first, $one->limits[$first]);
    }

    /**
     * @param  list<TrustRead>  $found
     * @param  array<int, array{en: string, ar: string}>  $names
     */
    private static function open(array $found, array $names, Ask $ask): Sentences
    {
        $said = [];

        foreach ($found as $one) {
            foreach (array_intersect_key($one->limits, array_flip(['conflicts', 'field_gone', 'unknown_words', 'unusual_days', 'halted', 'refused_rows'])) as $limit => $many) {
                $said[] = [
                    'said' => Said::of('enterprise_trust.line', ['what' => Said::of('enterprise_facts.datasets.'.$one->dataset), 'company' => $names[$one->company], 'says' => self::counted('limits.'.$limit, $many)]),
                    'tone' => $limit === 'conflicts' ? Block::ACT : Block::WATCH, 'link' => in_array($limit, ['halted', 'refused_rows'], true) ? null : '/enterprise/questions?entity='.$one->company,
                ];
            }
        }

        return new Sentences('open', self::say('open'), $said === [] ? [['said' => self::say('nothing_open'), 'tone' => Block::GOOD, 'link' => null]] : array_slice($said, 0, $ask->size), self::say('open_how'));
    }

    /** @param  array<int, array{en: string, ar: string}>  $names */
    private static function targets(array $names, Ask $ask): ?Table
    {
        $rows = FabricTrustTarget::query()->whereIn('legal_entity_id', $ask->companies)->where('state', FabricTrustTarget::STANDS)->orderBy('id')->get()->keyBy(static fn (FabricTrustTarget $one): string => $one->legal_entity_id.'-'.$one->dataset)->values();

        return $rows->isEmpty() ? null : new Table('targets', self::say('targets'), array_values(array_filter([
            new Column('dataset', self::column('dataset'), isMain: true), $ask->isAboutOne() ? null : new Column('company', self::column('company'), isMain: true), new Column('whole_from', self::column('whole_from'), Column::DAY, true),
            new Column('percent', self::column('percent')), new Column('fresh', self::column('fresh')), new Column('tolerance', self::column('tolerance')), new Column('version', self::column('version')),
        ])), $rows->map(static fn (FabricTrustTarget $one): array => ['key' => 'target-'.$one->id, 'link' => '/enterprise/authority?entity='.$one->legal_entity_id, 'tone' => null, 'cells' => [
            'dataset' => Said::of('enterprise_facts.datasets.'.$one->dataset), ...($ask->isAboutOne() ? [] : ['company' => self::named($names[(int) $one->legal_entity_id])]), 'whole_from' => $one->whole_from?->toDateString(), 'percent' => self::percent($one->whole_percent),
            'fresh' => $one->fresh_minutes === null ? null : self::counted('minutes', (int) $one->fresh_minutes), 'tolerance' => self::percent($one->tolerance_percent), 'version' => (string) $one->version,
        ]])->all(), says: self::say('targets_how'));
    }

    /**
     * Reports whose figures rest on told facts, for whoever holds everything each of them took.
     *
     * @param  array<int, array{en: string, ar: string}>  $names
     */
    private static function reports(Ask $ask, array $names): ?Table
    {
        $made = ReportMadeView::open($ask->reader, $ask->companies);

        return $made === [] ? null : new Table('reports', self::say('reports'), [new Column('report', self::column('report'), isMain: true), new Column('made', self::column('made'), Column::MOMENT, true)],
            array_map(static fn (ReportExport $one): array => ['key' => 'report-'.$one->id, 'link' => '/enterprise/data?view='.ReportMadeView::KEY.'&report='.$one->id.($ask->isAboutOne() ? '&entity='.$ask->companies[0] : ''), 'tone' => null, 'cells' => ['report' => ReportMadeView::titleOf($one), 'made' => $one->completed_at?->toIso8601String()]], array_slice($made, 0, 10)), says: self::say('reports_how'));
    }

    private static function leads(Ask $ask, int $open): Leads
    {
        $of = $ask->isAboutOne() ? '?entity='.$ask->companies[0] : '';

        return new Leads('leads', self::say('open_how'), [
            ['key' => 'questions', 'title' => self::say('to_conflicts'), 'says' => $open === 0 ? self::say('nothing_open') : null, 'link' => '/enterprise/questions'.$of],
            ['key' => 'authority', 'title' => self::say('to_authority'), 'says' => null, 'link' => '/enterprise/authority'.$of],
        ]);
    }

    /**
     * @param  list<TrustRead>  $found
     * @param  array<int, array{en: string, ar: string}>  $names
     * @return list<Covered>
     */
    private static function coverage(array $found, array $names): array
    {
        return array_map(static fn (TrustRead $one): Covered => new Covered($one->company, $one->dataset, count($one->sources) === 1 ? $one->sources[0] : null, Said::of('enterprise_trust.of_company', ['what' => Said::of('enterprise_facts.datasets.'.$one->dataset), 'company' => $names[$one->company]]), match ($one->state) {
            TrustRead::VERIFIED => Covered::VERIFIED, TrustRead::CONFLICTING => Covered::CONFLICTING, TrustRead::STALE => Covered::STALE, TrustRead::INCOMPLETE => Covered::PARTIAL, TrustRead::UNAVAILABLE => Covered::UNAVAILABLE, default => Covered::ESTIMATED,
        }, seenAt: $one->wholeAt, share: $one->completeness->percent(), why: self::why($one)), $found);
    }

    private static function percent(mixed $one): ?string
    {
        return $one === null ? null : rtrim(rtrim(bcadd((string) $one, '0', 2), '0'), '.').'%';
    }

    /** @param  array{en: string, ar: string}  $name */
    private static function named(array $name): Said
    {
        return Said::of('enterprise_ground.as_told', ['name' => $name]);
    }

    private static function say(string $what): Said
    {
        return Said::of('enterprise_trust.view.'.$what);
    }

    private static function column(string $what): Said
    {
        return Said::of('enterprise_trust.columns.'.$what);
    }
}
