<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\LegalRegistrationKind;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalEntityRegistration;
use App\Models\LegalGovernanceAct;

/**
 * What is on record about an entity for the year a report covers.
 *
 * Read as of the last day of the year, so a director who left since is still named and one appointed
 * since is not. A fact nobody has confirmed is given and marked, never passed off as confirmed. The
 * numbers of identity documents are not among them.
 */
final class GovernanceFacts
{
    /** What each kind of fact is called, and the parts of it a report prints. */
    private const FACTS = [
        LegalFactKey::DIRECTOR => ['Director', 'عضو مجلس إدارة', ['role']],
        LegalFactKey::SHAREHOLDER => ['Shareholder', 'مساهم', ['percentage', 'share_class', 'country']],
        LegalFactKey::ULTIMATE_BENEFICIAL_OWNER => ['Beneficial owner', 'مالك مستفيد', ['percentage']],
        LegalFactKey::SHARE_CAPITAL => ['Share capital', 'رأس المال', ['paid_up_amount', 'shares', 'class']],
        LegalFactKey::FISCAL_PERIOD => ['Financial year begins', 'بداية السنة المالية', []],
        LegalFactKey::TAX_CLASSIFICATION => ['Tax classification', 'التصنيف الضريبي', ['authority']],
        LegalFactKey::LICENCE => ['Licence', 'رخصة', ['number', 'expires_on']],
    ];

    private const PARTS = [
        'role' => ['role', 'الصفة'],
        'percentage' => ['share %', 'الحصة %'],
        'share_class' => ['class', 'الفئة'],
        'class' => ['class', 'الفئة'],
        'country' => ['country', 'الدولة'],
        'paid_up_amount' => ['paid up', 'المدفوع'],
        'shares' => ['shares', 'عدد الأسهم'],
        'authority' => ['authority', 'الجهة'],
        'number' => ['number', 'الرقم'],
        'expires_on' => ['expires', 'تنتهي في'],
    ];

    /**
     * @param  bool  $withTaxNumbers  whether the entity's tax number and its registrations with tax authorities are among them
     * @return array{identity: list<array<string, ?string>>, facts: list<array<string, ?string>>, registrations: list<array<string, ?string>>, acts: list<array<string, ?string>>}
     */
    public function of(LegalEntity $entity, string $from, string $to, bool $withTaxNumbers): array
    {
        return [
            'identity' => self::identity($entity, $withTaxNumbers),
            'facts' => $this->facts($entity, $to),
            'registrations' => $this->registrations($entity, $to, $withTaxNumbers),
            'acts' => $this->acts($entity, $from, $to),
        ];
    }

    /** @return list<array<string, ?string>> */
    private static function identity(LegalEntity $entity, bool $withTaxNumbers): array
    {
        $rows = [];

        foreach ([
            ['Name', 'الاسم', $entity->name, $entity->name_ar ?? $entity->name],
            ['Legal form', 'الشكل القانوني', $entity->entity_form, null],
            ['Country', 'الدولة', $entity->country_code, null],
            ['Registration number', 'رقم القيد', $entity->registration_number, null],
            ...($withTaxNumbers ? [['Tax number', 'الرقم الضريبي', $entity->tax_identification_number, null]] : []),
            ['Formed on', 'تاريخ التأسيس', $entity->formation_date === null ? null : substr((string) $entity->formation_date, 0, 10), null],
            ['Books kept in', 'عملة الدفاتر', $entity->functional_currency, null],
        ] as [$label, $labelAr, $value, $valueAr]) {
            $rows[] = [
                'label' => $label,
                'label_ar' => $labelAr,
                // A gap in the record is said, so it cannot be read as a line that does not apply.
                'value' => $value === null || $value === '' ? 'Not on record' : (string) $value,
                'value_ar' => $value === null || $value === '' ? 'غير مسجَّل' : (string) ($valueAr ?? $value),
            ];
        }

        return $rows;
    }

