<?php

declare(strict_types=1);

namespace App\Domain\Ai\Chat;

use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Models\AiMessage;
use App\Models\InvoiceItem;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What has become, since it was given, of a quantity a stored answer took from invoices.
 *
 * An answer is kept word for word. Until an account's invoice lines have been read again from Odoo with
 * the kind of each, the cost of a sale can stand among them with the quantity of the sale, and an answer
 * from that time gives several times what was sold as a plain fact. What it looked up is on its record,
 * and the lines themselves say when the costs were taken out: such a line was marked as gone while the
 * sale of the same product on the same document stayed.
 *
 * Nothing stored is changed by it. The remark stands before the answer each time it is read, and beside
 * it when an earlier turn goes to a model again.
 */
final class QuantitiesSince
{
    public const CORRECTED = [
        'en' => 'Quantities from invoices have been corrected since this answer was given. Until then the cost of a sale '
            .'could be counted with the sales, so a quantity in it may be higher than what was sold. Ask again for the figure as it is now.',
        'ar' => 'صُحّحت الكميات المأخوذة من الفواتير بعد هذا الجواب. فقبل ذلك كانت سطور تكلفة البيع قد تُحسب مع المبيعات، '
            .'ولذلك قد تزيد أي كمية فيه على ما بيع. اسأل من جديد لتحصل على الرقم الحالي.',
    ];

    public const NOT_YET = [
        'en' => 'Some of the invoice lines behind this answer may be the cost of a sale and not the sale, so a quantity from invoices in it '
            .'may be higher than what was sold. Those lines have not been read again from Odoo yet.',
        'ar' => 'قد يكون بعض سطور الفواتير التي خلف هذا الجواب تكلفة بيع لا البيع نفسه، ولذلك قد تزيد أي كمية فيه مأخوذة من الفواتير على ما بيع. '
            .'ولم تُقرأ تلك السطور من أودو من جديد بعد.',
    ];

    /**
     * @param  iterable<AiMessage>  $messages  turns this reader may see
     * @return array<int, array{en: string, ar: string}> by turn, and none for a turn it says nothing of
     */
    public static function remarks(iterable $messages): array
    {
        $answers = collect($messages)->filter(self::tookAQuantity(...));
        $companies = $answers->flatMap(static fn (AiMessage $answer): array => $answer->companyIds())->unique()->values()->all();

        if ($companies === []) {
            return [];
        }

        $corrected = self::correctedOn($companies);
        $open = self::notYetReadAgain($companies);
        $remarks = [];

        foreach ($answers as $answer) {
            $behind = $answer->companyIds();
            $last = collect($behind)->map(static fn (int $company): ?CarbonImmutable => $corrected[$company] ?? null)->filter()->max();

            if ($last !== null && $answer->created_at?->lt($last) === true) {
                $remarks[$answer->id] = self::CORRECTED;
            } elseif (array_intersect($behind, $open) !== [] && ! self::saidItItself($answer)) {
                $remarks[$answer->id] = self::NOT_YET;
            }
        }

        return $remarks;
    }

    /**
     * What goes to a model with an earlier answer, so that it does not repeat from it what was no fact.
     *
     * The answer's words are all that is replayed. What the application said under them is not.
     *
     * @param  array{en: string, ar: string}|null  $remark
     */
    public static function toTheModel(AiMessage $answer, ?array $remark): string
    {
        $doubted = array_filter(self::doubtedIn($answer), MetricRegistry::has(...));
        $said = array_filter([
            $remark['en'] ?? null,
            $doubted === [] ? null : 'Estimates or missing figures in it: '
                .implode(', ', array_map(static fn (string $id): string => MetricRegistry::get($id)->label, $doubted)).'.',
        ]);

        return $said === [] ? '' : "\n\n[The application, about the answer above: ".implode(' ', $said)
            .' Read these figures again before you use them.]';
    }

    /** Whether one of the lookups behind an answer returned a quantity counted off invoice lines. */
    private static function tookAQuantity(AiMessage $answer): bool
    {
        if ($answer->role !== AiMessage::ASSISTANT || $answer->state !== AiMessage::ANSWERED) {
            return false;
        }

        foreach (self::lookups($answer) as $lookup) {
            $asked = (array) ($lookup['arguments'] ?? []);
            $report = $asked['report'] ?? null;
            $named = [
                ...(array) ($asked['metrics'] ?? []),
                $asked['metric'] ?? null,
                ...(is_string($report) && ReportCatalogue::has($report) ? ReportCatalogue::get($report)->metrics : []),
            ];

            foreach ($named as $metric) {
                if (is_string($metric) && MetricRegistry::countsInvoicedGoods($metric)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * An answer given since tools name their estimates has the remark of its own tool under it.
     */
    private static function saidItItself(AiMessage $answer): bool
    {
        return array_filter(self::lookups($answer), static fn (array $lookup): bool => array_key_exists('doubted', $lookup)) !== [];
    }

    /** @return list<string> */
    private static function doubtedIn(AiMessage $answer): array
    {
        $doubted = array_merge([], ...array_map(static fn (array $lookup): array => (array) ($lookup['doubted'] ?? []), self::lookups($answer)));

        return array_values(array_unique(array_filter($doubted, is_string(...))));
    }

    /** @return list<array<string, mixed>> what was looked up and not refused */
    private static function lookups(AiMessage $answer): array
    {
        return array_values(array_filter(
            (array) ($answer->evidence['calls'] ?? []),
            static fn (mixed $lookup): bool => is_array($lookup) && ! isset($lookup['refused']) && ! isset($lookup['withheld']),
        ));
    }

    /**
     * When the last line that was the cost of a sale was taken out of each company's invoices.
     *
     * @param  list<int>  $companies
     * @return array<int, CarbonImmutable>
     */
    private static function correctedOn(array $companies): array
    {
        return DB::table('invoice_items as gone')
            ->whereIn('gone.company_id', $companies)
            ->whereNotNull('gone.removed_at')
            ->where(static fn ($line) => $line->whereNull('gone.display_type')->orWhereNotIn('gone.display_type', self::kindsOfASale()))
            ->whereExists(static fn ($sale) => $sale->selectRaw('1')
                ->from('invoice_items as sale')
                ->whereColumn('sale.invoice_id', 'gone.invoice_id')
                ->whereColumn('sale.product_id', 'gone.product_id')
                ->whereNull('sale.removed_at')
                ->whereIn('sale.display_type', self::kindsOfASale()))
            ->groupBy('gone.company_id')
            ->selectRaw('gone.company_id, max(gone.removed_at) as last')
            ->pluck('last', 'company_id')
            ->map(static fn (string $last): CarbonImmutable => CarbonImmutable::parse($last))
            ->all();
    }

    /**
     * @param  list<int>  $companies
     * @return list<int> those that hold a line Odoo has not said the kind of
     */
    private static function notYetReadAgain(array $companies): array
    {
        return DB::table('invoice_items')
            ->whereIn('company_id', $companies)
            ->whereNull('removed_at')
            ->whereNull('display_type')
            ->distinct()
            ->pluck('company_id')
            ->map(intval(...))
            ->all();
    }

    /** @return list<string> */
    private static function kindsOfASale(): array
    {
        return array_values(array_filter(InvoiceItem::COMMERCIAL_LINE_KINDS));
    }
}
