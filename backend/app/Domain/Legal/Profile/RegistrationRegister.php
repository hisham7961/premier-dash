<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\Governance\LifecycleCases;
use App\Domain\Legal\LegalRegistrationKind;
use App\Domain\Legal\Obligations\FilingCycle;
use App\Domain\Legal\Tax\TaxRegistrations;
use App\Models\FiscalPosition;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityRegistration;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * A company's registrations with authorities, and the one writer of them.
 *
 * One row for each authority and kind, for as long as it lasts: a number that is suspended and then
 * given back is one registration with a history, and a company that leaves a register and returns
 * under another number has two.
 *
 * How often it files is left empty until somebody has read it somewhere. An empty cycle is not a
 * yearly one, and no date is worked out from it. It is one of the lengths authorities give, or a number
 * of days where it is none of them, and with it the day one of its periods begins where that is known.
 */
final class RegistrationRegister
{
    use WritesKeptRows;

    /** What a number is not about: how it is described and what else bears it out. */
    private const BEARS_ON_NO_DUTY = ['notes', 'fiscal_position_id', 'number'];

    private const FIELDS = [
        'kind', 'number', 'status', 'jurisdiction_id', 'authority_id', 'registered_on', 'effective_from',
        'effective_to', 'filing_frequency', 'filing_period_days', 'filing_periods_from', 'group_registration', 'fiscal_position_id', 'notes',
    ];

    /** The decisions a change of registration can come of. */
    public const DECISIONS = [
        GovernanceActKind::REGISTRATION_CHANGE, GovernanceActKind::DEREGISTRATION, GovernanceActKind::INCORPORATION,
        GovernanceActKind::REORGANISATION, GovernanceActKind::EXPANSION_DECISION,
    ];

    /** The states that say it is over, which have to say since when. */
    private const OVER = ['deregistered', 'expired'];

    /** Three years. A cycle longer than that is a mistyped one. */
    private const LONGEST_CYCLE = 1096;

    public function __construct(
        private readonly LegalEntityContext $entities,
        private readonly LifecycleCases $closing,
        private readonly ChangeLog $changes = new ChangeLog,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: ?LegalEntityRegistration, 1: list<string>}
     */
    public function record(int $entityId, array $input, Statement $said, User $by): array
    {
        return $this->onEntity($entityId, function (LegalEntity $entity) use ($input, $said, $by): array {
            // Pending unless somebody says otherwise. A form that left the box alone has not said an
            // authority registered anybody.
            $given = ['status' => 'pending', ...$this->tidy($input)];
            $problems = [
                ...$this->problemsWith($entity, $given, null),
                ...self::sayingProblems($said),
                ...$said->problemsFor((int) $entity->id, self::DECISIONS),
            ];

            if ($problems !== []) {
                return [null, array_values(array_unique($problems))];
            }

            /** @var LegalEntityRegistration $registration */
            $registration = LegalEntityRegistration::query()->create([
                ...$given, ...self::saidBy($said, $by), 'legal_entity_id' => $entity->id, 'created_by' => $by->id,
            ]);

            $this->changes->write(
                $entity, LegalEntityChange::REGISTRATION, (int) $registration->id, (string) $registration->kind,
                LegalEntityChange::RECORDED, $said, $by, material: true, after: $given,
            );
            $this->closing->follow($registration);

            return [$registration->refresh(), []];
        });
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: ?LegalEntityRegistration, 1: list<string>}
     */
    public function change(int $entityId, int $registrationId, array $input, Statement $said, User $by): array
    {
        return $this->onRow($entityId, $registrationId, function (LegalEntity $entity, LegalEntityRegistration $registration) use ($input, $said, $by): array {
            $moved = self::differences($registration, $this->tidy($input));

            if (isset($moved['kind'])) {
                // A VAT registration does not become a customs one. It ends, or it was mistyped, and
                // then it is taken back and the right one recorded.
                return [null, ['another_registration:kind']];
            }

            $given = array_map(static fn (array $move): mixed => $move['to'], $moved);
            $problems = [
                ...$this->problemsWith($entity, $given, $registration),
                ...self::sayingProblems($said),
                ...$said->problemsFor((int) $entity->id, self::DECISIONS),
                ...RecordHistory::orderProblems($registration, LegalEntityChange::REGISTRATION, $moved, $said),
            ];

            if ($problems !== []) {
                return [null, array_values(array_unique($problems))];
            }

            $ended = in_array($given['status'] ?? null, self::OVER, true);

            $this->move(
                $entity, $registration, LegalEntityChange::REGISTRATION, (string) $registration->kind, $moved, $said, $by,
                material: array_diff(array_keys($moved), self::BEARS_ON_NO_DUTY) !== [],
                action: $ended && ! $said->isCorrection ? LegalEntityChange::ENDED : null,
            );
            $this->closing->follow($registration);

            return [$registration->refresh(), []];
        });
    }

