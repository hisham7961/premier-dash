<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Legal\FactField;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\LegalRegistrationKind;
use App\Domain\Legal\Modules\Records\Places;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Domain\Money\CurrencyPrecision;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;

/**
 * One change to a company's record as a person reads it: what it is about, and for each particular that
 * moved what it says now and what it said before.
 *
 * The log keeps codes and numbers of rows. A reader is told the name of the place, the authority and the
 * state, in both languages, and a day stays a day so that each client writes it its own way. What the
 * reader may not have was taken out before it came here, and the line then says that it is not shown.
 */
final readonly class ChangeInWords
{
    private const DAYS = [
        'formation_date', 'dissolution_date', 'opened_on', 'closed_on', 'registered_on', 'effective_from',
        'effective_to', 'filing_periods_from', 'settled_on',
    ];

    private const COUNTRIES = ['country_code', 'tax_residency_country'];

    /** Where the words for a code stand, by what the change is about. */
    private const CODES = [
        LegalEntityChange::IDENTITY => ['kind' => 'legal_entities.entity_kinds', 'status' => 'legal_governance.choices'],
        LegalEntityChange::ESTABLISHMENT => ['kind' => 'legal_entities.place_kinds'],
        LegalEntityChange::REGISTRATION => [
            'kind' => 'legal_entities.registration_kinds', 'status' => 'legal_entities.registration_statuses',
            'filing_frequency' => 'legal_entities.filing_frequencies',
        ],
        LegalEntityChange::LIFECYCLE_STAGE => ['outcome' => 'legal_lifecycle.status'],
        LegalEntityChange::BANK_OPENING => ['status' => 'legal_lifecycle.bank'],
    ];

    /** The changes whose values stand in a fact, which is never written over: another row takes its place. */
    private const OF_A_FACT = [LegalEntityChange::FACT, LegalEntityChange::OWNERSHIP, LegalEntityChange::CAPITAL];

    /** The field a fact goes by, where it has one. A share of capital or a financial year is one of a kind. */
    private const CALLED_BY = ['name', 'label', 'bank_name'];

    /**
     * @param  Collection<int, Jurisdiction>  $places  by id
     * @param  Collection<int, LegalAuthority>  $authorities  by id
     * @param  Collection<int, LegalEntityEstablishment>  $establishments  by id
     * @param  Collection<int, LegalEntityRegistration>  $registrations  by id
     * @param  Collection<int, LegalEntityFact>  $facts  by id
     * @param  Collection<int, LegalEntityFact>  $replaced  what a fact took the place of, by the id of the later one
     * @param  Closure(string, int): ?string  $inTheBooks  what an Odoo record is called, where the reader's companies reach it
     * @param  Closure(LegalEntityFact): array<string, array{name: ?string, name_ar: ?string, withheld: bool}>  $named  what the numbers in a fact stand for
     */
    private function __construct(
        private Collection $places,
        private Collection $authorities,
        private Collection $establishments,
        private Collection $registrations,
        private Collection $facts,
        private Collection $replaced,
        private Closure $inTheBooks,
        private Closure $named,
    ) {}

    /**
     * Everything these changes name, read once for all of them.
     *
     * @param  iterable<LegalEntityChange>  $changes  of companies the caller has already reached
     * @param  Closure(string, int): ?string  $inTheBooks
     * @param  Closure(list<LegalEntityFact>): (Closure(LegalEntityFact): array<string, array{name: ?string, name_ar: ?string, withheld: bool}>)  $naming
     */
    public static function reading(iterable $changes, Closure $inTheBooks, Closure $naming): self
    {
        $changes = Collection::make($changes);
        $named = static fn (string $field): array => $changes
            ->flatMap(static fn (LegalEntityChange $change): array => [$change->before[$field] ?? null, $change->after[$field] ?? null])
            ->filter(static fn (mixed $id): bool => is_numeric($id))->map(static fn (mixed $id): int => (int) $id)->unique()->values()->all();
        $about = static fn (string $subject): array => $changes->where('subject', $subject)->pluck('subject_id')->filter()->unique()->values()->all();
        $entities = $changes->pluck('legal_entity_id')->unique()->all();
        $read = static fn (array $ids, Closure $query): Collection => $ids === [] ? new Collection : $query($ids)->get()->keyBy('id')->toBase();
        $ids = $changes->whereIn('subject', self::OF_A_FACT)->pluck('subject_id')->filter()->unique()->values()->all();
        $facts = $read($ids, static fn (array $ids) => LegalEntityFact::query()->whereIn('legal_entity_id', $entities)->whereKey($ids));
        // Where it took the place of several, the one that ran up to it is the last read.
        $replaced = $ids === [] ? new Collection : LegalEntityFact::query()->whereIn('legal_entity_id', $entities)
            ->whereIn('superseded_by_id', $ids)->orderBy('effective_from')->orderBy('id')->get()->keyBy('superseded_by_id')->toBase();

        return new self(
            $read($named('jurisdiction_id'), static fn (array $ids) => Jurisdiction::query()->whereKey($ids)),
            $read($named('authority_id'), static fn (array $ids) => LegalAuthority::query()->whereKey($ids)),
            $read($about(LegalEntityChange::ESTABLISHMENT), static fn (array $ids) => LegalEntityEstablishment::query()->whereIn('legal_entity_id', $entities)->whereKey($ids)),
            $read($about(LegalEntityChange::REGISTRATION), static fn (array $ids) => LegalEntityRegistration::query()->whereIn('legal_entity_id', $entities)->whereKey($ids)),
            $facts,
            $replaced,
            $inTheBooks,
            $naming([...$facts->values()->all(), ...$replaced->values()->all()]),
        );
    }

    /**
     * What the change is about: the kind of record and, for one of several, which of them.
     *
     * @param  bool  $isShown  false where which one it is is not for this reader: an owner, a tax registration
     * @return array{name: string, name_ar: string}
     */
    public function about(LegalEntityChange $change, bool $isShown = true): array
    {
        $id = (int) $change->subject_id;

        return match ($change->subject) {
            LegalEntityChange::FACT, LegalEntityChange::CAPITAL => self::joined(
                self::called('legal_entities.asked', (string) ($change->subject_key ?? LegalFactKey::SHARE_CAPITAL)),
                $isShown ? self::goesBy($this->facts->get($id)) : null,
            ),
            LegalEntityChange::ESTABLISHMENT => self::joined(
                self::called('legal_entities.place_kinds', (string) $change->subject_key),
                ($place = $this->establishments->get($id)) === null ? null : [(string) $place->name, (string) ($place->name_ar ?: $place->name)],
            ),
            LegalEntityChange::REGISTRATION => ! $isShown
                ? array_combine(['name', 'name_ar'], RegistrationDisclosure::called())
                : self::joined(
                    LegalRegistrationKind::isKnown((string) $change->subject_key)
                        ? self::called('legal_entities.registration_kinds', (string) $change->subject_key)
                        : ['name' => (string) $change->subject_key, 'name_ar' => (string) $change->subject_key],
                    ($number = $this->registrations->get($id)?->number) === null ? null : [(string) $number, (string) $number],
                ),
            LegalEntityChange::LIFECYCLE_STAGE => self::called('legal_lifecycle.steps', (string) $change->subject_key),
            LegalEntityChange::OWNERSHIP => self::joined(
                self::called('legal_entities.change_subjects', (string) $change->subject),
                $isShown ? self::goesBy($this->facts->get($id)) : null,
            ),
            default => self::called('legal_entities.change_subjects', (string) $change->subject),
        };
    }

    /**
     * A line for each particular that moved.
     *
     * @param  array<string, mixed>|null  $before  as this reader may have them
     * @param  array<string, mixed>|null  $after
     * @return list<array{key: string, label: array{en: string, ar: string}, now: array<string, mixed>|null, was: array<string, mixed>|null}>
     */
    public function lines(LegalEntityChange $change, ?array $before, ?array $after): array
    {
        $subject = (string) $change->subject;

        if (in_array($subject, self::OF_A_FACT, true)) {
            return $this->ofAFact($change);
        }

        $lines = [];

        foreach (array_keys(($after ?? []) + ($before ?? [])) as $field) {
            $field = (string) $field;
            $label = Words::name($subject === LegalEntityChange::IDENTITY ? 'legal_entities.particulars.'.$field : 'legal_entities.record_fields.'.$subject.'.'.$field);
            $lines[] = [
                'key' => $field,
                'label' => ['en' => $label['name'], 'ar' => $label['name_ar']],
                'now' => $this->value($subject, $field, $after[$field] ?? null),
                'was' => $this->value($subject, $field, $before[$field] ?? null),
            ];
        }

        return $lines;
    }

    /**
     * What a fact says now and what the one before it said, where they differ.
     *
     * A share is never altered in its row: another row takes its place, and the two are read side by
     * side here. One taken back was never true, and one that only ended says its last day.
     *
     * @return list<array{key: string, label: array{en: string, ar: string}, now: array<string, mixed>|null, was: array<string, mixed>|null}>
     */
    private function ofAFact(LegalEntityChange $change): array
    {
        $fact = $this->facts->get((int) $change->subject_id);

        if ($fact === null || $change->action === LegalEntityChange::VERIFIED) {
            return [];
        }

        if ($change->action === LegalEntityChange::ENDED) {
            $label = Words::name('legal_entities.last_day');

            return [['key' => 'effective_to', 'label' => ['en' => $label['name'], 'ar' => $label['name_ar']], 'now' => ['kind' => 'day', 'on' => (string) $change->effective_on?->toDateString()], 'was' => null]];
        }

        $isTakenBack = $change->action === LegalEntityChange::WITHDRAWN;
        $now = $isTakenBack ? null : $fact;
        $was = $isTakenBack ? $fact : (in_array($change->action, [LegalEntityChange::REPLACED, LegalEntityChange::CORRECTED], true) ? $this->replaced->get((int) $fact->id) : null);
        $key = (string) $fact->fact_key;
        $lines = [];

        // In the order a form asks for them. An amount is written with its currency, which needs no line of its own.
        [, $required, $optional] = LegalFactKey::catalogue()[$key] ?? [false, [], []];

        foreach (array_diff([...$required, ...$optional], $key === LegalFactKey::SHARE_CAPITAL ? ['currency'] : []) as $field) {
            [$newer, $older] = [$this->inAFact($now, $field), $this->inAFact($was, $field)];

            // The number of a rule's version names nothing to a reader.
            if ($newer === $older || FactField::typeOf($key, $field) === FactField::RULE_VERSION) {
                continue;
            }

            $label = Words::name(trans()->has("legal_entities.fields_of.{$key}.{$field}") ? "legal_entities.fields_of.{$key}.{$field}" : 'legal_entities.fields.'.$field);
            $lines[] = ['key' => $field, 'label' => ['en' => $label['name'], 'ar' => $label['name_ar']], 'now' => $newer, 'was' => $older];
        }

        return $lines;
    }

    /** @return array<string, mixed>|null */
    private function inAFact(?LegalEntityFact $fact, string $field): ?array
    {
        $value = $fact?->value[$field] ?? null;

        if ($fact === null || $value === null || $value === '') {
            return null;
        }

        $names = ($this->named)($fact)[$field] ?? null;
        $currency = $fact->value['currency'] ?? null;

        return match (FactField::typeOf((string) $fact->fact_key, $field)) {
            FactField::DATE => ['kind' => 'day', 'on' => substr((string) $value, 0, 10)],
            FactField::CHOICE => self::text(self::called('legal_entities.choices', (string) $value)),
            FactField::COUNTRY => self::text(Places::named(strtoupper((string) $value))),
            FactField::YES_NO => self::text(Words::name('legal_requests.says.'.(in_array($value, [true, 'yes', 1, '1'], true) ? 'yes' : 'no'))),
            FactField::PERCENTAGE => self::same((str_contains((string) $value, '.') ? rtrim(rtrim((string) $value, '0'), '.') : (string) $value).'%'),
            FactField::MONTH => self::text(array_map(
                static fn (string $language): string => CarbonImmutable::create(2000, (int) $value, 1)->locale($language)->translatedFormat('F'),
                ['name' => 'en', 'name_ar' => 'ar'],
            )),
            FactField::AMOUNT => is_string($currency) && $currency !== ''
                ? ['kind' => 'money', 'amount' => (string) $value, 'currency' => $currency, 'decimals' => CurrencyPrecision::for($currency)]
                : self::same((string) $value),
            default => match (true) {
                $names === null => self::same((string) $value),
                $names['withheld'] => self::text(Words::name('legal_entities.not_shown')),
                default => self::text(['name' => (string) $names['name'], 'name_ar' => (string) ($names['name_ar'] ?: $names['name'])]),
            },
        };
    }

    /** @return array<string, mixed>|null null where nothing is recorded */
    private function value(string $subject, string $field, mixed $value): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($value === LegalFactKey::MASK) {
            return self::text(Words::name('legal_entities.not_shown'));
        }

        $list = self::CODES[$subject][$field] ?? null;

        return match (true) {
            in_array($field, self::DAYS, true) => ['kind' => 'day', 'on' => substr((string) $value, 0, 10)],
            $list !== null => self::text(self::called($list, (string) $value)),
            in_array($field, self::COUNTRIES, true) => self::text(Places::named(strtoupper((string) $value))),
            $field === 'jurisdiction_id' => self::text(self::place($this->places->get((int) $value))),
            $field === 'authority_id' => self::text(self::place($this->authorities->get((int) $value))),
            in_array($field, ['warehouse_id', 'fiscal_position_id'], true) => self::same(($this->inTheBooks)($field, (int) $value)),
            is_bool($value) => self::text(Words::name('legal_requests.says.'.($value ? 'yes' : 'no'))),
            default => self::same((string) $value),
        };
    }

    /** @return array{0: string, 1: string}|null */
    private static function goesBy(?LegalEntityFact $fact): ?array
    {
        foreach (self::CALLED_BY as $field) {
            if (is_string($name = $fact?->value[$field] ?? null) && trim($name) !== '') {
                return [$name, $name];
            }
        }

        return null;
    }

    /** @param array{name: string, name_ar: string} $words
     * @return array<string, mixed> */
    private static function text(array $words): array
    {
        return ['kind' => 'text', 'text' => ['en' => $words['name'], 'ar' => $words['name_ar']]];
    }

    /** @return array<string, mixed> what somebody wrote, in the language they wrote it in */
    private static function same(?string $words): array
    {
        return $words === null ? self::text(Words::name('legal_entities.not_shown')) : self::text(['name' => $words, 'name_ar' => $words]);
    }

    /** @return array{name: string, name_ar: string} */
    private static function place(Jurisdiction|LegalAuthority|null $place): array
    {
        return $place === null
            ? Words::name('legal_entities.not_shown')
            : ['name' => (string) $place->name, 'name_ar' => (string) ($place->name_ar ?: $place->name)];
    }

    /**
     * Looked up in the list and not by its path: a code nobody has words for is printed as it is written.
     *
     * @return array{name: string, name_ar: string}
     */
    private static function called(string $list, string $code): array
    {
        $said = [];

        foreach (['name' => 'en', 'name_ar' => 'ar'] as $key => $language) {
            $words = __($list, [], $language);
            $said[$key] = is_array($words) && is_string($words[$code] ?? null) ? $words[$code] : $code;
        }

        return $said;
    }

    /**
     * @param  array{name: string, name_ar: string}  $kind
     * @param  array{0: string, 1: string}|null  $which
     * @return array{name: string, name_ar: string}
     */
    private static function joined(array $kind, ?array $which): array
    {
        return $which === null || $which[0] === '' ? $kind : [
            'name' => $kind['name'].': '.$which[0],
            'name_ar' => $kind['name_ar'].': '.$which[1],
        ];
    }
}
