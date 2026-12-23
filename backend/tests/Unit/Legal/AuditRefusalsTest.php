<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Intelligence\Audit\BooksSweep;
use App\Domain\Intelligence\Audit\FindingRegister;
use App\Domain\Legal\Audit\AuditProblems;
use App\Domain\Legal\Audit\HistoricalAudit;
use App\Domain\Legal\Audit\RemediationRequests;
use App\Http\Controllers\Api\V1\Legal\BooksAuditController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

/**
 * Whoever the audit refuses reads a sentence and not a code.
 *
 * Read out of the source, because a code added next month is the one nobody would remember to list.
 */
final class AuditRefusalsTest extends TestCase
{
    /** @return iterable<string, array{0: class-string}> */
    public static function writers(): iterable
    {
        yield 'opening a run over the books' => [BooksSweep::class];
        yield 'explaining a finding' => [FindingRegister::class];
        yield 'asking for a finding to be put right' => [RemediationRequests::class];
        yield 'comparing past periods with their rules' => [HistoricalAudit::class];
        yield 'the pages that ask for these' => [BooksAuditController::class];
    }

    /** @param  class-string  $writer */
    #[Test]
    #[DataProvider('writers')]
    public function every_refusal_has_a_sentence_of_its_own_in_both_languages(string $writer): void
    {
        [$otherwise] = AuditProblems::explain(['no_such_code']);
        preg_match_all(
            // A pair that says the same in two languages is a sentence and not the code of one.
            "/(?:return \[[^,\[\]]+, |refused\()\['(?![a-z_]+' =>)([a-z_]+)(:?)/",
            (string) file_get_contents((string) (new ReflectionClass($writer))->getFileName()),
            $refusals,
            PREG_SET_ORDER,
        );

        self::assertNotSame([], $refusals, $writer.' refuses nothing, so this reads the wrong lines');

        foreach ($refusals as [, $code, $about]) {
            [$said] = AuditProblems::explain([$about === '' ? $code : $code.':7']);

            self::assertNotSame($otherwise['en'], $said['en'], $code.' has no sentence of its own');
            self::assertNotSame($otherwise['ar'], $said['ar'], $code.' has no Arabic sentence of its own');
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $said['ar']);
            self::assertStringNotContainsString('{of}', $said['en'].$said['ar']);
        }
    }
}
