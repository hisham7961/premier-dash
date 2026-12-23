<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The words a model's draft of a rule stands on, as they are in the stored text.
 *
 * The database refuses a passage that is not in that text, so what a reader is shown here is what the
 * authority wrote and never what a model remembered.
 */
class LegalRuleResearchProposal extends Model
{
    protected $guarded = ['id'];

    public function run(): BelongsTo
    {
        return $this->belongsTo(LegalRuleResearchRun::class, 'legal_rule_research_run_id');
    }

    public function ruleVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'legal_rule_version_id');
    }

    public function sourceVersion(): BelongsTo
    {
        return $this->belongsTo(LegalSourceVersion::class, 'legal_source_version_id');
    }
}
