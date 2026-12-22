<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use App\Domain\Money\MoneySum;
use App\Domain\Support\PeriodName;
use App\Models\Invoice;
use App\Models\LegalEntity;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * What an entity holds back for the authority from what it pays its suppliers, document by document.
 *
 * Each document is taken at the rate that governed its own day, in the currency the rule names, with
 * a supplier's credit note taking away what it credited. A treaty lowers the rate only where
 * {@see TreatyClaims} says it is settled. A document the rules do not reach is listed with why.
 *
 * **Residence is approximated by country, which is not the legal test.** A supplier incorporated
 * abroad with a permanent establishment here is a resident for withholding and a foreign country
 * code in the books, and the reverse happens too. So the base and the tax are estimates, and their
 * basis names the proxy. A supplier whose country is not recorded is left out and counted, because
 * taking it for resident understates the tax and taking it for foreign overstates it.
 *
 * Nothing is stored and nothing is written to the books.
 *
 * @phpstan-type Line array{document: array<string, mixed>, supplier: array{id: int|null, name: string|null, country: string|null}, paid_for: string|null, amount: string, code: string, company: int, base: Metric, state: string, settled: array<string, mixed>|null, domestic_rate: string|null, treaty: array<string, mixed>|null, why: array{0: string, 1: string}|null, meta: array<string, mixed>, working: TaxWorking|Metric|null, withheld: Metric, from: string, to: string}
 */
