<?php

declare(strict_types=1);

namespace App\Domain\Legal\Status;

use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\LegalRisk;
use Illuminate\Database\Eloquent\Builder;

/**
 * What has gone wrong, for certain, ahead of any figure about how well things are going.
 *
 * Every roll-up carries this first and always, empty or not. A score of ninety-eight is a true
 * statement about ninety-eight obligations and says nothing about the two it leaves out, so the two
 * travel with it and no caller can ask for one without the other.
 *
 * Ids, dates and what the duty is called. A risk's own words name people and are read where that is
 * permitted.
 */
final class ConfirmedCritical
{
    public const LIMIT = 50;

    /**
     * @param  list<int>|null  $legalEntityIds  narrowed to these; the reader's own scope applies either way
     * @return array{count: int, listed: int, items: list<array<string, mixed>>, what_it_is: array{en: string, ar: string}}
     */
    public function findings(?array $legalEntityIds = null): array
    {
        $breaches = self::breaches($legalEntityIds);
        $risks = self::risks($legalEntityIds);

        $items = [
            ...$breaches->clone()
                ->with(['rule:id,key,title,title_ar', 'legalEntity:id,name,name_ar,short_name', 'jurisdiction:id,code,name,name_ar'])
                ->orderBy('status_since')
                ->orderBy('id')
                ->limit(self::LIMIT)
                ->get()
                ->map(static fn (LegalObligation $row): array => [
                    'kind' => 'obligation',
                    'id' => (int) $row->id,
                    'legal_entity' => self::named($row->legalEntity),
                    'jurisdiction' => $row->jurisdiction?->code,
                    'place' => self::placed($row->jurisdiction),
                    'title' => $row->called(),
                    'period_key' => (string) $row->period_key,
                    'due_on' => $row->due_on?->toDateString(),
                    'since' => $row->status_since?->toIso8601String(),
                    // One that was written down by hand may give no reason.
                    'because' => $row->saysWhy() === '' ? null : StatusJudgement::explain($row->saysWhy()),
                    'rule_version_id' => $row->determined_rule_version_id === null ? null : (int) $row->determined_rule_version_id,
                ])
                ->all(),
            ...$risks->clone()
                ->with(['legalEntity:id,name,name_ar,short_name', 'jurisdiction:id,code,name,name_ar'])
                ->orderBy('id')
                ->limit(self::LIMIT)
                ->get()
                ->map(static fn (LegalRisk $risk): array => [
                    'kind' => 'risk',
                    'id' => (int) $risk->id,
                    'legal_entity' => self::named($risk->legalEntity),
                    'jurisdiction' => $risk->jurisdiction?->code,
                    'place' => self::placed($risk->jurisdiction),
                    'title' => null,
                    'determination' => (string) $risk->determination,
                    'since' => $risk->created_at?->toIso8601String(),
                    'rule_version_id' => $risk->legal_rule_version_id === null ? null : (int) $risk->legal_rule_version_id,
                ])
                ->all(),
        ];

        $items = array_slice($items, 0, self::LIMIT);

        return [
            'count' => array_sum($this->perEntity($legalEntityIds)),
            'listed' => count($items),
            'items' => $items,
            'what_it_is' => [
                'en' => 'Duties that accepted evidence or an approved judgement says were not met, and open critical risks a person or an authority has confirmed.',
                'ar' => 'التزامات يُظهر دليل مقبول أو تقدير معتمد عدم الوفاء بها، ومخاطر حرجة قائمة أكّدها شخص أو جهة رسمية.',
            ],
        ];
    }

    /**
     * How many of them each entity has. One with none is not in it.
     *
     * @param  list<int>|null  $legalEntityIds
     * @return array<int, int>
     */
    public function perEntity(?array $legalEntityIds = null): array
    {
        $found = [];

        foreach ([self::breaches($legalEntityIds), self::risks($legalEntityIds)] as $kind) {
            foreach ($kind->toBase()->selectRaw('legal_entity_id, count(*) as found')->groupBy('legal_entity_id')->pluck('found', 'legal_entity_id') as $id => $count) {
                $found[(int) $id] = ($found[(int) $id] ?? 0) + (int) $count;
            }
        }

        return $found;
    }

    /**
     * @param  list<int>|null  $legalEntityIds
     * @return Builder<LegalObligation>
     */
    private static function breaches(?array $legalEntityIds): Builder
    {
        return LegalObligation::query()
            ->where('compliance_status', LegalObligation::NON_COMPLIANT)
            ->when($legalEntityIds !== null, fn ($q) => $q->whereIn('legal_entity_id', $legalEntityIds));
    }

    /**
     * @param  list<int>|null  $legalEntityIds
     * @return Builder<LegalRisk>
     */
    private static function risks(?array $legalEntityIds): Builder
    {
        return LegalRisk::query()
            ->authoritative()
            ->stillOpen()
            ->where('severity', RiskVocabulary::CRITICAL)
            ->whereIn('determination', RiskVocabulary::SETTLED)
            // A risk about an obligation already listed as breached is the same finding again.
            ->where(fn ($q) => $q->whereNull('legal_obligation_id')
                ->orWhereNotIn('legal_obligation_id', self::breaches($legalEntityIds)->select('id')))
            ->when($legalEntityIds !== null, fn ($q) => $q->whereIn('legal_entity_id', $legalEntityIds));
    }

    /** @return array{name: string, name_ar: string}|null */
    private static function placed(?Jurisdiction $place): ?array
    {
        return $place === null ? null : ['name' => $place->displayName('en'), 'name_ar' => $place->displayName('ar')];
    }

    /** @return array{id: int, name: string, name_ar: string}|null */
    private static function named(?LegalEntity $entity): ?array
    {
        return $entity === null ? null : [
            'id' => (int) $entity->id,
            'name' => $entity->displayName('en'),
            'name_ar' => $entity->displayName('ar'),
        ];
    }
}
