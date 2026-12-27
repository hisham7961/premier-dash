<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower\Views;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Tower\AreaLines;
use App\Domain\Enterprise\Tower\ChancesNow;
use App\Domain\Enterprise\Tower\EnterpriseHealth;
use App\Domain\Enterprise\Tower\TowerMoved;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Models\LegalEntity;
use App\Models\StrategyScore;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** How each area and each company does, and what could be won: beside what is urgent on the first page of the center. */
final class AreasView implements View
{
    use OfTower;

    public const KEY = 'tower.areas';

    private const OTHERS = 4;

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(
            self::KEY, 'tower', self::say('areas_page.title'), self::say('areas_page.about'), permissions: [], asks: ['D09.01', 'D09.04', 'S12.1.1'],
            datasets: [...TowerMoved::DATASETS, 'orders', 'ad_days', 'movements', 'parcels', 'service_checks'],
        );
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);

        return Building::for($ask)
            ->block('areas', self::say('blocks.areas'), static fn (): ?Figures => self::lines($ask))
            ->block('health', self::say('blocks.health'), static fn (): ?Figures => self::health($companies))
            ->block('chances', self::say('blocks.chances'), static fn (): ?Table => self::chances($ask, $companies))
            ->answer(self::asked($ask), self::onlyBooks($ask), self::say('areas_page.method'), now()->toImmutable());
    }

    private static function lines(Ask $ask): ?Figures
    {
        $lines = app(AreaLines::class)->of($ask);

        return $lines === [] ? null : new Figures('areas', self::say('blocks.areas'), array_map(static fn (array $one): Tile => new Tile($one['area'], $one['title'], $one['value'], $one['before'], isMoreBetter: $one['isMoreBetter'], link: $one['link']), $lines));
    }

    /**
     * As it was kept last. It is worked out anew on its own page, which takes longer.
     *
     * @param  array<int, LegalEntity>  $companies
     */
    private static function health(array $companies): ?Figures
    {
        $tiles = [];

        foreach (array_slice($companies, 0, 6, true) as $id => $company) {
            $model = app(EnterpriseHealth::class)->modelOf($company);
            $last = $model === null ? null : StrategyScore::query()->where('legal_entity_id', $id)->where('model', $model)->whereNull('subject_id')->orderByDesc('worked_on')->orderByDesc('id')->first();

            if ($last?->value !== null) {
                $tiles[] = new Tile('health-'.$id, self::whose($company), Metric::ok(BigDecimal::of($last->value)->toScale(0, RoundingMode::HalfUp)), isMoreBetter: true, link: self::view('health', $id), says: self::say('today.health_says', ['coverage' => (string) BigDecimal::of($last->coverage)->toScale(0, RoundingMode::HalfUp), 'day' => $last->worked_on->toDateString()]));
            }
        }

        return $tiles === [] ? null : new Figures('health', self::say('blocks.health'), $tiles, self::say('today.health_is'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private static function chances(Ask $ask, array $companies): ?Table
    {
        $chances = app(ChancesNow::class);
        ['list' => $strategic, 'all' => $many] = $chances->opportunities($ask->companies, $ask->reader, self::OTHERS);
        ['list' => $ours, 'all' => $others] = $chances->improvements($ask->companies, $ask->reader, self::OTHERS);
        $list = array_slice([...array_slice($strategic, 0, count($ours) === 0 ? self::OTHERS : 2), ...$ours], 0, self::OTHERS);

        return self::whole('chances', [self::column('chance', isMain: true), self::ofWhom($ask), self::column('stage'), self::figures('worth', true)],
            array_map(static fn (array $one): array => self::row($one['key'], ['chance' => $one['title'], 'company' => self::whose($companies[$one['company']]), 'stage' => $one['stage'], 'worth' => $one['worth'] ?? null], $one['link']), $list),
            self::say('today.of_all', ['n' => count($list), 'all' => $many + $others]));
    }
}
