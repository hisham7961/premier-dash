<?php

declare(strict_types=1);

namespace Tests\Unit\Legal;

use App\Domain\Legal\Cases\CaseFile;
use App\Domain\Legal\Cases\CaseProblems;
use App\Domain\Legal\Expansion\ExpansionProfile;
use App\Domain\Legal\Expansion\PlaceResearch;
use App\Domain\Legal\Expansion\ResearchProblems;
use App\Domain\Legal\Expansion\StudyLibrary;
use App\Domain\Legal\Expansion\StudyProblems;
use App\Domain\Legal\Modules\ProblemWords;
use App\Domain\Legal\Risk\PenaltyEstimates;
use App\Domain\Legal\Risk\PenaltySchedule;
use App\Domain\Legal\Risk\RiskClosure;
use App\Domain\Legal\Risk\RiskProblems;
use App\Domain\Legal\Risk\RiskRegister;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

/**
 * Whatever a write is refused with, the person refused reads a sentence and not a code.
 *
 * Read out of the source, because a code added next month is the one nobody would remember to list.
 */
final class RefusalsAreSentencesTest extends TestCase
{
    /** @return iterable<string, array{0: class-string, 1: class-string, 2?: string}> */
    public static function writers(): iterable
    {
        yield 'the risk register' => [RiskRegister::class, RiskProblems::class];
        yield 'closing a risk' => [RiskClosure::class, RiskProblems::class];
        yield 'pricing a penalty' => [PenaltyEstimates::class, RiskProblems::class];
        yield 'a penalty schedule' => [PenaltySchedule::class, RiskProblems::class];
        yield 'a case file' => [CaseFile::class, CaseProblems::class];
        yield 'an expansion study' => [StudyLibrary::class, StudyProblems::class];
        yield 'an expansion profile' => [ExpansionProfile::class, StudyProblems::class, 'profile.'];
        yield 'a finding about a place' => [PlaceResearch::class, ResearchProblems::class];
    }

    /**
     * @param  class-string  $writer
     * @param  class-string  $sentences
     */
    #[Test]
    #[DataProvider('writers')]
    public function every_refusal_has_a_sentence_in_both_languages(string $writer, string $sentences, string $filedUnder = ''): void
    {
        $otherwise = $sentences::explain(['no_such_code'])[0];
        $codes = $this->codesRefusedBy($writer);

        self::assertNotSame([], $codes, $writer.' refuses nothing, so this reads the wrong lines');

        foreach ($codes as $code) {
            [$said] = $sentences::explain([$filedUnder.$code]);

            self::assertNotSame($otherwise['en'], $said['en'], '"'.$code.'" is answered with the sentence for a code nobody wrote for');
            self::assertMatchesRegularExpression('/\p{Arabic}/u', $said['ar'], '"'.$code.'" has no Arabic sentence');
            self::assertStringNotContainsString('{of}', $said['en'].$said['ar']);
        }
    }

    /** What a register turns away is about one of its fields, which has to be named in words too. */
    #[Test]
    public function every_refusal_of_a_register_names_its_field_in_words(): void
    {
        $otherwise = ProblemWords::explain(['no_such_code'])[0]['en'];
        $asked = 0;

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Domain/Legal/Modules'), \FilesystemIterator::SKIP_DOTS)) as $file) {
            /** @var class-string $writer */
            $writer = 'App\\'.strtr(substr($file->getPathname(), strlen(app_path()) + 1, -4), '/', '\\');

            foreach ($this->codesRefusedBy($writer) as $code) {
                [$said] = ProblemWords::explain([$code]);

                // Written as `'required:'.$column`, it is given its field only when it is answered.
                if ($said['en'] === $otherwise) {
                    [$said] = ProblemWords::explain([$code.':title']);
                }

                self::assertNotSame($otherwise, $said['en'], $writer.' '.$code.' has no sentence');
                self::assertMatchesRegularExpression('/\p{Arabic}/u', $said['ar'], $writer.' '.$code);
                self::assertDoesNotMatchRegularExpression('/[a-z]+_[a-z]+/', $said['en'].$said['ar'], $writer.' '.$code.' names a field by its key');
                $asked++;
            }
        }

        self::assertGreaterThan(40, $asked);
    }

    /**
     * @param  class-string  $writer
     * @return list<string>
     */
    private function codesRefusedBy(string $writer): array
    {
        $source = (string) file_get_contents((string) (new ReflectionClass($writer))->getFileName());
        $codes = [];

        // `$problems[] = 'a:b'`, `return [null, ['a']]` and `'a:'.$rest`, whose rest is a field name
        // where the sentence needs one and is read as the bare code otherwise.
        preg_match_all('/(?:problems\[\]\s*=\s*|\[null,\s*\[)([^;]+)/', $source, $refusals);

        foreach ($refusals[1] as $refusal) {
            preg_match_all("/'([a-z][a-z_]+(?::[a-z_]*)?)'/", $refusal, $found);

            foreach ($found[1] as $code) {
                if (str_contains($code, '_')) {
                    $codes[] = rtrim($code, ':');
                }
            }
        }

        return array_values(array_unique($codes));
    }
}
