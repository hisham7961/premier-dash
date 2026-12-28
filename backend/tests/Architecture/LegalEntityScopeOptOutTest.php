<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\LegalEntityContext;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Where anything steps outside the legal-entity scope, and what stands in its place.
 *
 * The twin of {@see HttpCompanyScopeTest}, and deliberately wider. The company scope is dropped
 * only in controllers, so that test walks `app/Http`. The legal scope is dropped only in the
 * **domain layer** — the directory that writes legal records and the context that derives the scope
 * itself — and nowhere in `app/Http` at all. Walking `app/Http` alone would therefore find nothing
 * and pass forever, which is the worst kind of guard: one that reports a clean tree because it is
 * looking at the wrong half of it. This walks all of `app/`, and the HTTP layer's emptiness is a
 * claim this test makes rather than an assumption it rests on.
 *
 * `LegalEntityScoped`'s docblock used to say the opt-out list started at zero. It never did: five of
 * the six sites below shipped with M1a, in the same commit as the trait. That sentence is the reason
 * this test exists at all — a reader who believed it would have stopped looking for the grant check
 * in exactly the five methods that have one.
 *
 * ## Five kinds, each held to something a machine can check
 *
 * An allowlist whose only requirement is "be on the list" excuses the tree instead of describing it.
 * So each entry declares *why* it is safe, and the reason has to be of a kind this test can verify:
 *
 * - **`rechecks`** — the method asks `allows()` or `isGranted()` about the record before touching it.
 *   The grant check *is* the boundary once the scope is gone, so it must be in the same method.
 * - **`creates`** — the opt-out is on an insert. The row does not exist yet, so no scope could have
 *   contained it, and there is nothing to re-check.
 * - **`probes`** — an existence check whose answer names nobody. Verified by what the query may *not*
 *   do: no `first()`, `get()`, `pluck()` or `value()`, so there is no row to leak a field from.
 * - **`derives`** — it computes the scope. Nothing can be checked against the scope here without a
 *   cycle, so instead the kind is pinned to the one file allowed to use it.
 * - **`presents`** — somebody with no account presents a secret, and the secret is the grant. Pinned
 *   to the one method that does it, which may look a row up by the digest of that secret and by
 *   nothing else.
 *
 * Adding a site means adding a line here, with its kinds and its reason, which is the point.
 */
final class LegalEntityScopeOptOutTest extends TestCase
{
    /**
     * Every place under `app/` that drops the legal-entity scope.
     *
     * Keyed by `relative/path.php::method`. `kinds` is one or more of `rechecks`, `creates`,
     * `probes`, `derives`; `why` is read by whoever adds the next one.
     *
     * @var array<string, array{kinds: list<string>, why: string}>
     */
    private const ALLOWED = [
        'Domain/Legal/Discovery/CompanyLawResearch.php::isACompanys' => [
            'kinds' => ['probes'],
            'why' => 'A walk or a search is a shared row that does not say a company asked for it. Before one is carried out on nobody\'s account, it is asked whether it is some company\'s, so that it is stopped and not paid for by another. The answer is yes or no.',
        ],
        'Domain/Legal/LegalEntityDirectory.php::problemsWith' => [
            'kinds' => ['probes'],
            'why' => 'The duplicate-registration check behind `legal_entities_registration_unique`. '
                .'The partial unique index it reports is itself unscoped, so a scoped check would '
                .'report no conflict and let the insert fail as a 500 with a constraint name in it — '
                .'and it would do that precisely when the holder is an entity this reader cannot see, '
                .'which is the case the check exists for. It asks `exists()` and nothing else: the '
                .'problem key names no entity, because that a government-issued number is claimed is '
                .'what an owner needs to resolve a duplicate, and who holds it is a company fact §29 '
                .'keeps out of a validation message.',
        ],
        'Domain/Workforce/Academy/Place/PlaceOfPractice.php::company' => [
            'kinds' => ['creates'],
            'why' => 'A company of invention, for an employee to be tried on. It is written in a transaction '
                .'that is always taken back, so it is never there for anybody.',
        ],
        'Domain/Legal/LegalEntityDirectory.php::create' => [
            'kinds' => ['creates'],
            'why' => 'The entity does not exist yet. Every scope is a predicate on rows, and there is '
                .'no row. The authority to create one is the route\'s `legal.manage_entities`.',
        ],
        'Domain/Legal/LegalEntityDirectory.php::propose' => [
            'kinds' => ['rechecks', 'creates'],
            'why' => 'Two sites. The live-link lookup must see a link to an entity this reader cannot '
                .'reach, or §5\'s "do not duplicate a real company" would hold only for the entities '
                .'they happen to hold; it is bounded by the `company_id` the caller was granted on the '
                .'line above, and the two answers it can give — `already_linked` and '
                .'`company_belongs_to_another_legal_entity` — are both about that company. The insert '
                .'then creates the very link the grant would be derived from.',
        ],
        'Domain/Legal/LegalEntityDirectory.php::unclaimed' => [
            'kinds' => ['rechecks'],
            'why' => 'The question `propose()` asks, before anybody asks it: whether an entity already '
                .'claims a company. Each company is checked against the caller\'s own grants first, and '
                .'the answer is company ids alone: whose entity it is is never said.',
        ],
        'Domain/Legal/Profile/RegistrationRegister.php::numberProblems' => [
            'kinds' => ['probes'],
            'why' => 'Whether an authority has already given this number to another company, asked of '
                .'every entity because the case it exists for is the one the writer cannot see. It asks '
                .'`exists()` and nothing else, and the answer names no entity: that a number an '
                .'authority issued is taken is what somebody needs to find a mistake, and whose it is '
                .'would be a fact about a company they do not hold.',
        ],
        'Domain/Legal/CrossBorder/TwoSides.php::held' => [
            'kinds' => ['rechecks'],
            'why' => 'The scope of a request is the entities the reader has selected, and a comparison '
                .'names a second one they may not have. `isGranted()` is the first statement, and the '
                .'entity is handed on only when every company behind it is theirs as well.',
        ],
        'Domain/Legal/CrossBorder/TwoSides.php::between' => [
            'kinds' => ['rechecks'],
            'why' => 'Reads the link between two entities, whose row carries only the lower id. Both '
                .'have to be held whole first, and a reader who holds one gets the same null as if '
                .'there were no link.',
        ],
        'Domain/Legal/CrossBorder/TwoSides.php::open' => [
            'kinds' => ['rechecks'],
            'why' => 'Reads the pairs somebody made under a link, whose rows carry only the lower id. '
                .'It asks for the grant and then for the link in force, on every read.',
        ],
        'Domain/Legal/CrossBorder/TwoSides.php::document' => [
            'kinds' => ['rechecks'],
            'why' => 'One document in the file of the other entity of a link that `open()` has just '
                .'found in force. The grant is asked for again here, and the row is held to that entity.',
        ],
        'Domain/Legal/CrossBorder/TwoSides.php::relationships' => [
            'kinds' => ['rechecks'],
            'why' => 'Lists links between entities, each filtered to those whose two sides this reader '
                .'holds whole. A link they hold one side of is left out and not mentioned.',
        ],
        'Domain/Legal/Modules/Reports/ComplianceReports.php::others' => [
            'kinds' => ['rechecks'],
            'why' => 'What a report on several entities can name. The scope of the request holds the '
                .'entities of the companies on show, and somebody choosing what a report covers is '
                .'offered all they were let into. Each one is asked of `isGranted()` before it is '
                .'named, and the report itself is read back under the scope of those it names.',
        ],
        'Domain/Access/LegalEntityContext.php::givenTo' => [
            'kinds' => ['derives'],
            'why' => 'It reads `user_legal_entity_access` to compute the scope. Applying the scope '
                .'here would make the scope depend on itself.',
        ],
        'Domain/Legal/DataRooms/RoomLinks.php::presented' => [
            'kinds' => ['presents'],
            'why' => 'Somebody outside holds a link and no account, so there is nobody to scope for. The '
                .'secret they present is the whole of what they are let in by: sixty-four characters '
                .'from the machine\'s own randomness, looked up by its digest, naming one link to one '
                .'room of one entity. Everything after it runs held to that entity.',
        ],
    ];

