<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Intelligence\Agreements\Stretch;
use App\Domain\Legal\Calendar\CalendarEntry;
use App\Domain\Legal\Calendar\CalendarSpan;
use App\Domain\Legal\Calendar\DatedRecords;
use App\Domain\Legal\Calendar\DateStanding;
use App\Models\EnterpriseTerm;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The days that follow from verified terms, in the one calendar: the last day of a term, the last one to give notice, and the
 * last one to ask for what the days that ended brought. They are worked out when somebody looks and are kept nowhere. Who may
 * not open the contract is told of none of them.
 */
final readonly class TermDates implements DatedRecords
{
    /** Days ahead in which a last day is worth a line on a page. The calendar has the later ones. */
    public const AHEAD = 120;

    public const string KIND = 'agreed_term';

    /** What a day is for that no other record in the calendar has. */
    public const array MOMENTS = ['notice_by', 'claim_by'];

    public const string BECAUSE = 'follows_from_a_clause';

    public function __construct(private EnterpriseSwitch $center, private EntityClock $clock) {}

    public function kind(): string
    {
        return self::KIND;
    }

    public function between(CalendarSpan $span): iterable
    {
        $reader = auth()->user();
        $terms = $span->ofTheEntity(EnterpriseTerm::query())->speaks()->with(Terms::WITH)->orderBy('id')->get();
        $on = $this->center->among($terms->pluck('legal_entity_id')->unique()->map(intval(...))->values()->all());

        foreach ($terms as $term) {
            if (! in_array((int) $term->legal_entity_id, $on, true) || $term->paper === null || ($reader instanceof User && ! Terms::mayRead($term, $reader))) {
                continue;
            }

            foreach ($this->ahead($term, $span->from, $span->to) as [$moment, $day, $because]) {
                yield new CalendarEntry(
                    kind: $this->kind(), id: (int) $term->id, moment: $moment, on: $day, standing: DateStanding::RECORDED, because: $because,
                    title: array_combine(['en', 'ar'], array_map(static fn (string $locale): string => __('enterprise_terms.kinds.'.$term->kind, locale: $locale).': '.($locale === 'ar' ? $term->paper->title_ar ?? $term->paper->title : $term->paper->title ?? $term->paper->title_ar), ['en', 'ar'])),
                    legalEntityId: (int) $term->legal_entity_id, link: self::page($term), namesSomebody: $term->paper->namesAParty(), needs: $term->paper->privileged_at === null ? Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE : Permissions::LEGAL_VIEW_PRIVILEGED,
                    filedUnder: $term->paper->attachment?->companyIds() ?? [],
                );
            }
        }
    }

    public function withoutADate(CalendarSpan $span): iterable
    {
        return [];
    }

    public static function page(EnterpriseTerm $term): string
    {
        return "/enterprise/agreements/{$term->id}";
    }

    /** @return list<array{0: string, 1: string, 2: string}> those that lie in these days, the next first */
    public function ahead(EnterpriseTerm $term, string $from, string $to): array
    {
        $days = array_values(array_filter($this->days($term, $from, $to), static fn (array $one): bool => $one[1] >= $from && $one[1] <= $to));
        usort($days, static fn (array $a, array $b): int => $a[1] <=> $b[1]);

        return $days;
    }

    /** @return list<array{0: string, 1: string, 2: string}> what the day is for, the day and where it is from */
    private function days(EnterpriseTerm $term, string $from, string $to): array
    {
        $last = Terms::lastDay($term);
        $own = $term->holds_to !== null && $term->holds_to->toDateString() === $last ? 'typed_by_a_person' : 'read_from_the_document';
        // Where a newer one took over nothing ends, and once somebody ended it there is no notice to give. What it brought can still be asked for.
        $days = $last === null || $term->state === EnterpriseTerm::REPLACED ? [] : [['ends', $last, $own]];
        $last !== null && $term->state === EnterpriseTerm::VERIFIED && $term->notice_days !== null && $days[] = ['notice_by', CarbonImmutable::parse($last)->subDays($term->notice_days)->toDateString(), self::BECAUSE];

        if ($term->claim_days !== null && in_array($term->kind, EnterpriseTerm::COUNTED, true)) {
            $today = $this->clock->today($term->legalEntity)->toDateString();
            // An order at a time ends every day, and each has a last day of its own on the page and not here.
            $ended = $term->body['by'] === 'order' ? [] : Stretch::of(Body::bargain($term, $last), CarbonImmutable::parse($from)->subDays($term->claim_days)->toDateString(), CarbonImmutable::parse($to)->subDays($term->claim_days)->toDateString(), $today);

            foreach ($ended as $one) {
                $days[] = ['claim_by', CarbonImmutable::parse($one->to)->addDays($term->claim_days)->toDateString(), self::BECAUSE];
            }
        }

        return $days;
    }
}
