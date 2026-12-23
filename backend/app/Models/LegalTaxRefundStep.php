<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\KeptOverOneBook;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One thing that happened to a refund claim, on the day it happened.
 *
 * @property string $state
 * @property ?string $amount
 */
class LegalTaxRefundStep extends Model
{
    use CompanyScoped;
    use KeptOverOneBook;
    use LegalEntityScoped;

    /** Being put together. Nobody has been asked for anything. */
    public const PREPARED = 'prepared';

    public const CLAIMED = 'claimed';

    /** The authority wants something more before it answers. */
    public const QUERIED = 'queried';

    public const AGREED = 'agreed';

    public const REFUSED = 'refused';

    /** Money came back. It may come in parts. */
    public const RECEIVED = 'received';

    public const DROPPED = 'dropped';

    /** @var list<string> */
    public const STATES = [self::PREPARED, self::CLAIMED, self::QUERIED, self::AGREED, self::REFUSED, self::RECEIVED, self::DROPPED];

    /** The ones that say what the authority agreed to or gave back. */
    public const STATES_AN_AMOUNT = [self::AGREED, self::RECEIVED];

    /** @var array<string, list<string>> */
    public const TRANSITIONS = [
        self::PREPARED => [self::CLAIMED, self::DROPPED],
        self::CLAIMED => [self::QUERIED, self::AGREED, self::REFUSED, self::RECEIVED, self::DROPPED],
        self::QUERIED => [self::CLAIMED, self::AGREED, self::REFUSED, self::RECEIVED, self::DROPPED],
        self::AGREED => [self::RECEIVED, self::DROPPED],
        // It can be asked again, on an objection for instance.
        self::REFUSED => [self::CLAIMED, self::DROPPED],
        self::RECEIVED => [self::RECEIVED, self::DROPPED],
        self::DROPPED => [],
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['happened_on' => 'date', 'recorded_at' => 'datetime', 'amount' => 'decimal:6'];
    }

    /** @return BelongsTo<LegalTaxRefundClaim, $this> */
    public function claim(): BelongsTo
    {
        return $this->belongsTo(LegalTaxRefundClaim::class, 'claim_id');
    }

    /** @return BelongsTo<LegalDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'document_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    /** @return array{en: string, ar: string} */
    public static function describe(string $state): array
    {
        return match ($state) {
            self::PREPARED => ['en' => 'Being prepared', 'ar' => 'قيد الإعداد'],
            self::CLAIMED => ['en' => 'Asked of the authority', 'ar' => 'طُلب من الجهة'],
            self::QUERIED => ['en' => 'The authority asked for more', 'ar' => 'طلبت الجهة استكمالاً'],
            self::AGREED => ['en' => 'Agreed by the authority', 'ar' => 'وافقت عليه الجهة'],
            self::REFUSED => ['en' => 'Refused by the authority', 'ar' => 'رفضته الجهة'],
            self::RECEIVED => ['en' => 'Money received', 'ar' => 'وصل المبلغ'],
            self::DROPPED => ['en' => 'No longer pursued', 'ar' => 'لم يعد يُتابَع'],
            default => ['en' => $state, 'ar' => $state],
        };
    }
}
