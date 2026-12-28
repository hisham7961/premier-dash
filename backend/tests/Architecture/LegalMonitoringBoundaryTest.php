<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Ai\Attachments\LegalTextReader;
use App\Domain\Legal\Monitoring\SourceTexts;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use SplFileInfo;

/**
 * Where the words of a law may come from, and what a change in them may never touch.
 */
final class LegalMonitoringBoundaryTest extends TestCase
{
    /** @return array<string, string> path under `app/` to its code, comments taken out */
    private static function code(string ...$under): array
    {
        $root = dirname(__DIR__, 2).'/app/';
        $found = [];

        foreach ($under as $folder) {
            /** @var iterable<SplFileInfo> $files */
            $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.$folder, \FilesystemIterator::SKIP_DOTS));

            foreach ($files as $file) {
                if ($file->getExtension() === 'php') {
                    $source = (string) preg_replace('#/\*.*?\*/|^\s*//[^\n]*#ms', '', (string) file_get_contents($file->getPathname()));
                    $found[substr($file->getPathname(), strlen($root))] = $source;
                }
            }
        }

        self::assertNotSame([], $found);

        return $found;
    }

    /**
     * A text of a source was read from the source or handed over by a person. There is one place that
     * writes one, it takes a fetch, a file or what somebody typed, and nothing that answers for a
     * model can reach it.
     */
    #[Test]
    public function the_words_of_a_law_never_come_from_a_model(): void
    {
        $writers = [];

        foreach (self::code('') as $path => $code) {
            if (preg_match("/LegalSourceText::(query\(\)->)?(create|insert|forceCreate|upsert|firstOrCreate|updateOrCreate)|new LegalSourceText\b|table\('legal_source_texts'\)/", $code) === 1) {
                $writers[] = $path;
            }
        }

        self::assertSame(['Domain/Legal/Monitoring/SourceTexts.php'], $writers);

        // The keeper takes no generated words: neither it nor the reader it uses knows a gateway.
        foreach ([SourceTexts::class, LegalTextReader::class] as $class) {
            $source = (string) file_get_contents((string) (new ReflectionClass($class))->getFileName());
            self::assertDoesNotMatchRegularExpression('/Gateway|ToolRegistry|Assistant|Completion|Provider\b/', $source, $class);
        }

        // And nothing on the model's side hands words to a source.
        foreach (self::code('Domain/Ai') as $path => $code) {
            self::assertDoesNotMatchRegularExpression('/SourceTexts|SourceRegistry|SourceChanges|recordText|legal_source_(texts|versions)/', $code, $path);
        }
    }

    /**
     * What a rate change would come to is worked out beside the recorded figures. The figures
     * themselves are what was invoiced and declared, and nothing in the centre writes one.
     */
    #[Test]
    public function nothing_in_the_centre_writes_a_recorded_figure(): void
    {
        $mirror = 'invoices|invoice_items|invoice_taxes|taxes|account_moves|account_move_lines|accounting_entries|payments|sales_orders|sales_order_lines|fiscal_positions|products|partners';
        $write = '(insert|insertGetId|insertOrIgnore|update|updateOrInsert|upsert|delete|truncate|increment|decrement)';

        foreach (self::code('Domain/Legal', 'Http/Controllers/Api/V1/Legal') as $path => $code) {
            self::assertDoesNotMatchRegularExpression("/table\('({$mirror})( as \w+)?'\)(?:(?!;).)*->{$write}\(/s", $code, $path);
            self::assertDoesNotMatchRegularExpression('/\b(Invoice|InvoiceItem|InvoiceTax|Tax|Payment|SalesOrder|FiscalPosition|Partner)::(query\(\)(?:(?!;).)*->)?(create|update|insert|upsert|delete|forceCreate)\(/s', $code, $path);
        }
    }

    /** Reads the public list of sources and their texts, or the registers written in the code. None of it belongs to a company. */
    private const PUBLIC_KNOWLEDGE = [
        'Jobs/CheckLegalSource.php', 'Jobs/FollowUncomparedText.php', 'Jobs/LookForLegalSources.php', 'Jobs/LookForTheLaw.php', 'Jobs/ResearchPlaceRules.php', 'Console/Commands/CheckLegalSources.php',
        'Console/Commands/FollowUncomparedTexts.php', 'Console/Commands/LookForLaw.php',
        'Console/Commands/GenerateCapabilityDoc.php', 'Console/Commands/GenerateCoverageDoc.php',
    ];

    /**
     * Run in a terminal by whoever answers for the installation, and never by the schedule. Each says
     * what it would do and changes nothing until it is told to write.
     *
     * @var array<string, string> whose records it is about, and so why no one entity's scope holds it
     */
    private const BY_HAND = [
        'Console/Commands/BringInExistingCompanies.php' => 'Every company there is, to give each a legal record of its own.',
        'Console/Commands/RestoreLegalEntity.php' => 'The one legal entity named on the command line, compared table by table with a copy beside this database.',
    ];

    /**
     * Run in a terminal as well, and what it does with the scope lifted is count. That nothing is changed
     * there is held by `LegalEntityScopeOptOutTest`.
     */
    private const COUNTED_BY_HAND = ['Console/Commands/UpgradeInstallation.php'];

    /** Works out for the scheduler what there is to say. Who may be told is asked of each person after that. */
    private const WORKS_OUT_NOTICES = ['Providers/Legal/CentreNotices.php', 'Providers/Legal/ClosingDeadlineDetector.php', 'Providers/Legal/GuardrailDetector.php'];

    /**
     * Holds itself to one entity without being a job, and a page may not ask it to.
     *
     * @var array<string, string> why nobody is shown an entity they were not given
     */
    private const HOLDS_ITSELF = [
        'Domain/Workforce/Knowledge/OfficeDay.php' => 'Which day it is for the companies of an office somebody was already let into. Only the day comes out.',
        'Domain/Workforce/Academy/Place/PresenceOfInvention.php' => 'The site, the channel and the mentions of two invented companies, laid out before an employee is tried and taken back after it. Nothing comes out.',
        'Providers/Enterprise/Crew/ConnectedOfInvention.php' => 'What the connected systems of two invented companies told, laid out before an employee is tried and taken back after it. Nothing comes out.',
        'Domain/Legal/Discovery/CompanyLawResearch.php' => 'What one company wants looked for, and what it asked for. A page names the company its reader was let into, and a job the one that asked.',
        'Providers/Strategy/LawIsToldToTheCenter.php' => 'Notes for the center of each company a change of the law concerns that there is one. It gives nothing back.',
        'Domain/Legal/Officer/OnBehalfOf.php' => 'Looks the person up again inside it, and does nothing where they no longer reach the entity.',
        'Domain/Legal/Officer/OfficerCycle.php' => 'One turn of the officer. A job begins it, on the leave somebody gave.',
        'Domain/Legal/Obligations/ObligationEngine.php' => 'One entity worked through, begun by a job. It writes what is owed and shows it to nobody.',
        'Domain/Ai/Executives/ExecutiveReview.php' => 'One review. A page may ask for it, and a job carries it out as whoever asked.',
        'Domain/Legal/Documents/CorrespondenceThread.php' => 'Counts the letters of a place again after its weekend or its holidays were changed, entity by entity. It writes a day, and tells whoever changed them nothing of a letter.',
        'Domain/Platform/Restore/CutOffWork.php' => 'Closes what a backup caught half way, entity by entity, for the command run by hand after a restore. Only counts come out.',
        'Providers/Legal/LegalCostsInCash.php' => 'The legal costs in a plan of cash, of the entities the reader was given and no other. Without the legal permissions only the day comes out.',
        'Providers/Audit/ProductFilesOnRecord.php' => 'The files a company keeps of its products, for the audit of that company\'s books. What the audit finds is given only to whoever may read both.',
        'Providers/Consolidation/RegistersOfCompanies.php' => 'Asks one entity when its financial year ends, for whoever holds the company whose books are being read. Only the day comes out.',
        'Providers/Enterprise/Treasury/ToldToTheForecast.php' => 'What payers and banks told of the companies whose books a reader of the forecast of cash was given, for no more than their rights there open.',
        'Domain/Connect/Files/Imports.php' => 'One step of a file that somebody who was let into its company looks at, or that the clock lets go of, written down in that company.',
        'Domain/Connect/Files/Takes.php' => 'Carries out what a person decided about a file, in the company the file was brought to. Nothing comes out.',
        'Domain/Connect/Build/Builder.php' => 'One step of a connector that somebody who was let into its company writes, hands in or takes back, written down in that company.',
        'Domain/Connect/Build/Preview.php' => 'A try of a connector in the company of whoever writes it. Whatever it writes is rolled back, and what comes out goes to that person.',
        'Domain/Connect/Build/WouldChange.php' => 'What another way of reading would change of the facts of one company, for a person who was let into it. Numbers come out, and amounts only for whoever may see them.',
        'Domain/Connect/Life/AccountDesk.php' => 'An account in the company that holds it, moved by a person who was let into it. Whose rights it needs is asked before anything of it is read.',
        'Domain/Connect/Life/HostDesk.php' => 'A server somebody named for the company they were let into, and the yes or no of another person of it.',
        'Domain/Connect/Life/SourceDesk.php' => 'Moves a source between the company that holds its account and the one it is for. The door asks for the right at both.',
        'Domain/Connect/Reading/Reader.php' => 'The source and the account a reading is about, each in the company it stands in. The company of the reading is the one its run was begun for.',
        'Domain/Connect/Way/Gate.php' => 'One question to a provider in the company that holds the account. What comes back goes to whoever was let into the company, or to the run that asked.',
        'Http/Controllers/Api/V1/Enterprise/Wire/SourcesController.php' => 'The company somebody gives a source to, read after they were found to hold the right to do so there. One they may not know of and one they may not give to are refused alike.',
        'Domain/Connect/Runs/Due.php' => 'What the clock finds due in any company, and then each reading, stream or hole within its own company alone. Only how many come out.',
        'Domain/Connect/Runs/EndOfARight.php' => 'The account whose right a provider said has ended, stopped in the company that holds it and told there once. Nothing comes out.',
        'Domain/Connect/Runs/Health.php' => 'Until when the right of an account lasts, asked in the company that holds the account somebody was shown. A day comes out and never the right.',
        'Domain/Connect/Runs/Its.php' => 'The account behind a source, which another company of the same owner may hold. What is told of it is whether and how it may be read.',
        'Domain/Connect/Runs/Refusals.php' => 'A row that somebody who was let into its company leaves out, written down there.',
        'Domain/Connect/Hooks/Door.php' => 'Puts one message away in the company of the door it was let in by, after its signature held. Whether it was let in comes out, and to the provider not even that.',
        'Domain/Connect/Hooks/HookClock.php' => 'Notes on one door in its own company that its provider went quiet. Numbers come out.',
        'Domain/Connect/Hooks/MessageWork.php' => 'Works one message off in the company it was put away in, in the background, and holds the source to still being there.',
        'Domain/Connect/Life/Budgets.php' => 'The sum one account may cost, proposed and decided in the company that holds the account, by people who were let into it.',
        'Domain/Connect/Life/Diagnosis.php' => 'The last days of the rights of an account somebody was shown, asked in the company that holds it. Days and names of ours come out, never a right.',
        'Domain/Connect/Life/EndingRights.php' => 'Each right whose day is near, looked at in its own company alone. Only how many come out.',
        'Domain/Connect/Life/Moves.php' => 'A move of one account by a person who was let into the company that holds it. Its sources that stand with another company end or go on in that company, and how many is all that comes out.',
        'Domain/Connect/Life/Proof.php' => 'One page of one account a person tries. The rows of a source of another company are told to nobody, only how many they are.',
        'Domain/Connect/Life/Spending.php' => 'What one account may cost and has cost, asked in the company that holds it before each question.',
        'Domain/Connect/Life/StorageDesk.php' => 'The names of the storages one account met, read and decided in the company that holds it, after it was asked whether whoever asks may.',
        'Domain/Connect/Life/Versions.php' => 'By which version one account is read. The sources of it that stand with another company begin anew there, and that there are some is all that is said.',
        'Domain/Connect/Life/WordsNobodyDescribed.php' => 'The version of a connector an account runs on, in the company that holds it and wrote it.',
        'Domain/Connect/Life/HookDesk.php' => 'An address for one source in the company it is given to, made by a person who was let into it, and noted on the trail of the company that holds the account.',
        'Domain/Fabric/Events/Again.php' => 'Plays events of one company again for a person who was let into it and may do that.',
        'Domain/Fabric/Events/Hub.php' => 'Writes down what happened in the company that whoever tells it names, beside the fact it is about. The number of new ones comes out.',
        'Domain/Fabric/Events/Turns.php' => 'Lets those who hear have their turns in one company at a time, in the background.',
        'Providers/Enterprise/Hub/WakesWhatMay.php' => 'Whether a source may still be read, asked in its company and in the one that holds its account. Yes or no comes out.',
        'Domain/Connect/Runs/RunDesk.php' => 'One reading of a source in the company it belongs to, begun by a person who was let into it or by the clock.',
        'Domain/Connect/Runs/Runner.php' => 'A slice of one reading in its company, in the background. The right that ended is written down in the company that holds the account.',
        'Domain/Connect/Runs/Stops.php' => 'Whether reading is stopped, asked in the company of the source and in the one that holds its account. Yes or no comes out.',
        'Domain/Connect/Runs/StreamDesk.php' => 'What is read of one source, chosen by a person who was let into its company and written down there.',
        'Domain/Enterprise/Connecting/ConnectedSystems.php' => 'What is connected in each company of a page, looked at in that company alone, after the door found that the reader holds it. Of an account another company holds only its source is told.',
        'Domain/Enterprise/Connecting/StepsOfConnecting.php' => 'How many of the sources of an account somebody was shown are read, counted in the company each belongs to. One number comes out, and no company.',
        'Domain/Enterprise/Center/EnterpriseSwitch.php' => 'Asks companies whether the connectivity center is on for them, after the door found that the reader holds them, or for a job. On or off comes out.',
        'Domain/Fabric/Intake/Intake.php' => 'Takes in what one source told, for the company that source was given to by a person, begun by a poll, a message or a file. How many rows were new comes out.',
        'Domain/Fabric/Intake/Persons.php' => 'The country a telephone number is completed with and the sealed key of one company, to make a digest of a person with. Only the digest comes out.',
        'Domain/Fabric/Keep/Retention.php' => 'The nightly round takes away what one company chose not to keep any longer. Numbers of rows come out.',
        'Domain/Fabric/Keep/Forget.php' => 'Forgets one person in the company behind whose door somebody with the right to run the center stands, which it asks again. How many rows were met comes out.',
        'Domain/Strategy/Center/StrategySwitch.php' => 'Asks one company whether the strategic center is on for it, after the door found that the reader holds it, or for a job. On or off comes out.',
        'Providers/Strategy/WatchNotices.php' => 'What changed on the things a company follows, company by company, for the notices. Each is told only to whoever holds that company.',
        'Domain/Strategy/Center/InsideOneCompany.php' => 'One turn of the strategic center for one company, begun by a job, or a change told to the parts, which put work into the queue. What comes of it is kept with the permissions it costs, and shown to nobody here.',
        'Domain/Research/Limits/ResearchAllowances.php' => 'Opens what one run of research may take, for the company its job names. Limits come out, and are shown to nobody here.',
        'Domain/Research/Limits/RunAllowance.php' => 'What one run of research takes, counted for the company its job names. Yes, no and the reason come out.',
        'Domain/Ai/Budget/BudgetKeeper.php' => 'Asks whether the research of the company a call is paid for stands still. Yes or no comes out.',
        'Domain/Legal/DataRooms/RoomGuests.php' => 'Somebody with a link has no account to be asked about. The link names the entity, and is itself asked about on every request.',
    ];

    /** What a page may never call, because it would work for a person nobody asked about. */
    private const NOT_FROM_A_PAGE = '/\b(LegalNotices|CentreNotices|ClosingDeadlineDetector|OnBehalfOf|OfficerCycle)\b|->(carryOut|wasCutOff|evaluateEntity)\(/';

    /** The one way in for somebody without an account, and what serves it. */
    private const FOR_A_GUEST = '#^Http/(Controllers/Api/V1/Outside/GuestRoomController|Support/Room(Delivery|Proof))\.php$#';

    /** The one way in for an adviser with an account: to a room that was assigned to them by name. */
    private const FOR_AN_ADVISER = 'Http/Controllers/Api/V1/Legal/AdviserAssignedController.php';

    /**
     * A pass the schedule asks for again.
     *
     * @var array<string, string> the job, and the command that queues it anew
     */
    private const COMES_ROUND_AGAIN = [
        'AskAboutFiling' => 'AskAboutFilings',
        'EscalateGuardrailHold' => 'EscalateGuardrailHolds',
        'KeepComplianceRegisters' => 'KeepComplianceRegisters',
        'RecheckApprovedClose' => 'RecheckApprovedCloses',
        'RecheckFiling' => 'RecheckFilings',
    ];

    /** @return array<string, string> what runs without a request and touches anything legal */
    private static function unattended(): array
    {
        return array_filter(
            self::code('Jobs', 'Console/Commands'),
            static fn (string $code): bool => preg_match('/use App\\\\(Domain\\\\Legal|Models\\\\Legal|Jobs\\\\Contracts\\\\LegalWork)/', $code) === 1,
        );
    }

    /**
     * Work nobody is signed in for says whose records it reads.
     *
     * A job was handed its subject and is held to it: one legal entity, or the one company whose
     * books it is about. A command chooses, with the scope lifted, and what it chose is either queued
     * or gone through one legal entity at a time. Work done for a person is done as that person.
     */
    #[Test]
    public function every_unattended_legal_pass_is_held_to_what_it_may_read(): void
    {
        $held = [];

        foreach (self::unattended() as $path => $code) {
            if (in_array($path, self::PUBLIC_KNOWLEDGE, true)) {
                continue;
            }

            if (isset(self::BY_HAND[$path]) || in_array($path, self::COUNTED_BY_HAND, true)) {
                self::assertTrue(isset(self::BY_HAND[$path]) === str_contains($code, '{--write'), $path.' changes something without being told to');
                self::assertSame(1, preg_match('/\$signature = \'([\w:-]+)/', $code, $named), $path);
                self::assertStringNotContainsString($named[1], (string) file_get_contents(dirname(__DIR__, 2).'/routes/console.php'), $path);

                continue;
            }

            $held[] = $path;
            $narrowed = preg_match('/->run(Only|UpkeepOf)\(\s*(\(int\) )?\$/', $code) === 1;

            if (str_starts_with($path, 'Jobs/')) {
                self::assertTrue(
                    preg_match('/->(run(Only|UpkeepOf)|carryOut|workFor)\(\s*\$this->legalEntityId,|->runOver\(\[(\(int\) )?\$\w+->(companyId|company_id)\]/', $code) === 1,
                    $path.' reads records without saying whose',
                );
                self::assertStringNotContainsString('runUnscoped', $code, $path.' was handed one subject and could read them all');
            } elseif (! str_contains($code, 'runUnscoped')) {
                // One that queues a run for each company reads no legal record itself.
                self::assertTrue(
                    (str_contains($code, '::dispatch(') && ! str_contains($code, 'use App\Models\Legal'))
                    || preg_match('/\$\w*(companies|context|company)\w*->resolve\(.*\$\w*(entit)\w*->resolve\(/is', $code) === 1,
                    $path.' works as nobody and would find nothing',
                );
            } else {
                self::assertTrue($narrowed || str_contains($code, '::dispatch('), $path.' should choose who is looked at, and look at them one by one');
            }
        }

        foreach (['Jobs/WatchLegalEntity.php', 'Jobs/RunBooksAudit.php', 'Console/Commands/WatchLegalEntities.php', 'Console/Commands/PruneLegalDocuments.php'] as $known) {
            self::assertContains($known, $held);
        }

        // Work for the strategic center is handed to its turns, which hold it to the one company before anything of it runs.
        $center = self::code('Domain/Strategy/Center');
        self::assertMatchesRegularExpression('/function workFor\(int \$companyId,[^{]+\{\s*\$this->inside->run\(\$companyId,/', $center['Domain/Strategy/Center/Turns.php']);
        self::assertMatchesRegularExpression('/function run\(.+?->runOnly\(\$id,/s', $center['Domain/Strategy/Center/InsideOneCompany.php']);

        foreach (self::PUBLIC_KNOWLEDGE as $path) {
            self::assertDoesNotMatchRegularExpression('/LegalEntity\b|LegalObligation|LegalDocument|LegalCase|LegalRisk/', self::code('Jobs', 'Console/Commands')[$path], $path);
        }

        // Being held to an entity on nobody's behalf is for work with no reader. A page that did it
        // would show an entity to somebody who was never given it. The notices are worked out by the
        // scheduler, and who may read each is asked one person at a time after that.
        $itself = [];

        foreach (self::code('') as $path => $code) {
            if (preg_match('/(?<!\$this)->run(Only|UpkeepOf)\(/', $code) === 1 && ! in_array($path, self::WORKS_OUT_NOTICES, true)
                && preg_match('#^(Jobs|Console/Commands)/#', $path) !== 1) {
                $itself[] = $path;
            }

            if (str_starts_with($path, 'Http/')) {
                self::assertDoesNotMatchRegularExpression(self::NOT_FROM_A_PAGE, $code, $path);

                if ($path === self::FOR_AN_ADVISER) {
                    self::assertStringContainsString('->guests->enterAssigned(', $code);
                    self::assertStringNotContainsString('->guests->enter(', $code, 'an adviser comes in by what was assigned to them and not by the word of a link');
                } elseif (preg_match('/\bRoomGuests\b/', $code) === 1) {
                    self::assertMatchesRegularExpression(self::FOR_A_GUEST, $path, 'a page for somebody with an account opens a room as a guest would');
                }
            }
        }

        self::assertEqualsCanonicalizing(array_keys(self::HOLDS_ITSELF), $itself, 'an entity would be read for somebody nobody asked about, or no longer is and is still named here');
    }

    /**
     * Whoever reads why a figure is old is told that a pass was cut off, and not left with silence.
     *
     * One the schedule asks for again says so too. Until the next has run, its work is not done.
     */
    #[Test]
    public function every_legal_pass_closes_its_own_record_when_it_is_cut_off(): void
    {
        $silent = [];
        $schedule = (string) file_get_contents(dirname(__DIR__, 2).'/routes/console.php');

        foreach (self::unattended() as $path => $code) {
            if (! str_starts_with($path, 'Jobs/')) {
                continue;
            }

            // Trying again needs a wait between the tries, or three failures take one second.
            if (preg_match('/\$tries = ([2-9])/', $code) === 1) {
                self::assertStringContainsString('$backoff', $code, $path);
            }

            if (! str_contains($code, 'function failed(')) {
                $silent[] = basename($path, '.php');
            }
        }

        self::assertSame([], $silent, 'These end without a word when their worker is killed.');

        foreach (self::COMES_ROUND_AGAIN as $job => $command) {
            $code = self::code('Console/Commands')['Console/Commands/'.$command.'.php'];
            self::assertMatchesRegularExpression('/^use App\\\\Jobs\\\\'.$job.'( as \w+)?;/m', $code, $command.' does not queue it');
            self::assertStringContainsString('::dispatch(', $code, $command.' queues nothing');
            self::assertSame(1, preg_match("/signature = '([\w:-]+)/", $code, $name));
            self::assertStringContainsString("Schedule::command('".$name[1]."')", $schedule, $name[1].' is in no schedule');
        }
    }

    /**
     * One way to tell somebody something. A legal service that wrote its own row would skip the
     * reader's permissions, their quiet hours, the record of what was sent and the once-only key.
     */
    #[Test]
    public function nothing_in_the_centre_writes_a_notice_itself(): void
    {
        foreach (self::code('Domain/Legal', 'Http/Controllers/Api/V1/Legal', 'Providers/Legal', 'Jobs') as $path => $code) {
            self::assertDoesNotMatchRegularExpression(
                "/\bNotification::(query\(\)(?:(?!;).)*->)?(create|firstOrCreate|updateOrCreate|insert|upsert|forceCreate)\(|new Notification\(|table\('notifications'\)/s", $code, $path,
            );
        }
    }
}
