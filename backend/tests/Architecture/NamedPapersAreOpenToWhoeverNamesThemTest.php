<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Http\Middleware\ProofIsOpenToWhoeverNamesIt;
use App\Http\Support\NamedAsProof;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Routes;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * Whoever names a paper or a letter in a form could open it themselves.
 *
 * One question is asked for every form of the centre ({@see ProofIsOpenToWhoeverNamesIt}), and it knows
 * a paper by what the field is called. So it stands before every form, a paper is called by that name,
 * and no form elsewhere takes one.
 */
final class NamedPapersAreOpenToWhoeverNamesThemTest extends TestCase
{
    /** Fields that name a paper and show nothing with it, and what they are for. */
    private const NO_PROOF = [
        'app/Http/Requests/Enterprise/Keep/PlanRequest.php papers' => 'papers beside a plan of the connectivity center; `Papers::mustBeSeen()` asks of each whether the person could open it',
        'app/Http/Controllers/Api/V1/Enterprise/Terms/TermsController.php paper' => 'narrows the terms to those of one contract; the terms of one the reader may not open are not there with it or without',
        'app/Http/Controllers/Api/V1/Enterprise/Keep/PlansController.php papers' => 'papers beside a trial of a plan, asked of by `Papers::mustBeSeen()` as well',
        'app/Http/Requests/Enterprise/Keep/ProcedureRequest.php legal_document_id' => 'the paper that says how something is done, asked of by `Papers::mustBeSeen()` as well',
        'app/Http/Requests/Workforce/Board/OrderActRequest.php document_id' => 'a paper beside work of an office, which has no form of the centre; `WorkInHandController::wrong()` asks of it whether the person could open it, and says it is not there where they could not',
        'app/Http/Controllers/Api/V1/Legal/LegalTaskController.php letter' => 'narrows the people work could be given to, to those who reach that letter; one the reader does not reach is not found',
        'app/Http/Controllers/Api/V1/Legal/DataRoomController.php document' => 'narrows the list of rooms to those that hold one paper',
        'app/Http/Controllers/Api/V1/Legal/LegalTaxCreditController.php documents' => 'invoices of the books a customer kept tax back from, looked for among those of the company the credit is for',
        'app/Http/Requests/Workforce/Chief/AskRequest.php document' => 'the number a plan is about; nothing is told of the paper, and the step that reads it opens it with the rights of whoever asked',
    ];

    private const THE_CENTRE = 'app/Http/Controllers/Api/V1/Legal/';

    #[Test]
    public function the_question_stands_before_every_form_of_the_centre(): void
    {
        $forms = array_filter(Routes::getRoutes()->getRoutes(), static fn (Route $route): bool => array_diff($route->methods(), ['GET', 'HEAD', 'OPTIONS']) !== []
            && (str_starts_with((string) $route->getName(), 'api.v1.legal.') || str_contains($route->getActionName(), '\\Api\\V1\\Legal\\')));
        $open = array_filter($forms, static fn (Route $route): bool => ! in_array(ProofIsOpenToWhoeverNamesIt::class, $route->gatherMiddleware(), true));

        self::assertGreaterThan(200, count($forms));
        self::assertSame([], array_values(array_map(static fn (Route $route): string => implode('|', $route->methods()).' '.$route->uri(), $open)));
    }

    #[Test]
    public function a_paper_is_called_so_and_named_in_the_centre_alone(): void
    {
        $named = self::fieldsThatNameAPaper();
        self::assertGreaterThan(30, count($named));

        $strange = array_filter($named, static fn (array $one): bool => ! array_key_exists($one[0].' '.$one[1], self::NO_PROOF)
            && (! str_starts_with($one[0], self::THE_CENTRE) || preg_match(NamedAsProof::FIELD, $one[1]) !== 1));

        self::assertSame([], array_values(array_map(static fn (array $one): string => $one[0].' takes '.$one[1], $strange)));
        self::assertSame([], array_values(array_diff(array_keys(self::NO_PROOF), array_map(static fn (array $one): string => $one[0].' '.$one[1], $named))));
    }

    /** What is left alone is a field of an address that is there, and is asked for by it. */
    #[Test]
    public function what_is_called_alike_and_is_no_paper_is_still_asked_for(): void
    {
        foreach (ProofIsOpenToWhoeverNamesIt::SOMETHING_ELSE as $address => $fields) {
            $route = Routes::getRoutes()->getByName($address);
            self::assertNotNull($route, $address);

            $file = str_replace('\\', '/', substr($route->getControllerClass(), strlen('App\\')));
            $asked = array_column(array_filter(self::fieldsThatNameAPaper(), static fn (array $one): bool => $one[0] === 'app/'.$file.'.php'), 1);
            self::assertSame([], array_values(array_diff($fields, $asked)), $address);
        }
    }

    /**
     * Every field that takes a number and is called after a paper or a letter.
     *
     * @return list<array{0: string, 1: string}> the file, and the last part of the name
     */
    private static function fieldsThatNameAPaper(): array
    {
        $root = dirname(__DIR__, 2).'/';
        $found = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'app/Http', RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            preg_match_all("/'([A-Za-z_.*]+)' => \[([^\[\]]*'integer'[^\[\]]*)\]/", (string) file_get_contents($file->getPathname()), $fields);

            foreach ($fields[1] as $field) {
                $parts = array_values(array_diff(explode('.', $field), ['*']));
                $name = (string) end($parts);

                if (preg_match('/document|paper|letter|correspondence/', $name) === 1) {
                    $found[] = [substr($file->getPathname(), strlen($root)), $name];
                }
            }
        }

        return $found;
    }
}
