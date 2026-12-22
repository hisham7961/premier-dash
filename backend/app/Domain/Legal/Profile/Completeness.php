<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\LegalFactKey;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use App\Models\LegalGovernanceActRegistration;
use Illuminate\Support\Collection;

/**
 * What an entity's record is missing, by name.
 *
 * Every part of {@see MinimumEvidence} is asked for and every one is answered, including the ones
 * that are in order, so that an empty list cannot be taken for a clean one. There is no percentage:
 * nine things in order out of ten says nothing about the tenth, and the tenth may be who owns the
 * company.
 */
final class Completeness
{
    public const NOTHING_RECORDED = 'nothing_recorded';

    public const ONLY_PROPOSED = 'only_proposed';

    public const NO_PAPER = 'no_paper';

    public const NO_SOURCE = 'no_source';

    public const NOT_CHECKED = 'not_checked';

    public const ON_RECORD = 'on_record';

    public const NOT_YOURS_TO_SEE = 'not_yours_to_see';

    /** Holdings that do not come to the whole. */
    public const PART_UNKNOWN = 'part_of_it_unknown';

    public const OVER_THE_WHOLE = 'over_the_whole';

    public const EXPIRED = 'expired';

    public const NO_EXPIRY = 'no_expiry';

    public const NO_NUMBER = 'no_number';

    public const NO_START = 'no_start';

    public const NOT_LICENSED = 'not_licensed';

    public const NOT_MATCHED = 'not_matched';

    public const LINK_TO_CONFIRM = 'link_to_confirm';

    /** The books are said to be in Odoo, and no company there is this one. */
    public const NO_ODOO_COMPANY = 'no_odoo_company';

    /** Every reason a finding can give, each with a sentence in both languages. */
    public const REASONS = [
        self::NOTHING_RECORDED, self::ONLY_PROPOSED, self::NO_PAPER, self::NO_SOURCE, self::NOT_CHECKED,
        self::ON_RECORD, self::NOT_YOURS_TO_SEE, self::PART_UNKNOWN, self::OVER_THE_WHOLE, self::EXPIRED,
        self::NO_EXPIRY, self::NO_NUMBER, self::NO_START, self::NOT_LICENSED, self::NOT_MATCHED, self::LINK_TO_CONFIRM,
        self::NO_ODOO_COMPANY,
    ];

    /** How many rows a finding names. A page links to them; it does not list a hundred. */
    private const NAMES = 5;

    /**
     * @param  bool  $mayReadParties  whether the reader may see who owns the company. How much of it
     *                                is unaccounted for is withheld with the holdings themselves.
     * @return list<Gap>
     */
    public static function of(EntityOnADay $day, bool $mayReadParties): array
    {
        $planned = $day->entity->isPlanned();
        $gaps = self::identity($day, $planned);

        foreach (MinimumEvidence::facts() as $key => [$section, , $whenPlanned]) {
            if ($planned && ! $whenPlanned) {
                continue;
            }

            array_push($gaps, ...match ($key) {
                LegalFactKey::ACCOUNTING_SOURCE => self::books($day, $section),
                default => self::fact($day, $section, $key, $mayReadParties),
            });
        }

        foreach (array_keys(MinimumEvidence::notAsked()) as $key) {
            if ($day->ofKind($key)->isNotEmpty()) {
                array_push($gaps, ...self::fact($day, MinimumEvidence::sectionOf($key), $key, $mayReadParties));
            }
        }

        if (! $planned) {
            array_push($gaps, ...self::places($day), ...self::registrations($day));
        }

        $order = array_flip(MinimumEvidence::SECTIONS);
        usort($gaps, static fn (Gap $one, Gap $other): int => $order[$one->section] <=> $order[$other->section]);

        return $gaps;
    }

    /**
     * How many of the things asked for stand where. Counts, with what they are counted out of.
     *
     * @param  list<Gap>  $gaps
     * @return array{state: string, asked: int, on_record: int, to_check: int, not_recorded: int, withheld: int, falls_short: int}
     */
    public static function counted(array $gaps): array
    {
        // One thing asked for can fall short in two ways, and is still one thing.
        $worst = collect($gaps)->groupBy('about')->map(static fn (Collection $same): string => match (true) {
            // Somebody recorded it and this reader may not see it, which is not a thing nobody recorded.
            $same->contains('because', self::NOT_YOURS_TO_SEE) => self::NOT_YOURS_TO_SEE,
            default => Gap::worstOf($same),
        });

        return [
            'state' => Gap::worstOf($gaps),
            'asked' => $worst->count(),
            'on_record' => $worst->filter(static fn (string $state): bool => $state === Gap::HEALTHY)->count(),
            'to_check' => $worst->filter(static fn (string $state): bool => $state === Gap::WARNING)->count(),
            'not_recorded' => $worst->filter(static fn (string $state): bool => $state === Gap::UNKNOWN)->count(),
            'withheld' => $worst->filter(static fn (string $state): bool => $state === self::NOT_YOURS_TO_SEE)->count(),
            'falls_short' => $worst->filter(static fn (string $state): bool => $state === Gap::CONFIRMED)->count(),
        ];
    }