    /**
     * What this would write, and what it would write over: everything given for a new one, and for one
     * on the register only what differs.
     *
     * @param  array<string, mixed>  $input
     * @return array{from: array<string, mixed>, to: array<string, mixed>}
     */
    public function difference(?LegalEntityRegistration $registration, array $input): array
    {
        if ($registration === null) {
            return ['from' => [], 'to' => ['status' => 'pending', ...$this->tidy($input)]];
        }

        $moved = self::differences($registration, $this->tidy($input));

        return ['from' => array_map(static fn (array $move): mixed => $move['from'], $moved), 'to' => array_map(static fn (array $move): mixed => $move['to'], $moved)];
    }

    /**
     * @return array{0: ?LegalEntityRegistration, 1: list<string>}
     */
    public function verify(int $entityId, int $registrationId, Statement $said, User $by): array
    {
        return $this->onRow($entityId, $registrationId, fn (LegalEntity $entity, LegalEntityRegistration $registration): array => $this->confirm(
            $entity, $registration, LegalEntityChange::REGISTRATION, (string) $registration->kind, $said, $by,
        ));
    }

    /**
     * The registrations that covered a day, each as it stood that day.
     *
     * One whose start nobody recorded is here, with its start unknown for the reader to see.
     *
     * @return list<LegalEntityRegistration>
     */
    public static function inForceOn(int $entityId, CarbonImmutable|string $date): array
    {
        $on = $date instanceof CarbonImmutable ? $date->toDateString() : $date;

        return self::asTheyStood(
            LegalEntityRegistration::query()->where('legal_entity_id', $entityId)->orderBy('id')->get(),
            $entityId, LegalEntityChange::REGISTRATION, $on,
            static fn (LegalEntityRegistration $row): bool => $row->coveredOn($on),
        );
    }

