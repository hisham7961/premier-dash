<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One official text a run was asked over, and how far it got in it. */
class LegalRuleResearchText extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['letters' => 'integer', 'letters_read' => 'integer', 'held_back' => 'integer'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(LegalRuleResearchRun::class, 'legal_rule_research_run_id');
    }

    public function sourceVersion(): BelongsTo
    {
        return $this->belongsTo(LegalSourceVersion::class, 'legal_source_version_id');
    }
}