    /** @return list<array<string, ?string>> */
    private function facts(LegalEntity $entity, string $on): array
    {
        $order = array_keys(self::FACTS);

        return LegalEntityFact::query()
            ->where('legal_entity_id', '=', $entity->id)
            ->whereIn('fact_key', $order)
            ->authoritative()
            ->standingOn($on)
            ->orderBy('effective_from')
            ->orderBy('id')
            ->get()
            ->sortBy(static fn (LegalEntityFact $fact): int => (int) array_search($fact->fact_key, $order, true))
            ->map(static function (LegalEntityFact $fact): array {
                [$label, $labelAr, $parts] = self::FACTS[$fact->fact_key];
                $value = (array) $fact->value;
                $detail = array_filter(array_map(
                    static fn (string $part): ?array => ($value[$part] ?? null) === null || $value[$part] === ''
                        ? null
                        : [self::PARTS[$part][0].': '.$value[$part], self::PARTS[$part][1].': '.$value[$part]],
                    $parts,
                ));

                return [
                    'label' => $label,
                    'label_ar' => $labelAr,
                    'value' => self::said((string) $fact->fact_key, $value),
                    'detail' => implode('; ', array_column($detail, 0)),
                    'detail_ar' => implode('؛ ', array_column($detail, 1)),
                    'since' => $fact->effective_from?->toDateString(),
                    'until' => $fact->effective_to?->toDateString(),
                    'confirmed_on' => $fact->provenance === LegalFactKey::VERIFIED ? $fact->verified_at?->toDateString() : null,
                ];
            })
            ->values()
            ->all();
    }

    /** @param array<string, mixed> $value */
    private static function said(string $key, array $value): string
    {
        return match ($key) {
            LegalFactKey::SHARE_CAPITAL => trim(($value['amount'] ?? '').' '.($value['currency'] ?? '')),
            LegalFactKey::FISCAL_PERIOD => sprintf('%02d-%02d', (int) ($value['start_month'] ?? 0), (int) ($value['start_day'] ?? 0)),
            LegalFactKey::TAX_CLASSIFICATION => (string) ($value['classification'] ?? ''),
            LegalFactKey::LICENCE => (string) ($value['label'] ?? ''),
            default => (string) ($value['name'] ?? ''),
        };
    }

    /** @return list<array<string, ?string>> */
    private function registrations(LegalEntity $entity, string $on, bool $withTaxNumbers): array
    {
        return LegalEntityRegistration::query()
            ->where('legal_entity_id', '=', $entity->id)
            ->inForceOn($on)
            ->when(! $withTaxNumbers, static fn ($rows) => $rows->whereNotIn('kind', LegalRegistrationKind::TAXES))
            ->with('authority')
            ->orderBy('kind')
            ->orderBy('id')
            ->get()
            ->map(static fn (LegalEntityRegistration $row): array => [
                'kind' => (string) $row->kind,
                'authority' => $row->authority?->name,
                'authority_ar' => $row->authority?->name_ar ?? $row->authority?->name,
                'number' => $row->number,
                'status' => (string) $row->status,
                'since' => ($row->effective_from ?? $row->registered_on)?->toDateString(),
            ])
            ->all();
    }

    /**
     * What was decided in the year and stands. A draft is a sentence somebody typed and is left out.
     *
     * @return list<array<string, ?string>>
     */
    private function acts(LegalEntity $entity, string $from, string $to): array
    {
        return LegalGovernanceAct::query()
            ->where('legal_entity_id', '=', $entity->id)
            ->standing()
            ->whereDate('decided_on', '>=', $from)
            ->whereDate('decided_on', '<=', $to)
            ->orderBy('decided_on')
            ->orderBy('id')
            ->get()
            ->map(static fn (LegalGovernanceAct $act): array => [
                'decided_on' => $act->decided_on?->toDateString(),
                'title' => (string) $act->title,
                'title_ar' => (string) ($act->title_ar ?? $act->title),
                'minute_reference' => $act->minute_reference,
            ])
            ->all();
    }
}
