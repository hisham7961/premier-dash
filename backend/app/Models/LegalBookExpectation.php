<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something the business of a company is expected to leave in the books it keeps here, as somebody said. */
class LegalBookExpectation extends Model
{
    use LegalEntityScoped;

    /** An entry on the account. */
    public const ENTRY = 'entry';

    /** A paper that says what the account held at the end of the month. */
    public const BALANCE = 'balance';

    public const KINDS = [self::ENTRY, self::BALANCE];

    public $timestamps = false;

    protected $table = 'legal_book_expectations';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['first_month' => 'date', 'last_month' => 'date', 'said_at' => 'datetime', 'ended_at' => 'datetime', 'every_months' => 'integer'];
    }

    public function saidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'said_by')->withTrashed();
    }
}
