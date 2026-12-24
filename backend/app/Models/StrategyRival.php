<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\GoesIntoAnother;
use App\Models\Concerns\LegalEntityScoped;
use App\Models\Concerns\ReadWithItsNeeds;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a competitor is to one company, beside its row in the book of outside parties. */
class StrategyRival extends Model
{
    use GoesIntoAnother;
    use LegalEntityScoped;
    use ReadWithItsNeeds;

    public const DIRECT = 'direct';

    public const INDIRECT = 'indirect';

    public const ASPIRATIONAL = 'aspirational';

    public const KINDS = [self::DIRECT, self::INDIRECT, self::ASPIRATIONAL];

    protected $attributes = ['terms_disputed' => '[]'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['said_at' => 'immutable_datetime', 'out_of_date_since' => 'immutable_datetime', 'worked_because' => 'array', 'terms_at' => 'immutable_datetime', 'terms_disputed' => 'array'];
    }

    public function party(): BelongsTo
    {
        return $this->belongsTo(StrategyParty::class, 'strategy_party_id');
    }

    public function score(): BelongsTo
    {
        return $this->belongsTo(StrategyScore::class, 'fit_score_id');
    }

    public function saidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'said_by')->withTrashed();
    }

    public function termsBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'terms_by')->withTrashed();
    }

    /**
     * What holds for a price that does not say it itself. Where two things were said of two who are one, nothing does
     * until a person says which.
     *
     * @param  'tax'|'shipping'  $term
     */
    public function holdsFor(string $term): string
    {
        return in_array($term, $this->terms_disputed, true) ? 'unknown' : ($this->getAttribute($term) ?? 'unknown');
    }
}
