<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\KeptOverOneBook;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Why something a ledger check found is right as it stands.
 *
 * It answers the one finding `finding_digest` identifies. The check runs again on every read, and
 * a finding that has changed since is unexplained: what somebody accepted was three entries, not
 * whatever the check finds next.
 */
class ClosingExplanation extends Model
{
    use CompanyScoped;
    use KeptOverOneBook;

    protected $table = 'legal_closing_explanations';

    protected $guarded = ['id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['explained_at' => 'datetime'];
    }

    /** @return BelongsTo<ClosingPeriod, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(ClosingPeriod::class, 'closing_period_id');
    }

    /** @return BelongsTo<User, $this> */
    public function explainer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'explained_by')->withTrashed();
    }
}
