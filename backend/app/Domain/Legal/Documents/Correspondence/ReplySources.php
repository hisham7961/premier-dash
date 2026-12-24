<?php

declare(strict_types=1);

namespace App\Domain\Legal\Documents\Correspondence;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\EntityClock;
use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * What a statement in a reply may rest on, for somebody choosing: the letter being answered, the
 * entity's current papers, and the rules in force where the authority is.
 *
 * A list to choose from and not the check. {@see StatementSupport} looks at every source again when
 * the words are saved, and marks one that has stopped being current in between.
 */
final class ReplySources
{
    /** More than this is a search and not a list. The caller says when there were more. */
    public const MOST_DOCUMENTS = 200;

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly RulesInForce $rules = new RulesInForce,
    ) {}

    /** @return Collection<int, LegalDocument> the newest first, and one more than is offered when there are more */
    public function documents(LegalCorrespondence $reply): Collection
    {
        $reached = $this->companies->grantedIds();

        return LegalDocument::query()
            ->where('legal_entity_id', $reply->legal_entity_id)
            ->where('state', LegalDocument::ACTIVE)
            // A reply is written to be sent, and what a privileged paper says is not for sending.
            ->whereNull('privileged_at')
            ->where(static fn (Builder $either): Builder => $either
                ->whereNull('ai_attachment_id')
                ->orWhereHas('attachment', static fn (Builder $files): Builder => $files->stillReadableWith($reached)))
            ->orderByDesc('id')
            ->limit(self::MOST_DOCUMENTS + 1)
            ->get();
    }

    /**
     * None where the letter names no place: which law applies is not something to assume. A letter
     * from an office in an emirate may be about the law of the whole country, so that is offered too.
     *
     * @return list<array{rule_version_id: int, rule_key: string, title: string, title_ar: string, version: string}>
     */
    public function rules(LegalCorrespondence $reply): array
    {
        $jurisdiction = (int) ($reply->jurisdiction_id ?? $reply->repliesTo?->jurisdiction_id);

        if ($jurisdiction === 0) {
            return [];
        }

        $today = (new EntityClock)->today($reply->loadMissing('legalEntity')->legalEntity)->toDateString();

        return collect($this->rules->governingOn(LawOfAPlace::reaching($jurisdiction), $today, RuleOutcome::KINDS)['governing'])
            ->map(static function (array $pair): array {
                /** @var array{0: LegalRule, 1: LegalRuleVersion} $pair */
                [$rule, $version] = $pair;

                return [
                    'rule_version_id' => (int) $version->id,
                    'rule_key' => (string) $rule->key,
                    'title' => (string) $rule->title,
                    'title_ar' => (string) $rule->titleIn('ar'),
                    'version' => (string) $version->version_label,
                ];
            })
            ->sortBy('rule_key')
            ->values()
            ->all();
    }
}
