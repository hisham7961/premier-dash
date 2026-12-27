<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\AuthorityCeiling;
use App\Models\User;
use FilesystemIterator;
use PhpToken;
use PHPUnit\Framework\Attributes\Test;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * A right is asked through {@see User::hasPermission()} and `CompanyAuthority`, and what belongs to an
 * owner without a name through {@see User::actsAsOwner()}: those know the {@see AuthorityCeiling}. Whoever
 * reads the account itself passes it by, so each such place is listed with what it is for.
 */
final class EveryRightIsAskedUnderTheCeilingTest extends TestCase
{
    private const REACH = 'whose companies, entities and rows somebody reaches, which a ceiling leaves alone';

    private const ABOUT_THEM = 'says or asks what the account of somebody else is, and opens nothing to whoever asks';

    private const THE_GATE = 'asks the ceiling itself before it answers';

    private const ON_RECORD = 'the grant as it is written, for a key, a trail or a page about it';

    private const ANOTHER = 'the same word for the contents of a paper';

    private const THEIR_WORD = 'whether what somebody else said on record still stands: a yes or no, which opens nothing to the work';

    /** @var array<string, array<string, array{int, string}>> how often each file reads the account past the ceiling, and what for */
    private const PASSES_IT_BY = [
        'is_owner' => [
            'Domain/Workforce/Academy/Place/PlaceOfPractice.php' => [1, 'writes down whether a person of invention owns the invented companies: only the one who holds work and gives a budget in a case does'],
            'Console/Commands/BringInExistingCompanies.php' => [1, self::ABOUT_THEM],
            'Console/Commands/CreateOwner.php' => [2, self::ABOUT_THEM],
            'Console/Commands/ResetPassword.php' => [1, self::ABOUT_THEM],
            'Domain/Access/AdviserInvitations.php' => [1, self::ABOUT_THEM],
            'Domain/Access/AuthorityMark.php' => [3, self::ON_RECORD],
            'Domain/Access/CompanyAuthority.php' => [9, self::THE_GATE],
            'Domain/Access/CompanyAuthorityDesk.php' => [2, self::ABOUT_THEM],
            'Domain/Access/CompanyContext.php' => [4, self::REACH],
            'Domain/Access/EffectivePermissions.php' => [5, self::ON_RECORD],
            'Domain/Access/EntityAuthorityDesk.php' => [1, self::ABOUT_THEM],
            'Domain/Access/Escalation.php' => [1, self::REACH],
            'Domain/Access/LegalEntityAccessDesk.php' => [3, self::ABOUT_THEM],
            'Domain/Access/LegalEntityContext.php' => [3, self::REACH],
            'Domain/Access/Recovery/PrivilegedAccount.php' => [2, self::ABOUT_THEM],
            'Domain/Access/Recovery/Recoveries.php' => [1, self::ABOUT_THEM],
            'Domain/Access/ScopeSelection.php' => [1, self::REACH],
            'Domain/Access/TwoPeople.php' => [2, self::ABOUT_THEM],
            'Domain/Access/WhoDecides.php' => [1, self::ABOUT_THEM],
            'Domain/Legal/Closing/ClosingAuthority.php' => [2, self::ABOUT_THEM],
            'Domain/Legal/DependentsInReach.php' => [1, self::REACH],
            'Domain/Legal/EntityBooks.php' => [1, self::REACH],
            'Domain/Legal/Guardrails/GroupAuthority.php' => [1, self::REACH],
            'Domain/Legal/Guardrails/PolicyRegistry.php' => [1, self::ABOUT_THEM],
            'Domain/Legal/LegalEntityDirectory.php' => [1, self::REACH],
            'Domain/Navigation/PageAccess.php' => [1, self::ABOUT_THEM],
            'Domain/Notifications/NoticeAccess.php' => [1, self::REACH],
            'Domain/Notifications/NotificationDispatcher.php' => [1, self::REACH],
            'Domain/Workforce/Staff/Organisation.php' => [2, self::ABOUT_THEM],
            'Domain/Workforce/Staff/StillHere.php' => [1, self::ABOUT_THEM],
            'Http/Controllers/Api/V1/Admin/CompanyAdminController.php' => [1, self::REACH],
            'Http/Controllers/Api/V1/Admin/CompanyAuthorityController.php' => [2, self::ABOUT_THEM],
            'Http/Controllers/Api/V1/Admin/UserAdminController.php' => [13, self::ABOUT_THEM],
            'Http/Controllers/Api/V1/Auth/SessionController.php' => [1, self::REACH],
            'Http/Controllers/Api/V1/Legal/BookRightsController.php' => [2, self::ABOUT_THEM],
            'Http/Controllers/Api/V1/Legal/GuardrailPolicyController.php' => [1, 'the name of a field'],
            'Http/Controllers/Api/V1/Workforce/People/ColleaguesController.php' => [1, self::ABOUT_THEM],
            'Http/Resources/UserResource.php' => [2, self::ABOUT_THEM],
            'Http/Resources/Workforce/PeopleAnswer.php' => [1, self::ABOUT_THEM],
            'Http/Support/RecoveryView.php' => [3, self::ABOUT_THEM],
            'Models/Notification.php' => [1, self::REACH],
            'Models/User.php' => [9, self::THE_GATE],
        ],
        // What is on the account, before a refinement without its parent or the ceiling takes anything off.
        'permissionKeys' => [
            'Domain/Access/AuthorityMark.php' => [1, self::ON_RECORD],
            'Domain/Access/WrittenAuthority.php' => [1, self::ON_RECORD],
            'Models/User.php' => [4, self::THE_GATE],
        ],
        'keysThatOpen' => [
            'Domain/Access/CompanyAuthority.php' => [2, 'works out what the person keeps, and it is cut where it is handed out'],
            'Models/User.php' => [3, self::THE_GATE],
        ],
        'standingAtEntities' => [
            'Domain/Access/CompanyAuthority.php' => [1, 'where it is worked out'],
            'Models/User.php' => [1, self::THE_GATE],
            'Domain/Strategy/Office/Tower.php' => [1, 'part of a key that names the ceiling besides'],
            'Domain/Enterprise/Views/Kept/WhatItRestsOn.php' => [1, 'the same'],
        ],
        'everythingOf' => [
            'Domain/Access/WrittenAuthority.php' => [1, self::ON_RECORD],
            'Domain/Access/WhoDecides.php' => [1, self::THE_GATE],
            'Domain/Access/Recovery/PrivilegedAccount.php' => [1, self::ABOUT_THEM],
            'Domain/Access/EngagementInForce.php' => [1, 'where it is worked out'],
            'Http/Controllers/Api/V1/Consolidation/DraftsPapers.php' => [1, self::ANOTHER],
            'Http/Controllers/Api/V1/Consolidation/PaperController.php' => [1, self::ANOTHER],
            'Http/Support/Consolidation/PaperView.php' => [1, self::ANOTHER],
        ],
        'companyIdsWith' => [
            'Domain/Access/EngagementInForce.php' => [1, 'where it is worked out'],
            'Domain/Access/CompanyAuthority.php' => [2, self::THE_GATE],
        ],
        'ofTheirOwn' => [
            'Domain/Workforce/Offices/OfficesInReach.php' => [1, 'whether a person stands in the office of a group where the employee has its place'],
            'Domain/Workforce/Governance/GrantsInForce.php' => [1, self::THEIR_WORD],
            'Domain/Access/WhoPays.php' => [1, self::THEIR_WORD],
            'Domain/Access/AuthorityCeiling.php' => [1, 'where it is worked out'],
            'Domain/Approvals/ApprovalGate.php' => [2, self::THEIR_WORD],
            'Domain/Strategy/Board/Holder.php' => [1, self::THEIR_WORD],
            'Domain/Strategy/Center/WhoAsked.php' => [1, self::THEIR_WORD],
            'Domain/Strategy/Officer/MandateDesk.php' => [1, self::THEIR_WORD],
        ],
    ];