    /**
     * @param  array<string, mixed>  $given
     * @return list<string>
     */
    private function problemsWith(LegalEntity $entity, array $given, ?LegalEntityRegistration $existing): array
    {
        $value = static function (string $field) use ($given, $existing): mixed {
            $said = array_key_exists($field, $given) ? $given[$field] : $existing?->getAttribute($field);

            return $said instanceof \DateTimeInterface ? $said->format('Y-m-d') : $said;
        };
        $problems = [];
        $status = (string) $value('status');

        if ($value('kind') === null) {
            $problems[] = 'missing:kind';
        } elseif (! LegalRegistrationKind::isWellFormed((string) $value('kind'))) {
            $problems[] = 'malformed:kind';
        }

        if (! in_array($status, LegalEntityRegistration::STATUSES, true)) {
            $problems[] = 'unknown:status';
        }

        if ($value('jurisdiction_id') === null) {
            $problems[] = 'missing:jurisdiction_id';
        }

        if ($entity->isPlanned() && $status !== 'pending') {
            // Nobody has formed it, so no authority can have registered it. An application can be
            // under way, which is what pending says.
            $problems[] = 'planned_entity_cannot_be_registered:status';
        }

        if ($entity->status === 'dissolved' && in_array($status, ['active', 'suspended'], true)) {
            $problems[] = 'a_dissolved_company_is_on_no_register:status';
        }

        if (in_array($status, self::OVER, true) && $value('effective_to') === null) {
            $problems[] = 'missing:effective_to';
        }

        if ($status === 'active' && $value('effective_to') !== null && $value('effective_to') < (new EntityClock)->today($entity)->toDateString()) {
            $problems[] = 'ended_but_active:status';
        }

        $cycle = $value('filing_period_days');

        if ($cycle !== null && (! is_numeric($cycle) || (int) $cycle != $cycle || (int) $cycle < 1 || (int) $cycle > self::LONGEST_CYCLE)) {
            $problems[] = 'out_of_range:filing_period_days';
        }

        $problems = [...$problems, ...self::cycleProblems($value('filing_frequency'), $cycle, $value('filing_periods_from'))];

        $place = $value('jurisdiction_id') === null ? null : Jurisdiction::query()->whereKey($value('jurisdiction_id'))->first();

        $problems = [
            ...$problems,
            ...self::placeProblems(['jurisdiction_id' => $given['jurisdiction_id'] ?? null], null),
            ...self::dateProblems($entity, $given, ['effective_from', 'effective_to'], $existing, mayBeAhead: ['effective_from', 'effective_to']),
            ...self::dateProblems($entity, $given, ['registered_on', 'effective_to'], $existing, mayBeAhead: ['effective_to']),
            ...$this->authorityProblems($given, $value('authority_id'), $place),
            ...$this->evidenceProblems($entity, $given),
            ...$this->numberProblems($entity, $existing, $value('kind'), $value('number'), $place?->country_code, (bool) $value('group_registration')),
        ];

        return $problems !== [] ? $problems : self::dayProblems($entity, $given, $existing);
    }

    /**
     * Whether how often it files is said once, and in words this platform can count from.
     *
     * The first day may be one of any of its periods, before the registration or after it, so it is
     * held to no order with the other days.
     *
     * @return list<string>
     */
    private static function cycleProblems(mixed $every, mixed $days, mixed $from): array
    {
        return array_values(array_filter([
            match (true) {
                $every !== null && ! (is_string($every) && isset(FilingCycle::MONTHS[$every])) => 'not_on_the_list:filing_frequency',
                $every !== null && $days !== null => 'said_twice:filing_period_days',
                $every === null && $days === null && $from !== null => 'missing:filing_frequency',
                default => null,
            },
            $from !== null && ! (is_string($from) && Statement::isDate($from)) ? 'not_a_date:filing_periods_from' : null,
        ]));
    }

    /**
     * Whether the company already holds a registration for this tax there on one of these days.
     *
     * @param  array<string, mixed>  $given  with every value and date known to be readable
     * @return list<string>
     */
    private static function dayProblems(LegalEntity $entity, array $given, ?LegalEntityRegistration $existing): array
    {
        $row = $existing === null ? new LegalEntityRegistration : clone $existing;
        $row->forceFill([...$given, 'legal_entity_id' => $entity->id]);

        return TaxRegistrations::overlapping($row) === null ? [] : ['same_tax_on_the_same_days:effective_from'];
    }

    /**
     * Whether the authority named has any business in the place named.
     *
     * One above it does, as a federal tax authority does in every emirate, and so does one below. A
     * registration that moves to another place is asked again about the authority it already has.
     *
     * @param  array<string, mixed>  $given
     * @return list<string>
     */
    private function authorityProblems(array $given, mixed $named, ?Jurisdiction $place): array
    {
        if ($named === null || array_intersect_key($given, ['authority_id' => true, 'jurisdiction_id' => true]) === []) {
            return [];
        }

        $authority = LegalAuthority::query()->whereKey($named)->first();

        if (! $authority instanceof LegalAuthority) {
            return ['unknown:authority_id'];
        }

        if (! $place instanceof Jurisdiction) {
            return [];
        }

        $above = array_map(static fn (Jurisdiction $each): int => (int) $each->id, $place->lineage());
        $below = array_map(static fn (Jurisdiction $each): int => (int) $each->id, $authority->jurisdiction?->lineage() ?? []);

        return in_array((int) $authority->jurisdiction_id, $above, true) || in_array((int) $place->id, $below, true)
            ? []
            : ['not_an_authority_there:authority_id'];
    }

