<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Analytics\Support\Recurrence;
use App\Domain\Legal\Capabilities\Capability;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\PlaceSupport;
use App\Domain\Legal\Capabilities\Prerequisite;
use App\Domain\Legal\Officer\OfficerCycle;
use App\Domain\Notifications\NotificationTypes;
use App\Http\Middleware\CapabilityIsOn;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * One list of the parts of the compliance centre, and nothing in the centre outside it.
 *
 * A page, an address or a piece of nightly work that nobody declared could not be turned off, and
 * the day somebody turned its part off it would go on answering.
 */
final class CapabilityRegisterTest extends TestCase
{
    #[Test]
    public function every_address_of_the_centre_belongs_to_a_part_and_asks_whether_it_is_on(): void
    {
        $unowned = $unasked = [];
        $legal = array_filter(iterator_to_array(Routes::getRoutes()), static fn (Route $route): bool => str_starts_with($route->uri(), 'api/v1/legal/'));

        foreach ($legal as $route) {
            $address = substr($route->uri(), strlen('api/v1/legal/'));

            if (CapabilityRegister::owners($address) === []) {
                $unowned[] = $address;
            }

            if (! in_array(CapabilityIsOn::class, app('router')->gatherRouteMiddleware($route), true)) {
                $unasked[] = $address;
            }
        }

        self::assertGreaterThan(300, count($legal));
        self::assertSame([], array_values(array_unique($unowned)), 'Give each of these a part in CapabilityRegister.');
        self::assertSame([], array_values(array_unique($unasked)), 'These answer whether their part is on or off.');
    }

    #[Test]
    public function nothing_in_the_register_is_left_over_from_an_address_that_went(): void
    {
        $first = $below = [];

        foreach (Routes::getRoutes() as $route) {
            $parts = explode('/', substr($route->uri(), strlen('api/v1/legal/')));

            if (str_starts_with($route->uri(), 'api/v1/legal/')) {
                $first[] = $parts[0];
                $below[] = $parts[0] === 'entities' ? ($parts[2] ?? '') : '';
            }
        }

        foreach (CapabilityRegister::all() as $one) {
            self::assertSame([], array_values(array_diff($one->addresses, $first)), $one->key);
            self::assertSame([], array_values(array_diff($one->ofAnEntity, $below)), $one->key);
        }
    }

    #[Test]
    public function both_clients_draw_the_parts_that_are_declared_and_no_others(): void
    {
        $declared = array_keys(CapabilityRegister::all());
        $web = $this->read('resources/js/lib/legalModules.js');
        $phone = $this->read('../mobile/lib/ui/screens/legal/legal_modules.dart');

        preg_match_all("/\\{ to: '[^']+',(?: also: '[^']+',)? key: '(\\w+)'/", $web, $onTheWeb);
        preg_match_all('/^  (\w+)\(LegalGroup\.\w+\)[,;]$/m', $phone, $onThePhone);
        preg_match_all("/^  '(\\w+)':$/m", $phone, $atADesk);

        // What somebody opens with a link and no account is no part of the centre, and nobody turns it off.
        preg_match('/foreach \(\[([^\]]+)\] as \$page\)/', $this->read('routes/web.php'), $behindALink);
        preg_match_all("/'(\\w+)'/", $behindALink[1] ?? '', $linked);

        $phones = [...$onThePhone[1], ...$atADesk[1]];

        self::assertEqualsCanonicalizing($declared, $onTheWeb[1]);
        self::assertSame([], array_values(array_diff($declared, $phones)), 'the phone neither has these nor says why');
        self::assertSame([], array_values(array_diff($phones, $declared, $linked[1])), 'the phone names parts the centre does not have');
        self::assertSame($phones, array_unique($phones));

        // Both menus leave out what is off, and neither keeps a list of its own of what may be.
        // Each is made by the frame the centers share, which asks of every page whether it is open,
        // and the server says which of them are off.
        self::assertStringContainsString("from './center.js'", $web);
        self::assertStringContainsString('opens(page.to)', $this->read('resources/js/lib/center.js'));
        self::assertStringContainsString("page.state !== 'off'", $this->read('resources/js/lib/pages.js'));
        self::assertStringContainsString("import '../center/center.dart';", $phone);
        self::assertStringContainsString('opens(page.page)', $this->read('../mobile/lib/ui/screens/center/center.dart'));
        self::assertStringContainsString("static const off = 'off';", $this->read('../mobile/lib/models/reader_pages.dart'));
        self::assertStringContainsString("user['legal_parts_off']", $this->read('../mobile/lib/models/records.dart'));
    }