    /** @return list<Gap> */
    private static function identity(EntityOnADay $day, bool $planned): array
    {
        $gaps = [];

        foreach (MinimumEvidence::IDENTITY_FIELDS as $field => $whenPlanned) {
            if ($planned && ! $whenPlanned) {
                continue;
            }

            $given = $day->entity->getAttribute($field);
            $missing = $given === null || $given === '';
            $unproved = ! $missing && $field === 'registration_number' && ! self::isProved($day->entity, $field);

            $gaps[] = new Gap(
                MinimumEvidence::IDENTITY,
                $field,
                match (true) {
                    $missing => Gap::UNKNOWN,
                    $unproved => Gap::WARNING,
                    default => Gap::HEALTHY,
                },
                match (true) {
                    $missing => self::NOTHING_RECORDED,
                    $unproved => self::NO_PAPER,
                    default => self::ON_RECORD,
                },
            );
        }

        return $gaps;
    }

    /** Whether a paper stands behind the number: one filed with it, or what the registrar issued. */
    private static function isProved(LegalEntity $entity, string $field): bool
    {
        return LegalEntityChange::query()
            ->where('legal_entity_id', $entity->id)
            ->where('subject', LegalEntityChange::IDENTITY)
            ->whereNotNull('evidence_document_id')
            ->whereRaw('jsonb_exists("after"::jsonb, ?)', [$field])
            ->exists()
            || LegalGovernanceActRegistration::query()
                ->where('legal_entity_id', $entity->id)
                ->standing()
                ->where('outcome', LegalGovernanceActRegistration::REGISTERED)
                ->whereHas('act', static fn ($act) => $act->where('kind', GovernanceActKind::INCORPORATION))
                ->exists();
    }

    /** @return list<Gap> */
    private static function fact(EntityOnADay $day, string $section, string $key, bool $mayReadParties): array
    {
        $rows = $day->ofKind($key);

        if ($rows->isEmpty()) {
            $proposed = $day->proposed->where('fact_key', $key);

            return [new Gap(
                $section, $key, Gap::UNKNOWN,
                $proposed->isEmpty() ? self::NOTHING_RECORDED : self::ONLY_PROPOSED,
                $proposed->count(), self::named($proposed),
            )];
        }

        $found = match ($key) {
            LegalFactKey::SHAREHOLDER => self::holdings($day, $section, $mayReadParties),
            LegalFactKey::LICENCE, LegalFactKey::CERTIFICATE => self::expiries($day, $section, $key, $rows),
            LegalFactKey::ACTUAL_ACTIVITY => self::activities($day, $section),
            default => [],
        };

        $behind = MinimumEvidence::behind($key);
        $unread = $rows->filter(static fn (LegalEntityFact $row): bool => match ($behind) {
            MinimumEvidence::PAPER => $row->evidence_document_id === null,
            MinimumEvidence::SOURCE => $row->evidence_document_id === null && trim((string) $row->source_note) === '',
            default => false,
        });
        $unchecked = LegalFactKey::needsVerification($key)
            ? $rows->reject(static fn (LegalEntityFact $row): bool => $row->provenance === LegalFactKey::VERIFIED)
            : collect();

        return self::orInOrder($section, $key, $rows, [
            ...$found,
            ...self::when($unread, $section, $key, $behind === MinimumEvidence::PAPER ? self::NO_PAPER : self::NO_SOURCE),
            ...self::when($unchecked, $section, $key, self::NOT_CHECKED),
        ]);
    }

    /** @return list<Gap> */
    private static function holdings(EntityOnADay $day, string $section, bool $mayReadParties): array
    {
        $state = OwnershipRegister::on((int) $day->entity->id, $day->date)['state'];

        return match (true) {
            // To this reader it is unknown, and the reason says that somebody else can see it.
            ! $mayReadParties => [new Gap($section, LegalFactKey::SHAREHOLDER, Gap::UNKNOWN, self::NOT_YOURS_TO_SEE)],
            $state === OwnershipRegister::INCOMPLETE => [new Gap($section, LegalFactKey::SHAREHOLDER, Gap::CONFIRMED, self::PART_UNKNOWN)],
            $state === OwnershipRegister::OVER => [new Gap($section, LegalFactKey::SHAREHOLDER, Gap::CONFIRMED, self::OVER_THE_WHOLE)],
            default => [],
        };
    }

    /**
     * @param  Collection<int, LegalEntityFact>  $rows
     * @return list<Gap>
     */
    private static function expiries(EntityOnADay $day, string $section, string $key, Collection $rows): array
    {
        return [
            // The last day on it is a day it was good for.
            ...self::when(
                $rows->filter(static fn (LegalEntityFact $row): bool => is_string($row->value['expires_on'] ?? null) && $row->value['expires_on'] < $day->date),
                $section, $key, self::EXPIRED, Gap::CONFIRMED,
            ),
            ...self::when(
                $rows->filter(static fn (LegalEntityFact $row): bool => ! is_string($row->value['expires_on'] ?? null)),
                $section, $key, self::NO_EXPIRY,
            ),
        ];
    }

