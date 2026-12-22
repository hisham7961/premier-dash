<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Ai\Agents\AgentRegistry;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Business\Profiles\BusinessActivity;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\MetricRegistry;
use App\Models\CountryPack;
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
    public function the_thirteen_activities_section_fifteen_names_are_all_offered(): void
    {
        /*
         * V4 §15 names thirteen kinds of business. This case was `the_nine_profiles_...` and
         * pinned to V3 §15's nine (eight modules plus the mixed preset); it is rewritten rather
         * than deleted, because what it is for has not changed — an activity an owner cannot
         * select is an activity that does not exist, whatever the registry declares.
         *
         * "Mixed business activities" is still the state of having several enabled rather than a
         * fourteenth kind of business, so it is still a preset and still not a module.
         */
        /*
         * Written out rather than read off the registry's own constants. A list of constants
         * would agree with the registry by construction — rename `HOSTING` and both sides move
         * together, and the case passes while an activity §15 names has gone. These are the keys
         * themselves, so the registry is held to §15 rather than to itself.
         */
        $named = [
            // The seven V3 already had under §15's own names, plus `projects`, which V3 added.
            'trading', 'retail', 'wholesale', 'ecommerce', 'services', 'saas', 'software', 'projects',
            // V4 §15's seven.
            'cosmetics', 'food_supplements', 'import_export', 'hosting', 'mobile_apps', 'logistics', 'digital_services',
        ];

        foreach ($named as $key) {
            self::assertTrue(ActivityRegistry::has($key), "§15 names [{$key}] and the registry does not offer it");
            self::assertContains($key, ActivityRegistry::presets(), "[{$key}] is not selectable");
        }

        self::assertSame($named, ActivityRegistry::keys(), 'the registry offers something §15 does not name');
        self::assertCount(count($named) + 1, ActivityRegistry::presets());
        self::assertContains(ActivityRegistry::MIXED_PRESET, ActivityRegistry::presets());
        self::assertFalse(
            ActivityRegistry::has(ActivityRegistry::MIXED_PRESET),
            'mixed is a preset, not a module: a company that is only "mixed" describes nothing',
        );
    }

    #[Test]
    public function every_obligation_family_named_is_one_an_obligation_can_actually_carry(): void
    {
        /*
         * R15.2's acceptance, and the same rule the metric groups above are held to. An activity
         * that named a family outside this list would be asking for research into a topic no
         * obligation can be filed under, which reads on screen exactly like a topic with nothing
         * to do. `CountryPack::TOPICS` is that list: `legal_obligations.topic` is checked against
         * it in the database, so it is the vocabulary an obligation can be carried under rather
         * than a convenient enum.
         */
        foreach (ActivityRegistry::all() as $activity) {
            foreach ($activity->obligationFamilies as $family) {
                self::assertContains(
                    $family,
                    CountryPack::TOPICS,
                    "[{$activity->key}] names the obligation family [{$family}], which no obligation can carry",
                );
            }

            self::assertSame(
                array_values(array_unique($activity->obligationFamilies)),
                $activity->obligationFamilies,
                "[{$activity->key}] names the same obligation family twice",
            );
        }
    }

    #[Test]
    public function every_legal_section_named_is_a_module_the_legal_center_draws(): void
    {
        /*
         * The other half of R15.2's acceptance: resolved against the Legal Center's own route
         * table, read out of `legalModules.js` rather than copied, so a module renamed there
         * fails here instead of becoming a section no activity can open.
         */
        $modules = self::legalModuleKeys();

        self::assertContains('overview', $modules, 'the Legal Center route table could not be read');

        foreach (ActivityRegistry::all() as $activity) {
            foreach ($activity->legalSections as $section) {
                self::assertContains(
                    $section,
                    $modules,
                    "[{$activity->key}] opens the legal section [{$section}], which the Legal Center does not draw",
                );
            }

            // An activity that opened no legal section would have a legal dimension nothing could
            // reach. Every activity has at least the way in, exactly as `dashboard` above.
            self::assertContains(
                'overview',
                $activity->legalSections,
                "[{$activity->key}] hides the Legal Center overview, without which its legal dimension has no way in",
            );
        }
    }

    #[Test]
    public function an_activity_opens_the_pages_that_answer_for_what_it_deals_in(): void
    {
        foreach (ActivityRegistry::all() as $activity) {
            // What an activity brings is one page for all of them: that is where the owner checks it.
            self::assertContains('industries', $activity->legalSections, "[{$activity->key}] cannot see what it brings");

            // Goods held in stock are allowed or not allowed in each market by name.
            self::assertSame(
                in_array('inventory', $activity->metricGroups, true),
                in_array('products', $activity->legalSections, true),
                "[{$activity->key}] holds goods and does not open their market files, or the reverse",
            );

            // Customs, and tax kept back from a payment abroad, are answered nowhere else.
            if (array_intersect(['customs_and_trade', 'withholding_tax'], $activity->obligationFamilies) !== []) {
                self::assertContains('crossBorder', $activity->legalSections, "[{$activity->key}] deals abroad and cannot see what crossed");
            }
        }
    }

    #[Test]
    public function every_activity_asks_at_least_one_question_of_the_law(): void
    {
        // §15's point. An activity with no families declared would put a legal dimension on the
        // screen and have nothing to research under it, which is worse than an honest silence.
        foreach (ActivityRegistry::all() as $activity) {
            self::assertNotSame(
                [],
                $activity->obligationFamilies,
                "[{$activity->key}] brings no topic of law into play, so §15's legal dimension is empty for it",
            );
        }
    }

    #[Test]
    public function no_activity_names_a_legal_word_the_clients_cannot_resolve(): void
    {
        /*
         * R15.2's note: a new legal terminology key extends the mobile `kTermKeys` and the web
         * `TERM_KEYS` together, never a second word table. A key outside both resolves to the
         * default on both clients, so declaring one would be declaring a word no screen can
         * render — and the Legal Center's obligation screens, which are the ones with a noun
         * worth renaming, are not built yet. So a word arrives with the screen that renders it.
         */
        $web = self::webTermKeys();
        $handset = self::handsetTermKeys();

        self::assertContains('order', $web, 'the web term-key list could not be read');
        self::assertContains('order', $handset, 'the handset term-key list could not be read');

        foreach (ActivityRegistry::all() as $activity) {
            self::assertSame(
                array_keys($activity->legalTerminology),
                array_keys($activity->legalTerminologyAr),
                "[{$activity->key}] renames different legal things in English and Arabic",
            );

            foreach (array_keys($activity->legalTerminology) as $key) {
                self::assertContains(
                    $key,
                    $web,
                    "[{$activity->key}] names the legal word [{$key}], which the web client cannot resolve",
                );
                self::assertContains(
                    $key,
                    $handset,
                    "[{$activity->key}] names the legal word [{$key}], which the handset cannot resolve",
                );
            }
        }
    }

    #[Test]
    public function the_legal_dimension_is_published_on_the_wire(): void
    {
        // R15.2's acceptance names these two keys. They are what a client reads, so a rename
        // here is a breaking change and is meant to be noticed.
        $published = ActivityRegistry::get(ActivityRegistry::COSMETICS)?->toArray() ?? [];

        self::assertArrayHasKey('obligation_families', $published);
        self::assertArrayHasKey('legal_sections', $published);
        self::assertContains('sector_specific', $published['obligation_families']);
    }

    /** @return list<string> */
    private static function legalModuleKeys(): array
    {
        $source = file_get_contents(resource_path('js/lib/legalModules.js'));

        self::assertIsString($source);
        self::assertSame(1, preg_match('/export const LEGAL_MODULES = \[(.*?)\n\];/s', $source, $block));
        self::assertNotSame(0, preg_match_all("/key: '([a-zA-Z]+)'/", $block[1], $found));

        return $found[1];
    }

    /** @return list<string> */
    private static function webTermKeys(): array
    {
        $source = file_get_contents(resource_path('js/stores/terminology.js'));

        self::assertIsString($source);
        self::assertSame(1, preg_match('/export const TERM_KEYS = \[(.*?)\];/s', $source, $block));
        self::assertNotSame(0, preg_match_all("/'([a-z_]+)'/", $block[1], $found));

        return $found[1];
    }

    /** @return list<string> */
    private static function handsetTermKeys(): array
    {
        $source = file_get_contents(base_path('../mobile/lib/state/terminology.dart'));

        self::assertIsString($source);
        self::assertSame(1, preg_match('/const Set<String> kTermKeys = \{(.*?)\};/s', $source, $block));
        self::assertNotSame(0, preg_match_all("/'([a-z_]+)'/", $block[1], $found));

        return $found[1];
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
