<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Research\Limits\Errand;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One AI call's money, through its three states.
 *
 * `reserved` is written before the request goes out and is what makes the budget a gate rather
 * than a report. `settled` carries what it actually cost. `released` is a call that never
 * happened — a refusal, a timeout before the gateway took it — and its hold goes back.
 *
 * A settled row with `cost_known` false is the honest record of a call the gateway never
 * priced: the estimate stands as the charge, and the figure is marked as not measured so a
 * report of spending can say how much of itself it is sure about.
 */
class AiSpend extends Model
{
    use HasFactory;

    public const RESERVED = 'reserved';

    public const SETTLED = 'settled';

    public const RELEASED = 'released';

    /** What a row counts against a budget, as {@see self::charge()} has it, and the words it took or may take. */
    public const CHARGE = 'case when cost_known then coalesce(actual_cost, estimated_cost) else estimated_cost end';

    public const TOKENS = 'case when state = \'settled\' and num_nonnulls(prompt_tokens, completion_tokens) > 0 then coalesce(prompt_tokens, 0) + coalesce(completion_tokens, 0) else coalesce(tokens_held, 0) end';

    /** A hold older than this was abandoned by a request that died. */
    private const GIVEN_UP_AFTER_MINUTES = 15;

    /** The table is `ai_spend`: spend is already a mass noun, and `ai_spends` reads as a verb. */
    protected $table = 'ai_spend';

    protected $guarded = ['id'];

    protected $attributes = ['state' => self::RESERVED, 'cost_known' => false];

    protected function casts(): array
    {
        return [
            'cost_known' => 'boolean',
            'reserved_at' => 'datetime',
            'settled_at' => 'datetime',
            'units' => 'array',
            'workforce_orders' => 'array',
            'workforce_projects' => 'array',
            'calls' => 'integer',
            'billed_at' => 'datetime',
        ];
    }

    public static function givenUpBefore(): CarbonImmutable
    {
        return CarbonImmutable::now()->subMinutes(self::GIVEN_UP_AFTER_MINUTES);
    }

    /**
     * What counts against a budget: money spent, and money held for a call under way, which is going to be
     * gone. Counting only settled rows is how a burst of requests passes a limit none of them exceeded. A hold
     * that was given up counts only where an answer had come in before, or where it was for the work of an employee:
     * nobody waited for that answer, so nobody can say that it cost nothing.
     *
     * @param  Builder<self>  $rows
     */
    public function scopeCounted(Builder $rows): void
    {
        $rows->where(static fn (Builder $any) => $any->where('state', self::SETTLED)->orWhere(static fn (Builder $held) => $held->where('state', self::RESERVED)
            ->where(static fn (Builder $still) => $still->where('reserved_at', '>=', self::givenUpBefore())
                ->orWhereNotNull('prompt_tokens')->orWhereNotNull('completion_tokens')->orWhereNotNull('call_id')->orWhereNotNull('workforce_office_id'))));
    }

    /** @return BelongsTo<AiModel, $this> */
    public function model(): BelongsTo
    {
        return $this->belongsTo(AiModel::class, 'ai_model_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Whom it was paid for, or null for a question somebody asked the assistant. */
    public function errand(): ?Errand
    {
        return $this->legal_entity_id === null ? null
            : Errand::ofRow((int) $this->legal_entity_id, (string) $this->module, (string) $this->run_key, $this->watchlist_id === null ? null : (int) $this->watchlist_id);
    }

    /** Whether a bill for it can be entered by hand: nobody priced it, or somebody entered one before. What the gateway measured stands. */
    public function takesABill(): bool
    {
        return $this->state === self::SETTLED && (! $this->cost_known || $this->billed_at !== null);
    }

    /**
     * What stands in the way of this bill. Less than what counts now gives room back to every limit over the call, and
     * that is for an owner, like a budget. The same bill twice is one bill.
     */
    public function whyNoBill(string $usd, string $receipt, User $by): ?string
    {
        return match (true) {
            ! $this->takesABill(), $this->billed_at !== null && $this->receipt === $receipt && self::asBilled($usd)->isEqualTo($this->charge()) => 'not_waiting_for_a_bill',
            self::asBilled($usd)->isLessThan($this->charge()) && ! $by->actsAsOwner() => 'less_is_for_an_owner',
            default => null,
        };
    }

    /** An amount of a bill, in the digits the ledger keeps. */
    public static function asBilled(string $usd): BigDecimal
    {
        return BigDecimal::of($usd)->toScale(6, RoundingMode::Up);
    }

    /** What this row counts against a budget: the real cost if there is one, else the estimate. */
    public function charge(): string
    {
        return (string) ($this->cost_known ? ($this->actual_cost ?? $this->estimated_cost) : $this->estimated_cost);
    }
}
