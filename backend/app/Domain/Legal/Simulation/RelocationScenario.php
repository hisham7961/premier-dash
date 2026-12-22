<?php

declare(strict_types=1);

namespace App\Domain\Legal\Simulation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Derived\ThresholdPosition;
use App\Domain\Legal\EntityBooks;
use App\Models\LegalEntity;

/**
 * Moving sales from one company to another, seen from both.
 *
 * One company falls away from a limit and the other climbs towards it, and only one of those is what
 * people plan for. So each side is put to its own jurisdiction's rules before and after, and the
 * documents that dealings inside a group call for are always answered: by a rule, or by saying that
 * no rule here does.
 *
 * Each company is reached through the reader's own scope. A shared scenario opened by somebody who
 * may see one of the two shows that one, and says the other is out of their reach.
 *
 * How much would move, and what each side's sales would be after it, is worked out by the what-if
 * engine and handed in. This class asks the law about figures; it does not make them.
 */
final class RelocationScenario implements ScenarioBlocks
{
    /** Subjects a move of sales changes. */
    private const TOUCHED = ['value_added_tax', 'corporate_tax', 'withholding_tax', 'customs_and_trade', 'licensing', 'sector_specific', 'accounting_and_audit', 'governance_and_filings'];

    public function __construct(private readonly ScenarioDuties $duties = new ScenarioDuties) {}

    public function blocks(ScenarioRun $run): array
    {
        $answer = ['legal_impact' => [], 'ruled_out' => [], 'risks' => [], 'legs' => [], 'comparisons' => []];

        foreach (['from' => 'from_legal_entity_id', 'to' => 'to_legal_entity_id'] as $side => $field) {
            $entity = LegalEntity::query()->find((int) $run->definition->integer($field));

            if (! $entity instanceof LegalEntity || $entity->jurisdiction_id === null) {
                $answer['legs'][] = $this->outOfReach($side, $entity);

                continue;
            }

            $answer['legs'][] = [
                'side' => $side,
                'legal_entity_id' => (int) $entity->id,
                'name' => (string) $entity->name,
                'name_ar' => (string) ($entity->name_ar ?? $entity->name),
                'jurisdiction_id' => (int) $entity->jurisdiction_id,
                'reachable' => true,
                'note' => null,
                'note_ar' => null,
            ];

            $this->leg($run, $entity, $side, $answer);
        }

        return [
            ...$answer,
            'tax' => EstablishmentScenario::noBase(
                'Moving sales inside a group is not itself taxed. How the profit on them would be taxed on each side depends on the price between the two companies, which this scenario does not state.',
                'نقل المبيعات داخل المجموعة ليس خاضعاً للضريبة بذاته. أما كيف يُضرَّب ربحها عند كل طرف فيتوقّف على السعر بين الشركتين، وهو غير مذكور في هذا السيناريو.',
            ),
        ];
    }

    /** @param  array<string, mixed>  $answer */
    private function leg(ScenarioRun $run, LegalEntity $entity, string $side, array &$answer): void
    {
        $place = (int) $entity->jurisdiction_id;
        $currency = EntityBooks::currencyFor($entity, EntityBooks::verifiedCompanies($entity));
        $restated = static fn (string $figure, string $window): ?array => $run->restated === null
            ? null
            : ($run->restated)($entity, $figure, $window);

        $over = static function (RuleReading $reading, string $when) use ($restated): ?Metric {
            [$figure] = ThresholdPosition::figureMeasured($reading->version, $reading->outcome());

            return $figure === null ? null : ($restated($figure, (string) ($reading->outcome()['measured_over'] ?? ''))[$when] ?? null);
        };

        $today = $this->duties->at(
            $run,
            $place,
            new Supposition,
            $entity,
            'before',
            static fn (RuleReading $r): ?Metric => $over($r, 'before'),
            $currency,
            self::TOUCHED,
            asks: false,
        );

        $supposed = new Supposition(
            named: [SuppositionName::HAS_RELATED_PARTY_DEALINGS => true],
            figureOver: static function (string $figure, string $window) use ($restated): ?array {
                $after = ($restated($figure, $window)['after'] ?? null)?->money();

                return $after === null ? null : Supposition::money($after->toDecimalString(), $after->currency);
            },
        );

        $then = $this->duties->at(
            $run,
            $place,
            $supposed,
            $entity,
            $side,
            static fn (RuleReading $r): ?Metric => $over($r, 'after'),
            $currency,
            self::TOUCHED,
        );

        $answer['legal_impact'] = [...$answer['legal_impact'], ...$then['entries'], ...$this->insideTheGroup($run, $place, $side, $then['asked'])];
        $answer['ruled_out'] = [...$answer['ruled_out'], ...$then['ruled_out']];
        $answer['risks'] = [...$answer['risks'], ...$this->duties->risks($run, $place, $supposed, $then['entries'], $side)];
        $answer['comparisons'][] = [
            'side' => $side,
            'title' => (string) $entity->name,
            'title_ar' => (string) ($entity->name_ar ?? $entity->name),
            ...ScenarioComparison::between(
                ScenarioComparison::CHANGE,
                ['key' => 'before', 'en' => 'Today', 'ar' => 'اليوم'],
                ['key' => 'after', 'en' => 'After the move', 'ar' => 'بعد النقل'],
                $today['asked'],
                $then['asked'],
            ),
        ];
    }

    /**
     * The documents and returns dealings between the two companies would call for.
     *
     * @param  list<array<string, mixed>>  $asked
     * @return list<array<string, mixed>>
     */
    private function insideTheGroup(ScenarioRun $run, int $place, string $side, array $asked): array
    {
        foreach ($asked as $entry) {
            if ($entry['category'] === ScenarioEntries::INTERCOMPANY) {
                return [];
            }
        }

        return [ScenarioEntries::unknown(
            $place,
            ScenarioEntries::INTERCOMPANY,
            'No approved rule here says what two companies of one group must document when one sells '
                .'through the other on '.$run->asOf().'. Whether a report or a file is due is unknown.',
            'لا توجد هنا قاعدة معتمدة تقول ما الذي توثّقه شركتان من مجموعة واحدة حين تبيع إحداهما عبر '
                .'الأخرى في '.$run->asOf().'. وهل يلزم تقرير أو ملف أمرٌ غير معروف.',
            ScenarioEntries::INTERCOMPANY,
            $side,
        )];
    }

    /** @return array<string, mixed> */
    private function outOfReach(string $side, ?LegalEntity $entity): array
    {
        return [
            'side' => $side,
            'legal_entity_id' => $entity === null ? null : (int) $entity->id,
            'name' => $entity === null ? null : (string) $entity->name,
            'name_ar' => $entity === null ? null : (string) ($entity->name_ar ?? $entity->name),
            'jurisdiction_id' => null,
            'reachable' => false,
            'note' => $entity === null
                ? 'This company is not among the ones you are viewing, so its side is not shown. Choose both companies to see the whole move.'
                : 'This company names no jurisdiction, so no rule can be read for it.',
            'note_ar' => $entity === null
                ? 'هذه الشركة ليست ضمن ما تعرضه الآن، فلا يظهر جانبها. اختر الشركتين معاً لترى النقل كاملاً.'
                : 'لا تحدّد هذه الشركة ولاية قضائية، فلا يمكن قراءة قاعدة لها.',
        ];
    }
}
