<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Money\Money;
use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\FoundByGrant;
use App\Models\Concerns\KeptOverOneBook;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Something that changed what is owed on one tax for one period without being a payment: an
 * assessment, a penalty, or a liability that was reversed, cancelled or resolved.
 *
 * A penalty stands once it is written down, because it only adds. Everything else sets or lowers what
 * is owed, and stands only from the moment somebody else has approved it.
 *
 * @property int $id
 * @property int $legal_entity_id
 * @property int $company_id
 * @property int $jurisdiction_id
 * @property string $kind
 * @property string $state
 * @property string $amount
 */
class LegalTaxLiabilityEvent extends Model
{
    use CompanyScoped;
    use FoundByGrant;
    use KeptOverOneBook;
    use LegalEntityScoped;

    /** The authority set the tax of the period at this amount, in place of what was filed or worked out. */
    public const ASSESSED = 'assessed';

    public const PENALTY = 'penalty';

    /** What was charged was taken back, by the authority or by an entry that undid it. */
    public const REVERSED = 'reversed';

    /** The authority no longer asks for it. */
    public const CANCELLED = 'cancelled';

    /** Ended some other way that a paper shows: set off, compounded, carried by somebody else. */
    public const RESOLVED = 'resolved';

    public const KINDS = [self::ASSESSED, self::PENALTY, self::REVERSED, self::CANCELLED, self::RESOLVED];

    /** The ways a liability leaves without being paid. */
    public const EXITS = [self::REVERSED, self::CANCELLED, self::RESOLVED];

    public const WAITING = 'waiting';

    public const STANDS = 'stands';

    public const REFUSED = 'refused';

    public const TAKEN_BACK = 'taken_back';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'period_from' => 'date', 'period_to' => 'date', 'happened_on' => 'date', 'due_on' => 'date',
            'recorded_at' => 'datetime', 'decided_at' => 'datetime', 'withdrawn_at' => 'datetime',
            'amount' => 'decimal:6',
        ];
    }

    /** @return BelongsTo<Jurisdiction, $this> */
    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(Jurisdiction::class);
    }

    /** @return BelongsTo<LegalAuthority, $this> */
    public function authority(): BelongsTo
    {
        return $this->belongsTo(LegalAuthority::class, 'authority_id');
    }

    /** @return BelongsTo<LegalDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(LegalDocument::class, 'document_id');
    }

    /** @return BelongsTo<LegalCorrespondence, $this> */
    public function correspondence(): BelongsTo
    {
        return $this->belongsTo(LegalCorrespondence::class, 'correspondence_id');
    }

    /** @return BelongsTo<Approval, $this> */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'approval_id');
    }

    /** @return BelongsTo<Approval, $this> the request to take it back, where one was made */
    public function takeBackRequest(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'take_back_approval_id');
    }

    /** @return BelongsTo<User, $this> */
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function withdrawer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'withdrawn_by')->withTrashed();
    }

    /** @param  Builder<self>  $query */
    public function scopeStanding(Builder $query): void
    {
        $query->where('state', self::STANDS);
    }

    public function money(): Money
    {
        return Money::of((string) $this->amount, (string) $this->currency_code);
    }

    /** Whether it waits for somebody else before it counts. */
    public function needsApproval(): bool
    {
        return $this->kind !== self::PENALTY;
    }

    /** Whether calling it a mistake would lower what is owed. */
    public function addsToWhatIsOwed(): bool
    {
        return ! in_array($this->kind, self::EXITS, true);
    }

    public function takeBackIsWaiting(): bool
    {
        return $this->take_back_approval_id !== null && $this->takeBackRequest?->isPending() === true;
    }

    /** @return array{0: string, 1: string} what each kind is called */
    public static function describe(string $kind): array
    {
        return match ($kind) {
            self::ASSESSED => ['Assessment by the authority', 'ربط ضريبي من الجهة'],
            self::PENALTY => ['Penalty or interest', 'غرامة أو فائدة تأخير'],
            self::REVERSED => ['Reversal', 'عكس الالتزام'],
            self::CANCELLED => ['Cancellation', 'إلغاء الالتزام'],
            self::RESOLVED => ['Settled another way', 'تسوية بطريقة أخرى'],
            default => [$kind, $kind],
        };
    }

    /** @return array{0: string, 1: string} where one stands */
    public static function describeState(string $state): array
    {
        return match ($state) {
            self::WAITING => ['Waiting for approval', 'ينتظر الموافقة'],
            self::STANDS => ['Counted', 'محتسَب'],
            self::REFUSED => ['Refused', 'مرفوض'],
            self::TAKEN_BACK => ['Taken back', 'مسحوب'],
            default => [$state, $state],
        };
    }
}
