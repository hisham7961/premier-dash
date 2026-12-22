<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Somebody's authorisation for one company's mailbox to be read for official letters.
 *
 * The authorisation and nothing else. Whether a mailbox can be read at all is the connector's to
 * say, and no password or token is ever a column here.
 */
class CompanyMailbox extends Model
{
    use CompanyScoped;

    public const AUTHORISED = 'authorised';

    public const WITHDRAWN = 'withdrawn';

    /** @var list<string> */
    public const STATES = [self::AUTHORISED, self::WITHDRAWN];

    protected $table = 'company_mailboxes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'authorised_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function authoriser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorised_by')->withTrashed();
    }
}
