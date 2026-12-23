<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\KeptOverOneBook;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * One package made from a close: the file, and the stored figures it was written from.
 *
 * Never edited. A package made again is another row, and whether an older one still describes the
 * period is worked out when somebody looks, from the fingerprint it carries.
 */
class ClosingPackage extends Model
{
    use CompanyScoped;
    use KeptOverOneBook;

    protected $table = 'legal_closing_packages';

    protected $guarded = ['id'];

    /** @return BelongsTo<ClosingPeriod, $this> */
    public function period(): BelongsTo
    {
        return $this->belongsTo(ClosingPeriod::class, 'closing_period_id');
    }

    /** @return BelongsTo<ReportExport, $this> */
    public function export(): BelongsTo
    {
        return $this->belongsTo(ReportExport::class, 'report_export_id');
    }

    /** @return BelongsTo<CalculationArtifact, $this> */
    public function figures(): BelongsTo
    {
        return $this->belongsTo(CalculationArtifact::class, 'calculation_artifact_id');
    }

    /** @return BelongsTo<Approval, $this> */
    public function approval(): BelongsTo
    {
        return $this->belongsTo(Approval::class, 'approval_id');
    }

    /** @return HasOne<ClosingVersion, $this> the version of the period whose figures these are, where they were signed */
    public function version(): HasOne
    {
        return $this->hasOne(ClosingVersion::class, 'approval_id', 'approval_id');
    }

    /** @return BelongsTo<User, $this> */
    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }

    /** Whether it was made from figures somebody had signed. */
    public function wasSigned(): bool
    {
        return $this->approval_id !== null;
    }
}
