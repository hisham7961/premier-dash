<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\RecordPage;
use App\Models\LegalEntity;
use Closure;

/**
 * What is late, has run out or waits for a decision across the companies in view, the most pressing
 * first, and by name what there is none of.
 *
 * Each count is the one its own figure gives. What nobody could count is in neither list: it stands
 * among the figures that are missing, with its reason.
 */
final class WantsAttention
{
    private const LATE = 'late';

    private const SOON = 'soon';

    /**
     * @param  array<string, Metric>  $figures
     * @param  list<array<string, mixed>>  $companies  a row for each, as `StandingOfEach` gives them
     * @param  int  $confirmed  findings confirmed against them, which the page lists above this
     * @return array{rows: list<array<string, mixed>>, none: array{en: string, ar: string}|null}
     */
    public function of(array $figures, array $companies, int $confirmed): array
    {
        $licences = $figures['licences_to_renew'];
        $changes = $figures['regulatory_changes'];
        $suspected = array_column($figures['critical_legal_risks']->meta['suspected_by_company'] ?? [], 'count', 'id');
        $at = static fn (string $page): Closure => static fn (array $company): string => (string) RecordPage::of($page, $company['id']);
        $licencesAt = static fn (array $company): string => (string) RecordPage::of(RecordPage::PAGES[LegalEntity::class].$company['id'].'/activities', $company['id']);
        // A company's own papers and those of its products are put right in two places. With none of a kind
        // on record nothing is said of it: that nobody recorded one does not say that none has run out.
        $papers = static fn (string $whose, string $which): ?Metric => ($licences->meta[$whose]['on_record'] ?? 0) > 0 ? self::counting($licences, $which, $whose) : null;
        $soon = ['days' => $licences->meta['window_days'] ?? 0];
        $waiting = $changes->isAvailable() ? (int) $changes->value : 0;

        $found = [
            self::row('duties_late', self::LATE, $figures['obligations_overdue'], self::among(
                $companies, static fn (array $company): int => $company['duties']['overdue'], static fn (array $company): string => $company['duties']['links']['overdue'],
            )),
            self::row('licences_expired', self::LATE, $papers('own', 'expired'), self::among(
                $companies, static fn (array $company): int => $company['licences']['own']['expired'] ?? 0, $licencesAt,
            )),
            self::row('product_papers_expired', self::LATE, $papers('of_products', 'expired'), self::among(
                $companies, static fn (array $company): int => $company['licences']['of_products']['expired'] ?? 0, $at('/legal/products'),
            )),
            self::row('cases_late', self::LATE, self::counting($figures['cases_open'], 'late'), self::among(
                $companies, static fn (array $company): int => $company['cases']['late'] ?? 0, $at('/legal/cases?passed=1'),
            )),
            self::row('risks_suspected', self::LATE, self::counting($figures['critical_legal_risks'], 'modelled'), self::among(
                $companies, static fn (array $company): int => $suspected[$company['id']] ?? 0, $at('/legal/risks?severity=critical&determination=possible'),
            )),
            self::row('licences_due', self::SOON, $papers('own', 'due'), self::among(
                $companies, static fn (array $company): int => $company['licences']['own']['due'] ?? 0, $licencesAt,
            ), $soon),
            self::row('product_papers_due', self::SOON, $papers('of_products', 'due'), self::among(
                $companies, static fn (array $company): int => $company['licences']['of_products']['due'] ?? 0, $at('/legal/products'),
            ), $soon),
            self::row('changes', self::SOON, $changes, link: $waiting === 1 ? $changes->meta['changes'][0]['link'] : '/legal/sources'),
            // A page that no longer reads as it did is on record as a change. One that is not yet is
            // said here rather than nowhere.
            $waiting > 0 ? null : self::row('pages_unread', self::SOON, $figures['source_changes_to_review'], link: '/legal/sources'),
            self::row('cross_border', self::SOON, $figures['cross_border_to_review'], link: '/legal/cross-border'),
            self::row('approvals', self::SOON, $figures['approvals_pending'], link: '/legal/approvals', about: 'approvals_yours',
                of: $figures['approvals_pending']->meta['yours_to_decide']),
            self::row('work_stopped', self::SOON, $figures['tasks_blocked'], link: $figures['tasks_blocked']->value === 1
                ? $figures['tasks_blocked']->meta['rows'][0]['link'] : null),
        ];

        $counted = array_values(array_filter($found));
        $none = array_column(array_filter($counted, static fn (array $row): bool => $row['count'] === 0), 'key');

        return [
            'rows' => array_values(array_filter($counted, static fn (array $row): bool => $row['count'] > 0)),
            'none' => self::none($confirmed === 0 ? ['breaches', ...$none] : $none),
        ];
    }

    /**
     * @param  list<array{id: int, name: string, name_ar: string, count: int, link: string}>  $companies
     * @param  array<string, int>  $with
     * @return array<string, mixed>|null null where nobody could count it
     */
    private static function row(string $key, string $pressing, ?Metric $counted, array $companies = [], array $with = [], ?string $link = null, ?string $about = null, int $of = 0): ?array
    {
        if ($counted === null || ! $counted->isAvailable()) {
            return null;
        }

        $count = (int) $counted->value;

        return [
            'key' => $key,
            'count' => $count,
            'pressing' => $pressing,
            'said' => TowerWords::count('attention.'.$key, $count, $with),
            'about' => $about === null || $count === 0 ? null : TowerWords::count('attention.'.$about, $of),
            'companies' => $companies,
            'link' => $link ?? (count($companies) === 1 ? $companies[0]['link'] : null),
        ];
    }

    /** One of the counts a figure was made of, where the figure could be made at all. */
    private static function counting(Metric $figure, string $which, ?string $within = null): ?Metric
    {
        return $figure->isAvailable() ? Metric::ok((int) ($within === null ? $figure->meta : $figure->meta[$within])[$which]) : null;
    }

    /**
     * @param  list<array<string, mixed>>  $companies
     * @param  Closure(array<string, mixed>): int  $count
     * @param  Closure(array<string, mixed>): string  $link
     * @return list<array{id: int, name: string, name_ar: string, count: int, link: string}>
     */
    private static function among(array $companies, Closure $count, Closure $link): array
    {
        $found = [];

        foreach ($companies as $company) {
            if ($count($company) > 0) {
                $found[] = ['id' => $company['id'], 'name' => $company['name'], 'name_ar' => $company['name_ar'], 'count' => $count($company), 'link' => $link($company)];
            }
        }

        usort($found, static fn (array $one, array $other): int => $other['count'] <=> $one['count']);

        return $found;
    }

    /**
     * @param  list<string>  $keys
     * @return array{en: string, ar: string}|null
     */
    private static function none(array $keys): ?array
    {
        if ($keys === []) {
            return null;
        }

        $named = array_map(static function (string $key): array {
            [$en, $ar] = TowerWords::pair('attention.none.'.$key);

            return ['name' => $en, 'name_ar' => $ar];
        }, $keys);
        [$names, $namesAr] = TowerWords::names($named);
        [$en, $ar] = TowerWords::pair('attention.none_of', ['names' => $names], ['names' => $namesAr]);

        return ['en' => $en, 'ar' => $ar];
    }
}
