<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\FactField;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\LegalRegistrationKind;
use App\Domain\Legal\Modules\Sanctions\ListedParties;
use App\Domain\Legal\Profile\CapitalRegister;
use App\Domain\Legal\Profile\OwnershipRegister;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Models\FiscalPosition;
use App\Models\Jurisdiction;
use App\Models\LegalBankOpening;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityChange;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use App\Models\User;
use App\Models\Warehouse;
use Closure;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;

/**
 * One entity's records as one reader may see them.
 *
 * Every page and every export that shows a fact, a place, a registration or a change goes through
 * here, so a value is masked in one place or in none. A masked row keeps its keys: a shareholder
 * list that is missing reads as a company with no shareholders, and one that is masked reads as a
 * company whose shareholders this reader may not see.
 *
 * What a person typed beside a protected value is protected with it. The natural thing to write next
 * to a shareholding is where it was read and whose it is.
 */
final readonly class EntityRecords
{
    /** @param  list<int>  $held  the companies whose ERP records this reader may be told of */
    private function __construct(
        private bool $mayReadParties,
        private DocumentDisclosure $papers,
        private RegistrationDisclosure $taxes,
        private array $held,
        private ListedParties $listed = new ListedParties,
    ) {}

    public static function for(?User $reader): self
    {
        return new self(
            $reader?->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES) === true,
            DocumentDisclosure::visibleTo($reader ?? new User),
            RegistrationDisclosure::visibleTo($reader),
            app(CompanyContext::class)->grantedIds(),
        );
    }

    public function mayReadParties(): bool
    {
        return $this->mayReadParties;
    }

    /**
     * @param  iterable<LegalEntityFact>  $facts
     * @return list<array<string, mixed>>
     */
    public function facts(iterable $facts): array
    {
        $facts = self::loaded($facts, ['legalEntity', 'recordedBy', 'verifiedBy', 'evidenceDocument']);
        $names = $this->namesIn($facts);

        return $facts->map(fn (LegalEntityFact $fact): array => $this->fact($fact, $names))->all();
    }

    /**
     * @param  array<string, array<int|string, mixed>>  $names  what the ids in the values stand for
     * @return array<string, mixed>
     */
    public function fact(LegalEntityFact $fact, ?array $names = null): array
    {
        $names ??= $this->namesIn([$fact->loadMissing(['legalEntity', 'recordedBy', 'verifiedBy', 'evidenceDocument'])]);
        // That it is registered for no such tax is as much about its taxes as a registration is.
        $aTax = $fact->fact_key === LegalFactKey::HAS_NONE && ! $this->taxes->opens((int) $fact->legal_entity_id, $fact->value['what'] ?? null);
        $masked = $aTax || ($fact->isSensitive() && ! $this->mayReadParties);
        $written = static fn (?string $note): bool => $note !== null && $note !== '';

        return [
            'id' => (int) $fact->id,
            'fact_key' => $fact->fact_key,
            'sensitive' => $fact->isSensitive(),
            'masked' => $masked,
            'withheld_because' => $aTax ? $this->taxes->why((int) $fact->legal_entity_id) : null,
            'source_note_masked' => $masked && $written($fact->source_note),
            'value' => $masked ? $fact->maskedValue() : $fact->value,
            'names' => $masked ? [] : $this->namesFor($fact, $names),
            'state' => self::stateOf($fact),
            'expiry' => $masked ? null : self::expiryOf($fact),
            'provenance' => $fact->provenance,
            'confidence' => $fact->confidence,
            'effective_from' => $fact->effective_from?->toDateString(),
            'effective_to' => $fact->effective_to?->toDateString(),
            // §8's two clocks, both published, so a screen can show "true since March, told in
            // December" rather than picking one and implying it is the other.
            'recorded_at' => $fact->recorded_at?->toIso8601String(),
            'recorded_by' => $fact->recordedBy?->name,
            'verified_at' => $fact->verified_at?->toIso8601String(),
            'verified_by' => $fact->verifiedBy?->name,
            'source_note' => $masked ? null : $fact->source_note,
            'evidence' => $this->paper($fact->evidenceDocument),
            'caused_by_act_id' => $fact->caused_by_act_id === null ? null : (int) $fact->caused_by_act_id,
            'replaced_by_id' => $fact->superseded_by_id === null ? null : (int) $fact->superseded_by_id,
            'withdrawn_at' => $fact->withdrawn_at?->toIso8601String(),
            'closing_note' => $masked ? null : $fact->closing_note,
            'closing_note_masked' => $masked && $written($fact->closing_note),
            // Somebody confirmed that this party is on a sanctions list. Said only beside its name.
            'listed' => $fact->isSensitive() && ! $masked
                ? $this->listed->markOf((int) $fact->legal_entity_id, $fact->value['name'] ?? $fact->value['bank_name'] ?? null)
                : null,
        ];
    }

    /**
     * @param  iterable<LegalEntityEstablishment>  $places
     * @return list<array<string, mixed>>
     */
    public function places(iterable $places): array
    {
        return self::loaded($places, ['legalEntity', 'jurisdiction', 'verifiedBy', 'evidenceDocument'])->map($this->place(...))->all();
    }

    /**
     * @param  iterable<LegalEntityRegistration>  $registrations
     * @return list<array<string, mixed>>
     */
    public function registrations(iterable $registrations): array
    {
        return self::loaded($registrations, ['jurisdiction', 'authority', 'verifiedBy', 'evidenceDocument'])
            ->map($this->registration(...))->all();
    }

    /**
     * @param  iterable<LegalEntityChange>  $changes
     * @return list<array<string, mixed>>
     */
    public function changes(iterable $changes): array
    {
        $changes = self::loaded($changes, ['recordedBy', 'evidenceDocument']);
        $notes = $this->typedBeside($changes);
        $words = ChangeInWords::reading(
            $changes,
            fn (string $field, int $id): ?string => $this->inTheBooks($field === 'warehouse_id' ? Warehouse::class : FiscalPosition::class, $id)?->getAttribute('name'),
            function (array $facts): Closure {
                $names = $this->namesIn($facts);

                return fn (LegalEntityFact $fact): array => $this->namesFor($fact, $names);
            },
        );

        return $changes->map(fn (LegalEntityChange $change): array => $this->change($change, $notes[(int) $change->id] ?? null, $words))->all();
    }

    /** @return array<string, mixed> */
    public function place(LegalEntityEstablishment $place): array
    {
        $today = self::todayOf($place);

        return [
            'id' => (int) $place->id,
            'kind' => $place->kind,
            'kind_name' => Words::name('legal_entities.place_kinds.'.$place->kind),
            'name' => $place->name,
            'name_ar' => $place->name_ar,
            'display_name' => $place->displayName(app()->getLocale()),
            'jurisdiction_id' => $place->jurisdiction_id === null ? null : (int) $place->jurisdiction_id,
            'jurisdiction' => self::where($place->jurisdiction),
            'country_code' => $place->country_code,
            'licence_number' => $place->licence_number,
            'address' => $place->address,
            ...$this->warehouse($place),
            'opened_on' => $place->opened_on?->toDateString(),
            'closed_on' => $place->closed_on?->toDateString(),
            'is_open' => $place->closed_on === null || $place->closed_on->toDateString() >= $today,
            ...$this->saidBy($place),
        ];
    }

    /**
     * One registration with one authority.
     *
     * `filing_frequency` and `filing_period_days` are both null where the cycle is event-driven or has
     * not been researched, and `filing_cycle` says so in a word, so that no client is left to turn an
     * absent cycle into a yearly return.
     *
     * One with a tax authority is on the list for everybody. Which tax, its number, its state and its
     * days are for whoever may see tax registrations, and in their place it says what that takes.
     *
     * @return array<string, mixed>
     */
    public function registration(LegalEntityRegistration $registration): array
    {
        $shown = $this->asRecorded($registration);

        return $this->taxes->opens((int) $registration->legal_entity_id, (string) $registration->kind) ? $shown : [
            ...array_map(static fn (): null => null, $shown),
            'id' => $shown['id'], 'is_tax' => true, 'kind_is_known' => true,
            'kind_name' => array_combine(['name', 'name_ar'], RegistrationDisclosure::called()),
            'masked' => true, 'withheld_because' => $this->taxes->why((int) $registration->legal_entity_id),
        ];
    }

    /** @return array<string, mixed> */
    private function asRecorded(LegalEntityRegistration $registration): array
    {
        return [
            'id' => (int) $registration->id,
            'masked' => false,
            'withheld_because' => null,
            'kind' => $registration->kind,
            'kind_is_known' => $known = LegalRegistrationKind::isKnown((string) $registration->kind),
            // One written before the list existed is called what whoever wrote it called it.
            'kind_name' => $known
                ? Words::name('legal_entities.registration_kinds.'.$registration->kind)
                : ['name' => (string) $registration->kind, 'name_ar' => (string) $registration->kind],
            'is_tax' => LegalRegistrationKind::isTax((string) $registration->kind),
            'number' => $registration->number,
            'status' => $registration->status,
            'status_name' => Words::name('legal_entities.registration_statuses.'.$registration->status),
            'jurisdiction_id' => $registration->jurisdiction_id === null ? null : (int) $registration->jurisdiction_id,
            'jurisdiction' => self::where($registration->jurisdiction),
            'authority_id' => $registration->authority_id === null ? null : (int) $registration->authority_id,
            'authority' => $registration->authority === null ? null : [
                'id' => (int) $registration->authority->id,
                'name' => $registration->authority->name,
                'name_ar' => $registration->authority->name_ar,
            ],
            'registered_on' => $registration->registered_on?->toDateString(),
            'effective_from' => $registration->effective_from?->toDateString(),
            'effective_to' => $registration->effective_to?->toDateString(),
            'filing_period_days' => $registration->filing_period_days,
            'filing_frequency' => $registration->filing_frequency,
            'filing_frequency_name' => $registration->filing_frequency === null
                ? null
                : Words::name('legal_entities.filing_frequencies.'.$registration->filing_frequency),
            'filing_periods_from' => $registration->filing_periods_from?->toDateString(),
            'filing_cycle' => $registration->filing_period_days === null && $registration->filing_frequency === null ? 'unknown' : 'known',
            'group_registration' => (bool) $registration->group_registration,
            'mirror' => $this->mirrorOf($registration),
            'notes' => $registration->notes,
            ...$this->saidBy($registration),
        ];
    }

    /** @return array<string, mixed> */
    private function change(LegalEntityChange $change, ?string $typedBeside, ChangeInWords $words): array
    {
        $masked = LegalEntityChange::protects((string) $change->subject, $change->subject_key) && ! $this->mayReadParties;
        $note = $change->source_note ?? $typedBeside;
        [$before, $after] = [$this->withinReach($change->before), $this->withinReach($change->after)];
        $entity = (int) $change->legal_entity_id;
        $isATaxRegistration = $change->subject === LegalEntityChange::REGISTRATION && ! $this->taxes->opens($entity, $change->subject_key);
        $isTheTaxNumber = false;

        if ($isATaxRegistration) {
            [$masked, $before, $after] = [true, null, null];
        } elseif ($change->subject === LegalEntityChange::IDENTITY && ! $this->taxes->opensAt($entity)) {
            // The company's own tax number stands among its other particulars, and its name goes with it.
            [$before, $after] = array_map(static fn (?array $said): ?array => $said === null ? null : array_diff_key($said, ['tax_identification_number' => true]), [$before, $after]);
            // Where nothing else moved, that is all there is to say of it.
            $isTheTaxNumber = $change->after !== null && ($before ?? []) === [] && ($after ?? []) === [];
            $masked = $masked || $isTheTaxNumber;
        }

        return [
            'id' => (int) $change->id,
            'subject' => $change->subject,
            'subject_id' => $change->subject_id === null ? null : (int) $change->subject_id,
            'subject_key' => $isATaxRegistration ? null : $change->subject_key,
            'withheld_because' => $isATaxRegistration || $isTheTaxNumber ? $this->taxes->why($entity) : null,
            'action' => $change->action,
            'before' => $before,
            'after' => $after,
            // The same, for a person: what it is about, what was done, and each particular now and before.
            'about' => $words->about($change, ! $masked),
            'action_name' => Words::name('legal_entities.change_actions.'.$change->action),
            'said' => $masked ? [] : $words->lines($change, $before, $after),
            'masked' => $masked,
            'effective_on' => $change->effective_on?->toDateString(),
            'provenance' => $change->provenance,
            'source_note' => $masked ? null : $note,
            'source_note_masked' => $masked && $note !== null,
            'evidence' => $this->paper($change->evidenceDocument),
            'caused_by_act_id' => $change->caused_by_act_id === null ? null : (int) $change->caused_by_act_id,
            'recorded_at' => $change->recorded_at?->toIso8601String(),
            'recorded_by' => $change->recordedBy?->name,
            'worked_out_again' => $change->material ? [
                'at' => $change->evaluated_at?->toIso8601String(),
                'result' => $change->evaluation,
            ] : null,
        ];
    }

    /** What its reader may be told of registrations with tax authorities, for whatever shows one another way. */
    public function taxes(): RegistrationDisclosure
    {
        return $this->taxes;
    }

    /**
     * Who holds the company, class by class.
     *
     * The totals are the masked percentages added together, and with one holder a total is the
     * masked percentage itself. So they go with them, and so does the direction they are out by.
     *
     * @param  array<string, mixed>  $register  {@see OwnershipRegister::on()}
     * @return array<string, mixed>
     */
    public function ownership(array $register): array
    {
        $withheld = ! $this->mayReadParties;

        return [
            'as_of' => $register['as_of'],
            'withheld' => $withheld && $register['classes'] !== [],
            'state' => $withheld && $register['classes'] !== [] ? 'withheld' : $register['state'],
            'classes' => array_map(fn (array $class): array => [
                'class' => $withheld ? null : $class['class'],
                'state' => $withheld ? 'withheld' : $class['state'],
                'total' => $withheld ? null : $class['total'],
                'unknown' => $withheld ? null : $class['unknown'],
                'holders' => $this->facts($class['holders']),
            ], $register['classes']),
        ];
    }

    /**
     * The capital, class by class, and what happened to it.
     *
     * Protected as the holdings are: with the percentages beside it, a capital figure is what each
     * holder's part is worth.
     *
     * @param  array<string, mixed>  $register  {@see CapitalRegister::on()}
     * @return array<string, mixed>
     */
    public function capital(array $register): array
    {
        $withheld = ! $this->mayReadParties && $register['classes'] !== [];
        $rows = $this->facts([...array_column($register['history'], 'fact')]);
        $byId = array_column($rows, null, 'id');

        return [
            'as_of' => $register['as_of'],
            'withheld' => $withheld,
            'state' => $withheld ? 'withheld' : $register['state'],
            'classes' => array_map(static fn (array $class): array => [
                'class' => $withheld ? null : $class['class'],
                'record' => $class['fact'] === null ? null : $byId[(int) $class['fact']->id],
            ], $register['classes']),
            'history' => array_map(static fn (array $row): array => [
                'record' => $byId[(int) $row['fact']->id],
                'move' => $withheld ? null : ['key' => $row['move'], ...Words::name('legal_governance.capital.'.$row['move']), 'by' => $row['by']],
            ], $register['history']),
        ];
    }

    /**
     * The one-line version, for a page that is about something else.
     *
     * @param  array<string, mixed>  $register
     * @return array{total: ?string, problem: ?string, withheld: bool}|null
     */
    public function shareholding(array $register): ?array
    {
        if ($register['classes'] === []) {
            return null;
        }

        $one = count($register['classes']) === 1 ? $register['classes'][0] : null;
        // Exact: a total just short of a hundred must not be shown as one.
        $total = $one === null ? null : FactField::decimal($one['total'])?->strippedOfTrailingZeros();

        return $this->mayReadParties
            ? [
                // Two classes are two wholes, and one figure for both would be neither.
                'total' => $total?->toScale(max(4, $total->getScale()))->__toString(),
                'problem' => match ($register['state']) {
                    OwnershipRegister::OVER => 'over_one_hundred',
                    OwnershipRegister::INCOMPLETE => 'under_one_hundred',
                    default => $one === null ? 'several_classes' : null,
                },
                'withheld' => false,
            ]
            : ['total' => null, 'problem' => null, 'withheld' => true];
    }

    /**
     * The paper behind a record: that there is one, and its title where the reader may see it.
     *
     * @return array{id: int, title: ?string, title_ar: ?string, title_masked: bool, classification: string, version: int, state: string}|null
     */
    public function paper(?LegalDocument $document): ?array
    {
        if ($document === null) {
            return null;
        }

        $shows = $this->papers->showsWordsOf($document);

        return [
            'id' => (int) $document->id,
            'title' => $shows ? $document->title : null,
            'title_ar' => $shows ? $document->title_ar : null,
            'title_masked' => ! $shows,
            'classification' => (string) $document->classification,
            'version' => (int) $document->version,
            'state' => (string) $document->state,
        ];
    }

    /** @return array{id: int, code: string, level: string, name: string, name_ar: ?string}|null */
    public static function where(?Jurisdiction $place): ?array
    {
        return $place === null ? null : [
            'id' => (int) $place->id,
            'code' => (string) $place->code,
            'level' => (string) $place->level,
            'name' => (string) $place->name,
            'name_ar' => $place->name_ar,
        ];
    }

    /** Where a fact stands: what a list has to say about a row that no longer answers. */
    public static function stateOf(LegalEntityFact $fact): string
    {
        $today = self::todayOf($fact);

        return match (true) {
            $fact->withdrawn_at !== null => 'withdrawn',
            $fact->isProposal() => 'proposed',
            $fact->effective_to !== null && $fact->effective_to->toDateString() < $today => $fact->superseded_by_id === null ? 'ended' : 'replaced',
            $fact->effective_from !== null && $fact->effective_from->toDateString() > $today => 'not_yet',
            default => 'in_force',
        };
    }

    /**
     * Whether a licence or a certificate is still good, from the one date it carries.
     *
     * @return array{on: ?string, state: string}|null
     */
    public static function expiryOf(LegalEntityFact $fact): ?array
    {
        if (! in_array($fact->fact_key, [LegalFactKey::LICENCE, LegalFactKey::CERTIFICATE], true)) {
            return null;
        }

        $on = $fact->value['expires_on'] ?? null;

        return [
            'on' => is_string($on) ? $on : null,
            // The last day on it is a day it is good for.
            'state' => match (true) {
                ! is_string($on) => 'unknown',
                $on < self::todayOf($fact) => 'expired',
                default => 'current',
            },
        ];
    }

    /** The day it is for the entity a row is about. */
    private static function todayOf(LegalEntityFact|LegalEntityEstablishment $row): string
    {
        return (new EntityClock)->today($row->loadMissing('legalEntity')->legalEntity)->toDateString();
    }

    /**
     * @template T of Model
     *
     * @param  iterable<T>  $rows
     * @param  list<string>  $with
     * @return EloquentCollection<int, T>
     */
    private static function loaded(iterable $rows, array $with): EloquentCollection
    {
        // Whether a paper behind one of them is named depends on the companies its file arrived under.
        return EloquentCollection::make($rows)->values()->loadMissing([...$with, 'evidenceDocument.'.LegalDocument::FILED_UNDER]);
    }

    /**
     * What was typed beside each protected fact that changed, from the row it was typed on.
     *
     * @param  EloquentCollection<int, LegalEntityChange>  $changes
     * @return array<int, string> by change
     */
    private function typedBeside(EloquentCollection $changes): array
    {
        $about = $changes->filter(static fn (LegalEntityChange $change): bool => $change->subject_id !== null
            && LegalEntityChange::protects((string) $change->subject, $change->subject_key));

        if ($about->isEmpty()) {
            return [];
        }

        [$asked, $about] = $about->partition(static fn (LegalEntityChange $change): bool => $change->subject === LegalEntityChange::BANK_OPENING);
        $notes = $this->whyABankSaidSo($asked);
        $ids = $about->pluck('subject_id')->unique()->values()->all();
        $facts = LegalEntityFact::query()->whereKey($ids)->get()->keyBy('id');
        // Why an entry was wrong is written on the wrong entry.
        $wrong = LegalEntityFact::query()->whereIn('superseded_by_id', $ids)->whereNotNull('withdrawn_at')->pluck('closing_note', 'superseded_by_id');

        foreach ($about as $change) {
            $fact = $facts->get((int) $change->subject_id);
            $note = match ($change->action) {
                LegalEntityChange::ENDED, LegalEntityChange::WITHDRAWN => $fact?->closing_note,
                LegalEntityChange::CORRECTED => $fact?->source_note ?? $wrong->get((int) $change->subject_id),
                LegalEntityChange::VERIFIED => null,
                default => $fact?->source_note,
            };

            if ($note !== null && $note !== '') {
                $notes[(int) $change->id] = $note;
            }
        }

        return $notes;
    }

    /**
     * Why a request to a bank ended, beside the change that ended it.
     *
     * @param  EloquentCollection<int, LegalEntityChange>  $asked
     * @return array<int, string> by change
     */
    private function whyABankSaidSo(EloquentCollection $asked): array
    {
        $reasons = $asked->isEmpty() ? collect() : LegalBankOpening::query()
            ->whereKey($asked->pluck('subject_id')->unique()->all())->whereNotNull('decision_reason')->get(['id', 'status', 'decision_reason'])->keyBy('id');
        $notes = [];

        foreach ($asked as $change) {
            $opening = $reasons->get((int) $change->subject_id);

            if ($opening !== null && ($change->after['status'] ?? null) === $opening->status) {
                $notes[(int) $change->id] = (string) $opening->decision_reason;
            }
        }

        return $notes;
    }

    /**
     * The warehouse a place stands for, where this reader's companies reach it.
     *
     * @return array{warehouse_id: ?int, warehouse: ?string, warehouse_withheld: bool}
     */
    private function warehouse(LegalEntityEstablishment $place): array
    {
        // An entity can be shared with somebody who does not hold the company, and they learn that a
        // warehouse is named and not which.
        $warehouse = $place->warehouse_id === null ? null : $this->inTheBooks(Warehouse::class, (int) $place->warehouse_id);

        return [
            'warehouse_id' => $warehouse === null ? null : (int) $warehouse->id,
            'warehouse' => $warehouse?->name,
            'warehouse_withheld' => $place->warehouse_id !== null && $warehouse === null,
        ];
    }

    /**
     * What the ERP says of the same registration, beside what is recorded here and never over it.
     *
     * @return array{withheld: bool, number: ?string, agrees: ?bool, position: ?string}|null
     */
    private function mirrorOf(LegalEntityRegistration $registration): ?array
    {
        if ($registration->fiscal_position_id === null) {
            return null;
        }

        $position = $this->inTheBooks(FiscalPosition::class, (int) $registration->fiscal_position_id);

        if ($position === null) {
            return ['withheld' => true, 'number' => null, 'agrees' => null, 'position' => null];
        }

        $plain = static fn (?string $number): string => mb_strtoupper((string) preg_replace('/[^[:alnum:]]/u', '', (string) $number));
        $there = $plain($position->foreign_vat);

        return [
            'withheld' => false,
            'number' => $position->foreign_vat ?: null,
            'agrees' => $there === '' || $plain($registration->number) === '' ? null : $there === $plain($registration->number),
            'position' => $position->name,
        ];
    }

    /**
     * An ERP record of a company this reader holds, whichever of them they are looking at.
     *
     * @template TRecord of Warehouse|FiscalPosition
     *
     * @param  class-string<TRecord>  $model
     * @return TRecord|null
     */
    private function inTheBooks(string $model, int $id): ?Model
    {
        return app(ReadableBooks::class)->opened($this->held, static fn (): ?Model => $model::query()->find($id));
    }

    /**
     * The values of a change, without an ERP record this reader's companies do not reach.
     *
     * @param  array<string, mixed>|null  $fields
     * @return array<string, mixed>|null
     */
    private function withinReach(?array $fields): ?array
    {
        foreach (['warehouse_id' => Warehouse::class, 'fiscal_position_id' => FiscalPosition::class] as $field => $model) {
            if (($fields[$field] ?? null) !== null && $this->inTheBooks($model, (int) $fields[$field]) === null) {
                $fields[$field] = LegalFactKey::MASK;
            }
        }

        return $fields;
    }

    /** @return array<string, mixed> */
    private function saidBy(LegalEntityEstablishment|LegalEntityRegistration $row): array
    {
        return [
            'provenance' => $row->provenance,
            'verified_at' => $row->verified_at?->toIso8601String(),
            'verified_by' => $row->verifiedBy?->name,
            'evidence' => $this->paper($row->evidenceDocument),
        ];
    }

    /**
     * What the references inside these values stand for, read once for all of them.
     *
     * @param  iterable<LegalEntityFact>  $facts
     * @return array<string, array<int|string, mixed>>
     */
    private function namesIn(iterable $facts): array
    {
        $wanted = ['entity' => [], 'user' => [], 'jurisdiction' => []];

        foreach ($facts as $fact) {
            foreach ($fact->value ?? [] as $field => $given) {
                $kind = match (FactField::typeOf((string) $fact->fact_key, (string) $field)) {
                    FactField::ENTITY => 'entity',
                    FactField::USER => 'user',
                    FactField::JURISDICTION => 'jurisdiction',
                    default => null,
                };

                if ($kind !== null && $given !== null && $given !== '') {
                    $wanted[$kind][] = $given;
                }
            }
        }

        return [
            'entity' => $wanted['entity'] === [] ? [] : LegalEntity::query()->whereIn('id', $wanted['entity'])->get()
                ->mapWithKeys(static fn (LegalEntity $entity): array => [(int) $entity->id => ['name' => $entity->name, 'name_ar' => $entity->name_ar]])->all(),
            'user' => $wanted['user'] === [] ? [] : User::query()->whereIn('id', $wanted['user'])->get()
                ->mapWithKeys(static fn (User $user): array => [(int) $user->id => ['name' => $user->name, 'name_ar' => null]])->all(),
            'jurisdiction' => $wanted['jurisdiction'] === [] ? [] : Jurisdiction::query()->whereIn('code', $wanted['jurisdiction'])->get()
                ->mapWithKeys(static fn (Jurisdiction $place): array => [(string) $place->code => ['name' => $place->name, 'name_ar' => $place->name_ar]])->all(),
        ];
    }

    /**
     * @param  array<string, array<int|string, mixed>>  $names
     * @return array<string, array{name: ?string, name_ar: ?string, withheld: bool}>
     */
    private function namesFor(LegalEntityFact $fact, array $names): array
    {
        $found = [];

        foreach ($fact->value ?? [] as $field => $given) {
            $kind = match (FactField::typeOf((string) $fact->fact_key, (string) $field)) {
                FactField::ENTITY => 'entity',
                FactField::USER => 'user',
                FactField::JURISDICTION => 'jurisdiction',
                default => null,
            };

            if ($kind === null || $given === null || $given === '') {
                continue;
            }

            $name = $names[$kind][$given] ?? null;
            $found[(string) $field] = $name === null
                ? ['name' => null, 'name_ar' => null, 'withheld' => true]
                : $name + ['withheld' => false];
        }

        // What a company does is stored by the platform's key, or by an authority's own number.
        $activity = in_array($fact->fact_key, [LegalFactKey::LICENSED_ACTIVITY, LegalFactKey::ACTUAL_ACTIVITY], true)
            ? ActivityRegistry::get((string) ($fact->value['code'] ?? ''))
            : null;

        return $activity === null ? $found : $found + [
            'code' => ['name' => $activity->label, 'name_ar' => $activity->labelAr, 'withheld' => false],
        ];
    }
}
