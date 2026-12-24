<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\KeptForItsAccount;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use App\Models\InvoiceItem;

/**
 * Lines of a document whose quantity may not be a quantity of goods.
 *
 * Odoo bills a deposit by putting an ordinary line on an ordinary invoice: `display_type` is
 * `product`, the product is a service product named for the deposit, and the quantity is 1. The
 * final invoice carries the deduction that cancels it, written the same way and at quantity −1 or
 * 1 with a negative price depending on the version. Nothing about the shape of either row says it
 * is not a carton of something, which is why a mirror that reads only `display_type` counts both
 * as units shipped.
 *
 * `is_downpayment` is Odoo's own answer, and {@see InvoiceItem::physicalQuantityPredicate()} is the
 * single predicate every quantity measure reads it through. The money side deliberately keeps the
 * row: a deposit is revenue on the document and dropping it would make the invoice total wrong.
 *
 * ## Why there is a check and not just a predicate
 *
 * The predicate's null case counts the line. Silence has to be counted — an Odoo that does not
 * answer the field would otherwise lose every ordinary sale from every quantity, which is a much
 * larger error in the opposite direction — but counting it means a null row is reported as a
 * physical quantity without that having been established. Three things make a row null:
 *
 *  - it was mirrored before this column existed, which is every row of an installation that has
 *    not had their invoice lines reconciled since;
 *  - the instance does not carry the field on `account.move.line`, so it is never asked for it —
 *    the field is requested as optional and each database is sent only the names it has.
 *
 * The first is cleared by a reconciliation of the invoice lines and the second is not, so the finding
 * says which case it is in as far as the mirror can tell and declines to say more. A company whose
 * every line predates the question looks exactly like a company on an instance that cannot answer
 * it, and only a line in the same company that *did* get an answer tells the two apart.
 *
 * The honest state for an unanswered row is an unknown and not a clean bill: a quantity nobody
 * could verify is not a verified quantity. {@see NonCommercialInvoiceLines} makes the same
 * judgement about `display_type` for the same reason, and the two findings are deliberately
 * separate — one asks whether a row is a line of the document at all, this one asks whether a line
 * of the document moved any goods.
 */
final class DownPaymentInvoiceLines extends MirrorCheck implements KeptForItsAccount
{
    public function key(): string
    {
        return 'down_payment_invoice_lines';
    }

    public function dataset(): string
    {
        return 'invoice lines';
    }

    /**
     * Only the quantities. The money measures read these rows on purpose, so naming them here
     * would tell an owner a figure is in doubt when the finding is that it is not.
     */
    public function affectedMetrics(): array
    {
        return ['invoiced_qty', 'returned_qty'];
    }

    protected function label(): string
    {
        return 'Deposit lines counted as goods';
    }

