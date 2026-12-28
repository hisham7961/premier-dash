<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What an improvement is worth, in one of five words that are never added to each other: estimated, approved, carried out, measured, verified. Only the last is money that was really won or lost. */
class EnterpriseValue extends Model
{
    use LegalEntityScoped;

    public const ESTIMATED = 'estimated';

    public const APPROVED = 'approved';

    public const CARRIED_OUT = 'carried_out';

    /** Read from the figure after its days. Nobody has looked at it yet. */
    public const MEASURED = 'measured';

    public const VERIFIED = 'verified';

    public const KINDS = [self::ESTIMATED, self::APPROVED, self::CARRIED_OUT, self::MEASURED, self::VERIFIED];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'version' => 'integer', 'amount_from' => 'decimal:6', 'amount_to' => 'decimal:6', 'cost' => 'decimal:6', 'ground' => 'array', 'moved_to' => 'array', 'from_day' => 'immutable_date', 'until_day' => 'immutable_date',
            'written_at' => 'immutable_datetime', 'moved_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime',
        ];
    }

    public function money(): string
    {
        return trim((string) $this->currency);
    }

    /** @return BelongsTo<EnterpriseImprovement, $this> */
    public function improvement(): BelongsTo
    {
        return $this->belongsTo(EnterpriseImprovement::class, 'enterprise_improvement_id');
    }

    /** @return BelongsTo<User, $this> */
    public function writer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'written_by')->withTrashed();
    }
}
