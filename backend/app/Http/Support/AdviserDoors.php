<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\AdviserAssignments;
use App\Domain\Access\Engagement;
use App\Http\Middleware\KeepAdvisersToTheirEngagement;
use Illuminate\Http\Request;

/**
 * Every address of this platform that answers somebody from outside the business.
 *
 * A list of what is open and never of what is closed. A route added tomorrow is not on it, so it
 * does not answer an adviser until somebody writes it down here and says under which heading, which
 * is the only way "nothing else of this platform" can stay true of a platform that grows.
 *
 * {@see KeepAdvisersToTheirEngagement} asks it on every request. The permission on each route is
 * asked after it as for anybody else, so being on the list opens a page and not what is withheld on
 * it. And a page of records shows those that were assigned, while a page about the whole entity opens
 * only where the page itself was.
 */
final class AdviserDoors
{
    /** What is theirs whatever they are engaged for: their account, their notices, the words on the screen. */
    public const ACCOUNT = 'account';

    /** The adviser's own pages, which say themselves which engagement they are about. */
    public const WORK = 'work';

    /** Public law and the names of places, which every page of the legal centre reads. */
    public const COMMON = 'common';

    /** A file made earlier, which is held to the entity it is about. */
    public const FILES = 'files';

    private const PREFIX = 'api.v1.';

    private const ACCOUNT_ROUTES = [
        'auth.me',
        'auth.logout',
        'auth.logout-all',
        'auth.sessions',
        'auth.sessions.revoke',
        'auth.password.update',
        'auth.reauthenticate',
        'auth.two-factor.begin',
        'auth.two-factor.confirm',
        'auth.two-factor.recovery-codes',
        'auth.two-factor.disable',
        'auth.devices.index',
        'auth.devices.store',
        'auth.devices.destroy',
        'notifications.index',
        'notifications.read',
        'notifications.destroy',
        'platform.state',
        'platform.locales.offered',
        'platform.locales.bundle',
        'client-errors.report',
    ];

    private const COMMON_ROUTES = [
        'legal.entities.index',
        'legal.jurisdictions.index',
        'legal.jurisdictions.show',
        'legal.jurisdictions.holidays.index',
        'legal.jurisdictions.exchange-rates.index',
        'legal.authorities.index',
        'legal.compliance-places.index',
    ];

    private const FILE_ROUTES = ['exports.show', 'exports.download'];

    /** The pages of each area an engagement can name. Every one of them reads and none of them writes. */
    private const AREAS = [
        'obligations' => [
            'legal.status.index', 'legal.status.show', 'legal.status.missing', 'legal.status.uncovered',
            'legal.obligations.index', 'legal.obligations.matrix', 'legal.obligations.show',
            'legal.obligations.evaluations.index', 'legal.obligations.evaluations.replay',
            'legal.calendar', 'legal.entities.calendar',
        ],
        'filings' => [
            'legal.filings.index', 'legal.filings.show', 'legal.filings.submission.gate',
            'legal.filings.documents.download',
            'legal.filing-forms.index', 'legal.filing-forms.show', 'legal.filing-forms.vocabulary',
            'legal.filing-layouts.index', 'legal.filing-layouts.show', 'legal.filing-layouts.preview',
            'legal.taxonomies.index', 'legal.taxonomies.show', 'legal.taxonomies.concepts',
        ],
        'tax' => [
            'legal.entities.tax-position', 'legal.entities.taxes-abroad', 'legal.entities.tax-reconciliation', 'legal.entities.tax-working',
            'legal.entities.tax-workings.index', 'legal.tax-workings.show', 'legal.entities.tax-registrations',
            'legal.entities.other-taxes', 'legal.entities.tax-withholding',
            'legal.entities.thresholds', 'legal.entities.thresholds.forecast',
            'legal.entities.tax-adjustments.index', 'legal.entities.tax-alternatives', 'legal.entities.tax-credits.index',
            'legal.entities.tax-lateness', 'legal.entities.tax-loss-schedule', 'legal.entities.tax-period-results.index',
            'legal.entities.tax-provisions.index', 'legal.entities.tax-registers', 'legal.entities.tax-settlements.index',
            'legal.entities.tax-withheld-abroad.index',
        ],
        'documents' => [
            'legal.documents.search', 'legal.entities.documents.index', 'legal.entities.documents.show',
            'legal.document-vocabulary',
            'legal.correspondence.search', 'legal.correspondence-vocabulary',
            'legal.entities.correspondence.index', 'legal.entities.correspondence.show',
            'legal.entities.correspondence.drafts.show',
        ],
        'corporate' => [
            'legal.entities.show', 'legal.entities.twin', 'legal.entities.completeness', 'legal.entities.timeline',
            'legal.entities.facts.index', 'legal.fact-keys', 'legal.entities.footprint',
            'legal.entities.registrations.index', 'legal.entities.registrations.show',
            'legal.entities.establishments.index', 'legal.entities.activities.index',
            'legal.entities.governance-acts.index', 'legal.entities.governance-acts.show', 'legal.governance-act-kinds',
            'legal.entities.governance-standing', 'legal.entities.authorities',
            'legal.entities.ownership', 'legal.entities.capital',
            'legal.entities.lifecycle.index', 'legal.entities.successions.index',
            'legal.entities.arrangements.index', 'legal.entities.arrangements.show',
            'legal.entities.related-parties.index', 'legal.entities.presences.index',
            'legal.entities.books.index', 'legal.entities.books.show',
        ],
        'cases' => [
            'legal.entities.cases.index', 'legal.entities.cases.show', 'legal.entities.cases.history',
            'legal.entities.cases.privileged-documents', 'legal.case-vocabulary',
            'legal.entities.risks.index', 'legal.entities.risks.show', 'legal.entities.risks.history',
            'legal.entities.risks.penalty-estimates', 'legal.entities.risks.penalty-rules',
            'legal.entities.risk-heatmap', 'legal.entities.penalty-exposure', 'legal.entities.penalty-forecast',
            'legal.risk-vocabulary',
        ],
        'rules' => [
            'legal.packs.index', 'legal.packs.show', 'legal.packs.rules.index', 'legal.packs.rules.show',
            // What an adviser who is asked to sign a version of a rule has to be able to read.
            'legal.rule-versions.show',
            'legal.rules.in-force', 'legal.rules.conflicts', 'legal.rule-grammar', 'legal.jurisdictions.coverage',
            'legal.sources.index', 'legal.sources.show', 'legal.sources.coverage',
            'legal.sources.texts.index', 'legal.sources.texts.show',
            'legal.changes.index', 'legal.changes.forthcoming', 'legal.changes.show',
            'legal.treaties.index', 'legal.treaties.coverage',
        ],
        'reports' => [
            'legal.entities.compliance-reports.index', 'legal.entities.compliance-reports.show',
            'legal.entities.compliance-reports.export',
        ],
    ];

