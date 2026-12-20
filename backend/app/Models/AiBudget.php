<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Analytics\Support\BusinessTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A ceiling on AI spending over a window.
 *
 * Nothing is enforced until the owner sets one. That is deliberate: a default budget invented
 * on their behalf either blocks work they wanted or permits spending they never agreed to, and
 * there is no number that is right for both.
 */
class AiBudget extends Model
{
    use HasFactory;

    public const GLOBAL = 'global';

    public const PER_USER = 'user';

    public const DAILY = 'daily';

    public const MONTHLY = 'monthly';

    protected $guarded = ['id'];

    protected $attributes = ['period' => self::MONTHLY, 'is_enabled' => true];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * When the current window began.
     *
     * In the business timezone, not UTC. A monthly budget that resets at 3am local time has
     * two days in the month where "this month" means something different to the owner than to
     * the database, and the one time anybody checks is the day it matters.
     */
    public function windowStart(?CarbonImmutable $now = null): CarbonImmutable
    {
        $now = ($now ?? CarbonImmutable::now())->timezone(BusinessTime::zone());

        return $this->period === self::DAILY ? $now->startOfDay() : $now->startOfMonth();
    }
}
