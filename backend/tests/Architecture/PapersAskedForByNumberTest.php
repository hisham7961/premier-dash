<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Models\Concerns\CanBeNamedAsProof;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * The number of a paper or a letter is easy to guess, and the scope of the entity lets it through for
 * whoever holds one of its companies. Whether they could open it is a second question
 * ({@see CanBeNamedAsProof}), and one that is easy to forget where a record takes a number as its proof.
 *
 * `NamedAsProofTest` sends such numbers to the doors there are. This holds that no new one takes a number
 * without the question.
 */
final class PapersAskedForByNumberTest extends TestCase
{
    /** The ways of asking whether somebody could open it. */
    private const ASKS = '/openToWhoeverAsks|stillRea(?:ched|dable)(?:By|With)|\breaches(?:Letter|Document)?\(|onlyReached\(|showsWordsOf\(|mayHandOn\(/';

    /**
     * Those that look one up by a number and do not ask it themselves.
     *
     * @var array<string, string>
     */
    private const ASKED_ELSEWHERE = [
        'Domain/Ai/Chat/Conversations.php speaksOfAPrivilegedPaper' => 'Asks of the papers behind an answer whether one is privileged, and tells nobody which.',
        'Domain/Enterprise/Written/Papers.php mustBeSeen' => 'Asks the same of each with `mayRead()`, for a person who need not be the one signed in, and turns down whoever names one they could not open.',
        'Domain/Enterprise/Written/Papers.php named' => 'The papers a plan or a procedure names already. One the reader could not open is told without its title.',
        'Domain/Legal/Advisers/AssignmentDesk.php problems' => 'Whether one that is to be given is privileged. The controller of an assignment lets through only what its giver may open.',
        'Domain/Legal/Documents/Contracts/ContractTexts.php end' => 'The papers of a draft that is put aside or came back signed: its own versions name them.',
        'Domain/Legal/Documents/Correspondence/Exchange.php lettersWith' => 'The letters before and after one that was opened. The page of a letter asks of each.',
        'Domain/Legal/Documents/Correspondence/StatementSupport.php whileItIsHere' => 'Asks of the papers a statement rests on whether one was marked privileged since.',
        'Domain/Legal/Documents/CorrespondenceThread.php caseOf' => 'The letter that is answered, once the check of what was sent has asked about it.',
        'Domain/Legal/Documents/CorrespondenceThread.php open' => 'The paper of a letter, once the check of what was sent has asked about it.',
        'Domain/Legal/Documents/CorrespondenceThread.php papersWith' => 'What left with a letter, from its approval. The page of a letter masks each.',
        'Domain/Legal/Documents/DocumentLinks.php documentsFor' => 'What is tied to a record. The page of a risk and that of a letter mask each.',
        'Domain/Legal/Documents/DocumentPrivilege.php inherited' => 'Carries the mark of a paper over to its next version, and tells nobody.',
        'Domain/Legal/Documents/DocumentPrivilege.php mark' => 'Every version of a paper that was asked about at the door, and the copies made from it.',
        'Domain/Legal/Documents/DocumentPrivilege.php versionsOf' => 'Every version of a paper that was asked about at the door.',
        'Domain/Legal/Documents/DocumentPrivilege.php write' => 'Every version of a paper that was asked about at the door.',
        'Domain/Legal/Documents/DocumentRegister.php record' => 'Holds the version that is replaced, once the check of what was sent has asked about it.',
        'Domain/Legal/Obligations/ObligationRegistry.php documentBehind' => 'Asked at each way to it: the page of a duty, the page of a paper and a file of records.',
        'Domain/Legal/Outward/OutwardRequests.php papersOf' => 'The same class asks of each whether the reader still reaches it, and tells of the others only whose they are.',
        'Domain/Legal/Risk/RiskFines.php problemsWith' => 'Asked by the controller of a fine.',
        'Domain/Legal/Risk/RiskPapers.php attach' => 'Asked by the controller of a risk, and by that of a fine for the paper of the decision.',
        'Domain/Legal/Work/TaskBoard.php moveHeld' => 'Asked by both controllers that end a piece of work.',
        'Domain/Legal/Workspace/DocumentReading.php words' => 'Refused in the same class, which says why the words are not given.',
        'Domain/Legal/Workspace/LegalSearch.php kinds' => 'The numbers are those the same class found readable.',
        'Domain/Legal/Workspace/PapersReading.php registrations' => 'Whether a registration has its proof on file, and nothing of the proof.',
        'Http/Controllers/Api/V1/Legal/InternalControlController.php documentOf' => 'What was examined, given to the disclosure that masks it.',
        'Http/Support/EntityActs.php papersOf' => 'What a decision rests on, given to the disclosure that masks it.',
        'Http/Support/EntityLifecycle.php papersOn' => 'What a bank was sent, given to the disclosure that masks it.',
        'Http/Support/LegalCorrespondenceView.php evidence' => 'What is on the file of a letter, given to the row of a paper, which masks it.',
        'Http/Support/LegalDocumentView.php chain' => 'The versions of a paper that was opened, by number and day.',
        'Http/Support/RoomView.php newerThan' => 'That there is a newer version, by its number.',
        'Providers/Legal/ContractPapers.php file' => 'The paper of the version before, which the draft itself names.',
        'Providers/Legal/EvidencePackages.php documents' => 'What evidence rests on, given to the disclosure that masks it.',
        'Providers/Legal/WaitingNotices.php decisions' => 'The companies a letter came under, which say who is told that a request about it waits.',
        'Providers/Strategy/RegisterForTheProfile.php holding' => 'Whether the paper behind a right to a brand is in force and until which day, the same for every reader, and nothing of the paper.',
    ];

