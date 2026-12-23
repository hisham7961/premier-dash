<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use App\Models\InvoiceItem;

/**
 * Rows in `invoice_items` that Odoo does not count as lines of the document.
 *
 * `invoice_items` is built from `account.move.line`, which carries the ledger's half of an invoice
 * as well as the customer's. Odoo's own answer to "which of these is a line of the document" is the
 * domain on `account.move.invoice_line_ids` — `display_type in ('product', 'line_section',
 * 'line_subsection', 'line_note')` — and everything else on the move, `cogs` above all, belongs in
 * `accounting_entry_lines`, where this mirror also keeps it.
 *
 * The mirror asks that question now, at the point of writing and again at the point of reading, so
 * on a re-synchronised installation this check finds nothing. It exists for the two cases where it
 * does find something, and they are different cases with the same remedy.
 *
 * **A row mirrored before the mirror knew the difference.** Where stock is valued at invoicing,
 * Odoo posts the cost of the sale onto the invoice itself: a debit to expense and a credit to stock
 * valuation, both carrying the revenue line's `product_id` *and its quantity*. One sale of N units
 * therefore arrived as three rows of N. The condition is invisible in money — the pair is equal and
 * opposite and cancels out of any total — and visible only in quantity, where both halves carry a
 * positive figure. That is why it went unnoticed, and why this check is phrased around what is
 * *counted* rather than around what is wrong.
 *
 * **A row this mirror cannot classify at all.** `display_type` became a required technical field
 * in Odoo 16.0; before that it was a presentation marker left false on every ordinary line, and the
 * discrimination lived on `exclude_from_invoice_tab`, which this mirror does not read. Odoo returns
 * `false` for it, which is stored as null. Every row written before the column existed is null too.
 * On either a row is unclassifiable, and the honest answer is an unknown rather than a clean bill:
 * a question that cannot be asked has not been answered.
 *
 * Both are cleared by one reconciliation of the invoice lines, which is why they share a remediation.
 * Neither is cleared by an incremental synchronisation, nor by a historical import, which never marks
 * a row as gone, and saying so is most of this check's value to an owner.
 */
final class NonCommercialInvoiceLines extends MirrorCheck
{
    /** Name at most this many kinds per company; the rest are still counted in the total. */
    private const EXAMPLES = 10;

    public function key(): string
    {
        return 'non_commercial_invoice_lines';
    }

    public function dataset(): string
    {
        return 'invoice lines';
    }

    public function affectedMetrics(): array
    {
        return [
            'invoiced_qty',
            'returned_qty',
            'returned_value',
            'invoiced_revenue_gross_of_returns',
            'return_rate',
        ];
    }

    protected function label(): string
    {
        return 'Accounting lines mirrored as invoice lines';
    }

