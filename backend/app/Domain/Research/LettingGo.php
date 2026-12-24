<?php

declare(strict_types=1);

namespace App\Domain\Research;

use App\Models\ResearchPageVersion;
use App\Models\ResearchVisit;
use Illuminate\Support\Facades\DB;

/** Lets go of what may not be kept for ever: the wording of pages after its time, and old lines of visits. */
final class LettingGo
{
    /** @return array{wordings: int, visits: int} how many of each were let go */
    public function run(): array
    {
        // The wording a page still has counts from the day it was last seen there, an older one from the
        // day it was read.
        $wordings = ResearchPageVersion::query()->whereNotNull('wording')->where('wording_until', '<', now()->toDateString())
            ->whereNotExists(static fn ($query) => $query->select(DB::raw(1))->from('research_pages')
                ->whereColumn('research_pages.id', 'research_page_versions.research_page_id')
                ->whereRaw('research_pages.read_at + (research_page_versions.wording_until - research_page_versions.observed_at::date) * interval \'1 day\' >= ?', [now()->utc()])
                ->whereRaw('not exists (select 1 from research_page_versions later where later.research_page_id = research_pages.id and later.number > research_page_versions.number)'))
            ->update(['wording' => null, 'links' => '[]']);

        return [
            'wordings' => $wordings,
            'visits' => ResearchVisit::query()->where('at', '<', now()->subDays(max(1, (int) config('premier.research.visit_days'))))->delete(),
        ];
    }
}
