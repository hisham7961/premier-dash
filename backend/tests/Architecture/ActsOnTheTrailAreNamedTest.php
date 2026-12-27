<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\SwitchOfACenter;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Connect\Life\HookDesk;
use App\Domain\Connect\Life\HostDesk;
use App\Domain\Connect\Life\Moves;
use App\Domain\Connect\Life\SourceDesk;
use App\Domain\Connect\Life\StorageDesk;
use App\Domain\Connect\Life\Versions;
use App\Domain\Connect\Runs\Stops;
use App\Domain\Enterprise\Marketing\ExperimentDesk;
use App\Domain\Enterprise\Operations\AgreedByTwo;
use App\Domain\Enterprise\Operations\Agreements;
use App\Domain\Enterprise\Operations\Hypotheses;
use App\Domain\Enterprise\Technology\SaidByTwo;
use App\Domain\Enterprise\Value\Improvements;
use App\Domain\Enterprise\Written\Versions as WrittenVersions;
use App\Domain\Fabric\Identity\Things;
use App\Domain\Legal\Advisers\AdviceRequests;
use App\Domain\Legal\Advisers\EngagementDecision;
use App\Domain\Legal\Advisers\EngagementDesk;
use App\Domain\Legal\Cases\CaseFile;
use App\Domain\Legal\Closing\AdviceAwaited;
use App\Domain\Legal\Closing\ClosingDecision;
use App\Domain\Legal\Closing\ClosingDocuments;
use App\Domain\Legal\Closing\ClosingExceptions;
use App\Domain\Legal\Closing\ClosingExplanations;
use App\Domain\Legal\Closing\ClosingReopening;
use App\Domain\Legal\Closing\ClosingWorkspace;
use App\Domain\Legal\Corrections;
use App\Domain\Legal\CrossBorder\ArrangementEvidence;
use App\Domain\Legal\CrossBorder\Arrangements;
use App\Domain\Legal\CrossBorder\EstablishmentConclusions;
use App\Domain\Legal\CrossBorder\IntercompanyRelationships;
use App\Domain\Legal\CrossBorder\Treaties;
use App\Domain\Legal\CrossBorder\Workpapers;
use App\Domain\Legal\Documents\Contracts\ContractTexts;
use App\Domain\Legal\Documents\Correspondence\Checklist;
use App\Domain\Legal\Documents\DocumentPrivilege;
use App\Domain\Legal\Exchange\RateLists;
use App\Domain\Legal\Governance\GovernanceRegistry;
use App\Domain\Legal\Modules\Records\PaperReadings;
use App\Domain\Legal\Monitoring\SourceChanges;
use App\Domain\Legal\Officer\OfficerProposals;
use App\Domain\Legal\Outward\OutwardDoor;
use App\Domain\Legal\Risk\FinePayments;
use App\Domain\Legal\Risk\RiskFines;
use App\Domain\Legal\Risk\RiskRegister;
use App\Domain\Legal\Tax\FinesOnTaxes;
use App\Domain\Legal\Tax\PlaceFigures;
use App\Domain\Legal\Tax\TaxLedger;
use App\Domain\Legal\Work\TaskTrail;
use App\Domain\Strategy\Group\GroupDesk as StrategyGroupDesk;
use App\Domain\Strategy\Group\OptionDesk as GroupOptionDesk;
use App\Domain\Strategy\Guard\IncidentDesk;
use App\Domain\Strategy\Presence\Advice\AdviceDesk;
use App\Domain\Strategy\Presence\Findings;
use App\Domain\Strategy\Presence\Reputation\Mentions;
use App\Domain\Workforce\Costs\BudgetDesk;
use App\Domain\Workforce\Costs\Division;
use App\Domain\Workforce\Governance\SwitchDesk;
use App\Domain\Workforce\Knowledge\KnowledgeDesk;
use App\Domain\Workforce\Offices\OfficeTrail;
use App\Domain\Workforce\Orders\OrderBoard;
use App\Http\Controllers\Api\V1\Admin\UserAdminController;
use App\Http\Controllers\Api\V1\Legal\EntityBooksController;
use App\Http\Controllers\Api\V1\Strategy\Know\DecidesRows;
use App\Http\Controllers\Api\V1\Strategy\Know\FactController;
use App\Http\Controllers\Api\V1\Workforce\Cost\CostsController;
use App\Providers\OdooServiceProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Everything the platform writes on the audit trail has a name somebody can read.
 *
 * The page prints the stored key of an act it has not been taught a name for, so an act added with its
 * code and not with its words reads "legal.correspondence.state_changed" to an owner in either
 * language. The acts are read out of the calls that write them.
 */
