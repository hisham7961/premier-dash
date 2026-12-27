<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing\Watch;

use App\Domain\Enterprise\Marketing\AdAccounts;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Enterprise\Marketing\Attention;
use App\Domain\Intelligence\Insights\Insight;

/** Advertisements each person sees more often while fewer click, with nothing else that explains it as well. */
final class PeopleTireOfIt extends OverAdvertising
{
    protected const USUAL = ['at_most' => '5'];

    public function __construct(AdAccounts $accounts, private readonly Attention $attention)
    {
        parent::__construct($accounts);
    }

    public function key(): string
    {
        return 'ad_people_tire_of_it';
    }

    protected function look(AdFigures $figures): array
    {
        return array_map(fn (array $one): Insight => $this->found('fatigue', $one['said'], Insight::NOTABLE, 'creatives', ['percent' => (string) $one['of']['moved']['ad_click_rate'], 'days' => $one['of']['days']],
            abs((float) (string) $one['of']['moved']['ad_click_rate']), $one['of']['key'], Insight::DOWN), array_slice($this->attention->tired($figures), 0, (int) $this->at('at_most')));
    }
}
