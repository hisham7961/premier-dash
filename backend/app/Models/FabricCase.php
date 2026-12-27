<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Fabric\Contracts\Reference;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Two sides that belong together and do not say the same, or one that waits for the other: what was expected, what was
 * seen, what of the difference is known, and whether it is late, wrong or not to be judged. One for one thing.
 */
class FabricCase extends Model
{
    use LegalEntityScoped;

    public const ORDER_INVOICE = 'order_invoice';

    public const INVOICE_PAYMENT = 'invoice_payment';

    public const PAYMENT_PAYOUT = 'payment_payout';

    public const PAYOUT_BANK = 'payout_bank';

    public const REFUND = 'refund';

    public const COD = 'cod';

    public const STOCK = 'stock';

    public const FEE = 'fee';

    public const KINDS = [self::ORDER_INVOICE, self::INVOICE_PAYMENT, self::PAYMENT_PAYOUT, self::PAYOUT_BANK, self::REFUND, self::COD, self::STOCK, self::FEE];

    public const OPEN = 'open';

    /** What is known accounts for all of it: it is on its way, or it was kept back and said so. */
    public const EXPLAINED = 'explained';

    /** Both sides agree now, or there is nothing left to compare. */
    public const SETTLED = 'settled';

    /** A person let the difference stand. */
    public const ACCEPTED = 'accepted';

    /** It was closed, and something new speaks against it. */
    public const REOPENED = 'reopened';

    public const STATES = [self::OPEN, self::EXPLAINED, self::SETTLED, self::ACCEPTED, self::REOPENED];

    public const UNSETTLED = [self::OPEN, self::REOPENED, self::EXPLAINED];

    public const REASONS = ['timing', 'fee', 'fx', 'split', 'reserve', 'discrepancy', 'not_enough_evidence', 'agreed', 'gone'];

    /** A case over all of a day that wait for the same names the day in place of a number. */
    public const OF_A_DAY = 'day:';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return [
            'parts' => 'array', 'evidence' => 'array', 'connect_source_id' => 'integer', 'fabric_case_rule_id' => 'integer', 'counted' => 'integer', 'lock_version' => 'integer', 'on_day' => 'immutable_date', 'due_on' => 'immutable_date',
            'opened_at' => 'immutable_datetime', 'moved_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime',
        ];
    }

    public function about(): Reference
    {
        return new Reference($this->about_kind, $this->about_origin, $this->about_key);
    }

    public function isOfADay(): bool
    {
        return str_starts_with($this->about_key, self::OF_A_DAY);
    }

    /** @return HasMany<FabricCaseStep, $this> */
    public function steps(): HasMany
    {
        return $this->hasMany(FabricCaseStep::class, 'fabric_case_id')->orderBy('id');
    }

    /** @return BelongsTo<ConnectSource, $this> none for one of the mirror */
    public function connectSource(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class, 'connect_source_id');
    }

    /** @return BelongsTo<FabricCaseRule, $this> none where nobody approved one and the smallest coin is let pass */
    public function caseRule(): BelongsTo
    {
        return $this->belongsTo(FabricCaseRule::class, 'fabric_case_rule_id');
    }

    /** @return BelongsTo<User, $this> */
    public function acceptedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by')->withTrashed();
    }
}
