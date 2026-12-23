<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Officer\OfficerCycle;
use App\Domain\Legal\Outward\OutwardCarriers;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What the legal officer does by itself and what a person has to allow each time, as the owner decided it.
 *
 * Both lists are written here by hand, so that moving an operation to the other side takes a change in
 * two places and is nobody's accident. What a run and the door to the outside do with the lists is held
 * by `OfficerAutonomyTest` and `OutwardDoorTest`.
 */
final class AutonomyCatalogueTest extends TestCase
{
    /** The law and the books are read, and what is made of them is a draft, a proposal or a piece of work. */
    private const BY_ITSELF = [
        'research_the_law', 'watch_the_law', 'read_the_books', 'find_duties_and_risks', 'open_work',
        'prepare_filings', 'draft_texts', 'propose_remedies', 'follow_duties',
    ];

    /** What has an effect outside, with the approval it is spent against. The books are changed by nothing in here. */
    private const BY_A_PERSON = [
        'send_a_letter' => ApprovalOperation::CORRESPONDENCE_SEND,
        'submit_a_filing' => ApprovalOperation::FILING_SUBMIT_EXTERNAL,
        'pay' => ApprovalOperation::PAYMENT_AUTHORISE,
        'sign_a_contract' => ApprovalOperation::CONTRACT_SIGN,
        'change_the_books' => null,
        'act_for_the_company' => ApprovalOperation::PROCEDURE_PERFORM,
        'share_a_document' => ApprovalOperation::DOCUMENT_SHARE_EXTERNAL,
    ];

    /** Where the two words stand besides the list itself: each compares what the server said with the word. */
    private const READS_THE_CLASS = ['backend/resources/js/lib/legalOfficer.js', 'mobile/lib/models/officer.dart'];

    #[Test]
    public function every_operation_the_owner_named_is_on_one_side_and_on_no_other(): void
    {
        self::assertEqualsCanonicalizing(self::BY_ITSELF, AutonomyCatalogue::autonomous());
        self::assertEqualsCanonicalizing(array_keys(self::BY_A_PERSON), AutonomyCatalogue::approvalRequired());
        self::assertSame([], array_intersect(AutonomyCatalogue::autonomous(), AutonomyCatalogue::approvalRequired()));
        self::assertCount(count(self::BY_ITSELF) + count(self::BY_A_PERSON), AutonomyCatalogue::all());

        foreach (self::BY_ITSELF as $operation) {
            self::assertNull(AutonomyCatalogue::whyNotAlone($operation), $operation);
            self::assertFalse(AutonomyCatalogue::isOutward($operation), $operation);
        }

        foreach (array_keys(self::BY_A_PERSON) as $operation) {
            self::assertSame('a_person_has_to_allow_this', AutonomyCatalogue::whyNotAlone($operation), $operation);
            self::assertTrue(AutonomyCatalogue::isOutward($operation), $operation);
        }

        // What is on neither list is refused by name, and is neither the one nor the other.
        self::assertSame(AutonomyCatalogue::NOT_LISTED, AutonomyCatalogue::whyNotAlone('sell_the_building'));
        self::assertFalse(AutonomyCatalogue::mayRunAlone('sell_the_building'));
        self::assertFalse(AutonomyCatalogue::isOutward('sell_the_building'));
    }

    #[Test]
    public function what_takes_a_person_takes_an_approval_that_is_good_once(): void
    {
        foreach (self::BY_A_PERSON as $operation => $approval) {
            self::assertSame($approval, AutonomyCatalogue::approvalFor($operation), $operation);
            self::assertSame($approval === null, AutonomyCatalogue::isNeverDoneHere($operation), $operation.' has an approval, or is never done here');

            if ($approval !== null) {
                self::assertTrue(ApprovalOperation::isSingleUse($approval), $operation);
                self::assertGreaterThan(0, (int) ApprovalOperation::ttlMinutes($approval), $operation.' is not allowed for good');
                self::assertSame(GuardedOperation::APPROVAL, AutonomyCatalogue::all()[$operation]['guardrail'], $operation);
            }
        }

        foreach (self::BY_ITSELF as $operation) {
            self::assertNull(AutonomyCatalogue::approvalFor($operation), $operation);
            self::assertFalse(AutonomyCatalogue::isNeverDoneHere($operation), $operation);
        }
    }