final class ActsOnTheTrailAreNamedTest extends TestCase
{
    private const APP = __DIR__.'/../../app';

    private const DICTIONARIES = [__DIR__.'/../../resources/js/i18n/en.js', __DIR__.'/../../resources/js/i18n/ar.js'];

    /**
     * Calls whose act is put together from parts, and everything each can write.
     *
     * @var array<class-string, list<string>>
     */
    private const PUT_TOGETHER = [
        // What became of a version of a plan or of a procedure, which are asked for and decided alike.
        WrittenVersions::class => ['enterprise.plan.approved', 'enterprise.plan.refused', 'enterprise.plan.withdrawn', 'enterprise.procedure.approved', 'enterprise.procedure.refused', 'enterprise.procedure.withdrawn'],
        // What is agreed on work and what it should come to go the same way, each under its own name.
        Agreements::class => ['enterprise.process.proposed', 'enterprise.target.proposed', 'enterprise.process.ended', 'enterprise.target.ended'],
        AgreedByTwo::class => ['enterprise.process.approved', 'enterprise.target.approved', 'enterprise.process.refused', 'enterprise.target.refused'],
        // Each step of an improvement that a person takes, by the word of the step.
        Improvements::class => ['enterprise.improvement.approved', 'enterprise.improvement.not_approved', 'enterprise.improvement.asked', 'enterprise.improvement.asked_no_more', 'enterprise.improvement.assigned', 'enterprise.improvement.brought_to_the_board', 'enterprise.improvement.carried_out', 'enterprise.improvement.dropped', 'enterprise.improvement.handed', 'enterprise.improvement.investigated', 'enterprise.improvement.joined', 'enterprise.improvement.judged_by', 'enterprise.improvement.lesson_written', 'enterprise.improvement.linked', 'enterprise.improvement.measured', 'enterprise.improvement.recommended', 'enterprise.improvement.to_be_looked_into', 'enterprise.improvement.verified', 'enterprise.improvement.learned', 'enterprise.improvement.lesson_refused'],
        // What became of a thought.
        Hypotheses::class => ['enterprise.hypothesis.evidence', 'enterprise.hypothesis.held_up', 'enterprise.hypothesis.refuted', 'enterprise.hypothesis.dropped'],
        // What one proposes and another approves: the plan of a project, and whose a cost is.
        SaidByTwo::class => ['enterprise.project_plan.approved', 'enterprise.project_plan.refused', 'enterprise.project_plan.withdrawn', 'enterprise.project_plan.ended', 'enterprise.cost_rule.approved', 'enterprise.cost_rule.refused', 'enterprise.cost_rule.withdrawn', 'enterprise.cost_rule.ended'],
        // A server a person named, by the state it was brought into.
        HostDesk::class => ['enterprise.host.approved', 'enterprise.host.refused', 'enterprise.host.taken_back'],
        // One act, on the trail of each company it touches.
        SourceDesk::class => ['enterprise.source.given', 'enterprise.source.given_back'],
        // How an account ended, and which way it went between two versions.
        Moves::class => ['enterprise.account.disconnected', 'enterprise.account.retired'],
        Versions::class => ['enterprise.account.version_moved', 'enterprise.account.version_back'],
        // The storage a provider puts its reports in, by what a person said of it.
        StorageDesk::class => ['enterprise.account.storage_approved', 'enterprise.account.storage_refused', 'enterprise.account.storage_taken_back'],
        // An address for the messages of a provider, by what was done with it.
        HookDesk::class => ['enterprise.hub.door_made', 'enterprise.hub.door_secret_changed', 'enterprise.hub.door_paused', 'enterprise.hub.door_opened', 'enterprise.hub.door_closed'],
        // An experiment, by the step it took.
        ExperimentDesk::class => ['enterprise.experiment.changed', 'enterprise.experiment.begun', 'enterprise.experiment.ended', 'enterprise.experiment.read', 'enterprise.experiment.asked'],
        // What was decided about things that may be one.
        Things::class => ['enterprise.identity.link', 'enterprise.identity.reject', 'enterprise.identity.split', 'enterprise.identity.join', 'enterprise.identity.undo'],
        // A stop of the reading for every company, and its end.
        Stops::class => ['enterprise.runs.stopped_everywhere', 'enterprise.runs.let_go_on_everywhere'],
        // One switch for every center that is turned on and off for the installation.
        SwitchOfACenter::class => [
            'strategy.center.turned_on', 'strategy.center.turned_off', 'workforce.center.turned_on', 'workforce.center.turned_off', 'enterprise.center.turned_on', 'enterprise.center.turned_off',
        ],
        OrderBoard::class => [
            'workforce.order.given', 'workforce.order.moved', 'workforce.order.waits_for_another', 'workforce.order.answered',
            'workforce.order.redirected', 'workforce.order.handed_on', 'workforce.order.goes_without', 'workforce.order.accepted', 'workforce.order.evidence_added',
        ],
        KnowledgeDesk::class => [
            'workforce.knowledge.proposed', 'workforce.knowledge.kept', 'workforce.knowledge.approved', 'workforce.knowledge.refused',
            'workforce.knowledge.ended', 'workforce.knowledge.forgotten', 'workforce.knowledge.held', 'workforce.knowledge.released',
        ],
        SwitchDesk::class => ['ai.provider_saved', 'ai.model_saved'],
        AdviceDesk::class => [
            'strategy.presence_advice.taken', 'strategy.presence_advice.done', 'strategy.presence_advice.dropped',
        ],
        Findings::class => [
            'strategy.presence_finding.set_aside', 'strategy.presence_finding.opened_again', 'strategy.presence_finding.law_linked',
        ],
        Mentions::class => [
            'strategy.mention.open', 'strategy.mention.looked_at', 'strategy.mention.set_aside',
        ],
        FactController::class => [
            'strategy.profile.fact_stated', 'strategy.profile.fact_confirmed', 'strategy.profile.fact_refused', 'strategy.profile.fact_withdrawn', 'strategy.profile.fact_opened', 'strategy.profile.fact_closed',
        ],
        DecidesRows::class => ['strategy.brand.decided', 'strategy.offer.decided', 'strategy.asset.decided'],
        OdooServiceProvider::class => [
            'admin.odoo_private_requested', 'admin.odoo_private_approved', 'admin.odoo_private_tested', 'admin.odoo_private_activated', 'admin.odoo_private_closed',
        ],
        TaxLedger::class => [
            'legal.tax_provision.proposed', 'legal.tax_provision.carried', 'legal.tax_provision.rejected', 'legal.tax_provision.withdrawn', 'legal.tax_provision.released',
            'legal.tax_credit.proposed', 'legal.tax_credit.carried', 'legal.tax_credit.rejected', 'legal.tax_credit.withdrawn', 'legal.tax_credit.released',
            'legal.tax_period_result.proposed', 'legal.tax_period_result.carried', 'legal.tax_period_result.rejected', 'legal.tax_period_result.withdrawn', 'legal.tax_period_result.released',
        ],
        GovernanceRegistry::class => [
            'legal.governance_act.drafted', 'legal.governance_act.revised', 'legal.governance_act.discarded', 'legal.governance_act.recorded',
            'legal.governance_act.withdrawn', 'legal.governance_act.superseded', 'legal.governance_act.proof_recorded',
        ],
        ClosingWorkspace::class => ['legal.closing_item_completed_withdrawn', AdviceAwaited::TIED, AdviceAwaited::UNTIED],
        ClosingExplanations::class => ['legal.closing_finding_explained_withdrawn'],
        ClosingDocuments::class => ['legal.closing_document_attached_withdrawn'],
        ClosingReopening::class => [ClosingWorkspace::REOPENED],
        ClosingDecision::class => [ClosingExceptions::ENDED, ClosingReopening::REFUSED],
        UserAdminController::class => ['admin.company_access_changed', 'admin.permissions_changed'],
        EntityBooksController::class => ['legal.books.read', 'legal.books.accepted', 'legal.books.discarded', 'legal.books.withdrawn', 'legal.books.nothing_booked_withdrawn'],
        TaskTrail::class => ['legal.task.opened', 'legal.task.assigned', 'legal.task.updated'],
        Checklist::class => ['legal.correspondence.requirement_added', 'legal.correspondence.requirement_decided', 'legal.correspondence.requirement_removed'],
        ContractTexts::class => [
            'legal.contract_text.written', 'legal.contract_text.composed', 'legal.contract_text.filled', 'legal.contract_text.worded', 'legal.contract_text.taken_over',
            'legal.contract_text.approval_requested', 'legal.contract_text.put_aside', 'legal.contract_text.signed_paper_named',
        ],
        DocumentPrivilege::class => [DocumentPrivilege::MARKED, DocumentPrivilege::LIFTED, DocumentPrivilege::READ],
        BudgetDesk::class => ['workforce.budget.ended'],
        Division::class => ['workforce.cost.divided'],
        CostsController::class => ['workforce.cost.billed'],
        OfficeTrail::class => [
            'workforce.project.asked', 'workforce.project.planned', 'workforce.project.yes_asked', 'workforce.project.accepted', 'workforce.project.refused', 'workforce.project.moved',
            'workforce.project.without', 'workforce.project.outcome',
            'workforce.office.opened', 'workforce.office.state_changed',
            'workforce.trial.asked',
            'workforce.material.added', 'workforce.material.read', 'workforce.material.approved', 'workforce.material.ended',
            'workforce.exercise.written', 'workforce.exercise.changed', 'workforce.exercise.approved', 'workforce.exercise.ended',
            'workforce.curriculum.written', 'workforce.curriculum.changed', 'workforce.curriculum.approved', 'workforce.curriculum.ended',
            'workforce.feedback.given', 'workforce.feedback.reviewed', 'workforce.lesson.written', 'workforce.lesson.changed',
            'workforce.lesson.reviewed', 'workforce.lesson.proposed', 'workforce.lesson.adopted', 'workforce.lesson.refused',
            'workforce.lesson.ended',
            'workforce.employee.drafted', 'workforce.employee.renamed', 'workforce.employee.placed', 'workforce.employee.state_changed', 'workforce.employee.retired', 'workforce.employee.brought_back',
            'workforce.version.drafted', 'workforce.version.written', 'workforce.version.discarded', 'workforce.version.handed_in', 'workforce.version.to_review', 'workforce.version.approved', 'workforce.version.refused',
            'workforce.department.opened', 'workforce.department.changed', 'workforce.department.closed',
            'workforce.person.taken_in', 'workforce.person.changed', 'workforce.person.left',
            'workforce.review.asked', 'workforce.review.given', 'workforce.review.set_aside', 'workforce.quality_rules.changed',
            'workforce.layout.changed', 'workforce.seat.put', 'workforce.seat.exchanged', 'workforce.room_set.kept', 'workforce.room_set.changed', 'workforce.room_set.removed',
        ],
        GroupOptionDesk::class => [
            'strategy.capital_option.asked', 'strategy.capital_option.withdrawn', 'strategy.capital_option.went_ahead', 'strategy.capital_option.turned_down',
            'strategy.capital_tie.said', 'strategy.capital_tie.taken_back',
        ],
        StrategyGroupDesk::class => [
            'strategy.group.written', 'strategy.group.changed', 'strategy.group.kept', 'strategy.group.draft', 'strategy.group.proposed', 'strategy.group.idea',
            'strategy.group.under_review', 'strategy.group.agreed', 'strategy.group.running', 'strategy.group.ended', 'strategy.group.set_aside',
        ],
        IncidentDesk::class => [
            'strategy.incident.taken', 'strategy.incident.snoozed', 'strategy.incident.muted', 'strategy.incident.woken', 'strategy.incident.closed', 'strategy.incident.judged',
        ],
        SourceChanges::class => ['legal.source_change.accepted', 'legal.source_change.refused'],
        EngagementDecision::class => [EngagementDesk::GIVEN],
        AdviceRequests::class => [AdviceRequests::OPENED, AdviceRequests::ANSWERED, AdviceRequests::CLOSED, AdviceRequests::WITHDRAWN],
        EstablishmentConclusions::class => ['legal.permanent_establishment.concluded', 'legal.tax_standing.concluded'],
        Workpapers::class => ['legal.transfer_pricing_workpaper.drafted', 'legal.transfer_pricing_workpaper.revised', 'legal.transfer_pricing_workpaper.approved'],
        Arrangements::class => [
            'legal.intercompany_arrangement.recorded', 'legal.intercompany_arrangement.amended',
            'legal.intercompany_arrangement.entered', 'legal.intercompany_arrangement.entry_struck_out',
        ],
        ArrangementEvidence::class => ['legal.intercompany_arrangement.evidence_attached', 'legal.intercompany_arrangement.evidence_detached'],
        IntercompanyRelationships::class => [
            'legal.intercompany_relationship_requested', 'legal.intercompany_relationship_approved', 'legal.intercompany_relationship_revoked',
        ],
        Treaties::class => [
            'legal.treaty_version.drafted', 'legal.treaty_version.redrafted', 'legal.treaty_version.verified',
            'legal.treaty_version.activated', 'legal.treaty_version.withdrawn',
        ],
        RateLists::class => [
            'legal.exchange_rates.recorded', 'legal.exchange_rates.corrected', 'legal.exchange_rates.approved',
            'legal.exchange_rates.refused', 'legal.exchange_rates.withdrawn',
        ],
        PlaceFigures::class => ['legal.tax_place_figure_recorded', 'legal.tax_place_figure_corrected', 'legal.tax_place_figure_removed'],
        OutwardDoor::class => [OutwardDoor::BLOCKED, OutwardDoor::HANDED_OVER, OutwardDoor::NO_ANSWER],
        OfficerProposals::class => [OfficerProposals::ACCEPTED, OfficerProposals::DECLINED],
        Corrections::class => [RiskRegister::CORRECTED, CaseFile::CORRECTED],
        RiskFines::class => [
            RiskRegister::FINE_RECORDED, RiskRegister::FINE_LOWERING_ASKED, RiskRegister::FINE_LOWERED,
            RiskRegister::FINE_LOWERING_REFUSED, RiskRegister::FINE_TAKEN_BACK,
        ],
        FinePayments::class => [RiskRegister::FINE_PAID, RiskRegister::FINE_PAYMENT_LOOSENED],
        FinesOnTaxes::class => [RiskRegister::FINE_ON_ITS_TAX],
        PaperReadings::class => ['legal.record.reading_taken', 'legal.record.reading_left'],
        ApprovalGate::class => [
            'legal.approval.requested', 'legal.approval.granted', 'legal.approval.refused', 'legal.approval.withdrawn',
            'legal.approval.superseded', 'legal.approval.used', 'legal.approval.decision_refused', 'legal.approval.taken_back',
        ],
    ];

