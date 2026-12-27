<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Tower\Alert;
use App\Domain\Enterprise\Tower\Alerts;
use App\Domain\Enterprise\Tower\EnterpriseHealth;
use App\Domain\Enterprise\Tower\Priority;
use App\Domain\Enterprise\Tower\TowerMoved;
use App\Domain\Enterprise\Tower\TowerPages;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Strategy\Contracts\Severity;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use App\Models\User;

/** What could go wrong: the alerts by area and company, and the register of the law as it is kept there. */
final class RisksView implements View
{
    use OfTower;

    public const KEY = 'tower.risks';

    private const MOST = 25;

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'tower', self::say('risks.title'), self::say('risks.about'), permissions: [], asks: ['D09.09'], datasets: [...TowerMoved::DATASETS], isOfDays: false);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $told = app(Alerts::class)->of($ask->reader, $ask->companies);
        $standing = $told->standing();

        return Building::for($ask)
            ->block('by_area', self::say('blocks.by_area'), static fn (): ?Table => self::byArea($standing))
            ->block('by_company', self::say('blocks.by_company'), static fn (): ?Table => count($companies) < 2 ? null : self::byCompany($standing, $companies))
            ->block('law', self::say('blocks.law_risks'), static fn (): Table|Sentences => self::ofTheLaw($ask, $companies) ?? new Sentences('law', self::say('blocks.law_risks'), [['said' => self::say('risks.no_law_risk')]]), P::LEGAL_VIEW)
            ->block('grave', self::say('blocks.grave'), static fn (): ?Table => self::grave($ask, $standing, $companies))
            ->answer(self::asked($ask), [...self::onlyBooks($ask), ...self::gapsOf($told)], self::say('risks.method'), now()->toImmutable());
    }

    /** @param  list<Alert>  $standing */
    private static function byArea(array $standing): ?Table
    {
        $rows = [];

        foreach (EnterpriseHealth::DIMENSIONS as $area) {
            $its = array_values(array_filter($standing, static fn (Alert $one): bool => in_array($area, $one->areas(), true)));
            $its === [] || $rows[] = self::row($area, [
                'dimension' => self::say('areas.'.$area), 'critical' => Metric::ok(self::many($its, Severity::CRITICAL)), 'high' => Metric::ok(self::many($its, Severity::HIGH)), 'medium' => Metric::ok(self::many($its, Severity::MEDIUM)), 'all' => Metric::ok(count($its)),
            ], TowerPages::HOME.'?'.http_build_query(['view' => AlertsView::KEY, 'state' => $area]));
        }

        return self::whole('by_area', [self::column('dimension', isMain: true), self::figures('critical', true), self::figures('high', true), self::figures('medium'), self::figures('all')], $rows, self::say('risks.by_area_says'));
    }

    /** @param  list<Alert>  $standing @param  array<int, LegalEntity>  $companies */
    private static function byCompany(array $standing, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            $its = array_values(array_filter($standing, static fn (Alert $one): bool => $one->company() === $id));
            $rows[] = self::row('company-'.$id, [
                'company' => self::whose($company), 'critical' => Metric::ok(self::many($its, Severity::CRITICAL)), 'high' => Metric::ok(self::many($its, Severity::HIGH)), 'medium' => Metric::ok(self::many($its, Severity::MEDIUM)), 'all' => Metric::ok(count($its)),
            ], self::view('alerts', $id));
        }

        return self::whole('by_company', [self::column('company', isMain: true), self::figures('critical', true), self::figures('high', true), self::figures('medium'), self::figures('all')], $rows);
    }

    /** The register of the law as it is kept there, the gravest first. @param  array<int, LegalEntity>  $companies */
    private static function ofTheLaw(Ask $ask, array $companies): ?Table
    {
        $query = LegalRisk::query()->whereIn('legal_entity_id', $ask->companies)->whereNotIn('remediation_state', RiskVocabulary::CLOSED_STATES);
        $rows = $query->clone()->orderByRaw("array_position(array['critical', 'high', 'medium', 'low', 'none'], severity::text)")->orderBy('id')->limit(self::MOST)->get();
        $all = $rows->count() < self::MOST ? $rows->count() : $query->count();
        $names = User::query()->whereKey($rows->pluck('responsible_user_id')->filter()->unique()->all())->pluck('name', 'id');

        return self::whole('law', [self::column('risk', isMain: true), self::ofWhom($ask), self::column('severity', Column::STATE, true), self::column('sure'), self::column('who'), self::column('due', Column::DAY)], $rows->map(static fn (LegalRisk $one): array => self::row('risk-'.$one->id, [
            'risk' => self::say('as_told', ['what' => ['en' => (string) $one->title, 'ar' => (string) ($one->title_ar ?? $one->title)]]), 'company' => self::whose($companies[(int) $one->legal_entity_id]),
            'severity' => in_array($one->severity, Severity::ALL, true) ? self::severity($one->severity) : Column::state(self::say('risks.no_severity'), Block::UNKNOWN), 'sure' => self::say('risks.determination.'.$one->determination),
            'who' => $names[$one->responsible_user_id] ?? self::say('nobody'), 'due' => $one->statutory_deadline?->toDateString(),
        ], RecordPage::of(RecordPage::about($one), (int) $one->legal_entity_id)))->all(), self::say('today.of_all', ['n' => $rows->count(), 'all' => $all]));
    }

    /** @param  list<Alert>  $standing */
    private static function grave(Ask $ask, array $standing, array $companies): ?Table
    {
        $grave = array_values(array_filter($standing, static fn (Alert $one): bool => Severity::rank($one->severity()) <= Severity::rank(Severity::HIGH)));

        return self::whole('grave', [self::column('what', isMain: true), self::column('severity', Column::STATE, true), self::ofWhom($ask), self::column('areas'), self::column('sure'), self::column('who'), self::column('since', Column::DAY)],
            self::alertRows(array_slice(app(Priority::class)->of($grave, $ask->reader), 0, self::MOST), $companies), self::say('today.of_all', ['n' => min(self::MOST, count($grave)), 'all' => count($grave)]));
    }
}