    #[Test]
    public function a_run_has_no_step_that_takes_a_person(): void
    {
        $taken = [];

        foreach (OfficerCycle::STEPS as $class) {
            $step = $this->app->make($class);
            $taken[] = $step->operation();

            self::assertTrue(AutonomyCatalogue::mayRunAlone($step->operation()), $class);
            self::assertNotSame([], $step->permissions(), $class.' says what whoever gave leave still has to hold');
            self::assertSame([], array_diff($step->permissions(), Permissions::all()), $class);
        }

        self::assertEqualsCanonicalizing(self::BY_ITSELF, array_values(array_unique($taken)), 'an operation nobody takes is a promise');
    }

    #[Test]
    public function which_side_something_is_on_is_said_in_one_place(): void
    {
        $found = [];

        foreach (['backend/app', 'backend/config', 'backend/routes', 'backend/resources/js', 'mobile/lib'] as $tree) {
            foreach ($this->filesUnder($tree) as $path) {
                if (preg_match("/(['\"])(?:autonomous|approval_required)\\1/", (string) file_get_contents(base_path('../'.$path))) === 1) {
                    $found[] = $path;
                }
            }
        }

        sort($found);
        self::assertSame(['backend/app/Domain/Legal/Officer/AutonomyCatalogue.php', ...self::READS_THE_CLASS], $found);
    }

    #[Test]
    public function nothing_is_connected_to_the_outside_and_there_is_one_door_to_it(): void
    {
        self::assertSame([], $this->app->make(OutwardCarriers::class)->operations(), 'it is shipped with no connection of its own');

        [$carries, $connects, $assistant] = [[], [], []];

        foreach ($this->filesUnder('backend/app') as $path) {
            $code = php_strip_whitespace(base_path('../'.$path));

            if (preg_match('/\bimplements\b[^{]*\b(?:OutwardCarrier|FilingConnector)\b/', $code) === 1) {
                $connects[] = basename($path);
            }

            if (preg_match('/\bcarrier->carry\(/', $code) === 1) {
                $carries[] = basename($path);
            }

            // The assistant proposes. It opens the door for nobody, whoever it is talking to.
            if (str_starts_with($path, 'backend/app/Domain/Ai/') && preg_match('/\b(?:OutwardDoor|OutwardCaller|CarryOutwardAct|OutwardOutcomes)\b/', $code) === 1) {
                $assistant[] = $path;
            }
        }

        // The one for a filing brings a document to a connection, and there is no connection.
        self::assertSame(['FilingCarrier.php'], $connects);
        self::assertSame(['OutwardDoor.php'], $carries);
        self::assertSame([], $assistant);
    }

    #[Test]
    public function each_is_said_in_both_languages(): void
    {
        foreach (AutonomyCatalogue::manifest() as $said) {
            foreach (['label', 'label_ar', 'about', 'about_ar'] as $part) {
                self::assertNotSame('', trim((string) $said[$part]), $said['key']);
                self::assertStringNotContainsString('officer.', (string) $said[$part], $said['key'].' has no words of its own');
            }

            self::assertMatchesRegularExpression('/\p{Arabic}/u', $said['label_ar'].$said['about_ar'], $said['key']);

            if ($said['approval_operation'] !== null) {
                self::assertNotSame($said['approval_operation'], $said['approval_label'], $said['key']);
                self::assertMatchesRegularExpression('/\p{Arabic}/u', (string) $said['approval_label_ar'], $said['key']);
            }
        }
    }

    /** @return list<string> the files of a tree, by their paths from the root of the repository */
    private function filesUnder(string $tree): array
    {
        $root = (string) realpath(base_path('..'));
        $files = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/'.$tree, \FilesystemIterator::SKIP_DOTS)) as $file) {
            if (preg_match('/\.(?:php|js|vue|dart)$/', (string) $file) === 1) {
                $files[] = substr((string) $file, strlen($root) + 1);
            }
        }

        sort($files);

        return $files;
    }
}