    /** Where a right is asked of a reader only, so that no ceiling is asked where there is none, and why that holds. */
    private const ONLY_OF_A_READER = [
        'Domain/Enterprise/Terms/Reckoning.php' => 'asks whether they may open the contract; nobody is unattended work, whose answer is told by whoever asked for it',
        'Domain/Legal/SourceRegistry.php' => 'asks it of the person who is named, and naming nobody takes none',
        'Domain/Workforce/Orders/DraftRules.php' => 'speaks of who reviews a piece of work and not of who reads',
        'Http/Controllers/Api/V1/Legal/LegalApprovalController.php' => 'says no where there is no reader',
        'Providers/HorizonServiceProvider.php' => 'says no where there is no reader',
        'Providers/Legal/TaxBalances.php' => 'asks the ceiling for nobody just before',
    ];

    #[Test]
    public function each_place_that_reads_an_account_past_the_ceiling_is_known_and_says_what_for(): void
    {
        $found = [];

        foreach ($this->sources() as $file => $tokens) {
            foreach ($tokens as $token) {
                if (isset(self::PASSES_IT_BY[$token])) {
                    $found[$token][$file] = ($found[$token][$file] ?? 0) + 1;
                }
            }
        }

        foreach (self::PASSES_IT_BY as $word => $places) {
            $known = array_map(static fn (array $one): int => $one[0], $places);
            $there = $found[$word] ?? [];
            ksort($known);
            ksort($there);

            self::assertSame($known, $there, "Ask hasPermission(), CompanyAuthority or actsAsOwner() instead of {$word}, or say here why the ceiling is not asked.");
        }
    }

    #[Test]
    public function a_right_that_a_figure_takes_is_asked_of_work_done_for_nobody_as_well(): void
    {
        $found = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root = realpath(__DIR__.'/../../app').'/', FilesystemIterator::SKIP_DOTS)) as $file) {
            if (preg_match('/(?:\$\w*|->)(?:reader|user|viewer) !== null\s*&&[^;{]*?!\s*[^;{]*?(?:hasPermission|holds|mayRead|maySee|missingFor|permitted\(|eadableBy)/', (string) file_get_contents((string) $file)) === 1) {
                $found[] = str_replace($root, '', (string) $file);
            }
        }

        sort($found);
        self::assertSame(array_keys(self::ONLY_OF_A_READER), $found, 'Ask AuthorityCeiling::opens(), missingForFigures() or Needed::holds(), which answer for nobody too, or say here why not.');
    }

    /** @return iterable<string, list<string>> by file, its names and texts without a comment */
    private function sources(): iterable
    {
        $root = realpath(__DIR__.'/../../app').'/';

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            if (str_ends_with((string) $file, '.php')) {
                $source = (string) file_get_contents((string) $file);

                if (preg_match('/\b(?:'.implode('|', array_keys(self::PASSES_IT_BY)).')\b/', $source) === 1) {
                    yield str_replace($root, '', (string) $file) => array_values(array_map(
                        static fn (PhpToken $one): string => trim($one->text, '\'"'),
                        array_filter(PhpToken::tokenize($source), static fn (PhpToken $one): bool => $one->is([T_STRING, T_CONSTANT_ENCAPSED_STRING])),
                    ));
                }
            }
        }
    }
}