    protected function labelAr(): string
    {
        return 'سطور محاسبية مُسجَّلة كسطور فواتير';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Reconcile the invoice lines on the synchronisation page. Odoo is asked for all of '
                .'them again: the kind of line is written onto every row it returns, and the rest '
                .'are marked as no longer present, which every figure already excludes. Where that '
                .'would be a large part of the lines, the first pass marks nothing and says how '
                .'many there are, and somebody allows it. Nothing is deleted. The same records '
                .'stay in the accounting entries, where they belong.',
            'ar' => 'طابِق سطور الفواتير من صفحة المزامنة. فيُسأل أودو عنها كلها من جديد: يُكتب نوع '
                .'السطر على كل صفٍّ يعيده، وتوضع على البقية علامة أنها لم تعد موجودة، وهي علامة '
                .'تستثنيها كل الأرقام أصلاً. وحين تكون هذه البقية جزءاً كبيراً من السطور لا يضع '
                .'المرور الأول أي علامة، بل يقول كم عددها، ثم يأذن بذلك شخص. ولا يُحذف شيء، وتبقى '
                .'السجلات نفسها في القيود المحاسبية حيث موضعها.',
        ];
    }

    protected function retryAction(): ?string
    {
        return 'api.v1.admin.sync.run';
    }

    public function run(QualityScope $scope): array
    {
        if ($scope->isEmpty()) {
            return [];
        }

        $verifiedAt = $this->mirrorWrittenAt($scope->connectionIds());

        $rows = $scope->table('invoice_items')
            ->whereNull('t.removed_at')
            ->selectRaw("coalesce(t.display_type, '') as kind, t.company_id,
                count(*) as lines, count(distinct t.invoice_id) as documents,
                coalesce(sum(t.quantity), 0) as quantity")
            ->groupBy('t.company_id', 't.display_type')
            ->orderByRaw('count(*) desc')
            ->get();

        // Three parallel maps from company id rather than one map of named fields, because
        // `test/data_quality_test.dart` reads every quoted array key out of this directory and
        // asks the handset for a name in both languages for each. A check's internal plumbing would have to
        // be excused there by name, which puts a word in a reader-facing dictionary for something
        // no reader can see. Keeping the grouping unnamed costs two lines and keeps that guard sharp.
        /** @var array<int, list<object>> $named */
        $named = [];
        /** @var array<int, object> $unclassified */
        $unclassified = [];
        /** @var array<int, int> $classified */
        $classified = [];
        $companies = [];

        foreach ($rows as $row) {
            $companyId = (int) $row->company_id;
            $companies[$companyId] = true;

            if ((string) $row->kind === '') {
                $unclassified[$companyId] = $row;

                continue;
            }

            $classified[$companyId] = ($classified[$companyId] ?? 0) + (int) $row->lines;

            if (! in_array((string) $row->kind, self::commercialKinds(), true)) {
                $named[$companyId][] = $row;
            }
        }

        $findings = [];

        foreach (array_keys($companies) as $companyId) {
            if (($named[$companyId] ?? []) !== []) {
                $findings[] = $this->settledByReading(
                    $this->accountingLines($scope, $companyId, $named[$companyId], $verifiedAt),
                );
            }

            if (isset($unclassified[$companyId])) {
                $findings[] = $this->settledByReading($this->unclassifiedLines(
                    $scope, $companyId, $unclassified[$companyId], $classified[$companyId] ?? 0,
                ));
            }
        }

        if ($findings !== []) {
            return $findings;
        }

        return [$this->clean(
            [
                'en' => 'Every mirrored invoice line carries the kind Odoo gave it, and every one '
                    .'of them is a line Odoo counts as part of its document. Quantities on these '
                    .'documents are the quantities sold.',
                'ar' => 'كل سطر فاتورة مُسجَّل يحمل النوع الذي أعطاه إياه أودو، وكلٌّ منها سطر '
                    .'يَعُدّه أودو من صلب مستنده. والكميات على هذه المستندات هي الكميات المباعة.',
            ],
            [],
            $verifiedAt,
        )];
    }

    /**
     * @param  list<object>  $kinds
     */
    private function accountingLines(
        QualityScope $scope,
        int $companyId,
        array $kinds,
        ?string $verifiedAt,
    ): Finding {
        $lines = 0;
        $quantity = '0';
        $examples = [];

        foreach ($kinds as $row) {
            $lines += (int) $row->lines;
            $quantity = bcadd($quantity, (string) $row->quantity, 6);
        }

        foreach (array_slice($kinds, 0, self::EXAMPLES) as $row) {
            $examples[] = [
                'odoo_line_kind' => (string) $row->kind,
                'lines' => (int) $row->lines,
                'documents' => (int) $row->documents,
                'quantity_counted' => (string) $row->quantity,
            ];
        }

        $connectionId = $scope->connectionOf($companyId);

        return $this->confirmed(
            Finding::HIGH,
            [
                'en' => $lines.' accounting '.($lines === 1 ? 'line' : 'lines')
                    .' mirrored as invoice lines',
                'ar' => $lines.' من السطور المحاسبية مُسجَّلة كسطور فواتير',
            ],
            [
                'en' => 'They add '.$this->plain($quantity).' to the quantity sold without adding '
                    .'anything to the revenue, because a cost posting is two equal and opposite '
                    .'halves that both carry a positive quantity. Quantities, line counts and '
                    .'anything derived from them read high on these documents; the money does not. '
                    .'The figures no longer read these rows. A reconciliation of the invoice lines '
                    .'clears them from the mirror as well.',
                'ar' => 'تضيف '.$this->plain($quantity).' إلى الكمية المباعة دون أن تضيف شيئاً إلى '
                    .'الإيراد، لأن قيد التكلفة شطران متساويان متعاكسان يحمل كلٌّ منهما كميةً موجبة. '
                    .'فالكميات وأعداد السطور وما يُشتق منها تظهر على هذه المستندات أعلى من حقيقتها؛ '
                    .'أما المبالغ فلا. ولم تعد الأرقام تقرأ هذه الصفوف، ومطابقة سطور الفواتير '
                    .'تزيلها من النسخة المرآة كذلك.',
            ],
            [
                'lines' => $lines,
                'quantity_counted' => $quantity,
                'kinds' => $examples,
                'kinds_named' => count($kinds),
                'kinds_listed' => min(count($kinds), self::EXAMPLES),
            ],
            $connectionId,
            $scope->connectionName($connectionId),
            $companyId,
            $scope->companyName($companyId),
            $verifiedAt,
        );
    }

    /**
     * Rows whose kind is null: either an Odoo that does not carry the field, or rows written
     * before this mirror held it. Which of the two is knowable only when some other row in the
     * same company does carry a kind, so the finding says which case it is in and no more.
     */
    private function unclassifiedLines(
        QualityScope $scope,
        int $companyId,
        object $row,
        int $classified,
    ): Finding {
        $lines = (int) $row->lines;
        $connectionId = $scope->connectionOf($companyId);

        $cause = $classified > 0
            ? [
                'en' => 'Other lines in this company do carry one, so this Odoo answers the field '
                    .'and these rows predate the mirror holding it.',
                'ar' => 'وسطور أخرى في هذه الشركة تحمل نوعاً، أي أن أودو هذا يجيب عن الحقل وأن هذه '
                    .'الصفوف أقدم من حفظ النسخة المرآة له.',
            ]
            : [
                'en' => 'No line in this company carries one, so either every row predates the '
                    .'mirror holding the field or this Odoo is older than 16.0, which did not '
                    .'answer it. The two cannot be told apart from here.',
                'ar' => 'ولا سطر في هذه الشركة يحمل نوعاً، فإما أن كل الصفوف أقدم من حفظ النسخة '
                    .'المرآة للحقل وإما أن أودو هذا أقدم من 16.0 ولم يكن يجيب عنه. ولا يمكن '
                    .'التمييز بين الاثنين من هنا.',
            ];

        return $this->unknown(
            [
                'en' => $lines.' '.($lines === 1 ? 'line carries' : 'lines carry')
                    .' no record of what kind of line Odoo said it was. '.$cause['en']
                    .' Until a reconciliation writes it, a sale cannot be told from the cost of that '
                    .'sale on these rows, and quantities taken from them are reported as '
                    .'unavailable or unverified and never as correct.',
                'ar' => $lines.' من السطور لا تحمل سجلاً لنوع السطر الذي قاله أودو. '.$cause['ar']
                    .' وإلى أن تكتبه مطابقة، لا يمكن على هذه الصفوف تمييز البيع من تكلفته، '
                    .'والكميات المأخوذة منها تُعرض غير متاحة أو غير مُتحقَّق منها، ولا تُعرض صحيحة.',
            ],
            [
                'lines' => $lines,
                'documents' => (int) $row->documents,
                'quantity_counted' => (string) $row->quantity,
                'lines_carrying_a_kind' => $classified,
            ],
            $connectionId,
            $scope->connectionName($connectionId),
            $companyId,
            $scope->companyName($companyId),
        );
    }

    /** A stored decimal without its trailing zeroes, for a sentence rather than a column. */
    private function plain(string $quantity): string
    {
        return str_contains($quantity, '.')
            ? rtrim(rtrim($quantity, '0'), '.')
            : $quantity;
    }

    /**
     * The kinds Odoo counts as part of the document, named — the mapper's own list, less the null
     * it also accepts, which this check reports rather than trusts.
     *
     * @return list<string>
     */
    private static function commercialKinds(): array
    {
        return array_values(array_filter(
            InvoiceItem::COMMERCIAL_LINE_KINDS,
            static fn (?string $kind): bool => $kind !== null,
        ));
    }
}
