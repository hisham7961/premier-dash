<?php

declare(strict_types=1);

namespace App\Domain\Navigation;

/**
 * One place a figure can be opened into, and everything needed to open it honestly.
 *
 * V3 §20 asks each drilldown to declare its target entity, its company and connection scope, the
 * filters that apply, the permission it needs and how navigation behaves. Most of that was already
 * decided — by the route, by its middleware, by the model's own company scope — and was simply
 * never written down anywhere a figure could read it. This is where it is written down.
 */
final class DrilldownTarget
{
    /**
     * @param  string  $id  How a metric or report names this target.
     * @param  string  $route  The named route of the list endpoint.
     * @param  string|null  $detailRoute  The named route of one record's page, where there is one.
     * @param  string  $permission  The permission that route's own middleware requires. Checked
     *                              against the route by `DrilldownRegistryTest`, so this can never
     *                              promise a reader a destination the router will refuse them.
     * @param  array<string, string>  $filters  Dimension id => the query parameter that narrows the
     *                                          list to one value of it. Only parameters taking a
     *                                          single scalar are mapped; see the registry's note.
     * @param  bool  $ranged  Whether the list takes `from` and `to`, so a figure's period carries
     *                        over. A balance has no period and takes neither.
     * @param  array<string, string>  $fixed  Query parameters this target always sends, whatever
     *                                        the figure was grouped by. Two targets can share one
     *                                        route and differ only in these: the transfers list
     *                                        answers "every transfer" and "the ones that came
     *                                        back" from the same endpoint, and a returns figure
     *                                        that opened the first would hand the reader a list its
     *                                        own total is a small part of.
     * @param  string|null  $under  What the address itself names before the record, by the name the
     *                              route has for it. A legal paper is read under its company, and
     *                              nowhere else.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly string $labelAr,
        public readonly string $route,
        public readonly ?string $detailRoute,
        public readonly string $permission,
        public readonly array $filters = [],
        public readonly bool $ranged = true,
        public readonly array $fixed = [],
        public readonly ?string $under = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'label' => $this->label,
            'label_ar' => $this->labelAr,
            'route' => $this->route,
            'detail_route' => $this->detailRoute,
            'permission' => $this->permission,
            'filters' => $this->filters,
            'ranged' => $this->ranged,
            'fixed' => $this->fixed,
            'under' => $this->under,
        ];
    }
}
