<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Domain\Legal\Documents\Correspondence\ReplyComposer;
use App\Domain\Legal\Documents\Correspondence\ReplyDrafts;
use App\Domain\Legal\Documents\Correspondence\StatementSupport;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Models\LegalCorrespondence;
use App\Models\LegalObligation;
use App\Models\ProductAdverseEvent;
use App\Models\ProductRecall;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * A draft for the authority about a report of harm or a recall.
 *
 * It is a letter like every other one: written version by version, approved as it stands, handed in by
 * a person and recorded with the proof of that. Its first version says which product, where, when and
 * how serious, as everybody who may open the case reads it. What happened, why and what is being done
 * are left open, because whoever writes them says it for the business and without telling of anybody.
 *
 * Whom it goes to comes from the approved rule behind a duty. Where no rule names an authority the
 * letter names none, and somebody has to say who it is for.
 */
final readonly class ProductCaseLetters
{
    private const VERSION = 'case-1';

    private const TAKEN_BACK = [
        ProductSafetyVocabulary::RECALL => ['en' => 'take it back from the market', 'ar' => 'لاسترداده من السوق'],
        ProductSafetyVocabulary::FIELD_ACTION => ['en' => 'put it right where it is', 'ar' => 'لتصحيحه في مكانه'],
    ];

    public function __construct(private ReplyDrafts $drafts, private ProductCaseDuties $duties) {}

    /**
     * Open a letter about a case, or come back to the one for that place that was not sent yet.
     *
     * @param  int|null  $dutyId  the duty it is written for, which says where and to whom
     * @return array{0: LegalCorrespondence|null, 1: list<string>}
     */
    public function prepare(ProductAdverseEvent|ProductRecall $case, ?int $dutyId, User $by): array
    {
        return DB::transaction(function () use ($case, $dutyId, $by): array {
            // Held, so that two people pressing the button make one letter between them.
            $case = ProductCaseInTheOpen::read($case::query()->whereKey($case->getKey())->lockForUpdate()->firstOrFail());
            $begun = $this->duties->begunBy($case)->where('applicability', '!=', 'no');
            $duty = $dutyId === null ? null : $begun->firstWhere('id', $dutyId);

            if ($dutyId !== null && ! $duty instanceof LegalObligation) {
                return [null, ['unknown:duty']];
            }

            $place = $duty?->jurisdiction_id ?? self::onlyPlaceOf($case);

            $open = LegalCorrespondence::query()->about($case)
                ->where('direction', CorrespondenceVocabulary::OUTGOING)
                ->whereNull('replies_to_id')
                ->whereIn('state', CorrespondenceVocabulary::NOT_SENT)
                ->where(static fn ($query) => $place === null ? $query->whereNull('jurisdiction_id') : $query->where('jurisdiction_id', $place))
                ->orderByDesc('id')->first();

            if ($open instanceof LegalCorrespondence) {
                return [$open, []];
            }

            $authority = $duty === null ? null : ProductCaseDuties::authorityOf($duty);
            [$subject, $subjectAr] = self::subject($case);

            return $this->drafts->begin([
                'legal_entity_id' => (int) $case->legal_entity_id,
                'company_id' => (int) $case->company_id,
                'jurisdiction_id' => $place,
                'authority_id' => $authority?->id,
                'classification' => CorrespondenceVocabulary::OTHER,
                'subject' => mb_substr($subject, 0, 255),
                'subject_ar' => mb_substr($subjectAr, 0, 255),
                $case instanceof ProductRecall ? 'product_recall_id' : 'product_adverse_event_id' => (int) $case->id,
            ], [
                ReplyComposer::greeting($authority),
                ...($case instanceof ProductRecall ? self::ofARecall($case) : self::ofAReport($case)),
                ...self::underWhichRule($duty?->appliesTo() === true ? $duty : null),
                ReplyComposer::closing($case->legalEntity),
            ], self::VERSION, $by);
        });
    }

    /** @return array{0: string, 1: string} */
    private static function subject(ProductAdverseEvent|ProductRecall $case): array
    {
        [$en, $ar] = match (true) {
            $case instanceof ProductAdverseEvent => ['Report of harm', 'بلاغ ضرر'],
            $case->kind === ProductSafetyVocabulary::RECALL => ['Recall', 'استرداد منتج'],
            default => ['Correction of a product', 'تصحيح منتج'],
        };

        return [$en.' '.$case->reference.': '.$case->product?->name, $ar.' '.$case->reference.': '.$case->product?->name];
    }

    /** @return list<array<string, mixed>> */
    private static function ofAReport(ProductAdverseEvent $report): array
    {
        [$product, $productAr] = self::product($report);
        $reported = CarbonImmutable::parse($report->reported_on);
        $occurred = $report->occurred_on === null ? null : CarbonImmutable::parse($report->occurred_on);
        $market = $report->jurisdiction;
        $isWeighed = $report->severity !== ProductSafetyVocabulary::NOT_KNOWN;
        $word = static fn (string $group, string $code, string $language): string => (string) __('legal_products.'.$group.'.'.$code, [], $language);

        return [
            self::statement(
                "We write about the product {$product}. On ".$reported->format('j F Y').' we received a report that it harmed somebody'
                    .($market === null ? '' : ' in '.$market->name).'. Our reference for the report is '.$report->reference.'.',
                "نكتب إليكم بشأن المنتج {$productAr}. تلقينا بتاريخ ".ReplyComposer::ar($reported).' بلاغاً يفيد بأنه ألحق ضرراً بأحد الأشخاص'
                    .($market === null ? '' : ' في '.($market->name_ar ?? $market->name)).'. مرجع البلاغ لدينا: '.$report->reference.'.',
            ),
            self::statement(
                implode(' ', [
                    $occurred === null ? 'We do not know yet on which day it happened.' : 'It happened on '.$occurred->format('j F Y').'.',
                    $isWeighed ? 'Severity as recorded: '.$word('severity', (string) $report->severity, 'en').'.' : 'We do not know yet how serious it was.',
                    'Reported to us by: '.$word('source', (string) $report->source, 'en').'.',
                    $report->batch === null ? 'We do not know yet which batch it was.' : 'Batch: '.$report->batch.'.',
                ]),
                implode(' ', [
                    $occurred === null ? 'لا نعلم بعد في أي يوم وقع الضرر.' : 'وقع الضرر بتاريخ '.ReplyComposer::ar($occurred).'.',
                    $isWeighed ? 'الخطورة كما سُجّلت: '.$word('severity', (string) $report->severity, 'ar').'.' : 'لا نعلم بعد مدى خطورته.',
                    'المُبلِّغ: '.$word('source', (string) $report->source, 'ar').'.',
                    $report->batch === null ? 'لا نعلم بعد من أي دفعة كان المنتج.' : 'الدفعة: '.$report->batch.'.',
                ]),
            ),
            ReplyComposer::gap('what_happened'),
            ...array_map(static function (ProductRecall $recall): array {
                $opened = CarbonImmutable::parse(ProductCaseInTheOpen::openedOn($recall));
                $done = self::TAKEN_BACK[$recall->kind];

                return self::statement(
                    'On '.$opened->format('j F Y').' we opened the case '.$recall->reference.' to '.$done['en'].'.',
                    'فتحنا بتاريخ '.ReplyComposer::ar($opened).' الحالة '.$recall->reference.' '.$done['ar'].'.',
                );
            }, ProductCaseInTheOpen::recallsFrom($report)),
            ReplyComposer::gap('what_was_decided'),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function ofARecall(ProductRecall $recall): array
    {
        [$product, $productAr] = self::product($recall);
        $opened = CarbonImmutable::parse(ProductCaseInTheOpen::openedOn($recall));
        $done = self::TAKEN_BACK[$recall->kind];
        $places = $recall->markets->map(static fn ($market) => $market->jurisdiction)->filter();
        $batches = $recall->batches->pluck('batch')->all();
        $report = $recall->event;

        return [
            self::statement(
                "We write about the product {$product}. On ".$opened->format('j F Y').' we opened a case to '.$done['en'].'. Our reference for it is '.$recall->reference.'.',
                "نكتب إليكم بشأن المنتج {$productAr}. فتحنا بتاريخ ".ReplyComposer::ar($opened).' حالة '.$done['ar'].'. مرجع الحالة لدينا: '.$recall->reference.'.',
            ),
            self::statement(
                ($places->isEmpty() ? 'The case names no country yet.' : 'Countries: '.$places->pluck('name')->implode(', ').'.')
                    .' '.($batches === [] ? 'It names no batch yet.' : 'Batches: '.implode(', ', $batches).'.'),
                ($places->isEmpty() ? 'لم تُحدَّد في الحالة أي دولة بعد.' : 'الدول: '.$places->map(static fn ($place): string => (string) ($place->name_ar ?? $place->name))->implode('، ').'.')
                    .' '.($batches === [] ? 'ولم تُحدَّد فيها أي دفعة بعد.' : 'الدفعات: '.implode('، ', $batches).'.'),
            ),
            ...($report === null ? [] : [self::statement(
                'It follows the report '.$report->reference.', which we received on '.CarbonImmutable::parse($report->reported_on)->format('j F Y').'.',
                'جاءت بناءً على البلاغ '.$report->reference.' الذي تلقيناه بتاريخ '.ReplyComposer::ar(CarbonImmutable::parse($report->reported_on)).'.',
            )]),
            ReplyComposer::gap('why_it_was_opened'),
            ReplyComposer::gap('what_is_being_done'),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function underWhichRule(?LegalObligation $duty): array
    {
        $version = $duty?->determinedByVersion;
        $rule = $duty?->rule;

        return $version === null || $rule === null || ! $version->isReadable() ? [] : [[
            'kind' => StatementSupport::STATEMENT,
            'text' => 'We tell you of this under: “'.$rule->title.'”.',
            'text_ar' => 'نخطركم بذلك بموجب: «'.$rule->titleIn('ar').'».',
            'rests_on' => [['kind' => StatementSupport::RULE, 'rule_version_id' => (int) $version->id]],
        ]];
    }

    /** @return array{0: string, 1: string} the product with its code, as each language puts the two together */
    private static function product(ProductAdverseEvent|ProductRecall $case): array
    {
        $name = (string) $case->product?->name;
        $code = trim((string) $case->product?->default_code);

        return $code === '' ? [$name, $name] : [$name.' (code '.$code.')', $name.' (الرمز '.$code.')'];
    }

    /** The country a case is about, where it is about one and no more. */
    private static function onlyPlaceOf(ProductAdverseEvent|ProductRecall $case): ?int
    {
        $places = $case instanceof ProductRecall ? $case->markets->pluck('jurisdiction_id')->all() : [$case->jurisdiction_id];

        return count($places) === 1 && $places[0] !== null ? (int) $places[0] : null;
    }

    /** @return array<string, mixed> */
    private static function statement(string $en, string $ar): array
    {
        return ['kind' => StatementSupport::STATEMENT, 'text' => $en, 'text_ar' => $ar, 'rests_on' => [['kind' => StatementSupport::ABOUT]]];
    }
}
