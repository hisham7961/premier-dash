<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Tax\PlaceMeasure;
use App\Domain\Money\Money;
use App\Domain\Support\Figures;
use App\Models\Concerns\FoundByGrant;
use App\Models\Concerns\KeptOverOneBook;
use App\Models\Concerns\LegalEntityScoped;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What one thing came to in one place, for one period of one set of books, as somebody recorded it.
 *
 * @property int $id
 * @property string $measure one of {@see PlaceMeasure}
 * @property string $here may be below nought only for a profit, which is then a loss
 * @property ?string $everywhere the same for all places together; a profit has none beside it
 */
class LegalTaxPlaceFigure extends Model
{
    use FoundByGrant;
    use KeptOverOneBook;
    use LegalEntityScoped;

    protected $fillable = [
        'legal_entity_id', 'company_id', 'jurisdiction_id', 'period_from', 'period_to',
        'measure', 'here', 'everywhere', 'currency_code', 'basis', 'recorded_by', 'recorded_at',
    ];

    protected function casts(): array
    {
        return [
            'period_from' => 'date', 'period_to' => 'date',
            'recorded_at' => 'datetime', 'removed_at' => 'datetime',
            'here' => 'decimal:6', 'everywhere' => 'decimal:6',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    /** @return BelongsTo<Jurisdiction, $this> */
    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeStanding(Builder $query): void
    {
        $query->whereNull('removed_at');
    }

    /** What is there, where it is an amount. */
    public function money(): Money
    {
        return Money::of((string) $this->here, (string) $this->currency_code);
    }

    /** One of its two figures as it is sent: in the places of its currency, or a number without needless noughts. */
    public function plain(string $which): ?string
    {
        $value = $this->{$which};

        return match (true) {
            $value === null => null,
            $this->measure === PlaceMeasure::PEOPLE => (string) BigDecimal::of((string) $value)->strippedOfTrailingZeros(),
            default => Money::of((string) $value, (string) $this->currency_code)->toResponseString(),
        };
    }

    /** @return array{0: string, 1: string} what is there and what there is of it everywhere, for a sentence in either language */
    public function inFigures(): array
    {
        return array_map(fn (string $which): string => (string) Figures::inline($this->measure === PlaceMeasure::PEOPLE
            ? Figures::group((string) $this->plain($which))
            : Figures::money((string) $this->{$which}, (string) $this->currency_code)), ['here', 'everywhere']);
    }
}
