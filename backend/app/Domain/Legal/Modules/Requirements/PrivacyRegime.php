<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Requirements;

use App\Domain\Access\EntityClock;
use App\Domain\Legal\JurisdictionRegistry;
use App\Domain\Legal\Modules\Records\Kinds\PrivacyKinds;
use App\Models\ComplianceRecord;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * Whether the European data protection regulation reaches an entity, as somebody determined.
 *
 * Until a person has, the answer is that nobody has. An address inside or outside Europe is not an
 * answer: a shop abroad that sells to people there is reached, and only somebody who has looked can
 * say so. Once it is determined to apply, the bloc's own approved rules are put to the entity too.
 */
final readonly class PrivacyRegime
{
    public const UNDETERMINED = 'undetermined';

    public const APPLIES = 'applies';

    public const DOES_NOT_APPLY = 'does_not_apply';

    private const KIND = 'regime_determination';

    /** The code the bloc is set up under in the registry of jurisdictions. */
    private const BLOC = 'EU';

    /** @return array<string, mixed> */
    public static function of(LegalEntity $entity, ?CarbonImmutable $asOf = null): array
    {
        $record = self::determination($entity, $asOf ?? (new EntityClock)->date($entity));
        $basis = $record?->fieldValue('basis');
        $state = self::stateOf($record);
        [$label, $labelAr] = match ($state) {
            self::APPLIES => ['GDPR applies', 'اللائحة الأوروبية تنطبق'],
            self::DOES_NOT_APPLY => ['GDPR does not apply', 'اللائحة الأوروبية لا تنطبق'],
            self::UNDETERMINED => ['Nobody has determined whether GDPR applies', 'لم يحدد أحد بعد هل تنطبق اللائحة الأوروبية'],
        };

        return [
            'state' => $state,
            'label' => $label,
            'label_ar' => $labelAr,
            'basis' => PrivacyKinds::REGIME_BASES[$basis][0] ?? null,
            'basis_ar' => PrivacyKinds::REGIME_BASES[$basis][1] ?? null,
            'determined_by' => $record?->fieldValue('determined_by'),
            'determined_on' => $record?->starts_on?->toDateString(),
            'record_id' => $record === null ? null : (int) $record->id,
            // It applies and there is nowhere to look its rules up: said, rather than left to be noticed.
            'rules_available' => $state !== self::APPLIES || self::bloc() !== null,
        ];
    }

    /** The bloc whose rules reach this entity by determination, or null. */
    public static function blocFor(LegalEntity $entity, CarbonImmutable $asOf): ?int
    {
        return self::stateOf(self::determination($entity, $asOf)) === self::APPLIES ? self::bloc() : null;
    }

    private static function stateOf(?ComplianceRecord $record): string
    {
        return match ($record?->fieldValue('basis')) {
            null => self::UNDETERMINED,
            'not_applicable' => self::DOES_NOT_APPLY,
            default => self::APPLIES,
        };
    }

    private static function determination(LegalEntity $entity, CarbonImmutable $asOf): ?ComplianceRecord
    {
        return ComplianceRecord::query()
            ->where('legal_entity_id', $entity->id)
            ->ofKind(self::KIND)
            ->live()
            ->whereDate('starts_on', '<=', $asOf->toDateString())
            ->orderByDesc('starts_on')
            ->orderByDesc('id')
            ->first();
    }

    private static function bloc(): ?int
    {
        $id = Jurisdiction::query()->where('code', self::BLOC)->where('level', JurisdictionRegistry::BLOC)->value('id');

        return $id === null ? null : (int) $id;
    }
}
