<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Business\Profiles\ActivityDetector;
use App\Domain\Business\Profiles\ActivityRegistry;
use App\Domain\Business\Profiles\BusinessProfile;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Industries\BusinessScope;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\LegalRegistrationKind;
use App\Domain\Legal\RecordPage;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Ports\KnowsTheRegister;
use App\Domain\Strategy\Ports\ProofOfARight;
use App\Domain\Strategy\Profile\Facts\CountryCodes;
use App\Domain\Strategy\Profile\Facts\FactDraft;
use App\Domain\Strategy\Profile\Facts\Origin;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\Company;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityEstablishment;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use App\Models\Scopes\AdviserScope;
use App\Models\Scopes\PrivilegeScope;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * What the compliance center and the business profile have on record about who a company is.
 *
 * Read and never written. A paper is offered as proof only to whoever may open it, and one of another
 * company is not there.
 */
final readonly class RegisterForTheProfile implements KnowsTheRegister
{
    /** Enough to choose from. The papers of a company are looked through in the compliance center. */
    private const MOST_PROOFS = 200;

    public function __construct(private EntityClock $clock) {}

    public function facts(LegalEntity $company, string $today): array
    {
        $said = [...$this->names($company, $today), ...$this->activitiesOfItsBooks($company, $today)];

        if ($this->mayRead($company, Permissions::LEGAL_VIEW)) {
            $said = [...$said, ...$this->activitiesOnRecord($company, $today), ...$this->marketsOnRecord($company, $today), ...$this->places($company, $today)];
        }

        return $said;
    }

    public function proofs(LegalEntity $company, User $reader): array
    {
        $proofs = [];

        if ($reader->hasPermission(Permissions::LEGAL_VIEW)) {
            $today = $this->clock->today($company)->toDateString();
            $papers = LegalDocument::query()->stillReachedWith(CompanyAuthority::companiesBehind((int) $company->id))->where('legal_entity_id', $company->id)->where('state', LegalDocument::ACTIVE)
                ->where(static fn ($some) => $some->whereNull('expires_on')->orWhere('expires_on', '>=', $today))->orderByDesc('id')->limit(self::MOST_PROOFS)->get();
            $proofs = $papers->map(self::paper(...))->values()->all();
        }

        if ($reader->hasPermission(Permissions::TAX_VIEW_REGISTRATIONS)) {
            $proofs = [...$proofs, ...LegalEntityRegistration::query()->where('legal_entity_id', $company->id)->active()->inForceOn($this->clock->today($company))
                ->orderByDesc('id')->limit(self::MOST_PROOFS)->get()->map(self::registration(...))->all()];
        }

        return $proofs;
    }

    public function proof(LegalEntity $company, string $type, int $id, User $reader): ?ProofOfARight
    {
        foreach ($this->proofs($company, $reader) as $proof) {
            if ($proof->type === $type && $proof->id === $id) {
                return $proof;
            }
        }

        return null;
    }

    public function holding(LegalEntity $company, array $named, string $day): array
    {
        $ids = static fn (string $type): array => array_column(array_filter($named, static fn (array $one): bool => $one[0] === $type), 1);
        $holding = [];

        // Whether a paper holds does not hang on who may open it.
        foreach ($named === [] ? [] : LegalDocument::query()->withoutGlobalScopes([PrivilegeScope::class, AdviserScope::class])->where('legal_entity_id', $company->id)->whereKey($ids(ProofOfARight::DOCUMENT))
            ->where('state', LegalDocument::ACTIVE)->where(static fn ($some) => $some->whereNull('expires_on')->orWhere('expires_on', '>=', $day))->get(['id', 'expires_on']) as $one) {
            $holding[ProofOfARight::DOCUMENT.'/'.$one->id] = $one->expires_on?->toDateString();
        }

        foreach ($named === [] ? [] : LegalEntityRegistration::query()->withoutGlobalScopes([AdviserScope::class])->where('legal_entity_id', $company->id)->whereKey($ids(ProofOfARight::REGISTRATION))
            ->active()->inForceOn($day)->get(['id', 'effective_to']) as $one) {
            $holding[ProofOfARight::REGISTRATION.'/'.$one->id] = $one->effective_to?->toDateString();
        }

        return $holding;
    }

    /** @return list<FactDraft> */
    private function names(LegalEntity $company, string $today): array
    {
        // Of a company that is planned, the record is what somebody intends.
        $standing = $company->isPlanned() ? Standing::OWNER_STATED : Standing::VERIFIED_INTERNAL;
        $country = strtoupper((string) ($company->jurisdiction?->country_code ?? ''));
        $said = array_filter([
            'legal_name' => array_filter(['name' => $company->name, 'name_ar' => $company->name_ar]),
            'country' => CountryCodes::known($country) ? $country : null,
            'form' => $company->entity_form,
            'currency' => EntityBooks::currencyFor($company, EntityBooks::verifiedCompanies($company)),
        ]);

        return array_map(fn (string $key, string|array $value): FactDraft => new FactDraft(
            Section::IDENTITY, $key, $value, Origin::REGISTER, 'entity:'.$key, $today, [$this->rests($company, 'legal_entity', (int) $company->id, $standing)],
            Said::of('strategy_know.found.register'), standing: $standing,
        ), array_keys($said), $said);
    }

    /**
     * What the business profile says of the companies in Odoo, or what their records point at where nobody
     * has said it.
     *
     * @return list<FactDraft>
     */
    private function activitiesOfItsBooks(LegalEntity $company, string $today): array
    {
        $said = [];
        $ids = EntityBooks::verifiedCompanies($company);

        foreach (BusinessProfile::forCompanies($ids)->enabled() as $activity) {
            $said[$activity->key] = $this->activity($company, $activity->key, Origin::REGISTER, 'business-profile', Said::of('strategy_know.found.business_profile'), $today);
        }

        foreach ($said === [] ? Company::query()->withoutGlobalScopes()->whereKey($ids)->get() : [] as $books) {
            $points = ActivityDetector::suggest($books);

            foreach ($points['suggested'] as $key) {
                $said[$key] ??= $this->activity($company, $key, Origin::DERIVED, 'what-its-records-point-at',
                    Said::of('strategy_know.found.records_point_at', ['why' => ['en' => $points['reason'], 'ar' => $points['reason_ar']]]), $today);
            }
        }

        return array_values($said);
    }

    private function activity(LegalEntity $company, string $key, string $origin, string $basis, Said $how, string $today): FactDraft
    {
        $known = ActivityRegistry::get($key);

        return new FactDraft(
            Section::ACTIVITIES, 'activity:'.$key, ['code' => $key, 'name' => $known?->label ?? $key, 'name_ar' => $known?->labelAr ?? $key], $origin, $basis, $today,
            [$origin === Origin::DERIVED
                ? new EvidenceDraft(EvidenceKind::ESTIMATE, ['method' => $basis, 'inputs' => ['activity' => $key]], Standing::INFERRED, said: $how)
                : $this->rests($company, 'business_profile', (int) $company->id, Standing::VERIFIED_INTERNAL)],
            $how,
        );
    }

    /** @return list<FactDraft> */
    private function activitiesOnRecord(LegalEntity $company, string $today): array
    {
        $said = [];

        foreach (BusinessScope::activities($company, CarbonImmutable::parse($today)) as $row) {
            if ($row['standing'] === BusinessScope::NOT_CONFIRMED) {
                continue;
            }

            $known = $row['code'] === null ? null : ActivityRegistry::get($row['code']);
            $name = $known?->label ?? $row['label'];
            $record = $row['actual'][0] ?? $row['licensed'][0];

            if ($name !== '') {
                $said[] = new FactDraft(
                    Section::ACTIVITIES, 'activity:'.($row['code'] ?? 'record-'.$record->id),
                    array_filter(['code' => $row['code'], 'name' => $name, 'name_ar' => $known?->labelAr]), Origin::REGISTER, 'legal-activity', $today,
                    [$this->rests($company, 'legal_entity_fact', (int) $record->id, Standing::VERIFIED_INTERNAL)], Said::of('strategy_know.found.legal_record'), needs: [Permissions::LEGAL_VIEW],
                );
            }
        }

        return $said;
    }

    /** @return list<FactDraft> */
    private function marketsOnRecord(LegalEntity $company, string $today): array
    {
        return BusinessScope::markets($company, CarbonImmutable::parse($today))
            ->filter(static fn (LegalEntityFact $one): bool => $one->fact_key !== LegalFactKey::SUPPLIER_COUNTRY && $one->verified_at !== null)
            ->map(static fn (LegalEntityFact $one): array => [$one, strtoupper((string) ($one->value['country'] ?? $one->value['jurisdiction_code'] ?? ''))])
            ->filter(static fn (array $one): bool => CountryCodes::known($one[1]))->unique(static fn (array $one): string => $one[1])
            ->map(fn (array $one): FactDraft => new FactDraft(
                Section::MARKETS, 'market:'.$one[1], ['country' => $one[1], 'state' => 'present', ...CountryCodes::names($one[1])], Origin::REGISTER, 'legal-market', $today,
                [$this->rests($company, 'legal_entity_fact', (int) $one[0]->id, Standing::VERIFIED_INTERNAL, $one[1])], Said::of('strategy_know.found.legal_record'), needs: [Permissions::LEGAL_VIEW],
            ))->values()->all();
    }

    /** @return list<FactDraft> */
    private function places(LegalEntity $company, string $today): array
    {
        $open = LegalEntityEstablishment::query()->where('legal_entity_id', $company->id)->openOn($today)->orderBy('id')->limit(50)->get();

        return $open->isEmpty() ? [] : [new FactDraft(
            Section::OPERATIONS, 'operation:places',
            ['kind' => 'places', 'items' => $open->map(static fn (LegalEntityEstablishment $one): array => array_filter([
                'id' => (int) $one->id, 'name' => $one->name, 'name_ar' => $one->name_ar, 'country' => $one->country_code,
            ]))->all()],
            Origin::REGISTER, 'establishments', $today,
            $open->map(fn (LegalEntityEstablishment $one): EvidenceDraft => $this->rests($company, 'legal_entity_establishment', (int) $one->id, Standing::VERIFIED_INTERNAL, $one->country_code))->all(),
            Said::of('strategy_know.found.legal_record'), needs: [Permissions::LEGAL_VIEW],
        )];
    }

    private function rests(LegalEntity $company, string $type, int $id, string $standing, ?string $place = null): EvidenceDraft
    {
        $isOfTheLaw = in_array($type, ['legal_entity_fact', 'legal_entity_establishment'], true);

        return new EvidenceDraft(
            EvidenceKind::LEGAL_REFERENCE, ['type' => $type, 'id' => $id, 'version' => 1, 'link' => $isOfTheLaw || $type === 'legal_entity' ? RecordPage::about($company) : null], $standing,
            said: Said::of('strategy_know.rests_on.'.$type), place: $place, needs: $isOfTheLaw ? [Permissions::LEGAL_VIEW] : [],
        );
    }

    private function mayRead(LegalEntity $company, string $permission): bool
    {
        $reader = WhoAsks::now();

        return $reader === null ? app(AuthorityCeiling::class)->allows($permission) : CompanyAuthority::holdsForEntity($reader, $permission, (int) $company->id);
    }

    private static function paper(LegalDocument $one): ProofOfARight
    {
        return new ProofOfARight(
            ProofOfARight::DOCUMENT, (int) $one->id, (int) $one->version, ['en' => (string) $one->title, 'ar' => (string) ($one->title_ar ?? $one->title)],
            $one->issued_on?->toDateString(), $one->expires_on?->toDateString(), RecordPage::about($one), [Permissions::LEGAL_VIEW],
        );
    }

    private static function registration(LegalEntityRegistration $one): ProofOfARight
    {
        $kind = static fn (string $in): string => LegalRegistrationKind::isKnown((string) $one->kind) ? (string) __('legal_entities.registration_kinds.'.$one->kind, [], $in) : (string) $one->kind;

        return new ProofOfARight(
            ProofOfARight::REGISTRATION, (int) $one->id, 1, ['en' => trim($kind('en').' '.$one->number), 'ar' => trim($kind('ar').' '.$one->number)],
            ($one->registered_on ?? $one->effective_from)?->toDateString(), $one->effective_to?->toDateString(), RecordPage::about($one), [Permissions::TAX_VIEW_REGISTRATIONS],
        );
    }
}