    /** An act: a family and what was done, as `legal.document.recorded`, or the older `budget_created`. */
    private const ACT = '/^[a-z][a-z_]*[._](?:[a-z0-9_]+\.)*[a-z0-9_]*[a-z0-9]$/';

    #[Test]
    public function every_act_has_a_name_in_both_languages(): void
    {
        $acts = $this->acts();
        self::assertGreaterThan(150, count($acts), 'the calls that write the trail are no longer found');

        foreach (self::DICTIONARIES as $dictionary) {
            $named = self::namesIn($dictionary);
            self::assertGreaterThan(150, count($named), basename($dictionary).' is no longer read');

            $unnamed = array_diff($acts, $named);
            self::assertSame([], array_values($unnamed), basename($dictionary).' has no name under admin.audit.actions for: '.implode(', ', $unnamed));
        }
    }

    /**
     * Most of the workforce hands its acts to a writer of its own, so the call itself says nothing. Whatever is
     * written there like an act is one, but for what is named here: no word of it reaches the trail.
     */
    private const NO_ACTS_OF_THE_WORKFORCE = [
        'workforce.review.look_failed', 'workforce.review.not_given', 'workforce.run.worker_lost',
    ];

    #[Test]
    public function every_act_of_the_workforce_has_a_name_on_the_web_and_on_the_phone(): void
    {
        $acts = array_diff($this->actsOfTheWorkforce(), self::NO_ACTS_OF_THE_WORKFORCE);
        self::assertGreaterThan(75, count($acts), 'the acts of the workforce are no longer found');
        $phone = (string) file_get_contents(__DIR__.'/../../../mobile/lib/l10n/workforce/acts.dart');
        [$english, $arabic] = explode('actsAr', $phone);

        foreach ([...self::DICTIONARIES, 'phone, English' => $english, 'phone, Arabic' => $arabic] as $where => $words) {
            $named = is_int($where) ? self::namesIn($words) : (preg_match_all("/'admin\.audit\.actions\.([a-z_.]+)':/", $words, $found) > 0 ? $found[1] : []);
            self::assertSame([], array_values(array_diff($acts, $named)), (is_int($where) ? basename($words) : $where.' (node tools/v6/phone_words.mjs acts)').' lacks these acts');
        }
    }

