<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Ai\Tools\AiTool;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

/**
 * A tool's own words do not count things another class owns.
 *
 * `ForecastTool` told the model, in its purpose and in its class docblock, that the engine
 * "backtests five methods". The forecasting catalogue had grown past five, so the one sentence
 * the model reads about how a projection is chosen carried a number that had quietly stopped
 * being true — and a model told five is a model that may write five.
 *
 * The fix was to drop the count rather than interpolate one, because the engine does not
 * backtest a fixed number: it backtests the candidates a given history supports, which is fewer
 * than the catalogue holds. Interpolating `count(ForecastMethod::ALL)` would have replaced one
 * wrong number with another, and locked in a number the engine does not use. So this asserts
 * the absence rather than the agreement.
 */
final class ToolTextCountTest extends TestCase
{
    /**
     * A number word standing immediately in front of something a registry owns.
     *
     * Narrow on purpose. A tool's prose is full of legitimate numbers — "ten per cent", "four
     * retention rates", "three answers, not two" — and a guard that flagged all of them would
     * be noise, which is how a guard stops being read. What is forbidden is a count *of the
     * things another class enumerates*: the forecast methods, the data quality checks, the
     * tools, the specialists, the reports, the metrics, the dimensions. Those grow, and the
     * sentence the model reads does not grow with them.
     */
    private const COUNTED = '(?:three|four|five|six|seven|eight|nine|ten|eleven|twelve|thirteen|fourteen)'
        .'\\s+(?:candidate\\s+)?(?:methods?|checks?|conditions?|tools?|specialists?|reports?|metrics?|dimensions?)';

    #[Test]
    public function no_tool_hard_codes_a_count_in_the_text_a_model_reads(): void
    {
        $tools = $this->tools();

        self::assertGreaterThan(5, count($tools), 'the tool definitions were not found, so this tests nothing');

        $offences = [];

        foreach ($tools as $class) {
            $reflection = new ReflectionClass($class);
            $text = mb_strtolower((string) $reflection->getDocComment());

            // The purpose is what the model is actually sent, so it matters most — read off
            // the source rather than by constructing a tool that may need the container.
            $source = (string) file_get_contents((string) $reflection->getFileName());

            if (preg_match('/public function purpose\(\).*?\n    \}/su', $source, $found) === 1) {
                $text .= "\n".mb_strtolower($found[0]);
            }

            // `(?<![\w-])` so "twenty-four" is not read as "four": a docblock citing a
            // numbered section of the brief is quoting the brief, not counting a registry.
            if (preg_match('/(?<![\w-])'.self::COUNTED.'\b/u', $text, $found) === 1) {
                $offences[] = $reflection->getShortName().": '{$found[0]}'";
            }
        }

        self::assertSame(
            [],
            $offences,
            'A count written into the text a model reads goes stale the moment the thing it '
            ."counts changes. Say what is chosen, not how many there are:\n"
            .implode("\n", $offences),
        );
    }

    /** @return list<class-string<AiTool>> */
    private function tools(): array
    {
        $found = [];

        foreach ((array) glob(app_path('Domain/Ai/Tools/Definitions/*.php')) as $file) {
            $class = 'App\\Domain\\Ai\\Tools\\Definitions\\'.basename((string) $file, '.php');

            if (is_subclass_of($class, AiTool::class)) {
                $found[] = $class;
            }
        }

        return $found;
    }
}