    /**
     * Whether the fiscal position named belongs to a company that is this entity.
     *
     * @param  array<string, mixed>  $given
     * @return list<string>
     */
    private function evidenceProblems(LegalEntity $entity, array $given): array
    {
        if (($given['fiscal_position_id'] ?? null) === null) {
            return [];
        }

        $position = app(ReadableBooks::class)->opened(null, static fn (): ?FiscalPosition => FiscalPosition::query()->whereKey($given['fiscal_position_id'])->first());

        return match (true) {
            ! $position instanceof FiscalPosition => ['unknown:fiscal_position_id'],
            ! in_array((int) $position->company_id, EntityBooks::verifiedCompanies($entity), true) => ['belongs_to_another_company:fiscal_position_id'],
            default => [],
        };
    }

    /**
     * Whether the same authority has already given this number to somebody.
     *
     * Asked of every entity, including those out of the writer's reach, because that is the case it
     * is for. It answers with one bit about a number an authority issued and never says whose it is.
     * A tax group does file under one number, so two members that both say so may share it.
     *
     * @return list<string>
     */
    private function numberProblems(LegalEntity $entity, ?LegalEntityRegistration $existing, mixed $kind, mixed $number, ?string $country, bool $group): array
    {
        if ($number === null || $kind === null || $country === null) {
            return [];
        }

        $same = static fn () => LegalEntityRegistration::query()->withoutLegalEntityScope()
            ->where('kind', $kind)
            ->whereRaw("upper(regexp_replace(number, '[^[:alnum:]]', '', 'g')) = upper(regexp_replace(?, '[^[:alnum:]]', '', 'g'))", [(string) $number])
            ->whereHas('jurisdiction', static fn ($place) => $place->where('country_code', $country));

        return match (true) {
            $same()->where('legal_entity_id', $entity->id)
                ->when($existing !== null, static fn ($query) => $query->whereKeyNot($existing?->id))
                ->whereIn('status', ['pending', 'active', 'suspended'])
                ->exists() => ['already_recorded:number'],
            $same()->where('legal_entity_id', '!=', $entity->id)
                ->when($group, static fn ($query) => $query->where('group_registration', false))
                ->exists() => ['held_by_another_entity:number'],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function tidy(array $input): array
    {
        $given = self::onlyThese($input, self::FIELDS, ids: ['jurisdiction_id', 'authority_id', 'fiscal_position_id']);

        if (array_key_exists('group_registration', $given)) {
            $given['group_registration'] = filter_var($given['group_registration'], FILTER_VALIDATE_BOOL);
        }

        if (is_numeric($given['filing_period_days'] ?? null) && (int) $given['filing_period_days'] == $given['filing_period_days']) {
            $given['filing_period_days'] = (int) $given['filing_period_days'];
        }

        // One says it in place of the other, so naming one takes the other off the row.
        foreach (['filing_frequency' => 'filing_period_days', 'filing_period_days' => 'filing_frequency'] as $said => $instead) {
            if (($given[$said] ?? null) !== null && ! array_key_exists($instead, $given)) {
                $given[$instead] = null;
            }
        }

        return $given;
    }

    protected function rowOf(int $entityId, int $rowId): ?LegalEntityRegistration
    {
        return LegalEntityRegistration::query()->where('legal_entity_id', $entityId)->whereKey($rowId)->first();
    }
}