    protected function labelAr(): string
    {
        return 'سطور الدفعات المقدَّمة المحسوبة بضاعةً';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Reconcile the invoice lines on the synchronisation page. Odoo is asked for '
                .'the field on every line it still returns and the answer is written onto the row, '
                .'which is what lets a deposit be told from a carton. Money is untouched either '
                .'way — a deposit is revenue on its document and stays in every value — and '
                .'nothing is written to Odoo. Where the answer still does not arrive after a full '
                .'pass, the instance does not carry the field and the quantities on these lines '
                .'stay reported as unverified rather than as correct.',
            'ar' => 'طابِق سطور الفواتير من صفحة المزامنة. فيُسأل أودو عن الحقل على كل '
                .'سطر ما زال يعيده ويُكتب الجواب على الصف، وهو ما يتيح تمييز الدفعة المقدَّمة من '
                .'الكرتونة. أما المبالغ فلا تتغير في الحالين — فالدفعة المقدَّمة إيراد على مستندها '
                .'وتبقى في كل قيمة — ولا يُكتب شيء إلى أودو. وإن لم يصل الجواب بعد المرور الكامل '
                .'فالنسخة لا تحمل الحقل، وتبقى الكميات على هذه السطور معروضةً على أنها غير '
                .'مُتحقَّق منها لا على أنها صحيحة.',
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

        $query = $scope->table('invoice_items')->whereNull('t.removed_at');
        InvoiceItem::commercialLineCondition($query, 't.display_type');

        $rows = $query
            ->selectRaw("t.company_id, coalesce(t.is_downpayment::text, 'unanswered') as answer,
                count(*) as lines, count(distinct t.invoice_id) as documents,
                coalesce(sum(t.quantity * t.sign), 0) as quantity,
                coalesce(sum(abs(t.quantity)), 0) as gross")
            ->groupBy('t.company_id', 't.is_downpayment')
            ->get();

        // Keyed by company and then by Odoo's answer, rather than one row object per company, so
        // that a company with only deposits and a company with only unanswered rows are both
        // reachable without a second statement. The keys are the three values a nullable boolean
        // takes, written as the text the group-by hands back.
        /** @var array<int, array<string, object>> $byCompany */
        $byCompany = [];

        foreach ($rows as $row) {
            $byCompany[(int) $row->company_id][(string) $row->answer] = $row;
        }

        $findings = [];
        $deposits = 0;

        // Gross, not net. A deposit and the deduction that cancels it are equal and opposite, so
        // their net effect on a figure drawn over all history is nought — and nought read as "the
        // correction was worth nothing" would be exactly wrong, because the two halves fall on
        // different invoices and routinely in different periods. What each row is kept out of is
        // its own period, so the units kept out are counted one row at a time.
        $withheld = '0';

        foreach ($byCompany as $companyId => $answers) {
            if (isset($answers['true'])) {
                $deposits += (int) $answers['true']->lines;
                $withheld = bcadd($withheld, (string) $answers['true']->gross, 6);
            }

            if (isset($answers['unanswered'])) {
                $findings[] = $this->settledByReading($this->unanswered(
                    $scope,
                    $companyId,
                    $answers['unanswered'],
                    (int) ($answers['true']->lines ?? 0) + (int) ($answers['false']->lines ?? 0),
                ));
            }
        }

        if ($findings !== []) {
            return $findings;
        }

        return [$this->clean($this->nothingUnanswered($deposits, $withheld), [
            'down_payment_lines' => $deposits,
            'quantity_excluded' => $withheld,
        ], $verifiedAt)];
    }

    /**
     * One company's rows that Odoo gave no answer for.
     *
     * `$answered` is how many lines in the same company did get one, which is the only evidence
     * available here for telling "these rows predate the column" from "this instance does not
     * carry the field". It is evidence and not proof: a company whose every line predates the
     * column looks exactly like a company on an instance that cannot answer, and the finding says
     * so rather than picking one.
     */
    private function unanswered(
        QualityScope $scope,
        int $companyId,
        object $row,
        int $answered,
    ): Finding {
        $lines = (int) $row->lines;
        $connectionId = $scope->connectionOf($companyId);

        $cause = $answered > 0
            ? [
                'en' => 'Other lines in this company do carry an answer, so this Odoo answers the '
                    .'field and these rows were mirrored before it was asked for.',
                'ar' => 'وسطور أخرى في هذه الشركة تحمل جواباً، أي أن أودو هذا يجيب عن الحقل وأن '
                    .'هذه الصفوف سُجّلت قبل أن يُطلب.',
            ]
            : [
                'en' => 'No line in this company carries one, so either every row was mirrored '
                    .'before the field was asked for or this instance does not carry it at all. '
                    .'Telling the two apart needs the instance\'s version, which a check over the '
                    .'mirror does not hold.',
                'ar' => 'ولا سطر في هذه الشركة يحمل جواباً، فإما أن كل الصفوف سُجّلت قبل أن يُطلب '
                    .'الحقل وإما أن هذه النسخة لا تحمله أصلاً. والتمييز بين الاثنين يحتاج إصدار '
                    .'النسخة، وهو ما لا يملكه فحصٌ يقرأ النسخة المرآة.',
            ];

        return $this->unknown(
            [
                'en' => $lines.' '.($lines === 1 ? 'line carries' : 'lines carry')
                    .' no record of whether Odoo called it a deposit. '.$cause['en']
                    .' Until one arrives these lines are counted as goods, which is the safer of '
                    .'the two mistakes — treating silence as a deposit would drop ordinary sales '
                    .'from every quantity — but it is a count and not a verification. Quantities '
                    .'drawn from them are reported as unverified. The money on them is not in '
                    .'doubt: a deposit is revenue on its document either way.',
                'ar' => $lines.' من السطور لا تحمل سجلاً لما إذا كان أودو قد سمّاه دفعةً مقدَّمة. '
                    .$cause['ar'].' وإلى أن يصل الجواب تُحسب هذه السطور بضاعةً، وهو أهون الخطأين — '
                    .'إذ إن عدّ الصمت دفعةً مقدَّمة يُسقِط مبيعات عادية من كل كمية — لكنه عدٌّ لا '
                    .'تحقُّق. والكميات المأخوذة منها تُعرض على أنها غير مُتحقَّق منها. أما المبالغ '
                    .'عليها فليست موضع شك: فالدفعة المقدَّمة إيراد على مستندها في الحالين.',
            ],
            [
                'lines' => $lines,
                'documents' => (int) $row->documents,
                'quantity_counted' => (string) $row->quantity,
                'lines_carrying_an_answer' => $answered,
            ],
            $connectionId,
            $scope->connectionName($connectionId),
            $companyId,
            $scope->companyName($companyId),
        );
    }

    /**
     * What the clean state says, which is different depending on whether any deposit was found.
     *
     * A mirror with no deposits at all and a mirror whose deposits are all identified both pass
     * this check, and an owner reading "nothing found" is entitled to know which one they have —
     * the second is the check doing work and the first is it having none to do.
     *
     * @return array{en: string, ar: string}
     */
    private function nothingUnanswered(int $deposits, string $quantity): array
    {
        if ($deposits === 0) {
            return [
                'en' => 'Every line of every document carries Odoo\'s answer to whether it is a '
                    .'deposit, and none of them is one. Quantities on these documents are '
                    .'quantities of goods.',
                'ar' => 'كل سطر في كل مستند يحمل جواب أودو عمّا إذا كان دفعةً مقدَّمة، ولا واحد '
                    .'منها كذلك. والكميات على هذه المستندات كميات بضاعة.',
            ];
        }

        $plain = $this->plain($quantity);

        return [
            'en' => 'Every line of every document carries Odoo\'s answer to whether it is a '
                .'deposit. '.$deposits.' of them '.($deposits === 1 ? 'is' : 'are').', and the '
                .$plain.' '.($plain === '1' ? 'unit' : 'units').' on them '
                .($deposits === 1 ? 'is' : 'are').' left out of every quantity while the money '
                .'stays in every value.',
            'ar' => 'كل سطر في كل مستند يحمل جواب أودو عمّا إذا كان دفعةً مقدَّمة. منها '.$deposits
                .' كذلك، و'.$plain.' من الوحدات عليها مستثناة من كل كمية بينما يبقى المبلغ في كل '
                .'قيمة.',
        ];
    }

    /** A stored decimal without its trailing zeroes, for a sentence rather than a column. */
    private function plain(string $quantity): string
    {
        return str_contains($quantity, '.')
            ? rtrim(rtrim($quantity, '0'), '.')
            : $quantity;
    }
}
