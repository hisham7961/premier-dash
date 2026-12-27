<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Fabric\Contracts\Reference;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What should have been billed, collected or credited and was not, as far as nothing makes that right. It is a suspicion with
 * its evidence and never a claim. Where a case of the money (`FabricCase`) tells of the same, there is that case and none of these.
 */
class EnterpriseLeak extends Model
{
    use LegalEntityScoped;

    /** Delivered, and the shop itself says that nobody paid. */
    public const ORDER_UNPAID = 'order_unpaid';

    public const BILL_UNPAID = 'bill_unpaid';

    public const SUBSCRIPTION_UNBILLED = 'subscription_unbilled';

    public const BILLED_TOO_LITTLE = 'billed_too_little';

    /** Done, with evidence of it, and no invoice. */
    public const SERVICE_UNINVOICED = 'service_uninvoiced';

    public const REDUCTION_OVER = 'reduction_over';

    public const COMMISSION_OVER = 'commission_over';

    public const CREDIT_MISSING = 'credit_missing';

    public const KINDS = [self::ORDER_UNPAID, self::BILL_UNPAID, self::SUBSCRIPTION_UNBILLED, self::BILLED_TOO_LITTLE, self::SERVICE_UNINVOICED, self::REDUCTION_OVER, self::COMMISSION_OVER, self::CREDIT_MISSING];

    public const SUSPECTED = 'suspected';

    /** What makes it right that nothing came, or what keeps anybody from saying. */
    public const EXCUSES = ['trial', 'grace', 'credit', 'written_off', 'tax', 'timing', 'too_little_evidence'];

    public const OPEN = 'open';

    public const EXPLAINED = 'explained';

    /** It came in, or there is nothing left to expect. */
    public const SETTLED = 'settled';

    /** Two people let it go. */
    public const ACCEPTED = 'accepted';

    public const STATES = [self::OPEN, self::EXPLAINED, self::SETTLED, self::ACCEPTED];

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return [
            'evidence' => 'array', 'connect_source_id' => 'integer', 'lock_version' => 'integer', 'on_day' => 'immutable_date', 'due_on' => 'immutable_date', 'expected' => 'decimal:6', 'observed' => 'decimal:6', 'exposure' => 'decimal:6',
            'suspected' => 'decimal:6', 'recovered' => 'decimal:6', 'was_there' => 'decimal:6', 'came_by' => 'array', 'suspected_at' => 'immutable_datetime', 'opened_at' => 'immutable_datetime', 'moved_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime', 'recovered_at' => 'immutable_datetime',
        ];
    }

    public function money(): string
    {
        return trim((string) $this->currency);
    }

    /** The record it is about, or nothing where an agreement alone says that something is due. */
    public function about(): ?Reference
    {
        return in_array($this->about_kind, ['order', 'invoice', 'charge'], true) ? new Reference($this->about_kind, $this->about_origin, $this->about_key) : null;
    }

    /** @return BelongsTo<ConnectSource, $this> none where the books or an agreement say it */
    public function connectSource(): BelongsTo
    {
        return $this->belongsTo(ConnectSource::class, 'connect_source_id');
    }

    /** @return BelongsTo<Approval, $this> the request to let it go */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'approval_id');
    }

    /** @return BelongsTo<User, $this> */
    public function acceptedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_by')->withTrashed();
    }
}
