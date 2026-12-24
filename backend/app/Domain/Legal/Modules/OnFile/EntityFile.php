<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\OnFile;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\ComplianceModuleRegistry as Modules;
use App\Domain\Legal\Modules\Evidence\EvidenceDisclosure;
use App\Domain\Legal\Modules\Records\RecordDisclosure;
use App\Domain\Legal\Modules\Requirements\InputWords;
use App\Domain\Legal\Modules\Sanctions\ListedParties;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Models\LegalCase;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use App\Models\User;

/**
 * What the entity's own file already says that a module needs beside its registers.
 *
 * Read, never copied: a licence recorded on the entity stays there and is shown here, so the two
 * cannot disagree about when it ends.
 */
final readonly class EntityFile
{
    /** The registrations that are one module's business, by the kind the file keeps them under. */
    private const REGISTRATIONS = [
        Modules::CUSTOMS => ['customs', 'excise'],
        Modules::EMPLOYMENT_LABOUR => ['payroll', 'social_insurance'],
        Modules::LICENCES_PERMITS => ['commercial_licence', 'chamber_of_commerce'],
    ];

    /** Who stands behind the entity, in the order a bank asks. */
    private const PARTIES = [
        LegalFactKey::SHAREHOLDER => ['Shareholder', 'مساهم'],
        LegalFactKey::ULTIMATE_BENEFICIAL_OWNER => ['Beneficial owner', 'مستفيد حقيقي'],
        LegalFactKey::DIRECTOR => ['Director', 'عضو إدارة'],
        LegalFactKey::BANK_ACCOUNT => ['Bank account', 'حساب بنكي'],
    ];

    /** @return list<array<string, mixed>>|null Null where the module has no registrations of its own. */
    public function registrations(LegalEntity $entity, ComplianceModule $module, User $reader): ?array
    {
        $kinds = self::REGISTRATIONS[$module->key] ?? null;

        if ($kinds === null) {
            return null;
        }

        $today = (new EntityClock)->today($entity)->toDateString();
        $taxes = RegistrationDisclosure::visibleTo($reader);

        return LegalEntityRegistration::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('kind', $kinds)
            ->with(['jurisdiction', 'authority'])
            ->orderBy('kind')->orderBy('id')
            ->get()
            ->map(static function (LegalEntityRegistration $row) use ($today, $taxes): array {
                $ends = $row->effective_to?->toDateString();
                $called = InputWords::registrations([$row->kind]);

                if (! $taxes->opens((int) $row->legal_entity_id, (string) $row->kind)) {
                    [$label, $labelAr] = RegistrationDisclosure::called();

                    return [
                        'id' => (int) $row->id, 'kind' => null, 'label' => $label, 'label_ar' => $labelAr,
                        'number' => null, 'status' => null, 'lapsed' => null, 'jurisdiction' => null, 'authority' => null, 'authority_ar' => null,
                        'registered_on' => null, 'ends_on' => null, 'withheld_because' => $taxes->why((int) $row->legal_entity_id),
                    ];
                }

                return [
                    'id' => (int) $row->id,
                    'withheld_because' => null,
                    'kind' => $row->kind,
                    'label' => ucfirst($called['en']),
                    'label_ar' => $called['ar'],
                    'number' => $row->number,
                    'status' => $row->status,
                    // The date wins over a status nobody has touched since it passed.
                    'lapsed' => $row->status === 'expired' || ($ends !== null && $ends < $today),
                    'jurisdiction' => RecordDisclosure::place($row->jurisdiction),
                    'authority' => $row->authority?->name,
                    'authority_ar' => $row->authority?->name_ar ?? $row->authority?->name,
                    'registered_on' => $row->registered_on?->toDateString(),
                    'ends_on' => $ends,
                ];
            })->all();
    }

    /**
     * The people and accounts on the file, with who confirmed each and when.
     *
     * @return list<array<string, mixed>>
     */
    public function parties(LegalEntity $entity, User $reader): array
    {
        $named = $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);
        $listed = new ListedParties;

        return LegalEntityFact::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('fact_key', array_keys(self::PARTIES))
            ->standingOn((new EntityClock)->date($entity))
            ->with('verifiedBy:id,name')
            ->orderBy('id')
            ->get()
            ->sortBy(static fn (LegalEntityFact $fact): int => (int) array_search($fact->fact_key, array_keys(self::PARTIES), true))
            ->map(static fn (LegalEntityFact $fact): array => [
                'id' => (int) $fact->id,
                'party' => $fact->fact_key,
                'label' => self::PARTIES[$fact->fact_key][0],
                'label_ar' => self::PARTIES[$fact->fact_key][1],
                'name' => $named ? ($fact->value['name'] ?? $fact->value['bank_name'] ?? null) : LegalFactKey::MASK,
                'withheld' => ! $named,
                // An unconfirmed name is on the file and nothing more.
                'verified' => $fact->provenance === LegalFactKey::VERIFIED,
                'verified_by' => $fact->verifiedBy?->name,
                'verified_at' => $fact->verified_at?->toIso8601String(),
                'since' => $fact->effective_from?->toDateString(),
                'listed' => $named ? $listed->markOf((int) $entity->id, $fact->value['name'] ?? $fact->value['bank_name'] ?? null) : null,
            ])->values()->all();
    }

    /** @return list<array<string, mixed>> The papers that prove who stands behind the entity. */
    public function partyDocuments(LegalEntity $entity, User $reader): array
    {
        $shown = EvidenceDisclosure::visibleTo($reader);

        return LegalDocument::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('classification', [DocumentCategory::SHAREHOLDER_DOCUMENT, DocumentCategory::BANK_DOCUMENT, DocumentCategory::INCORPORATION_DOCUMENT])
            ->where('state', LegalDocument::ACTIVE)
            ->with('attachment')
            ->orderBy('id')
            ->limit(100)
            ->get()
            ->map(static fn (LegalDocument $document): array => ['category' => $document->classification, ...(array) $shown->document($document)])
            ->all();
    }

    /** @return array<string, mixed> How many matters are open and what comes next, naming nobody. */
    public function cases(LegalEntity $entity): array
    {
        $today = (new EntityClock)->today($entity)->toDateString();
        $open = LegalCase::query()->where('legal_entity_id', $entity->id)->authoritative()->stillOpen()->get(['id', 'hearing_on', 'action_deadline']);

        return [
            'open' => $open->count(),
            'next_hearing_on' => $open->pluck('hearing_on')->filter(static fn ($date): bool => $date !== null && $date->toDateString() >= $today)->min()?->toDateString(),
            'next_deadline' => $open->pluck('action_deadline')->filter()->min()?->toDateString(),
        ];
    }
}
