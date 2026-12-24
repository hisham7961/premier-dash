<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Contracts;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\Records\RecordField;
use App\Domain\Legal\Modules\WrittenAmount;
use App\Domain\Support\Figures;
use App\Domain\Support\PeriodName;
use App\Models\ComplianceRecord;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\User;

/**
 * What stands on record about our own company and about one contract, for the places of a draft.
 *
 * Nothing is guessed. What is missing is not in the answer. What is there and this person may not read
 * comes back as the permission they lack, so that a draft never says more than its writer could look up.
 */
final readonly class PlacesOnRecord
{
    /** Which record a value was taken from. */
    public const ENTITY = 'entity';

    public const FACT = 'fact';

    public const RECORD = 'record';

    public const TYPED = 'typed';

    public function __construct(private EntityClock $clock = new EntityClock) {}

    /**
     * @return array<string, array{en: string, ar: string, from: array{kind: string, id: int}, withheld: string|null}>
     */
    public function about(LegalEntity $entity, ?ComplianceRecord $entry, User $reader): array
    {
        return [...$this->ours($entity), ...($entry === null ? [] : $this->ofTheContract($entity, $entry, $reader))];
    }

    /** @return array<string, array{en: string, ar: string, from: array{kind: string, id: int}, withheld: string|null}> */
    private function ours(LegalEntity $entity): array
    {
        $own = [self::ENTITY, (int) $entity->id];
        $entity->loadMissing('jurisdiction');
        $address = LegalEntityFact::query()
            ->where('legal_entity_id', $entity->id)
            ->ofKind(LegalFactKey::REGISTERED_ADDRESS)->authoritative()
            ->standingOn($this->clock->today($entity))
            ->orderByDesc('effective_from')->orderByDesc('id')
            ->first();

        return array_filter([
            // In full, as it is registered. The short name is for lists.
            ContractPlaces::OUR_NAME => self::said($entity->name, $entity->name_ar, $own),
            ContractPlaces::OUR_NUMBER => self::said($entity->registration_number, null, $own),
            ContractPlaces::OUR_COUNTRY => self::said($entity->jurisdiction?->name, $entity->jurisdiction?->name_ar, $own),
            ContractPlaces::OUR_ADDRESS => $address === null ? null : self::said(
                $address->value['address'] ?? null, $address->value['address_ar'] ?? null, [self::FACT, (int) $address->id],
            ),
        ]);
    }

    /** @return array<string, array{en: string, ar: string, from: array{kind: string, id: int}, withheld: string|null}> */
    private function ofTheContract(LegalEntity $entity, ComplianceRecord $entry, User $reader): array
    {
        // What a machine read and nobody has confirmed is not a fact yet.
        if ($entry->awaitsConfirmation()) {
            return [];
        }

        $entry->loadMissing('amounts');
        $from = [self::RECORD, (int) $entry->id];
        $day = static fn (mixed $on): ?array => $on === null ? null : self::said(
            PeriodName::day($on->toDateString(), 'en'), PeriodName::day($on->toDateString(), 'ar'), $from,
        );
        $choice = function (string $key) use ($entry, $from): ?array {
            [$en, $ar] = self::optionOf($entry->definition()?->field($key), $entry->fieldValue($key));

            return self::said($en, $ar, $from);
        };
        $names = self::others($entity, (array) $entry->fieldValue('parties'));
        // An estimate is not a price two parties agreed on.
        $value = $entry->fieldValue('value_basis') === 'estimate' ? null : $entry->amounts->firstWhere('field_key', 'value');
        $written = $value === null ? null : Figures::group(WrittenAmount::of((string) $value->amount, (string) $value->currency)).' '.$value->currency;

        return array_filter([
            ContractPlaces::OTHER_PARTY => self::said(implode(', ', $names), implode('، ', $names), $from, $reader->firstMissing([Permissions::LEGAL_VIEW_SENSITIVE_PARTIES])),
            ContractPlaces::VALUE => self::said($written, null, $from, $reader->firstMissing([Permissions::FINANCE_VIEW])),
            ContractPlaces::VALUE_BASIS => $value === null ? null : $choice('value_basis'),
            ContractPlaces::STARTS_ON => $day($entry->starts_on),
            ContractPlaces::ENDS_ON => $day($entry->ends_on),
            ContractPlaces::GOVERNING_LAW => self::said($entry->fieldValue('governing_law'), null, $from),
            ContractPlaces::RENEWAL => $entry->fieldValue('renewal') === 'not_known' ? null : $choice('renewal'),
            ContractPlaces::PREMISES => self::said($entry->fieldValue('premises'), null, $from),
        ]);
    }

    /**
     * The other side by name. The register lists every party, and one of them is us.
     *
     * @param  array<array-key, mixed>  $parties
     * @return list<string>
     */
    private static function others(LegalEntity $entity, array $parties): array
    {
        $ours = array_map(ContractPlaces::plain(...), array_filter([$entity->name, $entity->name_ar, $entity->short_name]));

        return array_values(array_filter(
            array_map(static fn (mixed $name): string => trim((string) $name), $parties),
            static fn (string $name): bool => $name !== '' && ! in_array(ContractPlaces::plain($name), $ours, true),
        ));
    }

    /** @return array{0: string|null, 1: string|null} */
    private static function optionOf(?RecordField $field, mixed $value): array
    {
        $said = is_string($value) ? $field?->options[$value] ?? null : null;

        // It stands inside a sentence of a clause, and not at the head of a list.
        return $said === null ? [null, null] : [lcfirst($said[0]), $said[1]];
    }

    /**
     * @param  array{0: string, 1: int}  $from
     * @return array{en: string, ar: string, from: array{kind: string, id: int}, withheld: string|null}|null
     */
    private static function said(mixed $english, mixed $arabic, array $from, ?string $lacks = null): ?array
    {
        $english = is_string($english) ? ContractPlaces::value($english) : '';
        $arabic = is_string($arabic) ? ContractPlaces::value($arabic) : '';

        return $english === '' && $arabic === '' ? null : [
            // A name kept in one language is that name in the other.
            'en' => $lacks !== null ? '' : ($english === '' ? $arabic : $english),
            'ar' => $lacks !== null ? '' : ($arabic === '' ? $english : $arabic),
            'from' => ['kind' => $from[0], 'id' => $from[1]],
            'withheld' => $lacks,
        ];
    }
}
