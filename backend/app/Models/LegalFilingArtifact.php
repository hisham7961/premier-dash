<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\CompanyScoped;
use App\Models\Concerns\KeptOverOneBook;
use App\Models\Concerns\LegalEntityScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One document made for a filing. Never edited: another rendering is another row.
 *
 * The file and its life are the export's. This row says what the file was made from, what was found
 * when it was checked, and the hash an approval is bound to.
 *
 * @property array{outcome: string, validator: string, validator_version: string, findings: list<array<string, mixed>>, invented?: bool, left_out?: list<array{key: string, label: string, label_ar: string, why: string, why_ar: string}>, schema?: string} $validation
 * @property array<string, mixed> $made_from
 */
class LegalFilingArtifact extends Model
{
    use CompanyScoped;
    use KeptOverOneBook;
    use LegalEntityScoped;

    /** The tax position as a table, for a filing whose form is not described here. */
    public const STATEMENT = 'statement';

    /** The authority's form, field by field, as a table to read or in the layout the authority asks for. */
    public const FORM = 'form';

    /** The figures as facts of a taxonomy, for a program to read. */
    public const INSTANCE = 'instance';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['validation' => 'array', 'made_from' => 'array'];
    }

    /** @return BelongsTo<LegalFiling, $this> */
    public function filing(): BelongsTo
    {
        return $this->belongsTo(LegalFiling::class, 'legal_filing_id');
    }

    /** @return BelongsTo<ReportExport, $this> */
    public function export(): BelongsTo
    {
        return $this->belongsTo(ReportExport::class, 'report_export_id');
    }

    /** Every line as it was when the document was made. @return BelongsTo<CalculationArtifact, $this> */
    public function figures(): BelongsTo
    {
        return $this->belongsTo(CalculationArtifact::class, 'calculation_artifact_id');
    }

    /** @return BelongsTo<LegalTaxonomy, $this> */
    public function taxonomy(): BelongsTo
    {
        return $this->belongsTo(LegalTaxonomy::class, 'taxonomy_id');
    }

    /** The authority's own layout, where it was made in one. @return BelongsTo<LegalFormLayout, $this> */
    public function layout(): BelongsTo
    {
        return $this->belongsTo(LegalFormLayout::class, 'layout_id');
    }

    /** @return BelongsTo<User, $this> */
    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by')->withTrashed();
    }
}
