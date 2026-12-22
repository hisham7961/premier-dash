<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legal\Modules\Controls\ControlVocabulary;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One internal-control test as performed — V4 §24 (R24.27).
 *
 * Tester, date, period covered, evidence examined and result: the five things R24.27 names, each a
 * column, and the schema refuses a result reached without examining anything unless the result is
 * `not_evaluated` — which is the honest record of a test that could not be performed.
 *
 * `tested_by` is NOT NULL and restricted on delete because the exception table's
 * separation-of-duties CHECK reads it through a composite foreign key. A tester who could be nulled
 * out is a separation of duties that lapses the day somebody leaves the business.
 */
class ComplianceControlTest extends Model
{
    use LegalEntityScoped;

    protected $table = 'compliance_control_tests';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'evidence_examined' => 'array',
            'tested_on' => 'date',
            'period_start' => 'date',
            'period_end' => 'date',
            'recorded_at' => 'datetime',
        ];
    }

    public function control(): BelongsTo
    {
        return $this->belongsTo(ComplianceControl::class, 'compliance_control_id');
    }

    public function tester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'tested_by')->withTrashed();
    }

    public function exceptions(): HasMany
    {
        return $this->hasMany(ComplianceControlException::class, 'compliance_control_test_id');
    }

    /** Whether this test found the control working. */
    public function isEffective(): bool
    {
        return (string) $this->result === ControlVocabulary::EFFECTIVE;
    }

    /**
     * Whether this test reached any conclusion at all.
     *
     * §35: unknown is not compliant. A control nobody could test is not a control that passed, and
     * a readiness count that treated `not_evaluated` as either outcome would be wrong in one
     * direction or the other.
     */
    public function wasEvaluated(): bool
    {
        return (string) $this->result !== ControlVocabulary::NOT_EVALUATED;
    }
}