final readonly class WithholdingSchedule
{
    /** A rate covers it. */
    public const WITHHELD = 'withheld';

    /** A rule covers it and leaves no tax on it. */
    public const NOTHING = 'nothing_is_withheld';

    /** No approved rule reaches it. */
    public const NOT_COVERED = 'not_covered';

    /** Whether one does, or which, is not settled. */
    public const OPEN = 'not_settled';

    /** Nobody recorded which country the supplier is in. */
    public const NO_COUNTRY = 'country_not_recorded';

    /** @var list<string> */
    public const STATES = [self::WITHHELD, self::NOTHING, self::NOT_COVERED, self::OPEN, self::NO_COUNTRY];

    /**
     * @param  list<Line>  $lines  in the order of their dates
     * @param  int  $atHome  documents of suppliers at home, where no rule reaches one
     */
    private function __construct(
        public WithholdingRates $rates,
        public array $lines,
        public int $atHome,
        private ?Metric $refused,
        /** The currency the tax is worked out in, why the rules do not settle one, or null where nothing was read. */
        public TaxCurrency|Metric|null $currency,
        private string $books,
        private string $home,
    ) {}

    /** @param  list<int>  $companies */
    public static function of(RulesInForce $rules, LegalEntity $entity, array $companies, string $from, string $to, ?string $currency): self
    {
        $asked = WithholdingRates::over($rules, $entity, $from, $to);
        $home = strtoupper(trim((string) $entity->country_code));
        $refused = EntityBooks::whyNothingCanBeAdded($companies, $currency, $from) ?? ($home !== '' ? null : Metric::unavailable(
            Unavailable::DATA_NOT_AVAILABLE,
            'This legal entity records no country, so there is nothing to measure a supplier against.',
            [],
            'لا يسجّل هذا الكيان القانوني دولة، فلا يوجد ما يُقاس المورّد عليه.',
        ));

        if ($refused !== null) {
            return new self($asked, [], 0, $refused, null, (string) $currency, $home);
        }

        $readsHome = $asked->readTheCountry();
        $rows = self::documents($companies, $from, $to, $readsHome ? null : $home)->all();
        $in = TaxCurrency::statedBy($asked->rates->governing(), (string) $currency, $to);
        $treaties = TreatyClaims::of($entity, array_values(array_unique(array_map(intval(...), array_filter(array_column($rows, 'supplier_id'))))));

        return new self(
            $asked,
            array_map(static fn (stdClass $row): array => self::line($row, $asked, $in, $treaties), $rows),
            $readsHome ? 0 : self::documentsAtHome($companies, $from, $to, $home),
            null, $in, (string) $currency, $home,
        );
    }

    /** What was payable to suppliers abroad, or why that cannot be said. */
    public function base(): Metric
    {
        if ($this->refused !== null) {
            return $this->refused;
        }

        $sum = $this->added(array_filter($this->lines, self::isCounted(...)));
        $byTheRules = $this->rates->turnOnThePayment();

        return ! $sum->isComplete() ? Metric::summed($sum) : Metric::estimated(
            $sum->total(),
            ($byTheRules
                ? 'Suppliers an approved rule reaches, by the country recorded for each. '
                : 'Suppliers whose recorded country differs from this entity\'s. ')
                .'Country is a proxy for tax residence, not the legal test: a permanent establishment is not visible here.',
            ['contributions' => $sum->contributions(), 'home_country' => $this->home],
            ($byTheRules
                ? 'المورّدون الذين تشملهم قاعدة معتمدة، بحسب الدولة المسجَّلة لكل منهم. '
                : 'المورّدون الذين تختلف دولتهم المسجَّلة عن دولة هذا الكيان. ')
                .'والدولة مؤشِّر على الإقامة الضريبية لا الاختبار القانوني: فالمنشأة الدائمة لا تظهر هنا.',
        );
    }

    /**
     * What suppliers' documents left out for want of a country come to, or null where none was.
     *
     * @return array{documents: int, amount: Metric, reason: string, reason_ar: string}|null
     */
    public function excluded(): ?array
    {
        $left = array_filter($this->lines, static fn (array $line): bool => $line['state'] === self::NO_COUNTRY);

        return $left === [] ? null : [
            'documents' => count($left),
            'amount' => Metric::summed($this->added($left)),
            'reason' => 'These supplier documents name a partner whose country is not recorded, so '
                .'this platform cannot say whether they are resident. They are excluded from the '
                .'base rather than assumed either way.',
            'reason_ar' => 'هذه مستندات موردين لا تسجَّل دولة شركائها، فلا تستطيع المنصة القول إن '
                .'كانوا مقيمين. وهي مستبعَدة من الوعاء لا مفترَضة في أحد الاتجاهين.',
        ];
    }

    /**
     * What is to be withheld over the period: all of it or none.
     *
     * An estimate over part of the base would be read as one over the figure printed above it, so one
     * document with no settled rate leaves the whole without a total. The documents that do have one
     * are still each shown with it.
     */
    public function estimated(): Metric
    {
        $rates = $this->rates->rates;

        if ($rates->listed() === [] && $rates->ambiguous() === [] && $rates->reliefs() === []) {
            return Metric::unavailable(
                Unavailable::NO_RATE_RULE_IN_FORCE,
                'No approved rule states a rate for this tax in this jurisdiction over this period.',
                [],
                'لا توجد قاعدة معتمدة تنصّ على نسبة لهذه الضريبة في هذه الولاية القضائية في هذه الفترة.',
            );
        }

        $base = $this->base();

        // The base's own reason, carried through. "Cannot estimate" in its place would lose the one
        // sentence that says what to fix.
        if (! $base->isAvailable()) {
            return $base;
        }

        if ($this->currency instanceof Metric) {
            return $this->currency;
        }

        $counted = array_values(array_filter($this->lines, self::isCounted(...)));

        if ($counted === []) {
            return $this->nothingWasPayable();
        }

        foreach ($counted as $line) {
            if ($line['state'] === self::OPEN) {
                return $this->notSettled($line);
            }

            if ($line['working'] instanceof Metric) {
                return $line['working'];
            }
        }

        $total = Money::zero($this->currency->code);

        foreach ($counted as $line) {
            $total = $line['working'] instanceof TaxWorking ? $total->plus($line['working']->tax) : $total;
        }

        return $this->asAnEstimate($total, $this->parts($counted));
    }

    /**
     * What Odoo's own documents of the period show as withheld, on the documents counted here.
     *
     * Taken when the document was posted. A business that withholds when it pays shows nothing here.
     */
    public function withheldOnDocuments(): Metric
    {
        if ($this->refused !== null) {
            return $this->refused;
        }

        $sum = new MoneySum($this->books, CurrencyConverter::make());

        foreach ($this->lines as $line) {
            if (! $line['withheld']->isAvailable()) {
                return $line['withheld'];
            }

            $sum->add((string) $line['withheld']->decimal(), $line['code'], CarbonImmutable::parse($line['document']['date']), $line['company']);
        }

        return Metric::summed($sum);
    }

    /** @return array<string, int> how many documents stand in each state */
    public function counts(): array
    {
        $counts = array_fill_keys(self::STATES, 0);

        foreach ($this->lines as $line) {
            $counts[$line['state']]++;
        }

        return $counts;
    }

    /** Whether a document belongs to the base: a rule reaches it, or may. */
    private static function isCounted(array $line): bool
    {
        return ! in_array($line['state'], [self::NO_COUNTRY, self::NOT_COVERED], true);
    }

    /** A stretch in which nothing was payable needs no rate, and any whose rate is settled answers nought. */
    private function nothingWasPayable(): Metric
    {
        $stretches = $this->rates->rates->stretches;

        foreach ($stretches as $stretch) {
            $asked = $this->rates->on($stretch, null, null);

            if ($asked['settled'] !== null || $this->rates->turnOnThePayment()) {
                $rate = $asked['settled'];

                return $this->asAnEstimate(Money::zero($this->currency->code), $rate === null ? [] : [[
                    'rule_key' => $rate['rule_key'], 'rule_version_id' => $rate['rule_version_id'], 'pack_version' => $rate['pack_version'],
                    'rate' => $rate['rate'], 'from' => $stretch['from'], 'to' => $stretch['to'], 'base' => Money::zero($this->books)->toResponseString(),
                ]]);
            }
        }

        $asked = $this->rates->on($stretches[0], null, null);

        return $this->notSettled(['why' => $asked['why'], 'meta' => $asked['meta'], 'from' => $stretches[0]['from'], 'to' => $stretches[0]['to']]);
    }

    /** @param  array{why: array{0: string, 1: string}, meta: array<string, mixed>, from: string, to: string}  $line */
    private function notSettled(array $line): Metric
    {
        [$why, $whyAr] = $line['why'];
        $changes = count($this->rates->rates->stretches) > 1;

        return Metric::unavailable(
            Unavailable::RATE_NOT_SETTLED,
            $changes ? PeriodName::between($line['from'], $line['to'], 'en').': '.$why : $why,
            $line['meta'],
            $changes ? PeriodName::between($line['from'], $line['to'], 'ar').': '.$whyAr : $whyAr,
        );
    }

    /**
     * The base cut by the stretch and the rate each part was taken at.
     *
     * @param  list<Line>  $lines
     * @return list<array<string, mixed>>
     */
    private function parts(array $lines): array
    {
        $parts = [];

        foreach ($lines as $line) {
            if ($line['settled'] === null) {
                continue;
            }

            $applied = $line['treaty'] !== null && $line['treaty']['state'] === TreatyClaims::APPLIED ? $line['treaty'] : null;
            $rate = $line['settled'];
            $key = implode('|', [$line['from'], $rate['rule_version_id'], $applied['treaty_version_id'] ?? '', $applied['rate'] ?? '']);

            $parts[$key] ??= ['of' => [], 'is' => [
                'rule_key' => $rate['rule_key'], 'rule_version_id' => $rate['rule_version_id'], 'pack_version' => $rate['pack_version'],
                'rate' => $applied['rate'] ?? $rate['rate'], 'from' => $line['from'], 'to' => $line['to'],
                ...($applied === null ? [] : ['treaty_version_id' => $applied['treaty_version_id']]),
            ]];
            $parts[$key]['of'][] = $line;
        }

        return array_values(array_map(fn (array $part): array => [
            ...$part['is'], 'base' => $this->added($part['of'])->total()->toResponseString(),
        ], $parts));
    }

    /** @param  list<array<string, mixed>>  $parts */
    private function asAnEstimate(Money $amount, array $parts): Metric
    {
        $one = count(array_unique(array_column($parts, 'rule_version_id'))) === 1 && count(array_unique(array_column($parts, 'rate'))) === 1 ? $parts[0] : null;
        $changed = count(array_unique(array_column($parts, 'from'))) > 1;
        $relieved = array_filter($parts, static fn (array $part): bool => isset($part['treaty_version_id'])) !== [];

        return Metric::estimated(
            $amount,
            'The approved rate applied to a base derived from recorded supplier documents. The base '
                .'is itself an estimate, so this carries that uncertainty too.'
                .($changed ? ' The rate changed inside this period, and each document is taken at the rate of its own date.' : '')
                .($relieved ? ' Where a treaty\'s lower rate was settled for a supplier, that rate is used.' : ''),
            [
                ...($one === null ? [] : [
                    'rule_version_id' => $one['rule_version_id'],
                    'rule_key' => $one['rule_key'],
                    'rate' => $one['rate'],
                ]),
                'parts' => $parts,
            ],
            'النسبة المعتمدة مطبَّقة على وعاء مشتقّ من مستندات موردين مسجَّلة. والوعاء نفسه تقدير، '
                .'فيحمل هذا الرقم عدم اليقين ذاته.'
                .($changed ? ' وقد تغيّرت النسبة خلال هذه الفترة، فأُخذ كل مستند بنسبة تاريخه.' : '')
                .($relieved ? ' وحيث حُسمت لمورّد نسبة المعاهدة الأقل، أُخذ بها.' : ''),
        );
    }

    /** @param  iterable<Line>  $lines */
    private function added(iterable $lines): MoneySum
    {
        $sum = new MoneySum($this->books, CurrencyConverter::make());

        foreach ($lines as $line) {
            $sum->add($line['amount'], $line['code'], CarbonImmutable::parse($line['document']['date']), $line['company']);
        }

        return $sum;
    }

    /** @return Line */
    private static function line(stdClass $row, WithholdingRates $rates, TaxCurrency|Metric $in, TreatyClaims $treaties): array
    {
        $date = CarbonImmutable::parse((string) $row->invoice_date)->toDateString();
        $stretch = $rates->stretchOf($date);
        $country = strtoupper(trim((string) $row->country));
        $supplier = $row->supplier_id === null ? null : (int) $row->supplier_id;
        $kind = $supplier === null ? null : $treaties->kindFor($supplier, $date);

        $line = [
            'document' => [
                'id' => (int) $row->id, 'number' => $row->name, 'date' => $date,
                'is_credit' => $row->move_type === 'in_refund', 'payment_state' => $row->payment_state,
            ],
            'supplier' => ['id' => $supplier, 'name' => $row->supplier, 'country' => $country === '' ? null : $country],
            'paid_for' => $kind,
            'amount' => (string) $row->amount,
            'code' => (string) $row->code,
            // Whose books it is in, so that it is converted at the rates those books hold.
            'company' => (int) $row->company_id,
            'base' => Metric::ok(Money::of((string) $row->amount, (string) $row->code)),
            'state' => self::NO_COUNTRY,
            'settled' => null, 'domestic_rate' => null, 'treaty' => null, 'why' => null, 'meta' => [], 'working' => null,
            'withheld' => self::withheldOn($row),
            'from' => $stretch['from'], 'to' => $stretch['to'],
        ];

        if ($country === '') {
            return $line;
        }

        $asked = $rates->on($stretch, $country, $kind);
        $settled = $asked['settled'];

        if ($settled === null) {
            return [...$line, 'state' => $asked['covered'] ? self::OPEN : self::NOT_COVERED, 'why' => $asked['why'], 'meta' => $asked['meta']];
        }

        $treaty = $supplier === null || $settled['rate'] === null
            ? null
            : $treaties->on($supplier, $country, $date, $line['amount'], $line['code'], $settled['rate']);
        $rate = $treaty['rate'] ?? $settled['rate'];

        return [
            ...$line,
            'state' => $rate === null || BigDecimal::of($rate)->isZero() ? self::NOTHING : self::WITHHELD,
            'settled' => $settled,
            'domestic_rate' => $settled['rate'],
            'treaty' => $treaty,
            'working' => $in instanceof Metric ? $in : self::workedAt(
                $line, $in,
                ($treaty['rate'] ?? null) === null ? $settled : [...$settled, 'rate' => $rate, 'relief' => self::asARelief($treaty, $settled)],
            ),
        ];
    }

    /**
     * What one document comes to at a percentage other than the one it was given.
     *
     * @param  Line  $line
     */
    public function taxAt(array $line, string $rate): Metric
    {
        $worked = $this->currency instanceof TaxCurrency && $line['settled'] !== null
            ? self::workedAt($line, $this->currency, [...$line['settled'], 'rate' => $rate]) : null;

        return match (true) {
            $worked instanceof TaxWorking => Metric::ok($worked->tax),
            $worked instanceof Metric => $worked,
            $this->currency instanceof Metric => $this->currency,
            default => Metric::unavailable(Unavailable::RATE_NOT_SETTLED),
        };
    }

    /**
     * @param  Line  $line
     * @param  array<string, mixed>  $settled
     */
    private static function workedAt(array $line, TaxCurrency $in, array $settled): TaxWorking|Metric
    {
        return TaxWorking::at(
            [['amount' => $line['amount'], 'code' => $line['code'], 'date' => $line['document']['date'], 'company_id' => $line['company']]],
            ['kind' => 'supplier_documents', 'count' => 1, 'ids' => [$line['document']['id']]],
            $in, $settled,
        );
    }

    /**
     * The treaty as a working names what stands in place of a rate.
     *
     * @param  array<string, mixed>  $treaty
     * @param  array<string, mixed>  $settled
     * @return array<string, mixed>
     */
    private static function asARelief(array $treaty, array $settled): array
    {
        return [
            'rule_key' => 'treaty', 'rule_version_id' => $treaty['treaty_version_id'], 'pack_version' => null,
            'title' => implode(', ', array_filter([$treaty['title'], $treaty['article']])), 'title_ar' => implode('، ', array_filter([$treaty['title_ar'], $treaty['article']])),
            'scope' => 'treaty', 'treatment' => TaxRelief::REDUCED, 'rate' => $treaty['rate'],
            'in_place_of' => array_intersect_key($settled, array_flip(['rate', 'rule_key', 'rule_version_id', 'title', 'title_ar'])),
        ];
    }

    /** What the document's own tax lines hold back, or why that is not known. */
    private static function withheldOn(stdClass $row): Metric
    {
        if ((int) $row->tax_lines === 0 && ! BigDecimal::of((string) ($row->amount_tax ?? '0'))->isZero()) {
            return Metric::unavailable(
                Unavailable::TAX_LINES_NOT_MIRRORED,
                'This document carries tax and its tax lines are missing.', [],
                'يحمل هذا المستند ضريبة وسطورها الضريبية ناقصة.',
            );
        }

        return Metric::ok(Money::of((string) ($row->held_back ?? '0'), (string) $row->code));
    }

    /**
     * The supplier documents of these books and days that Odoo still holds.
     *
     * What was payable is the column in the currency of the books with its sign turned round: Odoo
     * signs a bill negative and a credit note positive. The supplier is the business a document's
     * contact belongs to, matched on its number and on the account, because an Odoo number is one
     * account's own.
     *
     * @param  list<int>  $companies
     * @param  string|null  $leavingOut  a country whose suppliers are not wanted
     * @return Collection<int, stdClass>
     */
    private static function documents(array $companies, string $from, string $to, ?string $leavingOut): Collection
    {
        $country = self::COUNTRY;

        return self::read($companies, $from, $to)
            ->selectRaw(
                'i.id, i.name, i.move_type, i.invoice_date, i.payment_state, i.company_id, i.amount_tax, i.company_currency_code as code, '
                .'-i.amount_untaxed_signed as amount, coalesce(b.id, p.id) as supplier_id, coalesce(b.name, p.name, i.partner_name) as supplier, '
                ."{$country} as country, "
                .'(select count(*) from invoice_taxes t where t.invoice_id = i.id and t.removed_at is null) as tax_lines, '
                .'(select -sum(t.tax_amount_company * t.sign) from invoice_taxes t join tax_category_assignments d on d.tax_id = t.tax_id '
                .'where t.invoice_id = i.id and t.removed_at is null and d.category = ?) as held_back',
                [PostedTax::WITHHELD],
            )
            ->when($leavingOut !== null, static fn ($q) => $q->whereRaw("{$country} <> ?", [$leavingOut]))
            ->orderBy('i.invoice_date')->orderBy('i.id')
            ->get();
    }

    /** @param  list<int>  $companies */
    private static function documentsAtHome(array $companies, string $from, string $to, string $home): int
    {
        return self::read($companies, $from, $to)->whereRaw(self::COUNTRY.' = ?', [$home])->count();
    }

    /** The country of the business, or of the contact where the business records none. */
    private const COUNTRY = "upper(coalesce(nullif(trim(b.country_code), ''), nullif(trim(p.country_code), ''), ''))";

    /** @param  list<int>  $companies */
    private static function read(array $companies, string $from, string $to): Builder
    {
        return DB::table('invoices as i')
            ->leftJoin('partners as p', static fn ($join) => $join
                ->on('p.odoo_id', '=', 'i.partner_odoo_id')->on('p.odoo_connection_id', '=', 'i.odoo_connection_id'))
            ->leftJoin('partners as b', static fn ($join) => $join
                ->on('b.odoo_id', '=', DB::raw('coalesce(i.commercial_partner_odoo_id, p.commercial_partner_odoo_id, i.partner_odoo_id)'))
                ->on('b.odoo_connection_id', '=', 'i.odoo_connection_id'))
            ->whereIn('i.company_id', $companies)
            ->whereNull('i.removed_at')
            ->whereIn('i.move_type', Invoice::SUPPLIER_TYPES)
            ->where('i.state', 'posted')
            ->whereNotNull('i.invoice_date')
            ->whereBetween('i.invoice_date', [$from, $to]);
    }
}
