<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Tools\Strategy\StrategyLines;
use App\Domain\Ai\Tools\Strategy\StrategyTool;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Strategy\Chances\ChanceType;
use App\Domain\Strategy\Officer\Kinds;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyDecision;
use App\Models\User;

/**
 * A draft the assistant proposes. It writes nothing: the reader is offered the draft, and if they follow it
 * the request is theirs, with their own permissions, at the same address the page uses.
 */
final class StrategyDraftTool extends StrategyTool
{
    private const PLAN = 'plan';

    private const OPPORTUNITY = 'opportunity';

    private const DECISION = 'decision';

    public function key(): string
    {
        return 'strategy_draft';
    }

    public function purpose(): string
    {
        return 'Offers the reader a draft of a plan, of an opportunity to look into, or of a question for the decision board. The name of a decision is the question. It saves nothing: say that it is an offer they can follow. '
            .'Give a short name and one or two sentences of reason that rest on what you read. Put no amounts or percentages in them.';
    }

    protected function takes(): array
    {
        return [
            'draft' => ['type' => 'string', 'enum' => [self::PLAN, self::OPPORTUNITY, self::DECISION], 'description' => 'What it is a draft of.'],
            'name' => ['type' => 'string', 'description' => 'A short name, up to 200 letters.'],
            'because' => ['type' => 'string', 'description' => 'Why, in one or two sentences.'],
            'type' => ['type' => 'string', 'enum' => ChanceType::ALL, 'description' => 'For an opportunity: what it is about.'],
            'kind' => ['type' => 'string', 'enum' => StrategyDecision::KINDS, 'description' => 'For a decision: what it is about.'],
        ];
    }

    protected function read(Knowledge $who, User $reader, StrategyLines $lines, array $arguments): void
    {
        $what = self::choice($arguments, 'draft', [self::PLAN, self::OPPORTUNITY, self::DECISION]) ?? self::OPPORTUNITY;
        $type = self::choice($arguments, 'type', ChanceType::ALL) ?? ChanceType::MARKET;
        $kind = self::choice($arguments, 'kind', StrategyDecision::KINDS) ?? 'other';
        $name = self::text($arguments, 'name', 200);
        $because = self::text($arguments, 'because', 1000);

        // A figure in a draft would be the word of a model. Whoever follows the draft enters figures themselves.
        if (preg_match('/[\d٠-٩]/u', (string) preg_replace('/\b(?:19|20)\d{2}\b/', '', $because)) === 1) {
            throw ToolRefused::badArguments('because must hold no amounts, percentages or other figures.');
        }

        $company = (int) $who->company->id;
        $may = CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_PREPARE, $company);
        $language = preg_match('/\p{Arabic}/u', $name) === 1 ? 'ar' : 'en';
        $both = static fn (string $key, array $with = []): array => ['en' => Said::of('strategy_cso.tools.offer.'.$key, $with)->in('en'), 'ar' => Said::of('strategy_cso.tools.offer.'.$key, $with)->in('ar')];

        $lines->add($name, $because, Kinds::DRAFT);
        $lines->offer([
            'key' => 'strategy_draft',
            'of' => $what.'-'.substr(hash('sha256', $name), 0, 12),
            'label' => $both('label.'.$what),
            'about' => $who->company->displayName(app()->getLocale()),
            'holds' => [$both('holds_name', ['name' => $name]), $both('holds_because', ['because' => $because]), $both('holds_nothing_else')],
            'path' => "/strategy/companies/{$company}/".match ($what) {
                self::PLAN => 'plans',
                self::DECISION => 'decisions',
                default => 'opportunities',
            },
            'parameters' => match ($what) {
                self::PLAN => ['name' => $name, 'language' => $language, 'summary' => $because],
                self::DECISION => ['kind' => $kind, 'language' => $language, 'question' => $name, 'why' => $because],
                default => ['type' => $type, 'scope' => 'company', $language === 'ar' ? 'title_ar' : 'title' => $name, 'because' => $because],
            },
            'can_make' => $may,
            'why_not' => $may ? null : $both('may_not'),
        ]);
    }

    /** @param array<string, mixed> $arguments */
    private static function text(array $arguments, string $key, int $most): string
    {
        $said = is_string($arguments[$key] ?? null) ? trim($arguments[$key]) : '';

        return mb_strlen($said) >= 3 && mb_strlen($said) <= $most ? $said : throw ToolRefused::badArguments("{$key} has to hold 3 to {$most} letters.");
    }
}