    /** The kinds an entry may declare. */
    private const KINDS = ['rechecks', 'creates', 'probes', 'derives', 'presents'];

    /**
     * Every place under `app/` that lifts the legal-entity scope for a whole callback.
     *
     * `withoutLegalEntityScope()` drops the scope for one query, which is why the list above can ask
     * what that query does. {@see LegalEntityContext::runUnscoped} drops it for
     * everything a callback touches, directly or through six layers of calls, so no amount of reading
     * the call site tells you what it reached. That makes it the wider of the two holes and, until
     * this test existed, the unguarded one: its docblock promised that "every caller is listed in
     * `LegalHttpScopeTest`", and no such test was ever written.
     *
     * Two kinds are checkable, and between them they cover what a scheduled caller legitimately does:
     *
     * - **`given_its_subject`** — the method names one entity the caller chose: a `LegalEntity`
     *   parameter, or the id of one carried on the job. Either way its boundary was decided by
     *   whoever chose that entity, and the lift reads and writes that entity's rows alone.
     * - **`enumerates`** — the method lists entities for a schedule, which is the one thing that
     *   cannot be handed a subject. Held to writing nothing: no `create`, `update`, `save` or
     *   `delete` in the method, so an enumerator can choose what to look at but never what to
     *   change. It queues work that derives its own boundary again.
     *
     * A method that both enumerated and wrote would be one that picked its own scope and then acted
     * on it, which is the shape neither kind permits. One thing here does that and says so:
     *
     * - **`run_by_hand`** — a command about the installation and not about a reader, run once by
     *   somebody at a terminal. It writes nothing unless told to, in the name of a person whose
     *   permission it asks for, and nothing schedules it.
     *
     * @var array<string, array{kinds: list<string>, why: string}>
     */
    private const LIFT_ALLOWED = [
        'Domain/Connect/Build/WrittenManifests.php::among' => [
            'kinds' => ['enumerates'],
            'why' => 'A connector one company wrote can be shared with every company of the center, by whoever administers it. '
                .'What is looked through are its own versions and the shared ones, which hold words about a provider and '
                .'nothing of a company. No account, no right and no fact is reached.',
        ],
        'Domain/Connect/Life/AccountDesk.php::sourcesOf' => [
            'kinds' => ['given_its_subject'],
            'why' => 'An account of one company can hold a source that was given to another. Pointed at another shop, '
                .'none of them may be read on before it was seen there, whoever they belong to. The one company that '
                .'holds the account is named and so is the account, no fact is reached, and the person is told a number.',
        ],
        'Domain/Legal/Closing/BookClock.php::zoneOf' => [
            'kinds' => ['given_its_subject'],
            'why' => 'Which day it is where a set of books is kept is the same for every reader, and a month '
                .'that ended sooner for one who sees fewer entities would close differently. The one entity '
                .'is named by its verified link to those books, and all that comes out is its time zone.',
        ],
        'Domain/Legal/Restore/EntityRestore.php::run' => [
            'kinds' => ['given_its_subject'],
            'why' => 'A command run on the server puts one named entity back from a backup, with nobody '
                .'signed in. The lift reads that entity, by its number, to name it in the audit log.',
        ],
        'Domain/Legal/Restore/EntityRestore.php::checkFiles' => [
            'kinds' => ['given_its_subject'],
            'why' => 'The same command holds each file it copied to what was recorded when it arrived. It '
                .'reads the papers of the one entity being put back, and only those whose file it copied.',
        ],
        'Providers/Audit/ApprovedDeductionRules.php::of' => [
            'kinds' => ['given_its_subject'],
            'why' => 'The books of a company are examined by a queue that runs as nobody, and under the '
                .'scope no rule would ever be found to cover it. The one entity is named by the verified '
                .'link to that company, nothing is written, and what comes out is which approved rules '
                .'covered it on which days, never the facts about it that decided so.',
        ],
        'Domain/Legal/Guardrails/FindingReader.php::about' => [
            'kinds' => ['given_its_subject'],
            'why' => 'A guardrail governs people who may not read the registers: the person exporting '
                .'a report often holds no legal permission, and a protection that failed closed for '
                .'exactly those people would let every one of them through. The one legal person is '
                .'a parameter, nothing is written, and what comes out names which record and never '
                .'what it says.',
        ],
        'Domain/Research/Limits/Ceilings.php::over' => [
            'kinds' => ['given_its_subject'],
            'why' => 'A ceiling over several companies binds the research of each, and the run of one company has only that '
                .'one in scope. It finds the ceilings the named company is under, and no other company comes out.',
        ],
        'Domain/Research/Limits/Ceilings.php::companiesUnder' => [
            'kinds' => ['enumerates'],
            'why' => 'Which companies are bound together, to add up what they took and to decide whether somebody holds all of '
                .'them. Whoever does not is not told that the ceiling is there.',
        ],
        'Domain/Research/Limits/Consumption.php::pagesUnder' => [
            'kinds' => ['enumerates'],
            'why' => 'How many pages the companies under one ceiling read this month, to know whether one of them may read '
                .'another. One number comes out, and the run is told yes or no.',
        ],
        'Providers/Enterprise/Treasury/ToldToTheForecast.php::mark' => [
            'kinds' => ['enumerates'],
            'why' => 'A kept forecast of cash asks whether anything moved that it was told of the companies whose books its '
                .'reader was given. Counts and moments go into one closed sign, and nothing of a row comes out.',
        ],
        'Domain/Enterprise/Center/EnterpriseSwitch.php::among' => [
            'kinds' => ['enumerates'],
            'why' => 'The door of the connectivity center, a job and a kept answer ask for which of the companies that were '
                .'already found to be somebody\'s it is on. It is given the ids, answers with those of them, and says nothing else.',
        ],
        'Domain/Connect/Hooks/Door.php::knock' => [
            'kinds' => ['enumerates'],
            'why' => 'A provider knocks with an address and no company. The digest of that address finds the one door it '
                .'belongs to, and everything after is done in the company of that door.',
        ],
        'Domain/Connect/Hooks/HookClock.php::send' => [
            'kinds' => ['enumerates'],
            'why' => 'The clock looks over every company for messages and turns that nobody took up. It reads which companies '
                .'they are of and hands each one to a job that is held to that company.',
        ],
        'Domain/Connect/Hooks/HookClock.php::listen' => [
            'kinds' => ['enumerates'],
            'why' => 'The clock looks over every company for open addresses nobody heard from in a while. Whether one of them went '
                .'quiet is then asked in its company alone.',
        ],
        'Domain/Connect/Hooks/HookClock.php::clear' => [
            'kinds' => ['enumerates'],
            'why' => 'The nightly round has to learn which companies have an address for messages. It reads their ids, and '
                .'messages whose time is over go in one of them at a time.',
        ],
        'Http/Controllers/Api/V1/Enterprise/Wire/SaysWhyNot.php::named' => [
            'kinds' => ['enumerates'],
            'why' => 'What stands in the way of giving a source to a company can be another company\'s. The desk found which '
                .'rows those are; each is held to what this reader may see, its company and the one that holds its account '
                .'both, before anything of it is named. Whatever is left out is not mentioned.',
        ],
        'Http/Controllers/Api/V1/Enterprise/Hub/EventsController.php::everywhere' => [
            'kinds' => ['enumerates'],
            'why' => 'Whoever administers the center asks whether messages and events are worked off in the whole installation. '
                .'Numbers and a moment come out, and nothing that says whose they are.',
        ],
        'Domain/Connect/Life/EndingRights.php::work' => [
            'kinds' => ['enumerates'],
            'why' => 'The clock looks over every company for rights whose last day is near, and takes of each its number, its '
                .'day and whose it is, never the right. What is then said or stopped is done in that company alone.',
        ],
        'Domain/Connect/Life/SourceDesk.php::isReadOnce' => [
            'kinds' => ['enumerates'],
            'why' => 'One shop read through accounts of two companies is every order counted twice, so whether it is given '
                .'already is asked of every company. Only numbers of rows come out, and whoever gives it is told whose they '
                .'are only where they may see that company. No fact and no right is reached.',
        ],
        'Domain/Connect/Runs/Due.php::all' => [
            'kinds' => ['enumerates'],
            'why' => 'The clock looks over every company for what is due, two hundred at a time, and takes of each row whose it '
                .'is. Whatever is then done with one is done in its company alone, and nothing of it is answered to anybody.',
        ],
        'Domain/Connect/Runs/Health.php::givenElsewhere' => [
            'kinds' => ['enumerates'],
            'why' => 'An account can hold sources that were all given to other companies, and then nothing of it waits for the one '
                .'that holds it. It is given the accounts whoever asks holds already and answers with the numbers of those of them, '
                .'and to which companies the sources were given, and how many, stays here.',
        ],
        'Domain/Connect/Runs/Stops.php::among' => [
            'kinds' => ['enumerates'],
            'why' => 'The center asks which of the companies somebody was already found to see have their reading stopped. It is '
                .'given the ids, answers with those of them, and says nothing else.',
        ],
        'Domain/Connect/Runs/Stops.php::holding' => [
            'kinds' => ['enumerates'],
            'why' => 'Whether accounts are stopped, asked for the companies that hold them and those they are read for, which '
                .'whoever asks names. It is given the ids and answers yes or no of an account, and who stopped it and why stays here.',
        ],
        'Domain/Connect/Runs/InLine.php::waits' => [
            'kinds' => ['enumerates'],
            'why' => 'Whose turn it is to ask a provider depends on how many readings run in all companies, and on whether the '
                .'same account is asked for another one. Two numbers and a yes come out, and a reading is told to wait or to go.',
        ],
        'Domain/Strategy/Center/StrategySwitch.php::among' => [
            'kinds' => ['enumerates'],
            'why' => 'The door of the strategic center asks for which of the companies somebody named, and was '
                .'found to hold, it is on. That is before the request is held to them, so the scope is still '
                .'what they chose elsewhere. It is given the ids, answers with those of them, and says nothing else.',
        ],
        'Domain/Strategy/Discovery/QuerySanitiser.php::namesAnotherCompany' => [
            'kinds' => ['given_its_subject', 'enumerates'],
            'why' => 'Whether words that are to leave name another company of the owner. Whoever does not hold that company '
                .'would send its name out as easily as somebody who does, and must not learn that it is there. Only the '
                .'names are read, and yes or no comes out in the same sentence as for a name in the books.',
        ],
        'Domain/Strategy/Center/Turns.php::companies' => [
            'kinds' => ['enumerates'],
            'why' => 'The schedule has to learn which companies the strategic center works for, and nobody is '
                .'there to scope that to. Each company is then worked for inside itself alone, and nothing '
                .'of any of them is told here.',
        ],
        'Console/Commands/PruneLegalDocuments.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'The nightly schedule has to learn which entities hold a document whose '
                .'retention has ended, and no caller exists to scope that to. It reads entity ids '
                .'and hands each one to the method below, which is where anything is removed.',
        ],
        'Console/Commands/GradeCorrespondence.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'The nightly schedule has to learn which entities have a letter waiting for an '
                .'answer, and no caller exists to scope that to. It reads entity ids and hands each '
                .'one to the method below.',
        ],
        'Console/Commands/ClearConnectFiles.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'The clock has to learn for which companies a file lies here that nobody took in. It reads their '
                .'ids and hands each one to `Imports::sweep()`, which is held to that company and is where a file goes.',
        ],
        'Console/Commands/LookAtBudgets.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'The nightly schedule has to learn which companies have an approved budget, and has no reader to be '
                .'scoped by. It reads their ids, and the versions of each are read inside that one company.',
        ],
        'Console/Commands/LookAtTrust.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'The hourly schedule has to learn which companies were given a source, and has no reader to be '
                .'scoped by. It reads their ids and puts one job in line for each, and the job is held to its one company.',
        ],
        'Console/Commands/TieFacts.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'The schedule has to learn which companies the connectivity center is on for, and has no reader '
                .'to be scoped by. It reads their ids and puts one job in line for each, and the job is held to its '
                .'one company.',
        ],
        'Console/Commands/LookWhatCompaniesHangOn.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'The nightly schedule has to learn which companies the center is on for or keep procedures, and has '
                .'no reader to be scoped by. It reads their ids and puts one job in line for each, held to that company.',
        ],
        'Console/Commands/LookWhatIsMissingAndWhatCame.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'The nightly schedule has to learn which companies the center works for, and has no reader to be '
                .'scoped by. It reads their ids and puts one job in line for each, held to that company.',
        ],
        'Console/Commands/LookWhatCameOfForecasts.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'The nightly schedule has to learn which companies the connectivity center is on for, and has no '
                .'reader to be scoped by. It reads their ids and puts one job in line for each, held to that company.',
        ],
        'Console/Commands/MatchThings.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'The schedule has to learn which companies the connectivity center is on for, and has no reader '
                .'to be scoped by. It reads their ids and puts one job in line for each kind of thing of each, and the '
                .'job is held to its one company.',
        ],
        'Console/Commands/ClearTheHub.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'The nightly schedule has to learn which companies chose for how long to keep what their sources told. '
                .'It reads their ids, and what happened is taken away in one of them at a time.',
        ],
        'Console/Commands/ClearFabric.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'The nightly schedule has to learn which companies chose for how long to keep what their '
                .'sources told, and has no reader to be scoped by. It reads their ids and hands each one to the '
                .'method below, which is held to that company and is where anything is taken away.',
        ],
        'Console/Commands/EscalateGuardrailHolds.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'A schedule has no reader, so under the scope no hold would ever be found waiting. It '
                .'reads ids and queues a job each; the job asks again whether the hold was answered, and '
                .'nothing about a decision is shown or changed here.',
        ],
        'Console/Commands/EvaluateObligations.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'The schedule has to choose which entities to evaluate, and that choice cannot '
                .'itself be scoped to a caller who does not exist. It reads ids and queues a job each; '
                .'the job re-reads the entity and the engine re-derives everything, so nothing here '
                .'decides what an entity owes.',
        ],
        'Domain/Legal/Modules/Due/DueNotices.php::worthSaying' => [
            'kinds' => ['enumerates'],
            'why' => 'The alert pass has no signed-in caller, so under the scope no permit would ever be '
                .'announced as running out. It walks every live entity, names each in every query, and '
                .'hands back a register\'s name and a date. Who hears it is the dispatcher\'s decision.',
        ],
        'Console/Commands/KeepComplianceRegisters.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'The schedule has to choose which entities to look at and there is no caller to '
                .'scope the choice to. It reads ids alone and queues one job for each.',
        ],
        'Console/Commands/OpenStandingTasks.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'The hourly choice of which recurring work is due, made by a schedule that has no '
                .'signed-in reader. It reads ids and queues a job each; the job asks again whether whoever '
                .'set the work may still give it out for that entity.',
        ],
        'Console/Commands/RunLegalOfficers.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'The hourly choice of whose turn it is, made by a schedule that has no signed-in reader. '
                .'It reads who gave leave for which entity and queues a job each. The job asks again whether '
                .'the leave stands and whether whoever gave it still reaches that one entity.',
        ],
        'Console/Commands/WatchLegalWork.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'The hourly look at the platform itself, with no reader signed in to be scoped by. This '
                .'lists the entities and nothing about them. Each is then counted held to itself, and only '
                .'how many there are is added up, for a line in the log that names nobody.',
        ],
        'Console/Commands/WatchLegalEntities.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'The schedule chooses which entities are looked at, and no reader is signed in to be '
                .'scoped by. It reads ids and the companies linked to each, and queues a job for each; the '
                .'job is held to its one entity and to the companies that are still authorised when it runs.',
        ],
        'Providers/Legal/CentreNotices.php::enumerate' => [
            'kinds' => ['enumerates'],
            'why' => 'The scheduler works out what there is to tell for every entity, and no reader is signed '
                .'in to be scoped by. This lists the entities and nothing about them; what each has to say '
                .'is then read held to that one entity, and who may hear it is asked of every recipient.',
        ],
        'Domain/Legal/Monitoring/ReEvaluation.php::entitiesUnder' => [
            'kinds' => ['enumerates'],
            'why' => 'A rule put in force applies to every entity in its jurisdiction, and so do the days '
                .'off recorded for it, whoever did that. They may not reach all of them, so the ids are '
                .'read without the scope and one job each is queued. Only how many there are goes back '
                .'to that person.',
        ],
        'Domain/Legal/Documents/CorrespondenceThread.php::daysOffChanged' => [
            'kinds' => ['enumerates'],
            'why' => 'The holidays of a place move the last day of letters written to every entity it sent '
                .'one to, and whoever records them may not reach all of those. It reads entity ids and hands '
                .'each one to the method below, which counts held to that entity. Nothing of it is answered.',
        ],
        'Domain/Legal/Monitoring/ReEvaluation.php::entitiesConcernedBy' => [
            'kinds' => ['enumerates'],
            'why' => 'The entities a changed text concerns were worked out when it was noticed. Whoever '
                .'accepts the change may not reach all of them, so the ids are read without the scope and '
                .'one job each is queued. Only how many there are goes back to that person.',
        ],
        'Domain/Legal/Monitoring/ChangeImpact.php::entitiesConcerned' => [
            'kinds' => ['enumerates'],
            'why' => 'A source is read on a schedule by nobody, and which entities a change in it concerns '
                .'has to be complete or a missing one would read as unconcerned. The rows it leads to '
                .'carry their entity, and a reader sees them only through their own grant.',
        ],
        'Console/Commands/RecheckApprovedCloses.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'The schedule has to find every signed close, whichever company it is of, and there '
                .'is nobody signed in to scope that to. It reads two ids a row and queues a job each; '
                .'the job reads one period under the one company it belongs to and decides there.',
        ],
        'Providers/Legal/TaxDueInCash.php::fallingDue' => [
            'kinds' => ['enumerates'],
            'why' => 'A cash statement is also worked out by an alert, by a queued report and for the '
                .'record of a closed period, where nobody is signed in to scope an entity to. It walks '
                .'the companies of the statement and reaches an entity only through the verified link '
                .'one of them holds, which is what gives a reader of that company the entity as well. '
                .'What the reader may not see of a tax is still withheld by their own grants.',
        ],
        'Domain/Legal/Tower/RestsOn.php::behind' => [
            'kinds' => ['enumerates'],
            'why' => 'A statement of cash counts the taxes of every entity its books belong to, whether or not its '
                .'reader may open the entity, so what is kept of it has to move with their records too. It reads '
                .'which entities those are, by the verified link, and for each table one number that says whether a '
                .'row is another one. Nothing of a record is read, and only a hash of it all comes out.',
        ],
        'Console/Commands/RecheckFilings.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'The same for filings that were reviewed or approved. It reads three ids a row and '
                .'queues a job each; the job reads one filing under the one company and the one entity '
                .'it belongs to and decides there.',
        ],
        'Console/Commands/AskAboutFilings.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'Nobody is signed in when the time comes to ask an authority about a filing again. It reads '
                .'three ids a row and queues a job each; the job reads one submission under the one company and '
                .'the one entity it belongs to, asks about that one and writes down there what it hears.',
        ],
        'Console/Commands/SettleAdviserQuestions.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'An engagement runs out because a day has passed, and nobody is signed in then. It reads '
                .'which adviser has something open with which entity, two ids a row, and hands each pair to the '
                .'method below, which works held to that one entity.',
        ],
        'Console/Commands/RaiseLicenceRenewals.php::handle' => [
            'kinds' => ['enumerates'],
            'why' => 'A licence comes near its end because a day has passed, so nobody is signed in and '
                .'nothing about the company has changed. This reads the ids of the registered companies '
                .'and queues one look for each, which is held to that company and to nothing else.',
        ],
        'Console/Commands/UpgradeInstallation.php::entities' => [
            'kinds' => ['enumerates'],
            'why' => 'An upgrade is of the installation, and nobody is signed in while it runs. It counts '
                .'the entities nothing was ever worked out for and lists the countries they are in, to say '
                .'what is left for a person; the evaluation is queued by its own command.',
        ],
        'Console/Commands/SettleAfterRestore.php::stopsOfReading' => [
            'kinds' => ['enumerates'],
            'why' => 'A restore is of the installation, and nobody is signed in while its command runs on the '
                .'server. It counts the stops on reading from outside that stand, of every company together, '
                .'so that whoever restored looks at them. One number comes out, and no company with it.',
        ],
        'Domain/Platform/Restore/CutOffWork.php::everyEntity' => [
            'kinds' => ['enumerates'],
            'why' => 'After a restore somebody closes what the backup says is still under way, for the whole '
                .'installation and with nobody signed in. It reads the ids and nothing about an entity; what '
                .'was cut off is then counted and closed held to one entity after another.',
        ],
        'Console/Commands/BringInExistingCompanies.php::handle' => [
            'kinds' => ['run_by_hand'],
            'why' => 'Gives each company that was here before there were legal records one of its own. '
                .'It is about every company there is, so no reader\'s scope answers it. It says what it '
                .'would do and writes nothing until it is told to, and it can be undone.',
        ],
    ];

    /** @var list<string> */
    private const LIFT_KINDS = ['given_its_subject', 'enumerates', 'run_by_hand'];

    #[Test]
    public function every_place_that_drops_the_legal_entity_scope_is_named_here(): void
    {
        $found = $this->optOutSites();

        $undeclared = array_values(array_diff(array_keys($found), array_keys(self::ALLOWED)));
        $stale = array_values(array_diff(array_keys(self::ALLOWED), array_keys($found)));

        self::assertSame(
            [],
            $undeclared,
            "Something drops the legal-entity scope and is not named in this test's allowlist.\n"
            ."Add it with its kinds and the reason it is safe, or stop dropping the scope:\n"
            .implode("\n", $undeclared),
        );

        // Both directions. A stale entry is how an allowlist stops describing the tree and starts
        // excusing it — and a reason left behind for a method that no longer does the thing reads,
        // to the next person, as a reason the method still needs.
        self::assertSame(
            [],
            $stale,
            "This test's allowlist names a site that no longer drops the scope. Remove it:\n"
            .implode("\n", $stale),
        );
    }

    #[Test]
    public function the_http_layer_never_drops_the_legal_entity_scope(): void
    {
        $inHttp = array_values(array_filter(
            array_keys($this->optOutSites()),
            static fn (string $site): bool => str_starts_with($site, 'Http/'),
        ));

        // The strong claim, and the reason this test walks `app/` rather than `app/Http`. A legal
        // record is reached by a controller through the scope or not at all: the places that opt out
        // are the ones that *write* a legal record or *compute* the scope, and both are service
        // classes a controller calls. A controller that needed the hatch would be a controller doing
        // the directory's job, and the grant check would be in the wrong layer to be reused.
        self::assertSame(
            [],
            $inHttp,
            "A controller drops the legal-entity scope. Move the work into the domain layer, where\n"
            ."the grant check lives and can be reused, and leave the controller reading through the\n"
            ."scope:\n".implode("\n", $inHttp),
        );
    }

    #[Test]
    public function every_entry_declares_a_kind_this_test_can_check_and_a_reason(): void
    {
        foreach (self::ALLOWED as $site => $entry) {
            self::assertNotSame([], $entry['kinds'], $site.' declares no kind');

            foreach ($entry['kinds'] as $kind) {
                self::assertContains($kind, self::KINDS, $site.' declares an unknown kind: '.$kind);
            }

            // Long enough to be a reason rather than a label. "Needed" is not a reason.
            self::assertGreaterThan(
                40,
                mb_strlen(trim($entry['why'])),
                $site.' declares a reason too short to be one',
            );
        }
    }

    #[Test]
    public function a_site_that_reaches_a_record_re_checks_the_grant_in_the_same_method(): void
    {
        $found = $this->optOutSites();
        $missing = [];

        foreach ($this->sitesOfKind('rechecks') as $site) {
            $body = $found[$site] ?? '';

            if (! str_contains($body, 'allows(') && ! str_contains($body, 'isGranted(')) {
                $missing[] = $site;
            }
        }

        self::assertSame(
            [],
            $missing,
            "A method reaches a legal record outside the scope and never asks whether the caller was\n"
            ."granted it. That check is the boundary once the scope is gone:\n".implode("\n", $missing),
        );
    }

    #[Test]
    public function a_probe_cannot_return_a_row_and_so_cannot_leak_a_field(): void
    {
        $found = $this->optOutSites();
        $offenders = [];

        foreach ($this->sitesOfKind('probes') as $site) {
            $body = $this->normalise($found[$site] ?? '');

            if (! str_contains($body, '->exists()')) {
                $offenders[] = $site.' declares `probes` and never calls exists()';
            }

            // The whole of the claim. An existence check discloses one bit about rows the caller
            // cannot see, which §29 permits here for a public registration number. A fetched row
            // discloses a name, a country and a formation date, which it does not.
            foreach (['->first()', '->get()', '->pluck(', '->value(', '->firstOrFail()'] as $fetch) {
                if (str_contains($body, $fetch)) {
                    $offenders[] = $site.' declares `probes` and calls '.$fetch;
                }
            }
        }

        self::assertSame([], $offenders, implode("\n", $offenders));
    }

    #[Test]
    public function a_creation_really_is_a_creation(): void
    {
        $found = $this->optOutSites();
        $offenders = [];

        foreach ($this->sitesOfKind('creates') as $site) {
            $body = $this->normalise($found[$site] ?? '');

            // The exemption is "there is no row yet", so the opt-out has to be on the insert itself.
            // A `withoutLegalEntityScope()` that reads, in a method that also happens to create
            // something, is a different exemption needing a different reason.
            if (! str_contains($body, 'withoutLegalEntityScope()->create(')) {
                $offenders[] = $site.' declares `creates` and no opt-out leads to a create()';
            }
        }

        self::assertSame([], $offenders, implode("\n", $offenders));
    }

    #[Test]
    public function only_the_scopes_own_derivation_may_claim_to_derive_the_scope(): void
    {
        foreach ($this->sitesOfKind('derives') as $site) {
            // Otherwise `derives` is a free pass: it is the one kind with nothing to verify against,
            // because verifying it against the scope is the cycle it exists to break.
            self::assertStringStartsWith(
                'Domain/Access/LegalEntityContext.php::',
                $site,
                $site.' claims to derive the legal-entity scope. Only `LegalEntityContext` does.',
            );
        }
    }

    #[Test]
    public function only_a_link_to_a_room_is_looked_up_by_the_secret_somebody_presents(): void
    {
        $found = $this->optOutSites();

        self::assertSame(['Domain/Legal/DataRooms/RoomLinks.php::presented'], $this->sitesOfKind('presents'));

        $body = $this->normalise($found['Domain/Legal/DataRooms/RoomLinks.php::presented'] ?? '');

        self::assertStringContainsString("->withoutLegalEntityScope()->where('token_hash',LinkSecret::digest(\$secret))->first()", $body);
        self::assertSame(1, substr_count($body, '->where'), 'The digest of what was presented is the only thing it may be found by.');
    }

    #[Test]
    public function the_traits_docblock_does_not_claim_the_list_is_empty(): void
    {
        $trait = (string) file_get_contents(app_path('Models/Concerns/LegalEntityScoped.php'));

        // It said "Starting that list at zero is the point" while five of these six sites were in the
        // same commit. A reader who believed it would have stopped looking for the grant check in the
        // five methods that have one.
        self::assertStringNotContainsString(
            'Starting that list at zero',
            $trait,
            'app/Models/Concerns/LegalEntityScoped.php claims the opt-out list starts at zero. '
            .'There are '.count(self::ALLOWED).' sites, every one of them listed in this test.',
        );

        self::assertStringContainsString(
            'LegalEntityScopeOptOutTest',
            $trait,
            'The trait must point at the test that holds the set, so a reader of '
            .'`withoutLegalEntityScope()` can find out what else uses it.',
        );
    }

    #[Test]
    public function every_place_that_lifts_the_scope_for_a_callback_is_named_here(): void
    {
        $found = array_keys($this->liftSites());
        $allowed = array_keys(self::LIFT_ALLOWED);

        sort($found);
        sort($allowed);

        self::assertSame(
            $allowed,
            $found,
            "`runUnscoped()` lifts the scope for everything a callback touches, so each caller is\n"
            ."listed in this test with its reason. The set has changed.\n"
            .'Add the new site to `LIFT_ALLOWED`, or remove the call.',
        );
    }

    #[Test]
    public function every_lift_declares_a_kind_this_test_can_check_and_a_reason(): void
    {
        foreach (self::LIFT_ALLOWED as $site => $entry) {
            self::assertNotSame([], $entry['kinds'], $site.' declares no kind');
            self::assertSame(
                [],
                array_diff($entry['kinds'], self::LIFT_KINDS),
                $site.' declares a kind this test cannot check: '.implode(', ', $entry['kinds']),
            );
            self::assertGreaterThan(80, mb_strlen($entry['why']), $site.' gives no real reason');
        }
    }

    #[Test]
    public function a_lift_given_its_subject_really_is_given_one(): void
    {
        foreach ($this->liftSitesOfKind('given_its_subject') as $site => $body) {
            self::assertTrue(
                str_contains($body, 'LegalEntity $') || str_contains($body, 'legalEntityId'),
                $site.' claims to be handed its subject but names no single entity — neither a '
                .'`LegalEntity` parameter nor the id of one. A callback that chooses its own subject '
                .'with the scope already lifted has no boundary at all; one handed an entity has the '
                .'boundary of whoever chose it.',
            );
        }
    }

    #[Test]
    public function an_enumerating_lift_chooses_what_to_look_at_but_never_what_to_change(): void
    {
        foreach ($this->liftSitesOfKind('enumerates') as $site => $body) {
            $flat = $this->normalise($body);

            foreach (['->create(', '->update(', '->delete(', '->save(', '->forceFill('] as $write) {
                self::assertStringNotContainsString(
                    str_replace(' ', '', $write),
                    $flat,
                    $site.' enumerates with the scope lifted and then writes ('.$write.'). '
                    .'Choosing your own scope and then acting on it is the shape this kind exists to '
                    .'forbid: queue the work instead, so its boundary is derived again.',
                );
            }
        }
    }

    #[Test]
    public function a_lift_run_by_hand_is_a_command_nobody_schedules_and_writes_only_when_told_to(): void
    {
        $schedule = (string) file_get_contents(base_path('routes/console.php'));

        foreach (array_keys($this->liftSitesOfKind('run_by_hand')) as $site) {
            $file = app_path(explode('::', $site)[0]);
            $code = (string) file_get_contents($file);

            self::assertStringStartsWith('Console/Commands/', $site);
            self::assertMatchesRegularExpression('/{--write\b/', $code, $site.' writes without being told to');
            self::assertStringContainsString('hasPermission(', $code, $site.' does not ask whether the person it acts for may');
            self::assertSame(1, preg_match("/\\\$signature = '([a-z:-]+)/", $code, $named));
            self::assertStringNotContainsString($named[1], $schedule, $site.' runs on its own, and so is not run by hand');
        }
    }

    /**
     * A privileged paper is in view for keeping its file and for weighing what rests on it. Whatever tells or
     * shows somebody something reads through the marker, or a notice would name a paper its reader must not
     * know of.
     */
    #[Test]
    public function every_place_that_sees_past_the_privilege_marker_is_named_here(): void
    {
        $found = [];

        foreach (['->runUpkeepOf(', 'withoutGlobalScope(PrivilegeScope::class)'] as $way) {
            foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
                if ($file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), $way)) {
                    $found[$way][] = str_replace(app_path().'/', '', $file->getPathname());
                }
            }
        }

        self::assertSame([
            // Removing a file at the end of its retention, and reading one again because somebody asked.
            '->runUpkeepOf(' => ['Console/Commands/PruneLegalDocuments.php', 'Jobs/ReadLegalDocument.php'],
            // Whether a statement rests on a paper marked since, what a new version inherits, and whether the file
            // a status rests on is still the one that was accepted. None of them names the paper to anybody. The
            // day one ends, which is told without its title and only to whoever holds the key to such papers. And
            // under which companies the paper of a letter arrived, or one that would go out, so that marking it
            // opens the letter, or the request about it, to nobody. And the contract a term comes from: whoever may
            // not open it is not told of the term, which `Terms::mayRead` asks of each before anything is said.
            'withoutGlobalScope(PrivilegeScope::class)' => [
                'Domain/Legal/Calendar/Dates/DocumentDates.php', 'Domain/Legal/Documents/Correspondence/StatementSupport.php', 'Domain/Legal/Documents/DocumentPrivilege.php',
                'Domain/Legal/Outward/OutwardRequests.php', 'Models/EnterpriseTerm.php', 'Models/LegalCorrespondence.php', 'Models/LegalObligationEvidence.php',
            ],
        ], array_map(static fn (array $files): array => collect($files)->sort()->values()->all(), $found));
    }

    /**
     * Reading over everything a person may open, whichever companies they chose, is for what is about
     * the person: how much waits for them, and which kinds of company they can narrow a list to. A
     * figure read that way would be out of the books of several companies, added up without anybody
     * having asked for them together.
     */
    #[Test]
    public function only_what_is_about_the_reader_is_read_over_all_they_may_open(): void
    {
        $callers = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), '->runOverGranted(')) {
                $callers[] = str_replace(app_path().'/', '', $file->getPathname());
            }
        }

        sort($callers);
        self::assertSame([
            'Domain/Legal/Work/Inbox.php',
            // Whether somebody who was found outside is another of the reader's own companies: their names and
            // numbers on the register, and no figure.
            'Domain/Strategy/Parties/PartyBook.php',
            // Writes which of their companies stand under a common ceiling of research. No figure is read.
            'Domain/Strategy/Spend/CeilingDesk.php',
            // Opens what an employee is tried on, whose companies and law are of invention and are taken back.
            'Domain/Workforce/Academy/Place/LawOfInvention.php',
            // Whether a text for everybody names one of the companies or brands its writer may open. No figure is read.
            'Domain/Workforce/Knowledge/CommonKnowledge.php',
            // For which of their companies the connectivity center is on, and how many sources each was given. No figure is on that page.
            'Http/Controllers/Api/V1/Enterprise/Base/CenterController.php',
            'Http/Controllers/Api/V1/Legal/LegalChoiceController.php',
            // For which of their companies the strategic center is on, by name. No figure is on that page.
            'Http/Controllers/Api/V1/Strategy/Center/SwitchController.php',
            // The same names again, for the choice of a company above every page of that center.
            'Http/Controllers/Api/V1/Strategy/Center/ViewController.php',
            // The names of the companies under such a ceiling.
            'Http/Controllers/Api/V1/Strategy/Spend/ResearchLimitsController.php',
            // The names of the companies an office of the workforce is for, and of those that have none yet.
            'Http/Controllers/Api/V1/Workforce/Base/OfficesController.php',
        ], $callers);
        self::assertStringContainsString(
            "'forms' => \$entities->runOverGranted(\$request->user(), self::formsHeld(...)),",
            (string) file_get_contents(app_path('Http/Controllers/Api/V1/Legal/LegalChoiceController.php')),
        );
        self::assertStringContainsString(
            "return LegalEntity::query()->whereNotNull('entity_form')->orderBy('id')->pluck('entity_form')",
            (string) file_get_contents(app_path('Http/Controllers/Api/V1/Legal/LegalChoiceController.php')),
        );
        self::assertStringContainsString(
            'return $reader->hasPermission(Permissions::LEGAL_VIEW)
            ? $this->context->runOverGranted($reader, fn (): int => count($this->all($reader)))
            : 0;',
            (string) file_get_contents(app_path('Domain/Legal/Work/Inbox.php')),
        );
    }

    #[Test]
    public function the_contexts_docblock_points_at_this_test_rather_than_one_that_never_existed(): void
    {
        $context = (string) file_get_contents(app_path('Domain/Access/LegalEntityContext.php'));

        self::assertStringNotContainsString(
            'LegalHttpScopeTest',
            $context,
            '`runUnscoped()` promises its callers are listed in `LegalHttpScopeTest`, which does not '
            .'exist. A reader checking that promise finds nothing and concludes the lift is guarded.',
        );

        self::assertStringContainsString(
            'LegalEntityScopeOptOutTest',
            $context,
            'The context must point at the test that holds the set of lift sites.',
        );
    }

    /**
     * Lift sites declaring a given kind.
     *
     * @return array<string, string>
     */
    private function liftSitesOfKind(string $kind): array
    {
        $sites = [];

        foreach ($this->liftSites() as $site => $body) {
            if (in_array($kind, self::LIFT_ALLOWED[$site]['kinds'] ?? [], true)) {
                $sites[$site] = $body;
            }
        }

        self::assertNotSame([], $sites, 'no lift declares `'.$kind.'` — this case is vacuous');

        return $sites;
    }

    /**
     * Every `runUnscoped()` call site under `app/`, as `relative/path.php::method` => its source.
     *
     * The two context classes declare the method; calling it is what this looks for, so the
     * declaration itself is not a site.
     *
     * @return array<string, string>
     */
    private function liftSites(): array
    {
        $sites = [];
        $base = app_path();

        /** @var iterable<\SplFileInfo> $files */
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $relative = str_replace($base.'/', '', $file->getPathname());

            if (in_array($relative, ['Domain/Access/LegalEntityContext.php', 'Domain/Access/CompanyContext.php'], true)) {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());

            if (! str_contains($source, 'runUnscoped')) {
                continue;
            }

            foreach ($this->methods($source) as $method => $body) {
                if (str_contains($body, 'runUnscoped')) {
                    $sites[$relative.'::'.$method] = $body;
                }
            }
        }

        return $sites;
    }

    /**
     * Sites declaring a given kind.
     *
     * @return list<string>
     */
    private function sitesOfKind(string $kind): array
    {
        $sites = [];

        foreach (self::ALLOWED as $site => $entry) {
            if (in_array($kind, $entry['kinds'], true)) {
                $sites[] = $site;
            }
        }

        self::assertNotSame([], $sites, 'no site declares `'.$kind.'` — this case is vacuous');

        return $sites;
    }

    /** Collapse a method body to one line, so a call chain split across lines still matches. */
    private function normalise(string $body): string
    {
        return (string) preg_replace('/\s+/', '', $body);
    }

    /**
     * Every opt-out site under `app/`, as `relative/path.php::method` => the method's source.
     *
     * @return array<string, string>
     */
    private function optOutSites(): array
    {
        $sites = [];
        $base = app_path();

        /** @var iterable<\SplFileInfo> $files */
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($base));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());

            if (! str_contains($source, 'withoutLegalEntityScope')) {
                continue;
            }

            $relative = str_replace($base.'/', '', $file->getPathname());

            // The trait declares the method; it does not use it.
            if ($relative === 'Models/Concerns/LegalEntityScoped.php') {
                continue;
            }

            foreach ($this->methods($source) as $method => $body) {
                if (str_contains($body, 'withoutLegalEntityScope')) {
                    $sites[$relative.'::'.$method] = $body;
                }
            }
        }

        self::assertNotEmpty($sites, 'no opt-out site was found at all — this guard is vacuous');

        return $sites;
    }

    /**
     * Each method of a class, by brace balance.
     *
     * The same crude walk `HttpCompanyScopeTest` uses, and crude for the same reason: the only
     * question is which lines belong to which method, and a PHP parser is a dependency.
     *
     * @return array<string, string>
     */
    private function methods(string $source): array
    {
        $methods = [];
        $current = null;
        $depth = 0;
        $body = '';

        foreach (explode("\n", $source) as $line) {
            if ($current === null) {
                if (preg_match('/function\s+(\w+)\s*\(/', $line, $match) === 1) {
                    $current = $match[1];
                    $body = $line."\n";
                    $depth = substr_count($line, '{') - substr_count($line, '}');

                    if ($depth <= 0 && str_contains($line, '{')) {
                        $methods[$current] = $body;
                        $current = null;
                    }
                }

                continue;
            }

            $body .= $line."\n";
            $depth += substr_count($line, '{') - substr_count($line, '}');

            if ($depth <= 0 && str_contains($body, '{')) {
                $methods[$current] = $body;
                $current = null;
                $body = '';
            }
        }

        return $methods;
    }
}
