<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Requirements;

use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Rules\RuleVerdict;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;

/**
 * What one approved rule answered for one entity, in one country, about one activity or record.
 */
final readonly class RuleAnswer
{
    /**
     * @param  array<string, string>  $gaps  input name => why it had no value. Never a value.
     * @param  string|null  $activity  The verified activity it was asked about, or null for the business as a whole.
     */
    public function __construct(
        public ComplianceModule $module,
        public int $jurisdictionId,
        public string $topic,
        public LegalRule $rule,
        public LegalRuleVersion $version,
        public RuleVerdict $verdict,
        public array $gaps,
        public ?string $activity = null,
        public ?int $recordId = null,
    ) {}
}
