<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Trust\Views;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Trust\Restated;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Strategy\Said;
use App\Models\FabricToldFigure;
use App\Models\ReportExport;
use App\Models\User;

/** What a report said when it was made and what the same figures come to now. The report itself stays as it is. */
final class ReportMadeView implements OffersItsOwn, View
{
    public const KEY = 'data.report_made';

    private const int OFFERED = 50;

    public function __construct(private readonly Restated $restated) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'data', self::say('title'), self::say('lead'), permissions: [Permissions::ENTERPRISE_VIEW_TRUST], asks: ['D02.16', 'D11.05.b'], datasets: ['connect', 'orders', 'charges', 'payouts', 'movements', 'parcels', 'ad_days'], filters: [Filter::REPORT], isOfDays: false);
    }

    public function choices(User $reader, array $companies): array
    {
        return [Filter::REPORT => array_map(static fn (ReportExport $one): array => ['value' => (int) $one->id, 'title' => Said::of('enterprise_trust.report.named', ['report' => self::titleOf($one), 'at' => (string) $one->completed_at?->toDateString()])], self::open($reader, $companies))];
    }

    public function answer(Ask $ask): Answer
    {
        $report = $ask->only(Filter::REPORT);

        if ($report === null) {
            $made = self::open($ask->reader, $ask->companies);

            return $made === [] ? Building::for($ask)->answer([], [self::say('none')], state: Answer::EMPTY)
                : Building::for($ask)->block('reports', self::say('choose'), static fn (): Table => self::toChoose($made, $ask))->answer();
        }

        ['figures' => $figures, 'left_out' => $leftOut] = $this->restated->of(FabricToldFigure::query()->where('report_export_id', $report)->whereIn('legal_entity_id', $ask->companies)->orderBy('id')->get(), $ask->reader);

        return Building::for($ask)->block('figures', self::say('figures'), static fn (): ?Table => $figures === [] ? null : self::table($figures, $ask))
            ->answer([], [
                ...($leftOut === 0 ? [] : [self::say('not_open')]),
                ...(array_any($figures, static fn (array $one): bool => isset($one['told']->told[Restated::AFTER])) ? [self::say('after')] : []),
            ], method: self::say('lead'), state: $figures === [] ? Answer::EMPTY : null);
    }

    /**
     * The newest reports of these companies, each only for whoever holds every company and every right it took.
     *
     * @param  list<int>  $companies
     * @return list<ReportExport>
     */
    public static function open(User $reader, array $companies): array
    {
        $made = ReportExport::query()->whereIn('id', FabricToldFigure::query()->whereIn('legal_entity_id', $companies)->select('report_export_id'))->orderByDesc('id')->limit(self::OFFERED)->get();

        return $made->filter(static fn (ReportExport $one): bool => array_all((array) ($one->filters['legal_entity_ids'] ?? []), static fn (mixed $company): bool => CompanyAuthority::holdsForEntity($reader, Permissions::ENTERPRISE_VIEW_TRUST, (int) $company))
            && $reader->firstMissing(array_values((array) ($one->filters['relies_on'] ?? []))) === null)->values()->all();
    }

    public static function titleOf(ReportExport $one): Said|string
    {
        $title = $one->filters['title'] ?? null;

        return is_array($title) ? Said::of('enterprise_metrics.as_told', ['words' => ['en' => (string) ($title['en'] ?? ''), 'ar' => (string) ($title['ar'] ?? '')]]) : (is_string($title) && $title !== '' ? $title : Said::of('enterprise_trust.columns.report'));
    }

    /** @param  list<ReportExport>  $made */
    private static function toChoose(array $made, Ask $ask): Table
    {
        return new Table('reports', self::say('choose'), [
            new Column('report', Said::of('enterprise_trust.columns.report'), Column::WORDS, true), new Column('made', Said::of('enterprise_trust.columns.made'), Column::MOMENT, true),
        ], array_map(static fn (ReportExport $one): array => [
            'key' => 'report-'.$one->id, 'tone' => null, 'link' => '/enterprise/data?'.http_build_query(['view' => self::KEY, 'report' => (int) $one->id, 'entity' => $ask->companies[0]]),
            'cells' => ['report' => self::titleOf($one), 'made' => $one->completed_at?->toIso8601String()],
        ], array_slice($made, ($ask->page - 1) * $ask->size, $ask->size)), $ask->page, max(1, (int) ceil(count($made) / $ask->size)), count($made));
    }

    /** @param  list<array<string, mixed>>  $figures */
    private static function table(array $figures, Ask $ask): Table
    {
        $column = static fn (string $what): Said => Said::of('enterprise_trust.columns.'.$what);

        return new Table('figures', self::say('figures'), [
            new Column('figure', $column('figure'), isMain: true), new Column('days', $column('days')), new Column('then', $column('then'), Column::FIGURE, true), new Column('now', $column('now'), Column::FIGURE, true), new Column('state', $column('state'), Column::STATE), new Column('why', $column('why')), new Column('version', $column('version')),
        ], array_map(static fn (array $one): array => ['key' => 'told-'.$one['told']->id, 'link' => '/enterprise/data?view='.FigureOriginView::KEY.'&figure='.$one['told']->figure.'&entity='.$one['told']->legal_entity_id.'&start='.$one['told']->from_day->toDateString().'&end='.$one['told']->to_day->toDateString(), 'tone' => $one['is_restated'] ? Block::WATCH : null, 'cells' => [
            'figure' => Said::of('enterprise_metrics.as_told', ['words' => $one['name']]), 'days' => Said::of('enterprise_trust.days', ['from' => $one['told']->from_day->toDateString(), 'to' => $one['told']->to_day->toDateString()]), 'then' => $one['then'], 'now' => $one['now'],
            'state' => Column::state(self::say($one['is_restated'] ? 'restated' : 'same'), $one['is_restated'] ? Block::WATCH : Block::GOOD), 'why' => $one['why'] === [] ? null : self::say('why.'.$one['why'][0]), 'version' => $one['told']->figure_version,
        ]], array_slice($figures, ($ask->page - 1) * $ask->size, $ask->size)), $ask->page, max(1, (int) ceil(count($figures) / $ask->size)), count($figures));
    }

    private static function say(string $what): Said
    {
        return Said::of('enterprise_trust.report.'.$what);
    }
}
