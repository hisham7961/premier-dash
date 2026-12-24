<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A public list the free search looks through: a feed, a site map, a page of links, or a search a site offers openly. */
final class ResearchList extends Model
{
    public const FEED = 'feed';

    public const SITE_MAP = 'site_map';

    public const PAGE = 'page';

    public const OPEN_SEARCH = 'open_search';

    public const KINDS = [self::FEED, self::SITE_MAP, self::PAGE, self::OPEN_SEARCH];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_on' => 'boolean', 'read_at' => 'immutable_datetime'];
    }
}
