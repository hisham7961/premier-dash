<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Domain\Analytics\Kpi\CustomerProducts;
use Illuminate\Validation\Rule;

/**
 * One customer's products: the analytics range and currency, plus which invoices to read.
 *
 * Extends {@see AnalyticsRequest} rather than restating its rules, so the value of what this
 * customer takes is computed over exactly the range, currency and tax basis the tiles above the
 * tab are computed over. Two panels on one screen quietly disagreeing about the period is how an
 * owner stops trusting both.
 *
 * Its own class and not {@see CustomerListRequest}, although the two share a URL prefix, because
 * the list's rules are the list's: `page`, `per_page`, `sort`, `direction`, `search` and `view`
 * decide a page of customers and none of them decides anything here. They were briefly borrowed
 * and the cost was visible immediately — `premier:openapi` derives an operation's query
 * parameters from the request class, so the published contract advertised paging and a sort
 * order on an endpoint that has neither, which is the kind of documented-but-absent parameter a
 * client is written against and then found wanting.
 */
class CustomerProductsRequest extends AnalyticsRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            /*
             * Which invoices the answer is about: the whole trading history, or the range the
             * page is filtered to. Validated rather than coerced in the controller so an unknown
             * word is a 422 naming the field, not a silent fall back to the default — a reader
             * who asked for `basis=lifetime` would otherwise be shown the all-time list with
             * nothing to tell them it was not the list they asked for.
             */
            'basis' => ['sometimes', Rule::in(CustomerProducts::BASES)],
            /*
             * How many products to return, biggest by value first. Overrides the analytics
             * default of 100 only in its ceiling: the answer is one row per product this customer
             * has ever bought, which for a distributor's largest account is a catalogue rather
             * than a page.
             */
            'limit' => ['sometimes', 'integer', 'min:1', 'max:'.CustomerProducts::MAX_LIMIT],
        ];
    }
}
