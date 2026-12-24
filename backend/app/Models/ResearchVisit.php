<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One attempt at a site: when, with what result, and what it took. Never for whom. */
class ResearchVisit extends Model
{
    public const PAGE = 'page';

    public const ROBOTS = 'robots';

    public const RENDER = 'render';

    /** An address that held the words of a search. Only the host is noted. */
    public const SEARCH = 'search';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<ResearchHost, $this> */
    public function host(): BelongsTo
    {
        return $this->belongsTo(ResearchHost::class, 'research_host_id');
    }

    /** @return BelongsTo<ResearchPage, $this> */
    public function page(): BelongsTo
    {
        return $this->belongsTo(ResearchPage::class, 'research_page_id');
    }
}
