<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\PartOfAGroupRecord;
use App\Models\Concerns\ReadByHolders;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One company in one version of a group's structure.
 *
 * `ownership` is the share of it that belongs to the group in the end, whoever stands in between.
 * Control and ownership are two facts, and somebody with a smaller share can control a company.
 */
class ConsolidationMember extends Model implements ReadByHolders
{
    use PartOfAGroupRecord;

    public const HEAD = 'head';

    public const CONTROLLED = 'controlled';

    public const JOINT = 'joint';

    public const INFLUENCE = 'influence';

    public const NONE = 'none';

    public const CONTROLS = [self::HEAD, self::CONTROLLED, self::JOINT, self::INFLUENCE, self::NONE];

    /** All of it, with the share of outside owners stated. */
    public const FULL = 'full';

    /** The group's share of every figure. */
    public const PROPORTIONATE = 'proportionate';

    /** The group's share of its net worth and of its result, each as one line. */
    public const EQUITY = 'equity';

    /** On the list and left out of the figures, for the reason that is given. */
    public const EXCLUDED = 'excluded';

    public const METHODS = [self::FULL, self::PROPORTIONATE, self::EQUITY, self::EXCLUDED];

    /** @var array<string, list<string>> the ways each kind of control may be taken in */
    public const METHODS_OF = [
        self::HEAD => [self::FULL],
        self::CONTROLLED => [self::FULL, self::EXCLUDED],
        self::JOINT => [self::PROPORTIONATE, self::EQUITY, self::EXCLUDED],
        self::INFLUENCE => [self::EQUITY, self::EXCLUDED],
        self::NONE => [self::EXCLUDED],
    ];

    /** Another company of the group carries what was paid for this one, so an entry has to take it out. */
    public const CARRIED = 'carried';

    /** None does, and there is nothing to take out. */
    public const NOT_CARRIED = 'not_carried';

    public const INVESTMENTS = [self::CARRIED, self::NOT_CARRIED];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['joined_on' => 'immutable_date', 'left_on' => 'immutable_date'];
    }

    public static function partOf(): string
    {
        return ConsolidationStructure::class;
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
