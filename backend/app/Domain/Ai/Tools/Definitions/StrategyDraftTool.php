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

    /** So many years before and after this one, a number of four digits may be a year. */
    private const YEARS_AROUND = 15;

    private const BEFORE_A_YEAR = 'in|by|until|till|since|before|after|during|year|plan|خطة|في|عام|سنة|حتى|منذ|بحلول|قبل|بعد|خلال|نهاية';

    /** What stands after a number that counts something. */
    private const COUNTED = '[%٪$€£¥]|per(?:cent)?\b|(?-i:[A-Z]{3})\b|fils|dinar|dollar|riyal|rial|dirham|euro|pound|unit|piece|item|order|customer|shop|store|branch|product|people|day|week|month|hour|kg|ton'
        .'|في المئة|بالمئة|دينار|دنانير|دولار|ريال|درهم|دراهم|يورو|جنيه|فلس|وحدة|قطعة|طلب|عميل|زبون|متجر|فرع|منتج|شخص|يوم|أسبوع|شهر|ساعة|كيلو|طن';

    private const IN_WORDS = 'per\s?cent|hundreds?|thousands?|millions?|billions?|بالمئة|بالمائة|في المئة|في المائة|مئة|مائة|مئتان|مئتين|ألف|ألفا|ألفًا|ألفان|ألفين|آلاف|الاف|مليون|مليونا|مليونًا|مليونين|ملايين|مليار|مليارات';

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
        foreach (['name' => $name, 'because' => $because] as $key => $text) {
            if (self::holdsAFigure($text, self::namesOnRecord($who->without($reader)))) {
                throw ToolRefused::badArguments("{$key} must hold no amounts, percentages or other figures. A year may stand after a word of time, as in 'in 2030'.");
            }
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

    /** @param  list<string>  $names  names of the company's own that hold a figure, as some products do */
    private static function holdsAFigure(string $text, array $names): bool
    {
        $year = now()->year;
        $left = str_ireplace($names, ' ', $text);
        $left = (string) preg_replace_callback(
            '/(?<![\p{L}\p{N}])('.self::BEFORE_A_YEAR.')\s+(\d{4})(?![\p{L}\p{N}.,٬٫]*\p{N})(?!\s*(?:'.self::COUNTED.'))/iu',
            static fn (array $one): string => abs((int) $one[2] - $year) <= self::YEARS_AROUND ? $one[1].' ' : $one[0], $left,
        );

        return preg_match('/\p{N}|[%٪$€£¥]|(?<!\p{L})(?:'.self::IN_WORDS.')(?!\p{L})/iu', $left) === 1;
    }

    /** @return list<string> */
    private static function namesOnRecord(Knowledge $seen): array
    {
        $names = [];

        foreach ($seen->sections() as $its) {
            foreach ($its as $one) {
                $names = [...$names, $one->name('en'), $one->name('ar')];
            }
        }

        // A bare number is no name, whoever wrote it down.
        return array_values(array_unique(array_filter($names, static fn (?string $name): bool => $name !== null && preg_match('/\p{N}/u', $name) === 1 && preg_match('/\p{L}{3}/u', $name) === 1)));
    }

    /** @param array<string, mixed> $arguments */
    private static function text(array $arguments, string $key, int $most): string
    {
        $said = is_string($arguments[$key] ?? null) ? trim($arguments[$key]) : '';

        return mb_strlen($said) >= 3 && mb_strlen($said) <= $most ? $said : throw ToolRefused::badArguments("{$key} has to hold 3 to {$most} letters.");
    }
}
