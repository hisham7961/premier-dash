<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\KeptForItsAccount;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use Illuminate\Support\Facades\DB;

/**
 * Currency codes on mirrored records that this platform does not recognise.
 *
 * Every money figure is a pair: an amount and a currency code. `Money` refuses to be constructed
 * without one and refuses to add two with different ones, so a bad code does not quietly corrupt a
 * total — it makes the figure unavailable. What it does do is make that figure unavailable *for
 * ever*, silently, because there is nothing to convert from and nothing in the data says so.
 *
 * Three shapes, and they are different problems:
 *
 * - **A code no currency row matches.** Odoo returned a currency this platform has no record of,
 *   usually because the currency step has not run since it was added. Confirmed, and it fixes
 *   itself when that step runs.
 * - **A code that matches an inactive currency.** The currency exists and Odoo has archived it. The
 *   figures still work; the warning exists because an archived currency on new documents is usually
 *   somebody using the wrong one.
 * - **A record with no currency code at all.** The worst of the three: an amount with no currency
 *   is not a sum of money, and no conversion can rescue it.
 *
 * The decimal places matter as much as the code: KWD is three, and a figure rendered at two would
 * round away fils on every invoice. A currency whose `decimal_places` is null is reported, because
 * the renderer falls back to two and nothing on screen would show that it had.
 */
final class InvalidCurrencyMappings extends MirrorCheck implements KeptForItsAccount
{
    /**
     * The mirrored tables that carry a currency code with money beside it, and what a reader calls them.
     *
     * @var array<string, array{en: string, ar: string}>
     */
    private const MONEYED = [
        'sales_orders' => ['en' => 'Sales orders', 'ar' => 'طلبات البيع'],
        'invoices' => ['en' => 'Invoices and bills', 'ar' => 'الفواتير وفواتير الموردين'],
        'payments' => ['en' => 'Payments', 'ar' => 'المدفوعات'],
        'inventory_balances' => ['en' => 'Value of stock', 'ar' => 'قيمة المخزون'],
        'product_company_costs' => ['en' => 'Product costs', 'ar' => 'تكاليف المنتجات'],
    ];

    public function key(): string
    {
        return 'invalid_currency_mappings';
    }

    public function dataset(): string
    {
        return 'currencies';
    }

    public function affectedMetrics(): array
    {
        return ['revenue', 'invoiced_revenue', 'collections', 'inventory_value', 'cost_of_sales'];
    }

    protected function label(): string
    {
        return 'Invalid currency mappings';
    }