    #[Test]
    public function whoever_takes_the_number_of_a_paper_asks_whether_they_could_open_it(): void
    {
        $found = [];
        $app = (string) realpath(__DIR__.'/../../app');

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($app, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_ends_with((string) $file, '.php')) {
                foreach (self::takenUnasked(php_strip_whitespace((string) $file)) as $method) {
                    $found[] = str_replace($app.'/', '', (string) $file).' '.$method;
                }
            }
        }

        sort($found);
        self::assertSame(array_keys(self::ASKED_ELSEWHERE), $found, 'Put openToWhoeverAsks() on the question, or say here who asks.');
    }

    #[Test]
    public function a_number_somebody_sent_is_told_from_one_a_record_keeps(): void
    {
        $asked = [
            'LegalDocument::query()->whereKey($id)->exists();' => ['taken'],
            'LegalDocument::query()->where(\'legal_entity_id\', $entity->id)->find((int) $given[\'paper\']);' => ['taken'],
            '$said === null ? null : LegalCorrespondence::query()->findOrFail($said);' => ['taken'],
            'LegalDocument::query()->whereIn(\'id\', $papers)->count() === count($papers);' => ['taken'],
            'LegalDocument::query()->openToWhoeverAsks()->whereKey($id)->exists();' => [],
            '$one = LegalDocument::query()->find($id); return $this->reaches($one) ? $one : null;' => [],
            // What a record names was asked about when it was written down.
            'LegalDocument::query()->find($row->legal_document_id);' => [],
            'LegalDocument::query()->whereKey($document->id)->lockForUpdate()->first();' => [],
            // Not about one that somebody named.
            'LegalDocument::query()->where(\'legal_entity_id\', $entity->id)->orderBy(\'id\')->get();' => [],
        ];

        foreach ($asked as $code => $methods) {
            self::assertSame($methods, self::takenUnasked("<?php final class A { public function taken(): void { {$code} } }"), $code);
        }
    }

    /** @return list<string> each method that looks a paper or letter up by a number that is no record's, and asks nothing */
    private static function takenUnasked(string $code): array
    {
        $methods = [];

        foreach (preg_split('/(?=\bfunction \w+\()/', $code) ?: [] as $method) {
            preg_match_all('/\bLegal(?:Document|Correspondence)::query\(\)/', $method, $calls, PREG_OFFSET_CAPTURE);
            $byNumber = array_filter($calls[0], static fn (array $call): bool => self::takesANumber(self::upToItsEnd($method, $call[1])));

            if ($byNumber !== [] && preg_match(self::ASKS, $method) !== 1) {
                $methods[] = (string) preg_replace('/^function (\w+).*$/s', '$1', $method);
            }
        }

        return $methods;
    }

    private static function takesANumber(string $question): bool
    {
        preg_match_all("/->(?:whereKey|find|findOrFail|findMany)\\(((?:[^()]|\\((?1)\\))*)\\)|->where(?:In)?\\('id', ((?:[^()]|\\((?2)\\))*)\\)/", $question, $keys, PREG_SET_ORDER);

        return array_filter($keys, static fn (array $key): bool => preg_match('/^(?:\(int\) ?)?\$\w+(?:\[\d+\])?(?:\??->\w+)+$/', trim($key[2] ?? $key[1])) !== 1) !== [];
    }

    private static function upToItsEnd(string $code, int $from): string
    {
        $depth = 0;

        for ($at = $from, $length = strlen($code); $at < $length; $at++) {
            $depth += match ($code[$at]) {
                '(', '[', '{' => 1,
                ')', ']', '}' => -1,
                default => 0,
            };

            if ($depth < 0 || ($depth === 0 && (in_array($code[$at], [';', ','], true) || in_array(substr($code, $at, 3), [' ? ', ' : '], true)))) {
                break;
            }
        }

        return substr($code, $from, $at - $from);
    }
}
