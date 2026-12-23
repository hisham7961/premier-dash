<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Approvals\ApprovalWords;
use App\Domain\Legal\Audit\AuditProblems;
use App\Domain\Legal\Cases\CaseProblems;
use App\Domain\Legal\Closing\ClosingProblems;
use App\Domain\Legal\Expansion\ResearchProblems;
use App\Domain\Legal\Expansion\StudyProblems;
use App\Domain\Legal\Filings\FilingWords;
use App\Domain\Legal\Guardrails\GuardrailVocabulary;
use App\Domain\Legal\Modules\ProblemWords;
use App\Domain\Legal\Refusal;
use App\Domain\Legal\Risk\RiskProblems;
use App\Domain\Legal\Simulation\ScenarioProblems;
use App\Domain\Legal\Tax\TaxSettlementWords;
use App\Http\Support\Refusal as Sentences;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * There is one gate, and many pages ask at it. What it refuses is told on each of them, in words and in
 * both languages: a decision taken back must not read there as something that merely could not be done.
 */
final class GateRefusalsAreSaidTest extends TestCase
{
    /** @return iterable<string, array{0: callable(string): (array{en: string, ar: string}|null)}> */
    public static function pages(): iterable
    {
        foreach ([
            Refusal::class, RiskProblems::class, AuditProblems::class, ScenarioProblems::class, ResearchProblems::class, StudyProblems::class,
            CaseProblems::class, TaxSettlementWords::class, FilingWords::class, ClosingProblems::class, ProblemWords::class,
        ] as $words) {
            yield class_basename($words) => [static fn (string $code): ?array => $words::explain([$code])[0] ?? null];
        }

        yield 'guardrails' => [GuardrailVocabulary::problem(...)];

        foreach (['legal_governance', 'legal_entities', 'legal_lifecycle', 'legal_advisers', 'officer', 'legal_books'] as $catalogue) {
            yield $catalogue => [static fn (string $code): ?array => Sentences::sentences([$code], $catalogue)[0] ?? null];
        }
    }

    /** @param  callable(string): (array{en: string, ar: string}|null)  $say */
    #[Test]
    #[DataProvider('pages')]
    public function a_refusal_of_the_gate_has_its_own_words(callable $say): void
    {
        $general = $say('nobody_has_written_a_sentence_for_this')['en'] ?? null;

        foreach (array_keys(ApprovalWords::SENTENCES) as $code) {
            $said = $say($code);

            self::assertNotNull($said, $code);
            self::assertNotSame($general, $said['en'], $code);
            self::assertMatchesRegularExpression('/^[A-Z“][^_]+[.!]$/u', $said['en'], $code);
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $said['ar'], $code);
        }
    }
}
