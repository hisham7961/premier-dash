<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Scopes\OnesOwnScope;
use Illuminate\Database\Eloquent\Model;

/**
 * How one person likes it: a wish about form, order or rhythm. It is there for that person alone, is no fact and
 * opens nothing. With no office it holds in every office of theirs.
 *
 * @property int $user_id
 * @property int|null $office_id
 */
class WorkforcePreference extends Model
{
    public const LANGUAGE = 'language';

    public const FORMAT = 'format';

    public const BRIEFING = 'briefing';

    public const PRIORITY = 'priority';

    public const WORKING_RULE = 'working_rule';

    public const DECISION = 'decision';

    /** @var list<string> */
    public const KINDS = [self::LANGUAGE, self::FORMAT, self::BRIEFING, self::PRIORITY, self::WORKING_RULE, self::DECISION];

    /** Of these there is one in one place: a new wish takes the place of the last. @var list<string> */
    public const ONE_OF = [self::LANGUAGE, self::FORMAT, self::BRIEFING];

    protected $table = 'workforce_preferences';

    protected $guarded = ['id'];

    protected static function booted(): void
    {
        static::addGlobalScope(new OnesOwnScope);
    }

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