    /**
     * The pages about the whole entity among them, by the name each is given under. Being engaged for the
     * part they stand in does not open them: the page itself has to have been assigned.
     *
     * @var array<string, list<string>>
     */
    private const REGISTERS = [
        'compliance_standing' => [
            'legal.status.index', 'legal.status.show', 'legal.status.missing', 'legal.status.uncovered', 'legal.obligations.matrix',
        ],
        'tax_position' => [
            'legal.entities.tax-position', 'legal.entities.taxes-abroad', 'legal.entities.tax-reconciliation', 'legal.entities.tax-working',
            'legal.entities.tax-workings.index', 'legal.tax-workings.show', 'legal.entities.other-taxes', 'legal.entities.tax-withholding',
            'legal.entities.tax-adjustments.index', 'legal.entities.tax-alternatives', 'legal.entities.tax-credits.index',
            'legal.entities.tax-lateness', 'legal.entities.tax-loss-schedule', 'legal.entities.tax-period-results.index',
            'legal.entities.tax-provisions.index', 'legal.entities.tax-registers', 'legal.entities.tax-settlements.index',
            'legal.entities.tax-withheld-abroad.index',
        ],
        'tax_registrations' => ['legal.entities.tax-registrations'],
        'tax_thresholds' => ['legal.entities.thresholds', 'legal.entities.thresholds.forecast'],
        'corporate_file' => [
            'legal.entities.show', 'legal.entities.twin', 'legal.entities.completeness', 'legal.entities.timeline', 'legal.entities.facts.index', 'legal.entities.footprint',
            'legal.entities.ownership', 'legal.entities.capital', 'legal.entities.related-parties.index', 'legal.entities.arrangements.index', 'legal.entities.arrangements.show',
            'legal.entities.establishments.index', 'legal.entities.activities.index', 'legal.entities.authorities',
            'legal.entities.lifecycle.index', 'legal.entities.successions.index', 'legal.entities.presences.index',
            'legal.entities.books.index', 'legal.entities.books.show',
        ],
        'governance' => ['legal.entities.governance-acts.index', 'legal.entities.governance-acts.show', 'legal.entities.governance-standing'],
        'risk_picture' => ['legal.entities.risk-heatmap', 'legal.entities.penalty-exposure', 'legal.entities.penalty-forecast'],
        'law' => [
            'legal.packs.index', 'legal.packs.show', 'legal.packs.rules.index', 'legal.packs.rules.show',
            'legal.rules.in-force', 'legal.rules.conflicts', 'legal.rule-grammar', 'legal.jurisdictions.coverage',
            'legal.sources.index', 'legal.sources.show', 'legal.sources.coverage', 'legal.sources.texts.index', 'legal.sources.texts.show',
            'legal.changes.index', 'legal.changes.forthcoming', 'legal.changes.show', 'legal.treaties.index', 'legal.treaties.coverage',
        ],
    ];

