<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Intelligence\Comparable\Measure;

/** Something a competitor offers, as a page or a person says it. */
final readonly class ItemDraft
{
    public ?Measure $measure;

    /**
     * @param  array<string, string>  $identifiers  `gtin, mpn, sku`
     * @param  list<string>  $features  as they list them
     * @param  array<string, string>  $limits  of a plan, by their names
     * @param  string|null  $size  of an article, or how many a plan is for
     * @param  string|null  $address  its own page, where it has one
     * @param  Measure|null  $measure  where it is known already, and not to be read out of its name
     */
    public function __construct(
        public string $kind,
        public string $name,
        public ?string $nameAr = null,
        public ?string $brand = null,
        public ?string $category = null,
        public array $identifiers = [],
        ?string $size = null,
        public ?string $period = null,
        public array $features = [],
        public array $limits = [],
        public ?string $address = null,
        ?Measure $measure = null,
    ) {
        $this->measure = $measure ?? Measure::ofAnArticle($size, $name, $nameAr);
    }
}
