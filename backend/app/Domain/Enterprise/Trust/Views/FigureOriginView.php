<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Trust\Views;

use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Metrics\Dictionary;
use App\Domain\Enterprise\Metrics\Figure;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Fabric\Lineage\FigureReference;
use App\Domain\Fabric\Lineage\Lineage;
use App\Domain\Fabric\Lineage\Trace;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Strategy\Said;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Models\User;

/** Where one figure comes from: its rule, whom it asked, and record by record what was said and when we heard of it. */
final class FigureOriginView implements OffersItsOwn, View
{
    public const KEY = 'data.figure_origin';

    public function __construct(private readonly Lineage $lineage) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(
            self::KEY, 'data', self::say('title'), self::say('records_how'), permissions: [Permissions::ENTERPRISE_VIEW_TRUST], asks: ['D02.04', 'D11.05.a', 'S5.1.1'], datasets: ['connect', 'orders', 'charges', 'payouts', 'movements', 'parcels', 'ad_days'],
            filters: [Filter::FIGURE], takesSeveral: false,
        );
    }

    public function choices(User $reader, array $companies): array
    {
        $found = array_filter(Dictionary::openTo($reader), static fn (Figure $one): bool => isset(MetricRegistry::all()[$one->id]) && array_any($one->restsOn, FactSource::isTold(...)));

        return [Filter::FIGURE => array_values(array_map(static fn (Figure $one): array => ['value' => $one->id, 'title' => self::told($one->en, $one->ar)], $found))];
    }

    public function answer(Ask $ask): Answer
    {
        $figure = $ask->only(Filter::FIGURE);

        if ($figure === null) {
            return ConnectSource::query()->whereIn('legal_entity_id', $ask->companies)->whereNotNull('given_at')->exists()
                ? Building::for($ask)->block('figures', self::say('choose'), fn (): Table => $this->toChoose($ask))->answer()
                : Building::for($ask)->answer([], [Said::of('enterprise_trust.quality_no_source')], state: Answer::EMPTY);
        }

        $currency = $ask->currency ?? FigureNow::currencyOf(LegalEntity::query()->findOrFail($ask->companies[0]));
        $its = $this->lineage->of(new FigureReference((string) $figure, $ask->companies, $ask->days->startDate(), $ask->days->endDate(), $currency), $ask->reader, $ask->page, min(100, $ask->size));

        return $its === null ? Building::for($ask)->answer([], [self::say('none')], state: Answer::EMPTY) : Building::for($ask)
            ->block('result', self::told($its->figure->name['en'], $its->figure->name['ar']), static fn (): Figures => self::result($its))
            ->block('rule', self::say('rule'), static fn (): Sentences => new Sentences('rule', self::say('rule'), [['said' => self::told($its->figure->formula['en'], $its->figure->formula['ar']), 'tone' => null, 'link' => null], ['said' => self::say('version', ['version' => $its->figure->version]), 'tone' => null, 'link' => null]]))
            ->block('sources', self::say('sources'), static fn (): ?Table => $its->sources === [] ? null : self::sources($its))
            ->block('records', self::say('records'), static fn (): ?Table => $its->records === [] ? null : self::records($its))
            ->answer(state: $its->figure->result->isAvailable() && ! $its->figure->result->isEstimated() ? null : Answer::PARTIAL);
    }

    private static function result(Trace $its): Figures
    {
        return new Figures('result', self::told($its->figure->name['en'], $its->figure->name['ar']), [
            new Tile($its->figure->id, self::told($its->figure->name['en'], $its->figure->name['ar']), $its->figure->result),
            ...array_map(static fn (array $one): Tile => new Tile($one['id'], self::told($one['name']['en'], $one['name']['ar']), $one['result'], says: self::say('version', ['version' => $one['version']])), array_values(array_filter($its->figure->parts, static fn (array $one): bool => $one['id'] !== $its->figure->id))),
        ]);
    }

    private static function sources(Trace $its): Table
    {
        return new Table('sources', self::say('sources'), [
            new Column('source', self::column('source'), isMain: true), new Column('dataset', self::column('dataset')), new Column('believed', self::column('believed'), Column::STATE, true), new Column('days', self::column('days')), new Column('facts', self::column('facts'), isMain: true),
            new Column('known', self::column('known')),
        ], array_map(static fn (array $one, int $at): array => ['key' => 'source-'.$one['source'].'-'.$at, 'link' => null, 'tone' => $one['counts'] ? null : Block::UNKNOWN, 'cells' => [
            'source' => $one['name'], 'dataset' => Said::of('enterprise_facts.datasets.'.$one['dataset']),
            'believed' => Column::state(Said::of($one['counts'] ? ($one['version'] === null ? 'enterprise_trust.usual' : 'enterprise_trust.approved') : 'enterprise_trust.origin.beside'), $one['version'] === null ? null : Block::GOOD),
            'days' => self::days($one['from'], $one['to']), 'facts' => (string) $one['facts'],
            'known' => $one['read_to'] === null ? null : self::days($one['read_from']?->toDateString(), $one['read_to']->toDateString()),
        ]], $its->sources, array_keys($its->sources)));
    }

    private static function records(Trace $its): Table
    {
        $names = array_column($its->sources, 'name', 'source');

        return new Table('records', self::say('records'), [
            new Column('key', self::column('key'), isMain: true), new Column('source', self::column('source')), new Column('day', self::column('day'), Column::DAY, true), new Column('counts', self::column('counts'), isMain: true), new Column('seen', self::column('seen'), Column::MOMENT), new Column('taken', self::column('taken'), Column::MOMENT),
            new Column('read_by', self::column('read_by')), new Column('states', self::column('states')), new Column('mode', self::column('mode')),
        ], array_map(static fn (array $one, int $at): array => ['key' => 'record-'.$at, 'link' => null, 'tone' => null, 'cells' => [
            'key' => $one['key'], 'source' => $names[$one['source']] ?? null, 'day' => $one['day'], 'counts' => self::amount($one['counts'], $one['currency']), 'seen' => $one['seen_at']?->toIso8601String(), 'taken' => $one['taken_at']?->toIso8601String(),
            'read_by' => $one['read_by'] === null ? null : Said::of('enterprise_trust.read_by', ['connector' => $one['read_by'], 'version' => (int) $one['mapping']]), 'states' => (string) $one['states'], 'mode' => $one['mode'] === null ? null : self::say('modes.'.$one['mode']),
        ]], $its->records, array_keys($its->records)), $its->page, max(1, $its->pages), $its->all, says: self::say('records_how'));
    }

    private static function days(?string $from, ?string $to): Said
    {
        return match (true) {
            $from !== null && $to !== null => Said::of('enterprise_trust.days', ['from' => $from, 'to' => $to]),
            $from !== null => Said::of('enterprise_trust.days_from', ['from' => $from]),
            $to !== null => Said::of('enterprise_trust.days_to', ['to' => $to]),
            default => Said::of('enterprise_trust.days_all'),
        };
    }

    /** With every digit the source told, and at least as many as its currency has. */
    private static function amount(string $kept, ?string $currency): string
    {
        [$whole, $rest] = [...explode('.', $kept, 2), ''];
        $rest = str_pad(rtrim($rest, '0'), $currency === null ? 0 : CurrencyPrecision::for($currency), '0');

        return trim($whole.($rest === '' ? '' : '.'.$rest).' '.$currency);
    }

    private static function told(string $en, string $ar): Said
    {
        return Said::of('enterprise_metrics.as_told', ['words' => ['en' => $en, 'ar' => $ar]]);
    }

    /** The figures this reader may ask it of, to choose one of. */
    private function toChoose(Ask $ask): Table
    {
        $found = $this->choices($ask->reader, $ask->companies)[Filter::FIGURE];

        return new Table('figures', self::say('choose'), [new Column('name', Said::of('enterprise_trust.columns.figure'), Column::WORDS, true)], array_map(static fn (array $one): array => [
            'key' => $one['value'], 'tone' => null, 'link' => '/enterprise/data?'.http_build_query(['view' => self::KEY, 'figure' => $one['value'], 'entity' => $ask->companies[0]]), 'cells' => ['name' => $one['title']],
        ], array_slice($found, ($ask->page - 1) * $ask->size, $ask->size)), $ask->page, max(1, (int) ceil(count($found) / $ask->size)), count($found));
    }

    /** @param  array<string, string>  $with */
    private static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_trust.origin.'.$what, $with);
    }

    private static function column(string $what): Said
    {
        return Said::of('enterprise_trust.columns.'.$what);
    }
}
