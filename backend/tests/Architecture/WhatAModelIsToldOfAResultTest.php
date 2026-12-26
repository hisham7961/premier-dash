<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * What a step found holds words of pages, papers, products and people. It reaches a model as quoted reading only:
 * through `Told::forAModel`, or as sentences through the writer of words, which leaves out each that gives orders.
 */
final class WhatAModelIsToldOfAResultTest extends TestCase
{
    /** Ways to a model. */
    private const ASKS_A_MODEL = '/\b(?:AiGateway|StrategyWriter|AiChat|LiteLlmClient|Answerer)\b(?!::enabled)/';

    /** What holds the words of somebody else. */
    private const HOLDS_WHAT_WAS_FOUND = '/\b(?:SkillResult|WorkResult|WorkforceDeliverable|WorkforceRunStep|WorkforceOrderNote)\b/';

    /** Hands sentences to the writer, which quotes them: `WordsOfAModelTest` holds what leaves. */
    private const THROUGH_THE_WRITER = ['Work/WordsForAResult.php'];

    #[Test]
    public function what_a_step_found_reaches_a_model_as_quoted_reading_only(): void
    {
        $here = dirname(__DIR__, 2).'/app/Domain/Workforce';
        $found = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($here, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            /** @var SplFileInfo $file */
            $code = (string) preg_replace('~/\*.*?\*/|//[^\n]*~s', '', (string) file_get_contents($file->getPathname()));

            if ($file->getExtension() === 'php' && preg_match(self::ASKS_A_MODEL, $code) === 1 && preg_match(self::HOLDS_WHAT_WAS_FOUND, $code) === 1 && ! str_contains($code, 'Told::forAModel(')) {
                $found[] = substr($file->getPathname(), strlen($here) + 1);
            }
        }

        sort($found);
        self::assertSame(self::THROUGH_THE_WRITER, $found, 'These hand what a step found to a model by another way than Told::forAModel.');
        self::assertStringContainsString('Quoted::envelope(', (string) file_get_contents(dirname(__DIR__, 2).'/app/Domain/Ai/Wording/StrategyWriter.php'));
    }
}
