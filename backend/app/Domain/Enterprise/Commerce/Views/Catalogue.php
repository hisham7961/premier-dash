<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Commerce\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Things\WordOf;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Bars;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Commerce\CatalogueGaps;
use App\Domain\Support\ReadOnce;
use App\Models\User;

/** What the articles in the stores lack. Nothing is published, changed or hidden from here. */
final readonly class Catalogue implements OffersItsOwn, View
{
    use OfCommerce;

    public const string KEY = 'commerce.catalogue';

    public function __construct(private CatalogueGaps $gaps) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(
            self::KEY, 'commerce', self::say('catalogue.title'), self::say('catalogue.about'), [P::ENTERPRISE_VIEW_COMMERCE], ['D04.11', 'D04.04'], ['listings', 'orders'], [Filter::CHANNEL, Filter::STATE, Filter::SEARCH],
        );
    }

    public function choices(User $reader, array $companies): array
    {
        return [Filter::STATE => array_map(static fn (string $one): array => ['value' => $one, 'title' => self::say('catalogue.gaps.'.$one)], CatalogueGaps::KINDS)];
    }

    public function answer(Ask $ask): Answer
    {
        return ReadOnce::during(function () use ($ask): Answer {
            $told = $this->gaps->counts(self::context($ask), self::stores($ask));

            return Building::for($ask)
                ->add(self::say('blocks.at_a_glance'), static fn (): ?Figures => $told['all'] === 0 ? null : new Figures('at_a_glance', self::say('blocks.at_a_glance'), [
                    new Tile('listed', self::say('tiles.listed'), self::whole($told['all'])), new Tile('live', self::say('tiles.live'), self::whole($told['live'])),
                    new Tile('whole', self::say('tiles.whole'), $told['live'] === 0 ? Metric::unavailable(Unavailable::NO_ACTIVITY) : self::share(self::whole(array_sum(array_column($told['by'], 'whole'))), self::whole($told['live'])), isMoreBetter: true, says: self::say('tiles.whole_how')),
                ]))
                ->add(self::say('blocks.gaps'), static fn (): ?Bars => $told['gaps'] === [] ? null : new Bars('gaps', self::say('blocks.gaps'), self::say('tiles.articles'), array_map(static fn (string $kind, int $number): array => [
                    'key' => $kind, 'title' => self::say('catalogue.gaps.'.$kind), 'value' => self::whole($number), 'beside' => null, 'link' => $number === 0 ? null : self::to(self::KEY, $ask->isAboutOne() ? $ask->companies[0] : null, ['state' => $kind]),
                ], array_keys($told['gaps']), $told['gaps']), says: self::say('catalogue.gaps_how')))
                ->add(self::say('blocks.gap_articles'), fn (): Table => $this->table($ask))
                ->add(self::say('blocks.catalogues'), static fn (): Table => new Table('catalogues', self::say('blocks.catalogues'), [
                    new Column('store', self::say('columns.store'), Column::WORDS, true), new Column('all', self::say('tiles.listed'), Column::FIGURE, true), new Column('live', self::say('tiles.live'), Column::FIGURE), new Column('whole', self::say('tiles.whole'), Column::FIGURE, true),
                ], array_map(static fn (array $one): array => ['key' => 'store-'.$one['store'], 'link' => null, 'tone' => null, 'cells' => [
                    'store' => $one['name'], 'all' => self::whole($one['all']), 'live' => self::whole($one['live']), 'whole' => $one['live'] === 0 ? Metric::unavailable(Unavailable::NO_ACTIVITY) : self::share(self::whole($one['whole']), self::whole($one['live'])),
                ]], $told['by']), all: count($told['by'])))
                ->add(self::say('blocks.ways'), static fn (): Leads => self::leads([Prices::KEY, Channels::KEY]))
                ->answer(self::coverage($ask, ['listings']), method: self::say('catalogue.method'));
        });
    }

    private function table(Ask $ask): Table
    {
        $told = $this->gaps->page(self::context($ask), self::stores($ask), $ask->only(Filter::STATE), $ask->only(Filter::SEARCH), $ask->page, $ask->size);

        return new Table('gap_articles', self::say('blocks.gap_articles'), [
            new Column('article', self::say('columns.article'), Column::WORDS, true), new Column('sku', self::say('columns.sku')), new Column('store', self::say('columns.store')), new Column('state', self::say('columns.state')), new Column('lacks', self::say('columns.lacks'), Column::WORDS, true),
        ], array_map(static function (object $one): array {
            $lacks = array_values(array_filter(CatalogueGaps::KINDS, static fn (string $kind): bool => $one->{$kind} === true));
            $in = static fn (string $locale): string => implode($locale === 'ar' ? '، ' : ', ', array_map(static fn (string $kind): string => (string) __('enterprise_commerce.catalogue.gaps.'.$kind, [], $locale), $lacks));

            return ['key' => 'listing-'.$one->id, 'link' => self::toArticle($one->article === null ? null : (int) $one->article, (int) $one->company), 'tone' => null, 'cells' => array_filter([
                'article' => (string) $one->name, 'sku' => $one->sku, 'store' => (string) $one->store_name, 'state' => WordOf::of('listings', 'state', $one->state), 'lacks' => self::say('as_told', ['words' => ['en' => $in('en'), 'ar' => $in('ar')]]),
            ], static fn (mixed $cell): bool => $cell !== null)];
        }, $told['rows']), $ask->page, max(1, (int) ceil($told['all'] / $ask->size)), $told['all'], says: self::say('catalogue.how'));
    }
}
