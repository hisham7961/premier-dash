<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Ai\Agents\AgentRegistry;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Business\Profiles\BusinessActivity;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\MetricRegistry;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A business activity may only name things that exist.
 *
 * `ActivityRegistry` declares, for each kind of business, which groups of figures are relevant,
 * which dimensions matter, which figures are worth forecasting and which AI specialists to reach
 * for. Every one of those is an id owned by another registry, and a file of hand-written lists
 * drifts: a metric group gets renamed, a specialist is dropped, and the profile quietly starts
 * filtering against a name nothing answers to — which looks exactly like an activity that is
 * simply not interested in anything.
 *
 * So the lists are resolved here rather than trusted.
 */
final class ActivityRegistryTest extends TestCase
{
    #[Test]
    public function every_metric_group_named_is_a_group_the_metric_registry_serves(): void
    {
        $groups = [];

        foreach (MetricRegistry::all() as $metric) {
            $groups[$metric->group] = true;
        }

        foreach (ActivityRegistry::all() as $activity) {
            foreach ($activity->metricGroups as $group) {
                self::assertArrayHasKey(
                    $group,
                    $groups,
                    "[{$activity->key}] names the metric group [{$group}], which no metric belongs to",
                );
            }
        }
    }

    #[Test]
    public function every_dimension_named_is_a_dimension_that_exists(): void
    {
        $dimensions = DimensionRegistry::all();

        foreach (ActivityRegistry::all() as $activity) {
            foreach ($activity->dimensions as $dimension) {
                self::assertArrayHasKey(
                    $dimension,
                    $dimensions,
                    "[{$activity->key}] names the dimension [{$dimension}], which does not exist",
                );
            }
        }
    }

    #[Test]
    public function every_forecast_metric_named_is_a_metric_that_exists(): void
    {
        foreach (ActivityRegistry::all() as $activity) {
            foreach ($activity->forecastMetrics as $metric) {
                self::assertTrue(
                    MetricRegistry::has($metric),
                    "[{$activity->key}] would forecast [{$metric}], which is not a metric",
                );
            }
        }
    }

    #[Test]
    public function every_forecast_metric_is_inside_its_own_activitys_relevant_groups(): void
    {
        foreach (ActivityRegistry::all() as $activity) {
            foreach ($activity->forecastMetrics as $id) {
                self::assertContains(
                    MetricRegistry::get($id)->group,
                    $activity->metricGroups,
                    "[{$activity->key}] would forecast [{$id}] while filtering out the group it belongs to, "
                    .'so the projection would be of a figure the profile does not show',
                );
            }
        }
    }

    #[Test]
    public function every_ai_specialist_named_is_one_that_exists(): void
    {
        foreach (ActivityRegistry::all() as $activity) {
            foreach ($activity->agents as $agent) {
                self::assertTrue(
                    AgentRegistry::has($agent),
                    "[{$activity->key}] prioritises the specialist [{$agent}], which is not in the agent registry",
                );
            }
        }
    }

    #[Test]
    public function every_activity_is_described_in_both_languages(): void
    {
        foreach (ActivityRegistry::all() as $activity) {
            self::assertNotSame('', trim($activity->label), "[{$activity->key}] has no English label");
            self::assertNotSame('', trim($activity->labelAr), "[{$activity->key}] has no Arabic label");
            self::assertNotSame('', trim($activity->description), "[{$activity->key}] has no English description");
            self::assertNotSame('', trim($activity->descriptionAr), "[{$activity->key}] has no Arabic description");

            // A term renamed in one language and not the other reads as a bug in the other.
            self::assertSame(
                array_keys($activity->terminology),
                array_keys($activity->terminologyAr),
                "[{$activity->key}] renames different things in English and Arabic",
            );
        }
    }

    #[Test]
    public function the_nine_profiles_section_fifteen_names_are_all_offered(): void
    {
        // §15 lists nine. Eight are activity modules; "mixed business activities" is the state of
        // having several enabled rather than a ninth kind of business, so it is offered as a
        // preset. All nine are things an owner can choose.
        self::assertCount(9, ActivityRegistry::presets());
        self::assertCount(8, ActivityRegistry::all());
        self::assertContains(ActivityRegistry::MIXED_PRESET, ActivityRegistry::presets());
        self::assertFalse(
            ActivityRegistry::has(ActivityRegistry::MIXED_PRESET),
            'mixed is a preset, not a module: a company that is only "mixed" describes nothing',
        );
    }

    #[Test]
    public function the_mixed_preset_enables_activities_that_exist(): void
    {
        self::assertNotSame([], ActivityRegistry::preset(ActivityRegistry::MIXED_PRESET));

        foreach (ActivityRegistry::preset(ActivityRegistry::MIXED_PRESET) as $key) {
            self::assertTrue(ActivityRegistry::has($key), "the mixed preset would enable [{$key}], which does not exist");
        }
    }

    #[Test]
    public function every_other_preset_enables_exactly_itself(): void
    {
        foreach (ActivityRegistry::keys() as $key) {
            self::assertSame([$key], ActivityRegistry::preset($key));
        }

        self::assertSame([], ActivityRegistry::preset('not-a-preset'));
    }

    #[Test]
    public function every_activity_keeps_the_sections_a_reader_needs_to_see_anything(): void
    {
        // An activity that filtered out the dashboard would hide the product from its own owner.
        // Relevance narrows what is offered; it does not get to remove the way in.
        foreach (ActivityRegistry::all() as $activity) {
            foreach (['dashboard', 'statistics', 'reports'] as $section) {
                self::assertContains(
                    $section,
                    $activity->sections,
                    "[{$activity->key}] hides [{$section}], without which there is no way into the product",
                );
            }
        }
    }

    #[Test]
    public function trading_is_the_activity_that_filters_nothing(): void
    {
        $groups = [];

        foreach (MetricRegistry::all() as $metric) {
            $groups[$metric->group] = true;
        }

        // The business Premier was built for. An install that classifies itself as trading must
        // see exactly what every install saw before profiles existed, or this feature has taken
        // something away from the people it was meant to help.
        $trading = ActivityRegistry::get(ActivityRegistry::TRADING);
        self::assertInstanceOf(BusinessActivity::class, $trading);

        self::assertSame(
            array_keys($groups),
            array_values(array_intersect(array_keys($groups), $trading->metricGroups)),
            'trading must cover every metric group there is',
        );
    }
}
