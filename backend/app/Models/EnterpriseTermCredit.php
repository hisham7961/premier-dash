<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What the other side really credited or paid for a term, written down by a person with the number of the paper that shows it. */
class EnterpriseTermCredit extends Model
{
    use LegalEntityScoped;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $dateFormat = 'Y-m-d H:i:s.uP';

    protected function casts(): array
    {
        return ['enterprise_term_id' => 'integer', 'on_day' => 'immutable_date', 'for_day' => 'immutable_date', 'said_at' => 'immutable_datetime', 'taken_back_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<EnterpriseTerm, $this> */
    public function term(): BelongsTo
    {
        return $this->belongsTo(EnterpriseTerm::class, 'enterprise_term_id');
    }

    /** @return BelongsTo<User, $this> */
    public function saidBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'said_by')->withTrashed();
    }
}
