<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The citation: which words of which text this version of this rule rests on.
 *
 * §7 requires that a rule's authority be "versioned legal sources with official citations", and §35
 * forbids presenting an obligation this platform cannot evidence. This table is where that becomes
 * mechanical rather than aspirational — `legal_rule_versions_cites_its_source` refuses to activate a
 * rule version with no row here, or whose cited versions are none of them citable.
 *
 * `legal_source_version_id` restricts on delete, unlike most of the legal graph's nullable
 * references. A citation whose text has been deleted is worse than no citation: it reads as evidence
 * and resolves to nothing. The way to retire a source version is to supersede it, which leaves the
 * citation intact and pointing at what was actually relied on.
 *
 * `article_note` is where in the text to look — "Article 19(2)", "Schedule 1, item 4". It is the
 * difference between a reviewer checking a rule in a minute and reading a 90-page decree.
 */
class LegalRuleVersionSource extends Model
{
    use HasFactory;

    protected $guarded = ['id'];

    public function ruleVersion(): BelongsTo
    {
        return $this->belongsTo(LegalRuleVersion::class, 'legal_rule_version_id');
    }

    public function sourceVersion(): BelongsTo
    {
        return $this->belongsTo(LegalSourceVersion::class, 'legal_source_version_id');
    }

    /**
     * Where in the text to look, where somebody recorded it.
     *
     * Not named `where()`: `Model` forwards unknown instance calls to a query builder, so a method of
     * that name would shadow the forwarding and turn `$citation->where('id', 1)` into a string.
     */
    public function article(): ?string
    {
        return is_string($this->article_note) && $this->article_note !== '' ? $this->article_note : null;
    }
}
