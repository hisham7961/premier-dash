<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A site as this installation knows it: whether it may be asked, how often, what its robots file says and how it has answered. */
class ResearchHost extends Model
{
    public const OPEN = 'open';

    public const PAUSED = 'paused';

    public const EXCLUDED = 'excluded';

    /** @var list<string> why a person closed the door to a site */
    public const REASONS = ['its_terms', 'it_asked_us', 'not_trustworthy', 'harmful', 'not_needed', 'being_looked_at'];

    public const ROBOTS_UNREAD = 'unread';

    public const ROBOTS_READ = 'read';

    public const ROBOTS_NONE = 'none';

    public const ROBOTS_UNREADABLE = 'unreadable';

    protected $guarded = ['id'];

    protected $attributes = ['standing' => self::OPEN, 'closed_paths' => '[]', 'robots' => self::ROBOTS_UNREAD, 'kind' => 'unknown',
        'failures' => 0, 'may_render' => true, 'keeps_wording' => true, 'with_subdomains' => false];

    protected function casts(): array
    {
        return [
            'closed_paths' => 'array', 'with_subdomains' => 'boolean', 'may_render' => 'boolean', 'keeps_wording' => 'boolean',
            'standing_since' => 'immutable_datetime', 'robots_read_at' => 'immutable_datetime', 'next_at' => 'immutable_datetime',
            'rests_until' => 'immutable_datetime', 'last_success_at' => 'immutable_datetime', 'last_error_at' => 'immutable_datetime',
            'certificate_until' => 'immutable_datetime', 'certificate_seen_at' => 'immutable_datetime',
        ];
    }

    /** @return HasMany<ResearchPage, $this> */
    public function pages(): HasMany
    {
        return $this->hasMany(ResearchPage::class);
    }

    /** @return HasMany<ResearchVisit, $this> */
    public function visits(): HasMany
    {
        return $this->hasMany(ResearchVisit::class);
    }
}