    /** @return list<Gap> */
    private static function activities(EntityOnADay $day, string $section): array
    {
        $compared = collect(ActivityComparison::of($day->facts)['actual']);
        $of = static fn (string $standing): Collection => $compared->where('standing', $standing)->pluck('fact');

        return [
            ...self::when($of(ActivityComparison::NOT_LICENSED), $section, LegalFactKey::ACTUAL_ACTIVITY, self::NOT_LICENSED, Gap::CONFIRMED),
            ...self::when($of(ActivityComparison::NOT_MATCHED), $section, LegalFactKey::ACTUAL_ACTIVITY, self::NOT_MATCHED),
        ];
    }

    /**
     * Whose books the figures come from. A connected company answers it by itself, and somebody
     * writing down that the books are in Odoo connects nothing.
     *
     * @return list<Gap>
     */
    private static function books(EntityOnADay $day, string $section): array
    {
        $rows = $day->ofKind(MinimumEvidence::BOOKS);
        $elsewhere = $rows->filter(static fn (LegalEntityFact $row): bool => ($row->value['kind'] ?? null) !== 'erp');

        return [match (true) {
            $day->linkedCompanies > 0 || $elsewhere->isNotEmpty() => new Gap($section, MinimumEvidence::BOOKS, Gap::HEALTHY, self::ON_RECORD, $day->linkedCompanies + $rows->count()),
            $day->companiesToConfirm > 0 => new Gap($section, MinimumEvidence::BOOKS, Gap::WARNING, self::LINK_TO_CONFIRM, $day->companiesToConfirm),
            $rows->isNotEmpty() => new Gap($section, MinimumEvidence::BOOKS, Gap::WARNING, self::NO_ODOO_COMPANY, $rows->count()),
            default => new Gap($section, MinimumEvidence::BOOKS, Gap::UNKNOWN, self::NOTHING_RECORDED),
        }];
    }

    /** @return list<Gap> */
    private static function places(EntityOnADay $day): array
    {
        $places = collect($day->places);
        $section = MinimumEvidence::PRESENCE;
        $about = MinimumEvidence::PLACES;

        return $places->isEmpty()
            ? [new Gap($section, $about, Gap::UNKNOWN, self::NOTHING_RECORDED)]
            : self::orInOrder($section, $about, $places, [
                ...self::when($places->filter(static fn (LegalEntityEstablishment $place): bool => $place->opened_on === null), $section, $about, self::NO_START),
                ...self::when($places->filter(static fn (LegalEntityEstablishment $place): bool => $place->evidence_document_id === null), $section, $about, self::NO_PAPER),
            ]);
    }

    /**
     * No registration on record is a question nobody has answered. It is never a company that is
     * not registered.
     *
     * @return list<Gap>
     */
    private static function registrations(EntityOnADay $day): array
    {
        $rows = collect($day->taxRegistrations());
        $section = MinimumEvidence::REGISTRATIONS;
        $about = MinimumEvidence::TAX_REGISTRATIONS;

        return $rows->isEmpty()
            ? [new Gap($section, $about, Gap::UNKNOWN, self::NOTHING_RECORDED)]
            : self::orInOrder($section, $about, $rows, [
                ...self::when(
                    $rows->filter(static fn (LegalEntityRegistration $row): bool => $row->status === 'active' && trim((string) $row->number) === ''),
                    $section, $about, self::NO_NUMBER, Gap::CONFIRMED,
                ),
                ...self::when($rows->filter(static fn (LegalEntityRegistration $row): bool => $row->effective_from === null && $row->registered_on === null), $section, $about, self::NO_START),
                ...self::when($rows->filter(static fn (LegalEntityRegistration $row): bool => $row->evidence_document_id === null), $section, $about, self::NO_PAPER),
            ]);
    }

    /**
     * @param  Collection<int, mixed>  $rows
     * @return list<Gap> one finding where there are any, and none where there are not
     */
    private static function when(Collection $rows, string $section, string $about, string $because, string $state = Gap::WARNING): array
    {
        return $rows->isEmpty() ? [] : [new Gap($section, $about, $state, $because, $rows->count(), self::named($rows))];
    }

    /**
     * @param  Collection<int, mixed>  $rows
     * @param  list<Gap>  $found
     * @return list<Gap>
     */
    private static function orInOrder(string $section, string $about, Collection $rows, array $found): array
    {
        return $found === [] ? [new Gap($section, $about, Gap::HEALTHY, self::ON_RECORD, $rows->count())] : $found;
    }

    /**
     * @param  Collection<int, mixed>  $rows
     * @return list<int>
     */
    private static function named(Collection $rows): array
    {
        return $rows->take(self::NAMES)->pluck('id')->map(intval(...))->values()->all();
    }
}