    /** One compliance report, whose name stands in the address or in what was sent. */
    private const REPORTS = ['legal.entities.compliance-reports.show', 'legal.entities.compliance-reports.export'];

    /**
     * What a page about one record works its answer out from beside that record. A number a tax authority
     * gave is a line of a return and says whose periods an obligation runs in; it is masked there for
     * whoever may not read it, and left out of the sum it would be missing.
     *
     * @var array<string, list<string>>
     */
    private const WORKED_OUT_FROM = [
        'legal.filings.show' => ['registration'],
        'legal.filings.submission.gate' => ['registration'],
        'legal.obligations.show' => ['registration'],
        'legal.obligations.index' => ['registration'],
    ];

    /** The ones that give a copy away, which an engagement allows apart from what it opens. */
    private const COPIES = [
        'exports.show',
        'exports.download',
        'legal.filings.documents.download',
        'legal.entities.compliance-reports.export',
        'legal.portal.documents.download',
        'legal.portal.reviews.file',
        'legal.portal.reports.file',
        'legal.portal.rooms.documents.copy',
    ];

    /**
     * A record that stands at an address of its own, and the table that says whose it is.
     *
     * Such an address names no entity, so without this an adviser of two would have to say which one
     * a record they opened belongs to.
     */
    private const RECORDS = [
        'obligation' => 'legal_obligations',
        'filing' => 'legal_filings',
    ];

    /** Under which heading a route is open to an adviser, or null where it is not. */
    public static function headingOf(?string $route): ?string
    {
        $name = self::shorn($route);

        return match (true) {
            $name === null => null,
            in_array($name, self::ACCOUNT_ROUTES, true) => self::ACCOUNT,
            in_array($name, self::COMMON_ROUTES, true) => self::COMMON,
            in_array($name, self::FILE_ROUTES, true) => self::FILES,
            str_starts_with($name, 'legal.portal.') => self::WORK,
            default => self::areaOf($name),
        };
    }

    public static function givesACopy(?string $route): bool
    {
        return in_array(self::shorn($route), self::COPIES, true);
    }

    /**
     * The page about the whole entity a request asks for, by the name it is assigned under. Null where it
     * asks for records, which are given one by one.
     */
    public static function registerOf(Request $request): ?string
    {
        $name = self::shorn($request->route()?->getName());

        if (in_array($name, self::REPORTS, true)) {
            $report = $request->route('dataset') ?? $request->input('dataset');

            return AdviserAssignments::REPORT.(is_string($report) ? $report : '');
        }

        foreach (self::REGISTERS as $register => $routes) {
            if (in_array($name, $routes, true)) {
                return $register;
            }
        }

        return null;
    }

    /** @return list<string> the kinds of record a page about one record is worked out from */
    public static function workedOutFrom(?string $route): array
    {
        return self::WORKED_OUT_FROM[self::shorn($route) ?? ''] ?? [];
    }

    /** @return array<string, list<string>> the pages about a whole entity and the addresses of each */
    public static function registers(): array
    {
        return self::REGISTERS;
    }

    /** The table that says whose the record in an address is, by the name of its place in it. */
    public static function tableOf(string $parameter): ?string
    {
        return self::RECORDS[$parameter] ?? null;
    }

    /** @return list<string> every name on the list, for whatever checks that it still names routes */
    public static function named(): array
    {
        return array_map(
            static fn (string $name): string => self::PREFIX.$name,
            [...self::ACCOUNT_ROUTES, ...self::COMMON_ROUTES, ...self::FILE_ROUTES, ...array_merge(...array_values(self::AREAS))],
        );
    }

    /** @return list<string> the areas something here is listed under */
    public static function areas(): array
    {
        return array_values(array_intersect(Engagement::AREAS, array_keys(self::AREAS)));
    }

    private static function areaOf(string $name): ?string
    {
        foreach (self::AREAS as $area => $routes) {
            if (in_array($name, $routes, true)) {
                return $area;
            }
        }

        return null;
    }

    private static function shorn(?string $route): ?string
    {
        return $route !== null && str_starts_with($route, self::PREFIX) ? substr($route, strlen(self::PREFIX)) : null;
    }
}
