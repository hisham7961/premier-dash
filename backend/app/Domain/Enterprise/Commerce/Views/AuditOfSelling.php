<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Commerce\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Commerce\SellingAudit;
use App\Domain\Enterprise\Things\Views\Product360;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Commerce\Audit\Finding;
use App\Domain\Intelligence\Commerce\Audit\Looked;
use App\Domain\Intelligence\Commerce\CommercialAudit as Audit;
use App\Domain\Strategy\Said;
use App\Domain\Support\ReadOnce;
use App\Models\User;

/** What loses money or does not fit in selling, each with what it rests on, and beside it what only looks like a mistake. */
final readonly class AuditOfSelling implements OffersItsOwn, View
{
    use OfCommerce;

    public const string KEY = 'commerce.audit';

    /** Kinds whose two sides are parts of a hundred. */
    private const array OF_A_HUNDRED = [Audit::FEE_ROSE, Audit::RETURNS, Audit::LITTLE_LEFT];

    public function __construct(private SellingAudit $audit) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(
            self::KEY, 'commerce', self::say('audit.title'), self::say('audit.about'), [P::ENTERPRISE_VIEW_COMMERCE], ['S7.1.1', 'S7.1.2', 'S7.1.3', 'S7.1.4', 'D04.06', 'D04.12'], ['orders', 'listings', 'charges', 'payouts', 'returns', 'stock', 'ad_days'],
            [Filter::CHANNEL, Filter::STATE],
        );
    }

    public function choices(User $reader, array $companies): array
    {
        return [Filter::STATE => array_map(static fn (string $one): array => ['value' => $one, 'title' => self::say('audit.kinds.'.$one)], SellingAudit::shownTo($reader))];
    }

    public function answer(Ask $ask): Answer
    {
        return ReadOnce::during(function () use ($ask): Answer {
            $kind = $ask->only(Filter::STATE);
            $stores = self::stores($ask);
            // A page past the last is told as the last one there is: what was found is the same on each of them.
            $looks = ReadOnce::of('the audit of selling '.$ask->days->key().json_encode([$ask->reader->id, $ask->companies, $ask->currency, $ask->withTax, $kind, $stores]), fn (): array => $this->audit->over(self::context($ask), $ask->reader, $kind === null ? null : [$kind], $stores));
            $all = array_merge(...array_map(static fn (Looked $one): array => $one->findings, array_values($looks)) ?: [[]]);
            [$open, $explained] = [array_values(array_filter($all, static fn (Finding $one): bool => $one->isOpen())), array_values(array_filter($all, static fn (Finding $one): bool => ! $one->isOpen()))];

            return Building::for($ask)
                ->add(self::say('blocks.at_a_glance'), static fn (): Figures => self::figures($open, $explained, $looks))
                ->add(self::say('blocks.findings'), static fn (): Table => self::table('findings', $open, $ask))
                ->add(self::say('blocks.explained'), static fn (): ?Table => $explained === [] ? null : self::table('explained', $explained, $ask))
                ->add(self::say('blocks.looked'), static fn (): Table => self::looked($looks, $kind === null ? Audit::KINDS : [$kind]))
                ->add(self::say('blocks.meant'), static fn (): Leads => new Leads('meant', self::say('blocks.meant'), [['key' => 'rules', 'title' => self::say('rules.title'), 'says' => self::say('rules.about'), 'link' => self::RULES]]))
                ->answer(self::coverage($ask, ['orders']), method: self::say('audit.method'));
        });
    }

    /**
     * @param  list<Finding>  $open
     * @param  list<Finding>  $explained
     * @param  array<string, Looked>  $looks
     */
    private static function figures(array $open, array $explained, array $looks): Figures
    {
        $of = static fn (callable $which): Metric => Metric::ok(count(array_filter($open, $which)));

        return new Figures('at_a_glance', self::say('blocks.at_a_glance'), [
            new Tile('open', self::say('tiles.open'), Metric::ok(count($open)), isMoreBetter: false),
            new Tile('wrong', self::say('tiles.wrong'), $of(static fn (Finding $one): bool => $one->verdict === Finding::WRONG), isMoreBetter: false),
            new Tile('to_finance', self::say('tiles.to_finance'), $of(static fn (Finding $one): bool => $one->to === Finding::TO_FINANCE)),
            new Tile('to_commerce', self::say('tiles.to_commerce'), $of(static fn (Finding $one): bool => $one->to === Finding::TO_COMMERCE)),
            new Tile('explained', self::say('tiles.explained'), Metric::ok(count($explained)), says: self::say('tiles.explained_how')),
            new Tile('could_not', self::say('tiles.could_not'), Metric::ok(count(array_filter($looks, static fn (Looked $one): bool => ! $one->couldLook()))), says: self::say('tiles.could_not_how')),
        ]);
    }

    /** @param  list<Finding>  $findings */
    private static function table(string $key, array $findings, Ask $ask): Table
    {
        $most = 50;
        $rows = array_slice($findings, $key === 'findings' ? ($ask->page - 1) * $most : 0, $most);

        return new Table($key, self::say('blocks.'.$key), [
            new Column('about', self::say('columns.about'), Column::WORDS, true), new Column('what', self::say('columns.found'), Column::STATE, true), new Column('why', self::say('columns.why')), new Column('stores', self::say('columns.store')),
            new Column('is', self::say('columns.is'), Column::FIGURE), new Column('against', self::say('columns.against'), Column::FIGURE), new Column('worth', self::say('columns.worth'), Column::FIGURE), new Column('rests_on', self::say('columns.rests_on')), new Column('to', self::say('columns.goes_to')),
        ], array_map(static fn (Finding $one): array => [
            'key' => $one->key().'-'.$one->why, 'link' => self::link($one), 'tone' => null,
            'cells' => array_filter([
                'about' => self::about($one), 'what' => Column::state(self::say('audit.kinds.'.$one->kind), match ($one->verdict) {
                    Finding::WRONG => 'act', Finding::ASKED => 'watch', Finding::UNKNOWN => 'unknown', default => 'good'
                }),
                'why' => self::say('audit.why.'.$one->why), 'stores' => $one->stores === [] ? null : implode(', ', array_unique($one->stores)),
                'is' => self::side($one, $one->is), 'against' => self::side($one, $one->against), 'worth' => $one->worth, 'rests_on' => self::say('audit.rests_on.'.$one->kind, ['n' => $one->sample]), 'to' => self::say('audit.to.'.$one->to),
            ], static fn (mixed $cell): bool => $cell !== null),
        ], $rows), $key === 'findings' ? $ask->page : 1, $key === 'findings' ? max(1, (int) ceil(count($findings) / $most)) : 1, count($findings), says: self::say('audit.'.$key.'_how'));
    }

    private static function side(Finding $one, Metric $figure): Metric
    {
        return in_array($one->kind, self::OF_A_HUNDRED, true) ? self::percent($figure) : $figure;
    }

    private static function about(Finding $one): Said|string
    {
        return match ($one->about['kind']) {
            'case' => Said::of('enterprise_ties.kinds.'.$one->about['name']), 'customers' => self::say('audit.new_customers'), default => $one->about['name'] ?? $one->about['key'] ?? self::say('audit.unnamed'),
        };
    }

    private static function link(Finding $one): ?string
    {
        $company = $one->company === 0 ? null : $one->company;

        return match (true) {
            $one->kind === Audit::RECORDS_APART => '/enterprise/cases?'.http_build_query(['kind' => $one->about['name'], ...$company === null ? [] : ['entity' => $company]]),
            $one->about['kind'] === 'product' && $one->about['id'] !== null => self::to(Product360::KEY, $company, ['product' => $one->about['id']]),
            default => null,
        };
    }

    /**
     * @param  array<string, Looked>  $looks
     * @param  list<string>  $kinds
     */
    private static function looked(array $looks, array $kinds): Table
    {
        return new Table('looked', self::say('blocks.looked'), [
            new Column('what', self::say('columns.question'), Column::WORDS, true), new Column('looked', self::say('columns.looked_at'), Column::FIGURE, true), new Column('found', self::say('columns.found'), Column::FIGURE), new Column('least', self::say('columns.least')), new Column('why', self::say('columns.could_not')),
        ], array_map(static function (string $kind) use ($looks): array {
            $look = $looks[$kind] ?? null;

            return ['key' => $kind, 'link' => null, 'tone' => $look?->couldLook() === true ? null : 'unknown', 'cells' => array_filter([
                'what' => self::say('audit.kinds.'.$kind), 'looked' => $look?->couldLook() === true ? Metric::ok($look->looked) : Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE), 'found' => $look?->couldLook() === true ? Metric::ok(count($look->findings)) : Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE),
                'least' => self::say('audit.least.'.$kind, ['n' => Audit::LEAST[$kind]]), 'why' => $look === null ? self::say('audit.could_not.not_yours') : ($look->why === null ? null : self::say('audit.could_not.'.$look->why)),
            ], static fn (mixed $cell): bool => $cell !== null)];
        }, $kinds), all: count($kinds), says: self::say('audit.looked_how'));
    }
}