    /** @return list<string> */
    private function actsOfTheWorkforce(): array
    {
        $acts = [];

        foreach (['Domain/Workforce', 'Http/Controllers/Api/V1/Workforce', 'Providers/Workforce', 'Console/Commands'] as $place) {
            foreach (is_dir(self::APP.'/'.$place) ? new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::APP.'/'.$place, \FilesystemIterator::SKIP_DOTS)) : [] as $file) {
                $source = (string) preg_replace('/\b(?:__|trans_choice|config|has|routeIs)\(\s*\'[^\']*\'/', '', (string) file_get_contents((string) $file));
                preg_match_all("/'(workforce(?:\.[a-z_]+){2})'/", $source, $found);
                $acts = [...$acts, ...$found[1]];
            }
        }

        sort($acts);

        return array_values(array_unique($acts));
    }

    #[Test]
    public function a_call_this_cannot_read_is_written_out_by_hand(): void
    {
        $unread = [];

        foreach ($this->calls() as [$class, $expression]) {
            if ($this->actsIn($class, $expression) === [] && ! isset(self::PUT_TOGETHER[$class])) {
                $unread[] = $class.' writes '.$expression;
            }
        }

        self::assertSame([], $unread, 'Say in PUT_TOGETHER what these can write.');

        foreach (array_keys(self::PUT_TOGETHER) as $class) {
            self::assertContains($class, array_column($this->calls(), 0), $class.' no longer writes to the trail');
        }
    }

    /**
     * The security log is a copy of part of the trail, and the part is a list of names. A name that
     * nothing writes any more is an event nobody will ever be told of, and the list looks complete.
     */
    #[Test]
    public function every_act_the_security_log_waits_for_is_one_that_something_writes(): void
    {
        $awaited = (new ReflectionClass(AuditLogger::class))->getConstant('SECURITY_ACTIONS');
        self::assertGreaterThan(50, count($awaited));

        self::assertSame([], array_values(array_diff($awaited, $this->acts())));
    }

    /** @return list<string> */
    private function acts(): array
    {
        $acts = array_merge(...array_values(self::PUT_TOGETHER));

        foreach ($this->calls() as [$class, $expression]) {
            $acts = [...$acts, ...$this->actsIn($class, $expression)];
        }

        $acts = array_values(array_unique($acts));
        sort($acts);

        return $acts;
    }

    /**
     * The acts one call can write, read off its first argument: a word, a constant, or a variable.
     *
     * A variable is an act handed to a helper of the same class, which is where the words are.
     *
     * @return list<string>
     */
    private function actsIn(string $class, string $expression): array
    {
        if (preg_match('/^\$\w+$/', $expression) === 1) {
            $expression = (string) preg_replace('/\b(?:__|trans_choice|config)\(\s*\'[^\']*\'/', '', (string) file_get_contents((new ReflectionClass($class))->getFileName() ?: ''));
            preg_match_all("/'((?:legal|obligation)\.[^']+)'/", $expression, $handed);

            return array_values(array_unique(array_filter($handed[1], static fn (string $act): bool => preg_match(self::ACT, $act) === 1)));
        }

        preg_match_all("/'([^']+)'/", $expression, $words);
        preg_match_all('/\bself::([A-Z][A-Z_]*)\b(?!\s*\[)/', $expression, $constants);

        $said = $words[1];

        foreach ($constants[1] as $constant) {
            $value = (new ReflectionClass($class))->getConstant($constant);
            $said = [...$said, ...(is_array($value) ? array_values($value) : [$value])];
        }

        return array_values(array_filter($said, static fn (mixed $act): bool => is_string($act) && preg_match(self::ACT, $act) === 1));
    }

    /** @return list<array{class-string, string}> every call of the audit log under `app/`, and its first argument */
    private function calls(): array
    {
        static $calls = null;

        if ($calls !== null) {
            return $calls;
        }

        $calls = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(self::APP, \FilesystemIterator::SKIP_DOTS));

        foreach ($files as $file) {
            $source = str_ends_with((string) $file, '.php') ? (string) file_get_contents((string) $file) : '';

            if (! str_contains($source, class_basename(AuditLogger::class)) || preg_match('/^namespace (.+);/m', $source, $namespace) !== 1) {
                continue;
            }

            $class = $namespace[1].'\\'.basename((string) $file, '.php');
            preg_match_all('/(?:audit(?:s|Logger|or)?|trail|log|AuditLogger::class\))(?:\(\))?->log(?:Change)?\(\s*/i', $source, $found, PREG_OFFSET_CAPTURE);

            foreach ($found[0] as [$call, $at]) {
                $calls[] = [$class, self::firstArgument($source, $at + strlen($call))];
            }
        }

        return $calls;
    }

    private static function firstArgument(string $source, int $from): string
    {
        $depth = 0;

        for ($at = $from; $at < strlen($source); $at++) {
            $letter = $source[$at];

            if (in_array($letter, ['(', '[', '{'], true)) {
                $depth++;
            } elseif (in_array($letter, [')', ']', '}'], true) && $depth-- === 0) {
                break;
            } elseif ($letter === ',' && $depth === 0) {
                break;
            }
        }

        return trim((string) preg_replace('/\s+/', ' ', substr($source, $from, $at - $from)));
    }

    /** @return list<string> the acts a dictionary has a name for, read by its indentation */
    private static function namesIn(string $dictionary): array
    {
        $names = [];
        $path = [];
        $inside = false;

        foreach (file($dictionary, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if ($line === '            actions: {') {
                $inside = true;
                $path = [];

                continue;
            }

            if ($line === '            },') {
                $inside = false;
            }

            if ($inside && preg_match("/^( +)(?:'([^']+)'|(\w+)): (\{)?/", $line, $found, PREG_UNMATCHED_AS_NULL) === 1) {
                $path = [...array_slice($path, 0, intdiv(strlen((string) $found[1]) - 16, 4)), $found[2] ?? $found[3]];

                if ($found[4] === null) {
                    $names[] = implode('.', $path);
                }
            }
        }

        return $names;
    }
}