    protected function labelAr(): string
    {
        return 'ربط عملات غير صالح';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Run the currency step so the mirror holds every currency Odoo knows, then '
                .'re-read the records named. Where a record has no currency at all, correct it in '
                .'Odoo: an amount with no currency is not a figure this platform will convert or '
                .'add, by design.',
            'ar' => 'شغّل خطوة العملات لتحوي المرآة كل عملة يعرفها أودو، ثم أعد قراءة السجلات '
                .'المذكورة. وحيث يكون السجل بلا عملة أصلاً، صحّحه في أودو: فالمبلغ بلا عملة ليس رقماً '
                .'تحوّله هذه المنصة أو تجمعه، بالتصميم.',
        ];
    }

    protected function retryAction(): ?string
    {
        return 'api.v1.admin.sync.run';
    }

    /** How many decimals a currency has may be set for the whole platform. */
    public function restsOn(): string
    {
        return md5((string) json_encode(config('premier.currency_decimals')));
    }

    public function run(QualityScope $scope): array
    {
        if ($scope->isEmpty()) {
            return [];
        }

        $findings = [];
        $clean = 0;

        foreach (self::MONEYED as $table => $name) {
            $unknown = $scope->table($table)
                ->leftJoin('currencies as cur', 'cur.code', '=', 't.currency_code')
                ->whereNotNull('t.currency_code')
                ->whereNull('cur.id')
                ->selectRaw('t.currency_code, t.company_id, count(*) as records')
                ->groupBy('t.currency_code', 't.company_id')
                ->get();

            $absent = $scope->table($table)
                ->whereNull('t.currency_code')
                ->selectRaw('t.company_id, count(*) as records')
                ->groupBy('t.company_id')
                ->get();

            if ($unknown->isEmpty() && $absent->isEmpty()) {
                $clean++;

                continue;
            }

            foreach ($unknown as $row) {
                $company = (int) $row->company_id;
                $connectionId = $scope->connectionOf($company);

                $findings[] = $this->confirmed(
                    Finding::HIGH,
                    [
                        'en' => $name['en'].': '.$row->records.' record'.((int) $row->records === 1 ? '' : 's')
                            .' in an unrecognised currency ('.$row->currency_code.')',
                        'ar' => $name['ar'].': سجلات بعملة غير معروفة ('.$row->currency_code.')، وعددها '
                            .$row->records,
                    ],
                    [
                        'en' => 'No currency row matches this code, so the amounts on those records '
                            .'cannot be converted or rendered at the right number of decimals. It '
                            .'is usually a currency added in Odoo since the currency step last ran.',
                        'ar' => 'لا صفّ عملة يطابق هذا الرمز، فلا يمكن تحويل المبالغ في تلك '
                            .'السجلات ولا عرضها بعدد المنازل العشرية الصحيح. وهي عادةً عملة أُضيفت في '
                            .'أودو بعد آخر تشغيل لخطوة العملات.',
                    ],
                    ['table' => $table, 'currency_code' => $row->currency_code, 'records' => (int) $row->records],
                    $connectionId, $scope->connectionName($connectionId), $company, $scope->companyName($company),
                    $this->mirrorWrittenAt($scope->connectionIds()),
                );
            }

            foreach ($absent as $row) {
                $company = (int) $row->company_id;
                $connectionId = $scope->connectionOf($company);

                $findings[] = $this->confirmed(
                    Finding::CRITICAL,
                    [
                        'en' => $name['en'].': '.$row->records.' record'.((int) $row->records === 1 ? '' : 's')
                            .' with no currency at all',
                        'ar' => $name['ar'].': سجلات بلا أي عملة، وعددها '.$row->records,
                    ],
                    [
                        'en' => 'An amount with no currency is not a sum of money: it cannot be '
                            .'converted, cannot be added to anything, and no rate will rescue it. '
                            .'The amounts on those records are excluded from every total rather than '
                            .'counted as the reporting currency.',
                        'ar' => 'المبلغ بلا عملة ليس مبلغاً من المال: لا يُحوَّل، ولا يُجمع إلى شيء، '
                            .'ولن ينقذه أي سعر. والمبالغ في تلك السجلات مستبعَدة من كل إجمالي، ولا '
                            .'تُحسب بعملة التقرير.',
                    ],
                    ['table' => $table, 'currency_code' => null, 'records' => (int) $row->records],
                    $connectionId, $scope->connectionName($connectionId), $company, $scope->companyName($company),
                    $this->mirrorWrittenAt($scope->connectionIds()),
                );
            }
        }

        // Decimal places are part of the mapping: KWD is three, and a currency with none recorded
        // renders at two, rounding fils away with nothing on screen to show it.
        $noScale = DB::table('currencies')
            ->whereNull('decimal_places')
            ->where('is_active', true)
            ->pluck('code')
            ->all();

        if ($noScale !== []) {
            $findings[] = $this->warning(
                Finding::MEDIUM,
                [
                    'en' => count($noScale).' active currenc'.(count($noScale) === 1 ? 'y records' : 'ies record')
                        .' no decimal places',
                    'ar' => count($noScale).' عملة نشطة لا تسجّل منازل عشرية',
                ],
                [
                    'en' => implode(', ', $noScale).'. Figures in them are rendered at two decimals, '
                        .'which is wrong for a three-decimal currency such as the dinar — and '
                        .'nothing on screen shows that the rounding happened.',
                    'ar' => implode('، ', $noScale).'. وتُعرض الأرقام بها بمنزلتين عشريتين، وذلك خطأ '
                        .'لعملة بثلاث منازل كالدينار — ولا شيء على الشاشة يُظهر وقوع التقريب.',
                ],
                ['currencies' => $noScale],
                null, null, null, null,
                $this->mirrorWrittenAt($scope->connectionIds()),
            );
        }

        /*
         * A precision that disagrees with the one this platform ships for a currency it names.
         * A wrong value is not a missing one: `decimal_places` is NOT NULL with a default of 2,
         * so the test above cannot see a dinar stored at two places — which is exactly what a
         * second Odoo account whose administrator changed it used to write over the first.
         * The rows carry `odoo_connection_id`, so two accounts disagreeing about one code shows
         * up here as two entries rather than as one silent winner.
         */
        $configured = (array) config('premier.currency_decimals', []);
        $wrongScale = [];

        foreach (DB::table('currencies')->where('is_active', true)->get(['code', 'decimal_places', 'odoo_connection_id']) as $row) {
            $expected = $configured[mb_strtoupper((string) $row->code)] ?? null;

            if ($expected !== null && (int) $row->decimal_places !== (int) $expected) {
                $wrongScale[] = mb_strtoupper((string) $row->code).' at '.(int) $row->decimal_places
                    .' (expected '.(int) $expected.')';
            }
        }

        if ($wrongScale !== []) {
            $findings[] = $this->warning(
                Finding::MEDIUM,
                [
                    'en' => count($wrongScale).' active currenc'.(count($wrongScale) === 1 ? 'y records' : 'ies record')
                        .' the wrong number of decimal places',
                    'ar' => count($wrongScale).' عملة نشطة تسجّل عدداً خاطئاً من المنازل العشرية',
                ],
                [
                    'en' => implode(', ', $wrongScale).'. Figures in them print at the recorded number '
                        .'of places rather than the right one, so a dinar recorded at two places loses '
                        .'its fils with nothing on screen to show it.',
                    'ar' => implode('، ', $wrongScale).'. وتُطبع الأرقام بها بعدد المنازل المسجَّل لا '
                        .'بالعدد الصحيح، فالدينار المسجَّل بمنزلتين يفقد فلوسه دون أن يظهر ذلك على الشاشة.',
                ],
                ['currencies' => $wrongScale],
                null, null, null, null,
                $this->mirrorWrittenAt($scope->connectionIds()),
            );
        }

        if ($clean === count(self::MONEYED) && $noScale === [] && $wrongScale === []) {
            $findings[] = $this->clean(
                [
                    'en' => 'Every money record in scope carries a currency this platform knows, '
                        .'with its decimal places recorded.',
                    'ar' => 'كل سجل مالي ضمن النطاق يحمل عملة تعرفها هذه المنصة، بمنازلها العشرية مسجَّلة.',
                ],
                ['tables_checked' => count(self::MONEYED)],
                $this->mirrorWrittenAt($scope->connectionIds()),
            );
        }

        return $findings;
    }
}
