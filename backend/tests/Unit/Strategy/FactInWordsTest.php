<?php

declare(strict_types=1);

namespace Tests\Unit\Strategy;

use App\Domain\Strategy\Profile\Facts\FactInWords;
use App\Domain\Strategy\Profile\Facts\FactShape;
use App\Domain\Strategy\Profile\Section;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** What was stated in a form stands behind the statement in words, whoever reads it later. */
final class FactInWordsTest extends TestCase
{
    #[Test]
    public function each_choice_is_said_by_its_name_in_the_language_of_whoever_stated_it(): void
    {
        $said = static fn (string $section, mixed $value, ?string $key = null): array => (static function () use ($section, $value, $key): array {
            [$place, $kept, $problems] = FactShape::read($section, $value, $key);
            self::assertSame([], $problems);

            return [FactInWords::of($section, (string) $place, $kept, 'en'), FactInWords::of($section, (string) $place, $kept, 'ar')];
        })();

        $this->assertSame(
            ['Sells goods, Commission, Sells what others make.', 'بيع البضائع، عمولات، Sells what others make.'],
            $said(Section::IDENTITY, ['codes' => ['sells_goods', 'commission'], 'text' => 'Sells what others make.'], 'model'),
        );
        $this->assertSame(['Kuwait', 'الكويت'], $said(Section::IDENTITY, 'KW', 'country'));
        $this->assertSame(['KWD', 'KWD'], $said(Section::IDENTITY, 'KWD', 'currency'));
        $this->assertSame('Plans to sell there, Oman, عُمان', $said(Section::MARKETS, ['country' => 'OM', 'state' => 'planned'])[0]);
        $this->assertSame('Pharmacies, Businesses', $said(Section::SEGMENTS, ['name' => 'Pharmacies', 'kind' => 'business'])[0]);
        $this->assertSame('Price level, With the market', $said(Section::POSITIONING, ['kind' => 'price_level', 'level' => 'middle'])[0]);
        $this->assertSame('Budget for growth, 60000.000 KWD, For one year', $said(Section::LIMITS, ['kind' => 'budget', 'amount' => '60000', 'currency' => 'KWD', 'text' => 'For one year'])[0]);
        $this->assertSame('Oman first, By 24 May 2027, Priority 1', $said(Section::GOALS, ['name' => 'Oman first', 'by' => '2027-05-24', 'priority' => 1])[0]);
        $this->assertSame(['Said to be not known yet', 'ذُكر أنه غير معروف بعد'], [FactInWords::of(Section::GOALS, 'goal:not-known', null, 'en'), FactInWords::of(Section::GOALS, 'goal:not-known', null, 'ar')]);
    }

    #[Test]
    public function no_choice_of_any_form_is_without_a_name(): void
    {
        $asked = [
            [Section::IDENTITY, 'codes', FactShape::MODELS], [Section::MARKETS, 'state', ['present', 'planned']], [Section::SEGMENTS, 'kind', FactShape::SEGMENTS],
            [Section::CHANNELS, 'kind', FactShape::CHANNELS], [Section::POSITIONING, 'kind', FactShape::POSITIONS], [Section::POSITIONING, 'level', FactShape::PRICE_LEVELS],
            [Section::LIMITS, 'kind', FactShape::LIMITS], [Section::LIMITS, 'level', ['low', 'medium', 'high']], [Section::EXCLUSIONS, 'kind', FactShape::EXCLUSIONS],
            [Section::OPERATIONS, 'kind', FactShape::OPERATIONS],
        ];

        foreach ($asked as [$section, $field, $codes]) {
            foreach ($codes as $code) {
                foreach (['en', 'ar'] as $language) {
                    $said = FactInWords::of($section, 'one', [$field => $code], $language);
                    $this->assertStringNotContainsString('strategy_know.', $said, "{$section}: {$code} has no name");
                    $this->assertNotSame($code, $said);
                }
            }
        }
    }
}
