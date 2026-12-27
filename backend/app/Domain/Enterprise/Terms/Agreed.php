<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms;

use App\Domain\Enterprise\Contracts\AgreedPrice;
use App\Domain\Enterprise\Contracts\Promised;
use App\Domain\Enterprise\Contracts\SaysWhatWasPromised;
use App\Domain\Enterprise\Contracts\WhatWasAgreed;
use App\Domain\Intelligence\Agreements\AgreedRate;
use App\Domain\Legal\RecordPage;
use App\Models\EnterpriseTerm;
use App\Models\User;

/** The one place other pages ask what a contract says. */
final class Agreed implements SaysWhatWasPromised, WhatWasAgreed
{
    /** A day before every contract and one after. */
    private const array EVER = ['0001-01-01', '9999-12-31'];

    public function rates(array $companies, ?User $reader, string $from, string $to): array
    {
        $rates = [];

        foreach (Terms::speaking($companies, $reader, $from, $to, [EnterpriseTerm::COMMISSION, EnterpriseTerm::FEE]) as $one) {
            // What we pay is held against what is taken from us. What somebody pays us is taken by nobody.
            if ($one->connect_source_id !== null && $one->owes === EnterpriseTerm::WE) {
                $rates[] = new AgreedRate(
                    (int) $one->id, $one->connect_source_id, $one->body['per'] ?? 'order', Body::tariff($one), ($one->body['tax'] ?? 'gross') === 'net', $one->holds_from->toDateString(), Terms::lastDay($one), self::where($one), RecordPage::about($one->paper),
                );
            }
        }

        return $rates;
    }

    public function priceOf(int $company, int $supplier, string $article, string $pieces, string $on, ?User $reader): ?AgreedPrice
    {
        foreach (Terms::speaking([$company], $reader, $on, $on, [EnterpriseTerm::PRICE_LIST]) as $one) {
            $price = $one->fabric_entity_id !== null && Bought::supplierOf($one) === $supplier ? PriceTable::priceOf($one, $article, $pieces) : null;

            if ($price !== null) {
                return new AgreedPrice((int) $one->id, $price, $one->body['currency'], $one->body['tax'] === 'net', self::where($one), RecordPage::about($one->paper));
            }
        }

        return null;
    }

    public function services(int $company, ?User $reader): array
    {
        return array_values(array_map(self::promise(...), array_filter(Terms::speaking([$company], $reader, ...[...self::EVER, [EnterpriseTerm::SERVICE]]), static fn (EnterpriseTerm $one): bool => $one->connect_source_id !== null && $one->service_key !== null)));
    }

    public function of(int $company): array
    {
        return $this->services($company, null);
    }

    public static function promise(EnterpriseTerm $one): Promised
    {
        return new Promised(
            $one->connect_source_id, (string) $one->service_key, $one->body['percent'], self::where($one), RecordPage::about($one->paper), from: $one->holds_from->toDateString(), until: Terms::lastDay($one), papers: [(int) $one->legal_document_id], windows: $one->body['windows'] ?? [],
        );
    }

    /** The title of the contract with its clause, for somebody who may open it. */
    public static function where(EnterpriseTerm $one): string
    {
        $title = (string) (app()->getLocale() === 'ar' ? $one->paper?->title_ar ?? $one->paper?->title : $one->paper?->title ?? $one->paper?->title_ar);

        return $one->cited_section === null ? $title : $title.', '.$one->cited_section;
    }
}
