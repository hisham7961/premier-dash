<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Governance;

use App\Domain\Workforce\Costs\WorkLimits;
use App\Domain\Workforce\Staff\Terms;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOrder;

/**
 * The brands and the activities a piece of work is about, for the rules an office sets for one of them. Work names
 * them in what it was given (`activity`, and a brand among its records or its sources), and so does every piece it
 * was cut from. Where none of these says one, the terms of the employee do: whoever works for two brands alone works
 * for each of them until somebody says which.
 */
final readonly class WhatItIsAbout
{
    /** What a record or a source of an order is called when it is a brand. */
    public const BRAND = ['brand', 'strategy_brand'];

    /**
     * @param  list<int>  $brands  numbers of `strategy_brands`
     * @param  list<string>  $activities  keys of `ActivityRegistry`
     */
    public function __construct(public array $brands, public array $activities) {}

    public static function of(?WorkforceDeployment $deployment, ?WorkforceOrder $order): self
    {
        [$brands, $activities] = [[], []];

        foreach (self::upwards($order) as $one) {
            $activities[] = $one->input['activity'] ?? null;

            foreach ([...(array) ($one->input['records'] ?? []), ...(array) ($one->sources ?? [])] as $record) {
                in_array($record['type'] ?? null, self::BRAND, true) && is_numeric($record['id'] ?? null) && $brands[] = (int) $record['id'];
            }
        }

        $terms = Terms::read($deployment?->version->terms ?? []);
        $activities = array_values(array_unique(array_filter($activities, is_string(...))));

        return new self($brands === [] ? $terms->brands : array_values(array_unique($brands)), $activities === [] ? $terms->activities : $activities);
    }

    /** @return list<WorkforceOrder> */
    private static function upwards(?WorkforceOrder $order): array
    {
        return $order === null ? [] : WorkforceOrder::query()->whateverTheOffice()->whateverItNeeds()->where('office_id', $order->office_id)->whereKey(WorkLimits::chainOf($order))->orderBy('id')->get()->all();
    }
}
