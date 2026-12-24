<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\AdviserAssignments;
use App\Http\Support\AdviserDoors;
use App\Models\AdviserAssignment;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

/**
 * Every page an adviser can reach is one of three: a page about the whole entity that is given by its
 * name, a list or a page of records that are given one by one, or something that holds nothing of the
 * business. One that is added is put in one of them on the day it is added.
 */
final class WhatEachDoorGivesAnAdviserTest extends TestCase
{
    /** Records that are given one by one: what each page reads is narrowed to them by the scope on the model. */
    private const RECORDS = [
        'legal.documents.search', 'legal.correspondence.search',
        'legal.entities.registrations.index', 'legal.entities.registrations.show',
        'legal.entities.risks.index', 'legal.entities.risks.show', 'legal.entities.risks.history', 'legal.entities.risks.penalty-rules', 'legal.entities.risks.penalty-estimates',
        'legal.entities.cases.index', 'legal.entities.cases.show', 'legal.entities.cases.history', 'legal.entities.cases.privileged-documents',
        'legal.entities.documents.index', 'legal.entities.documents.show',
        'legal.entities.correspondence.index', 'legal.entities.correspondence.show', 'legal.entities.correspondence.drafts.show',
        'legal.obligations.index', 'legal.obligations.show', 'legal.obligations.evaluations.index', 'legal.obligations.evaluations.replay',
        'legal.filings.index', 'legal.filings.show', 'legal.filings.documents.download', 'legal.filings.submission.gate',
        'legal.rule-versions.show',
        // The days of those records, and the reports that were given by name.
        'legal.calendar', 'legal.entities.calendar',
        'legal.entities.compliance-reports.index', 'legal.entities.compliance-reports.show',
    ];

    /** Their own account, what was said to them and what was done under their engagement. */
    private const THEIR_OWN = [
        'auth.me', 'auth.sessions', 'auth.devices.index', 'exports.download', 'exports.show', 'notifications.index', 'legal.entities.index',
        'legal.portal.show', 'legal.portal.activity', 'legal.portal.reviews.index', 'legal.portal.reviews.show', 'legal.portal.reviews.file', 'legal.portal.reports.file',
        'legal.portal.rooms.show', 'legal.portal.rooms.documents.read', 'legal.portal.rooms.documents.copy',
        'legal.portal.notes.index', 'legal.portal.requests.index', 'legal.portal.documents.index', 'legal.portal.documents.download',
    ];

    /** The same for whoever asks: words, places, forms and rates. */
    private const NOBODYS = [
        'legal.fact-keys', 'legal.governance-act-kinds', 'legal.document-vocabulary', 'legal.correspondence-vocabulary', 'legal.risk-vocabulary', 'legal.case-vocabulary',
        'legal.authorities.index', 'legal.jurisdictions.index', 'legal.jurisdictions.show', 'legal.compliance-places.index',
        'legal.filing-forms.index', 'legal.filing-forms.vocabulary', 'legal.filing-forms.show', 'legal.filing-layouts.index', 'legal.filing-layouts.show', 'legal.filing-layouts.preview',
        'legal.taxonomies.index', 'legal.taxonomies.show', 'legal.taxonomies.concepts', 'legal.jurisdictions.holidays.index', 'legal.jurisdictions.exchange-rates.index',
        'platform.state', 'platform.locales.offered', 'platform.locales.bundle',
    ];

    #[Test]
    public function every_page_an_adviser_reaches_is_given_by_name_or_holds_only_what_was_given(): void
    {
        $pages = array_merge(...array_values(AdviserDoors::registers()));
        $open = [];

        foreach (Route::getRoutes() as $route) {
            $name = (string) preg_replace('/^api\.v1\./', '', (string) $route->getName());

            if (in_array('GET', $route->methods(), true) && AdviserDoors::headingOf($route->getName()) !== null) {
                $open[] = $name;
            }
        }

        self::assertEqualsCanonicalizing(
            [...self::RECORDS, ...self::THEIR_OWN, ...self::NOBODYS],
            array_values(array_diff(array_unique($open), $pages)),
            'an adviser reaches a page that is in none of the lists. A figure over the whole entity belongs behind a page that is given by its name',
        );
        self::assertSame([], array_values(array_diff($pages, $open)), 'a page is given by a name and has no door');
        self::assertEqualsCanonicalizing(array_keys(AdviserAssignments::REGISTERS), array_keys(AdviserDoors::registers()));
    }

    #[Test]
    public function every_kind_that_can_be_given_narrows_a_table_that_is_scoped_to_the_entity(): void
    {
        $maps = new ReflectionClass(AdviserAssignments::class);
        $narrowed = [...array_keys((array) $maps->getConstant('RECORDS')), ...array_keys((array) $maps->getConstant('KEPT_ABOUT'))];
        $scoped = [];

        foreach (glob(app_path('Models/*.php')) ?: [] as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');

            if (in_array(LegalEntityScoped::class, class_uses_recursive($class), true) && ! (new ReflectionClass($class))->isAbstract()) {
                $scoped[] = (new $class)->getTable();
            }
        }

        self::assertSame([], array_values(array_diff($narrowed, $scoped)), 'a table is narrowed to what was given, and its model carries no scope that would do it');

        // The law is nobody's, a file is its maker's and a room is entered as a guest of it: each has its own door.
        $kinds = array_diff(array_keys(AdviserAssignment::AREA_OF), ['rule_version', 'report', 'data_room']);
        self::assertEqualsCanonicalizing($kinds, array_values(array_unique((array) $maps->getConstant('RECORDS'))));
    }
}
