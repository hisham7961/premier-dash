<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

/**
 * The documents of some books that fall under one place abroad, and the ones nobody can place.
 *
 * A document that is still open is in neither place's figures. It is counted, and beside it stands why.
 */
final readonly class DocumentsThere
{
    /** What says that a document falls there. */
    public const BY_A_RULE = 'approved_rule';

    public const BY_A_PERSON = 'recorded_place';

    public const BY_THE_BOOKS = 'fiscal_position';

    /** Read for a sales tax alone, which is charged where the customer is. */
    public const BY_THE_ADDRESS = 'customer_address';

    /** @var list<string> */
    public const SAID_BY = [self::BY_A_RULE, self::BY_A_PERSON, self::BY_THE_BOOKS, self::BY_THE_ADDRESS];

    /**
     * @param  list<int>  $sales
     * @param  list<int>  $purchases
     * @param  list<int>  $openSales
     * @param  list<int>  $openPurchases
     * @param  array<string, int>  $saidBy  how many of the sales each of the above placed
     * @param  int  $withoutACountry  of the open sales, those whose customer has no country on record
     * @param  bool  $areTooMany  more were open than are put to the rules at once, so they were put to none
     */
    public function __construct(
        public RegisteredPlace $place,
        public array $sales,
        public array $purchases,
        public array $openSales,
        public array $openPurchases,
        public array $saidBy,
        public int $withoutACountry = 0,
        public bool $areTooMany = false,
    ) {}

    public function salesOnly(): SoldTo
    {
        return SoldTo::on($this->sales, $this->place->country());
    }

    /** @return array{0: string, 1: string} why there is nothing for a rate to apply to */
    public function nothingSold(): array
    {
        [$name, $nameAr] = $this->place->names();
        [$open, $openAr] = $this->whyOpen() ?? ['', ''];

        return [
            trim('No posted sale of this period is settled to fall under '.$name.', so there is nothing for a rate to apply to. '.$open),
            trim('لم يُحسم خضوع أي مبيعات مرحَّلة في هذه الفترة لـ'.$nameAr.'، فلا شيء تنطبق عليه نسبة. '.$openAr),
        ];
    }

    /**
     * Why the open ones are open, in both languages, or null where none is.
     *
     * @return array{0: string, 1: string}|null
     */
    public function whyOpen(bool $ofSales = true): ?array
    {
        $count = count($ofSales ? $this->openSales : $this->openPurchases);

        if ($count === 0) {
            return null;
        }

        [$name, $nameAr] = $this->place->names();
        $why = $this->place->tax === TaxType::SALES ? [
            'Whether these documents fall under '.$name.' is not settled: '.$count.'. The customer has no country on record, or the rules that say where the sale is made contradict each other.',
            'لم يُحسم هل تخضع هذه المستندات لـ'.$nameAr.'، وعددها '.$count.'. فالعميل بلا دولة مسجَّلة، أو تتعارض القواعد التي تحدد مكان البيع.',
        ] : [
            'Whether these documents fall under '.$name.' is not settled: '.$count.'. No approved rule answers it, nobody recorded the place, and they carry no fiscal position with a tax number of that country.',
            'لم يُحسم هل تخضع هذه المستندات لـ'.$nameAr.'، وعددها '.$count.'. فلا قاعدة معتمدة تجيب، ولم يسجّل أحد المكان، ولا تحمل وضعاً ضريبياً برقم ضريبي في تلك الدولة.',
        ];

        if ($this->place->isOneOfSeveral()) {
            $why = [
                $why[0].' The business is registered in more than one part of that country, and a record that names the country does not say which part.',
                $why[1].' والمنشأة مسجَّلة في أكثر من جزء من تلك الدولة، والسجل الذي يسمّي الدولة لا يبيّن أي جزء منها.',
            ];
        }

        if ($ofSales && $this->withoutACountry > 0) {
            $why = [
                $why[0].' Of these, the customer has no country on record on '.$this->withoutACountry.'.',
                $why[1].' ومنها '.$this->withoutACountry.' لم تُسجَّل دولة عميلها.',
            ];
        }

        return $this->areTooMany ? [
            $why[0].' There are too many to put to the rules at once: ask about a shorter period.',
            $why[1].' وعددها أكبر من أن يُعرض على القواعد دفعة واحدة، فاختر فترة أقصر.',
        ] : $why;
    }

    /** @return array<string, mixed> how many there are and what placed them, for a page */
    public function counted(): array
    {
        $why = $this->whyOpen();

        return [
            'sales' => count($this->sales),
            'said_by' => $this->saidBy,
            'open_sales' => count($this->openSales),
            'without_a_country' => $this->withoutACountry,
            'why_open' => $why === null ? null : ['en' => $why[0], 'ar' => $why[1]],
            'purchases' => count($this->purchases),
            'open_purchases' => count($this->openPurchases),
        ];
    }
}
