<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\Engagement;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Calendar\LegalCalendar;
use App\Domain\Notifications\NotificationTypes;
use App\Providers\Legal\DatedNotices;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

/**
 * Every kind of notice is decided about before anybody from outside can be told of it.
 *
 * What reaches an adviser is a list of what is open. A kind on neither list stays inside, so forgetting
 * one tells nobody anything: this is what makes somebody decide on the day it is added.
 */
final class WhatAnAdviserIsToldTest extends TestCase
{
    #[Test]
    public function every_kind_of_notice_is_named_once_as_told_or_as_never_told(): void
    {
        $kinds = array_values(array_filter((new ReflectionClass(NotificationTypes::class))->getConstants(), is_string(...)));
        $named = [...Engagement::TELL_OF_A_DAY, ...Engagement::TELL_WHAT_IS_THEIRS, ...Engagement::NEVER_TOLD];

        self::assertEqualsCanonicalizing(NotificationTypes::keys(), $kinds, 'a kind of notice has a name and nothing is said about it');
        self::assertSame([], array_values(array_diff($kinds, $named)), 'nobody decided whether somebody from outside is told of these');
        self::assertSame([], array_values(array_diff($named, $kinds)), 'these are no kinds of notice any more');
        self::assertSame(array_values(array_unique($named)), $named, 'a kind stands on two of the lists');
    }

    /** The day of a record is told under the part that opens the record, or to nobody from outside. */
    #[Test]
    public function every_kind_of_day_belongs_to_a_part_or_is_named_here(): void
    {
        $days = Engagement::daysUnder(Engagement::AREAS);
        $calendar = (new LegalCalendar(app(LegalEntityContext::class)))->kinds();
        $told = array_values(array_unique(array_map(static fn (string $day): string => explode(':', $day, 2)[0], array_keys(DatedNotices::TOLD))));

        self::assertSame(array_values(array_unique($days)), $days, 'a day is opened by two parts');
        self::assertSame([], array_values(array_diff($days, $calendar)), 'the calendar has no such days');
        // Of work, of a closing, of the registers and of products. An adviser hears of work of their own and of none of the rest.
        self::assertEqualsCanonicalizing(['register', 'requirement', 'control', 'workflow', 'closing', 'approval', 'product', Engagement::WORK], array_values(array_diff($calendar, $days)));
        self::assertEqualsCanonicalizing(['closing', Engagement::WORK], array_values(array_diff($told, $days)));
    }

    #[Test]
    public function what_is_on_no_list_is_not_told(): void
    {
        foreach ([...Engagement::NEVER_TOLD, 'a_kind_nobody_has_thought_about'] as $kind) {
            foreach ([null, Engagement::WORK, ...Engagement::daysUnder(Engagement::AREAS)] as $record) {
                self::assertFalse(Engagement::tells($kind, $record, Engagement::AREAS, true), $kind.' about '.($record ?? 'nothing named'));
            }
        }

        foreach (Engagement::TELL_OF_A_DAY as $kind) {
            self::assertFalse(Engagement::tells($kind, null, Engagement::AREAS, true), $kind.' says on what record its day stands');
            self::assertFalse(Engagement::tells($kind, 'closing', Engagement::AREAS, false));
            self::assertFalse(Engagement::tells($kind, Engagement::WORK, Engagement::AREAS, false), 'work of somebody else');
        }
    }
}
