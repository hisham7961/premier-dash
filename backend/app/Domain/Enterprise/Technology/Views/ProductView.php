<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Technology\Projects;
use App\Domain\Enterprise\Technology\SubscribedFigures;
use App\Domain\Enterprise\Technology\Used;
use App\Domain\Enterprise\Technology\UsedOf;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Timeline;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Fabric\Datasets\Read;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** Apps and what is used in them: who is active, what is rated, what crashes, what was released, and which features are taken up. */
final class ProductView implements OffersItsOwn, View
{
    use OfTechnology;

    private const array OF_AN_APP = ['active_people', 'installs', 'removals', 'rating', 'crash_free', 'crashes'];

    public function __construct(private readonly SubscribedFigures $clock) {}

    public function definition(): ViewDefinition
    {
        return self::defined('product', [P::ENTERPRISE_VIEW_TECHNOLOGY], ['D07.10', 'D07.13'], ['usage_days', 'work_items']);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), fn (): Figures|Table => $this->atAGlance($ask, $companies))
            ->block('apps', self::say('blocks.apps'), fn (): ?Table => $this->apps($ask, $companies))
            ->block('features', self::say('blocks.features'), fn (): ?Table => $this->features($ask, $companies))
            ->block('releases', self::say('blocks.releases'), fn (): ?Timeline => $this->releases($ask, $companies))
            ->block('begin', self::say('blocks.begin'), static fn () => self::begin($ask, 'usage_days'))
            ->answer(self::coverage($ask, ['usage_days']), method: self::say('product.method'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function atAGlance(Ask $ask, array $companies): Figures|Table
    {
        return self::glance('product', $companies, array_map(function (LegalEntity $company) use ($ask): array {
            $sum = function (string $measure) use ($ask, $company): Metric {
                $its = array_filter($this->its($ask, (int) $company->id, $ask->days), static fn (UsedOf $one): bool => $one->measure === $measure);

                return $its === [] ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok(BigDecimal::sum(...array_map(static fn (UsedOf $one): string => $one->value, array_values($its)))->toInt());
            };
            $people = array_filter($this->its($ask, (int) $company->id, $ask->days), static fn (UsedOf $one): bool => $one->measure === 'active_people');

            return ['installs' => $sum('installs'), 'removals' => $sum('removals'), 'crashes' => $sum('crashes'),
                // The same person may use two apps, so people of several are not added.
                'active_people' => count($people) === 1 ? $sum('active_people') : ($people === [] ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::missing(Unavailable::DATA_NOT_AVAILABLE, (string) __('enterprise_tech.untold.people_of_several', locale: 'en'), (string) __('enterprise_tech.untold.people_of_several', locale: 'ar')))];
        }, $companies), good: ['installs', 'active_people'], bad: ['removals', 'crashes']);
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function apps(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            $found = [];

            foreach ($this->its($ask, $id, $ask->days) as $one) {
                if (in_array($one->measure, self::OF_AN_APP, true)) {
                    $key = ($one->project ?? 's'.$one->source).'|'.$one->platform;
                    $found[$key] ??= ['project' => $one->project, 'source' => $one->source, 'platform' => $one->platform, 'told' => []];
                    $found[$key]['told'][$one->measure] = $one;
                }
            }

            foreach ($found as $key => $its) {
                $of = static fn (string $measure): Metric => isset($its['told'][$measure]) ? Metric::ok(BigDecimal::of($its['told'][$measure]->value)->strippedOfTrailingZeros()) : Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT);
                $rows[] = self::row('app-'.$id.'-'.md5($key), ['company' => self::whose($company), 'project' => $its['project'] === null ? self::named(self::sources($ask)[$its['source']] ?? '') : self::projectNamed($id, $its['project']), 'platform' => $its['platform'], 'active_people' => $of('active_people'), 'installs' => $of('installs'), 'removals' => $of('removals'), 'rating' => $of('rating'),
                    'crash_free' => Unit::on($of('crash_free'), Unit::PERCENT), 'crashes' => $of('crashes')]);
            }
        }

        return self::table($ask, 'apps', [self::whoseColumn($ask), self::column('project', isMain: true), self::column('platform'), self::column('active_people', Column::FIGURE, true), self::column('installs', Column::FIGURE), self::column('removals', Column::FIGURE), self::column('rating', Column::FIGURE), self::column('crash_free', Column::FIGURE), self::column('crashes', Column::FIGURE)], $rows, self::say('product.apps_how'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function features(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            $before = [];

            foreach ($this->its($ask, $id, $ask->days->previous()) as $one) {
                $before[$one->which()] = $one;
            }

            $both = Used::onDaysToldInBoth($id, $ask->days, $ask->days->previous());

            foreach ($this->its($ask, $id, $ask->days) as $one) {
                if (str_starts_with($one->measure, 'feature:')) {
                    $was = $before[$one->which()] ?? null;
                    $used = Metric::ok(BigDecimal::of($one->value)->toInt());
                    $rows[] = self::row('feature-'.$id.'-'.md5($one->which()), ['company' => self::whose($company), 'feature' => self::named(str_replace('_', ' ', substr($one->measure, 8))), 'project' => self::projectNamed($id, $one->project), 'platform' => $one->platform, 'used' => $used, 'before' => self::number($was === null ? null : BigDecimal::of($was->value)->toInt()),
                        'moved' => Unit::on(self::movedBy($both[$one->which()] ?? null), Unit::PERCENT)]);
                }
            }
        }

        return self::table($ask, 'features', [self::whoseColumn($ask), self::column('feature', isMain: true), self::column('project'), self::column('platform'), self::column('used', Column::FIGURE, true), self::column('before', Column::FIGURE), self::column('moved', Column::FIGURE)], $rows, self::say('product.features_how'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function releases(Ask $ask, array $companies): ?Timeline
    {
        $entries = [];

        foreach ($companies as $id => $company) {
            foreach (Read::of('work_items', [$id])->where('kind', 'release')->where('state', 'published')->where('made_at', '>=', $this->clock->dawn($company, $ask->days->startDate()))->where('made_at', '<', $this->clock->close($company, $ask->days->endDate()))->orderByDesc('made_at')->limit(50)->get() as $one) {
                $project = Projects::of($id)->meant((int) $one->connect_source_id, $one->project_key);

                if (self::project($ask) === null || $project === self::project($ask)) {
                    $entries[] = ['at' => $one->made_at->toIso8601String(), 'title' => self::say('work.released', ['version' => $one->version ?? $one->number ?? '', 'name' => self::projectNamed($id, $project)]), 'says' => $one->is_prerelease ? self::say('work.for_trying') : null, 'tone' => null, 'source' => self::named(self::sources($ask)[$one->connect_source_id] ?? ''), 'link' => null];
                }
            }
        }

        usort($entries, static fn (array $a, array $b): int => $b['at'] <=> $a['at']);

        return $entries === [] ? null : new Timeline('releases', self::say('blocks.releases'), array_slice($entries, 0, 15));
    }

    /** @return list<UsedOf> */
    private function its(Ask $ask, int $company, DateRange $days): array
    {
        return array_values(array_filter(Used::of($company, $days) ?? [], static fn (UsedOf $one): bool => self::project($ask) === null || $one->project === self::project($ask)));
    }

    /** @param  ?array{now: string, before: string, days: int, of: int}  $both  of the days that were told in both spans */
    private static function movedBy(?array $both): Metric
    {
        if ($both === null || BigDecimal::of($both['before'])->isZero()) {
            return Metric::unavailable(Unavailable::BEFORE_COVERAGE);
        }

        $moved = Metric::ok(BigDecimal::of($both['now'])->minus($both['before'])->multipliedBy(100)->dividedBy($both['before'], 6, RoundingMode::HalfUp));
        $said = static fn (string $locale): string => (string) __('enterprise_tech.untold.days_in_both', ['n' => $both['days'], 'of' => $both['of']], $locale);

        return $both['days'] === $both['of'] ? $moved : $moved->doubted($said('en'), $said('ar'));
    }
}