    #[Test]
    public function both_clients_know_which_parts_need_nothing_from_outside(): void
    {
        $free = array_keys(array_filter(CapabilityRegister::all(), static fn (Capability $one): bool => [...$one->waitsFor, ...$one->betterWith] === []));

        preg_match('/NEEDS_NOTHING = \[(.*?)\]/s', $this->read('resources/js/lib/legalModules.js'), $web);
        preg_match('/needNothing = \{(.*?)\}/s', $this->read('../mobile/lib/ui/screens/legal/what_it_needs.dart'), $phone);
        preg_match_all("/'(\\w+)'/", $web[1] ?? '', $onTheWeb);
        preg_match_all('/LegalModule\.(\w+)/', $phone[1] ?? '', $onThePhone);

        self::assertEqualsCanonicalizing($free, $onTheWeb[1]);
        self::assertEqualsCanonicalizing($free, $onThePhone[1]);
    }

    #[Test]
    public function what_the_centre_does_by_itself_is_declared_with_the_part_it_is_for(): void
    {
        // Read from the file: a description given after the name takes its place on the event.
        preg_match_all('/->name\(\'([\w-]+)\'(\.\$cadence)?\)/', $this->read('routes/console.php'), $named, PREG_SET_ORDER);
        $scheduled = array_merge(...array_map(static fn (array $one): array => isset($one[2])
            ? array_map(static fn (string $cadence): string => $one[1].$cadence, Recurrence::ALL)
            : [$one[1]], $named));
        $declared = array_merge(...array_column(CapabilityRegister::all(), 'work'));
        $ofTheCentre = array_filter($scheduled, static fn (string $name): bool => preg_match('/legal|compliance|guardrail|correspondence|books|closing|finding|escalate/', $name) === 1);

        self::assertGreaterThan(25, count($scheduled));
        self::assertSame([], array_values(array_diff($declared, $scheduled)), 'Declared as the work of a part and never scheduled.');
        self::assertSame([], array_values(array_diff($ofTheCentre, $declared)), 'Scheduled for the centre and the work of no part.');

        $notices = array_merge(...array_column(CapabilityRegister::all(), 'notices'));
        self::assertSame([], array_values(array_diff($notices, NotificationTypes::keys())));
        self::assertSame([], array_values(array_diff(
            array_filter(NotificationTypes::keys(), static fn (string $type): bool => str_starts_with($type, 'legal_')),
            $notices,
        )), 'A notice of the centre that is about no part of it.');
    }

    /** The officer goes through the parts one after another, and leaves out one that is turned off. */
    #[Test]
    public function every_step_of_the_officer_says_which_part_it_rests_with(): void
    {
        foreach (OfficerCycle::STEPS as $class) {
            $part = app($class)->part();

            self::assertTrue($part === null || in_array($part, CapabilityRegister::thatMayRest(), true), $class.' works in '.$part.', which nobody can turn off');
        }
    }

    #[Test]
    public function every_part_and_every_need_is_said_in_both_languages(): void
    {
        foreach (CapabilityRegister::all() as $one) {
            foreach ($one->called() as $said) {
                self::assertStringNotContainsString('legal_modules.', $said, $one->key);
            }

            foreach ([...$one->waitsFor, ...$one->betterWith] as $need) {
                self::assertTrue(Prerequisite::exists($need), $one->key.': '.$need);
            }

            self::assertSame([], array_values(array_intersect($one->waitsFor, $one->betterWith)), $one->key);
        }

        foreach (Prerequisite::all() as $need) {
            foreach (['kind', 'name', 'who', 'until_then'] as $what) {
                foreach (['en', 'ar'] as $language) {
                    self::assertStringNotContainsString('legal_modules.', Prerequisite::worded($need)[$what][$language], $need.'.'.$what);
                }
            }
        }
    }

    /** That a country was added does not say that it is supported, and an invented rule proves only the software. */
    #[Test]
    public function the_highest_word_for_a_place_needs_real_rules_a_signature_and_an_accepted_filing(): void
    {
        self::assertSame(['nothing_held', 'software_tested', 'texts_held', 'rules_approved', 'certified'], PlaceSupport::LEVELS);

        foreach ([true, false] as $rules) {
            foreach ([true, false] as $signed) {
                foreach ([true, false] as $filed) {
                    foreach ([true, false] as $texts) {
                        foreach ([true, false] as $tried) {
                            $word = PlaceSupport::levelFor($rules, $signed, $filed, $texts, $tried);

                            self::assertSame($rules && $signed && $filed, $word === PlaceSupport::CERTIFIED);
                            // Invented rules on their own never reach a word about the law.
                            self::assertFalse(! $rules && ! $texts && ! in_array($word, [PlaceSupport::NOTHING_HELD, PlaceSupport::SOFTWARE_TESTED], true));
                        }
                    }
                }
            }
        }

        foreach (PlaceSupport::LEVELS as $level) {
            self::assertStringNotContainsString('legal_modules.', json_encode(PlaceSupport::worded($level), JSON_THROW_ON_ERROR));
        }
    }

    private function read(string $path): string
    {
        return (string) file_get_contents(base_path($path));
    }
}
