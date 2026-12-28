<?php

declare(strict_types=1);

namespace App\Domain\Approvals;

use App\Domain\Access\Permissions;
use App\Domain\Support\ReadOnce;
use App\Models\AppSetting;

/**
 * Every act that needs a person to say yes, declared in one place.
 *
 * An operation is not a free string. A caller that could invent one could invent a weaker one —
 * `legal.filing.submit` next to `legal.filing.submit_external`, approved by whoever holds the
 * lesser permission — and the approval record would look identical to a real one. So the set is
 * closed, each entry carries the permission that may decide it, and {@see ApprovalGate} refuses an
 * operation that is not here.
 *
 * ## The four properties, and what each one costs
 *
 * - **`permission`** — the key the *decider* must hold. Not the requester: asking is cheap and
 *   should be, deciding is the authority.
 * - **`second_person`** — whether the requester may also be the decider. Default false, because V4
 *   §4 asks for "an authorized human approval", singular, and a single-owner business must not be
 *   locked out of its own records. True where the act changes what the platform itself will do to
 *   a person, or what the figures of a whole group rest on, because there a mistake is not
 *   recoverable by filing again; and true for every figure of tax, every return and every change to
 *   how tax is worked out, because the owner decided that whoever prepares one is never the one who
 *   approves it. The owner is held to that like everybody else.
 * - **`single_use`** — whether the approval is spent when it is acted on. True for everything that
 *   leaves Premier. §29 names "repeated external action attempts" as a scenario to test; a
 *   single-use approval is how that test can pass.
 * - **`ttl_minutes`** — how long the approval stands if nobody acts on it. §29's "stale
 *   approvals". Null means it does not expire on its own, which is right for a state change that
 *   is applied the moment it is approved and wrong for anything that waits.
 *
 * ## Qualification
 *
 * §4: "New legal rules and sensitive interpretations require qualified human review before
 * activation." `qualified_reviewer` marks the operations that sentence covers.
 * {@see ApprovalGate::decide()} then requires the decider to state their standing, and records it
 * as a claim. It is a claim, not a credential: the authoritative advisor qualification records
 * arrive with M7's advisor module, and until they do nothing in this codebase may present a stated
 * standing as a verified licence. The flag exists now so that the records M7 adds have something
 * to attach to, and so the obligation is visible rather than forgotten.
 */
final class ApprovalOperation
{
    /** Activate a version of a legal rule, so that it starts producing obligations. */
    public const RULE_ACTIVATE = 'legal.rule_version.activate';

    /**
     * Declare that two rules ask for the same filing, so their obligations become one.
     *
     * §15: "do not treat similar rules as identical without review". The approval is the review —
     * merging hides a filing if the rules are not the same, and duplicating one if they are, and a
     * resemblance cannot tell which. A model may propose the pair; only this decides it.
     */
    public const RULE_MERGE = 'legal.rule.merge';

    /** Accept a researched version of an official source as the text a rule may cite. */
    public const SOURCE_ACCEPT = 'legal.source_version.accept';

    /** Decide that a difference in an official source is a change in the law. It moves no rule. */
    public const SOURCE_CHANGE_ACCEPT = 'legal.source_change.accept';

    /** Sign that what is recorded for a jurisdiction was reviewed by somebody qualified to say so. */
    public const JURISDICTION_CERTIFY = 'legal.jurisdiction.certify';

    /** Publish a country compliance pack, making its rules available to activate. */
    public const COUNTRY_PACK_PUBLISH = 'legal.country_pack.publish';

    /** Close an obligation as fulfilled, which is what lets a status read Compliant. */
    public const OBLIGATION_CLOSE = 'legal.obligation.close';

    /** Accept a piece of evidence, after which it may show that an obligation was met or was not. */
    public const EVIDENCE_ACCEPT = 'legal.obligation_evidence.accept';

    /** Let a person's judgement stand in place of the status this platform worked out. */
    public const STATUS_OVERRIDE = 'legal.obligation_status.override';

    /** Submit a filing to an authority outside Premier. */
    public const FILING_SUBMIT_EXTERNAL = 'legal.filing.submit_external';

    /** Send official correspondence outside Premier. */
    public const CORRESPONDENCE_SEND = 'legal.correspondence.send';

    /**
     * The words of a contract, one version of them: a template contracts are drafted from, or a draft
     * of one contract. Nobody signs or sends anything by it. It says that these words may be used.
     */
    public const CONTRACT_TEXT_APPROVE = 'legal.contract_text.approve';

    /** Share a document outside the platform, through a scoped expiring link. */
    public const DOCUMENT_SHARE_EXTERNAL = 'legal.document.share_external';

    /** Authorise a tax or fee payment. Premier does not make the payment; a person does. */
    public const PAYMENT_AUTHORISE = 'legal.payment.authorise';

    /** Sign a contract for the company, on the exact version of the paper that was put up. A person signs. */
    public const CONTRACT_SIGN = 'legal.contract.sign';

    /** Do something outside for the company that has a legal or a financial effect. A person does it. */
    public const PROCEDURE_PERFORM = 'legal.procedure.perform';

    /**
     * Turn a policy from Advisory or Approval into Enforcement for a defined operation, or take a
     * refusal off again. Both directions, because a protection two people put in place is not one
     * person's to remove.
     */
    public const ENFORCEMENT_ACTIVATE = 'legal.policy.enforcement_activate';

    /** Change what a policy that does not refuse anything says: watch, warn, or ask for a person. */
    public const POLICY_CHANGE = 'legal.policy.change';

    /** Let one held operation through, once. */
    public const GUARDRAIL_RELEASE = 'legal.guardrail.release';

    /** Accept an AI-proposed legal fact as verified, so that it becomes authoritative. */
    public const AI_PROPOSAL_ACCEPT = 'legal.ai_proposal.accept';

    /*
     * The strategic center. Each is about one company, and its rule is `StrategyDecision` whichever part of
     * the center the record belongs to.
     */
    public const STRATEGY_PLAN_APPROVE = 'strategy.plan.approve';

    public const STRATEGY_DECISION_APPROVE = 'strategy.decision.approve';

    public const STRATEGY_OPPORTUNITY_ADVANCE = 'strategy.opportunity.advance';

    public const STRATEGY_SCORE_MODEL_CHANGE = 'strategy.score_model.change';

    public const STRATEGY_OFFICER_MANDATE = 'strategy.officer.mandate';

    public const STRATEGY_GUARDIAN_CHANGE = 'strategy.guardian.change';

    public const STRATEGY_REMEDY_APPROVE = 'strategy.remedy.approve';

    public const RESEARCH_BUDGET_APPROVE = 'research.budget.approve';

    /** How much an office, or somebody in it, may spend on models and research. */
    public const WORKFORCE_BUDGET_RAISE = 'workforce.budget.raise';

    /** The terms of an employee, one version of them: what it may do, how, and from which level on by itself. */
    public const WORKFORCE_VERSION_APPROVE = 'workforce.version.approve';

    /** Permissions lent to an employee beside its terms, for one purpose and some days. */
    public const WORKFORCE_GRANT_GIVE = 'workforce.grant.give';

    /** One piece of work, with the aim it has, where the office wants somebody to say yes before it goes on. */
    public const WORKFORCE_WORK_APPROVE = 'workforce.work.approve';

    public const WORKFORCE_PLAN_START = 'workforce.plan.start';

    public const WORKFORCE_LESSON_ADOPT = 'workforce.lesson.adopt';

    public const WORKFORCE_DELIVERABLE_ACCEPT = 'workforce.deliverable.accept';

    /** A difference of money or goods is let stand that is more than one person may let stand alone. */
    public const ENTERPRISE_CASE_ACCEPT = 'enterprise.case.accept';

    /** Two facts of the sources are said to belong together, or not to, over more money than one person may say it alone. */
    public const ENTERPRISE_TIE_DECIDE = 'enterprise.tie.decide';

    /** What difference a company lets pass, and up to where one person lets one stand alone. */
    public const ENTERPRISE_TOLERANCE_CHANGE = 'enterprise.tolerance.change';

    /** The least an article is sold for, or why a store has another price. Whoever proposed it does not approve it. */
    public const ENTERPRISE_PRICE_RULE_CHANGE = 'enterprise.price_rule.change';

    /** What a passage of a contract promises in numbers. Whoever wrote any of it does not verify it. */
    public const ENTERPRISE_TERM_VERIFY = 'enterprise.term.verify';

    /** How the bills of a consignment are shared out, and what the parts of a supplier's score weigh. Whoever proposed it does not approve it. */
    public const ENTERPRISE_SUPPLY_RULE_CHANGE = 'enterprise.supply_rule.change';

    /** Whom a company believes for a fact from a day on, and what it expects of a source. */
    public const ENTERPRISE_AUTHORITY_APPROVE = 'enterprise.authority.approve';

    /** One version of a connector written here: which servers are asked, for what, with which right, and how it is read. */
    public const ENTERPRISE_CONNECTOR_APPROVE = 'enterprise.connector.approve';

    /** One version of what is done the day something is gone, with its aims and the day it begins. */
    public const ENTERPRISE_PLAN_APPROVE = 'enterprise.plan.approve';

    /** One version of a procedure, policy, rule, lesson or guide, and the day from which it is in force. */
    public const ENTERPRISE_PROCEDURE_APPROVE = 'enterprise.procedure.approve';

    /** What a project is to become, item by item, with what would show each. Whoever wrote it does not approve it. */
    public const ENTERPRISE_PROJECT_PLAN_APPROVE = 'enterprise.project_plan.approve';

    /** One version of the budget of a year, with an amount for each period. Whoever wrote any of it does not approve it. */
    public const ENTERPRISE_BUDGET_APPROVE = 'enterprise.budget.approve';

    /** Whose a cost of a service is, and by what shared ones are divided. Whoever proposed it does not approve it. */
    public const ENTERPRISE_COST_RULE_CHANGE = 'enterprise.cost_rule.change';

    /** What asking an account of a provider may cost in a month. */
    public const ENTERPRISE_ASKING_BUDGET = 'enterprise.asking.budget';

    /** How a process of a company is meant to go, how long it may take and what it should come to. */
    public const ENTERPRISE_PROCESS_AGREE = 'enterprise.process.agree';

    /** That something is improved in the way that was recommended, at the cost and for the worth that were said. */
    public const ENTERPRISE_IMPROVEMENT_APPROVE = 'enterprise.improvement.approve';

    /** That money which seems to be missing is let go, with why. */
    public const ENTERPRISE_LEAK_ACCEPT = 'enterprise.leak.accept';

    /**
     * What an office of the workforce asks for. One of a company is about that company as one, and is there for
     * whoever may enter its office; one of a group is about the office itself.
     */
    public const OF_THE_WORKFORCE = [
        self::WORKFORCE_BUDGET_RAISE, self::WORKFORCE_VERSION_APPROVE, self::WORKFORCE_GRANT_GIVE, self::WORKFORCE_WORK_APPROVE,
        self::WORKFORCE_PLAN_START, self::WORKFORCE_LESSON_ADOPT, self::WORKFORCE_DELIVERABLE_ACCEPT,
    ];

    /** @var list<string> */
    public const OF_STRATEGY = [
        self::STRATEGY_PLAN_APPROVE, self::STRATEGY_DECISION_APPROVE, self::STRATEGY_OPPORTUNITY_ADVANCE,
        self::STRATEGY_SCORE_MODEL_CHANGE, self::STRATEGY_OFFICER_MANDATE, self::RESEARCH_BUDGET_APPROVE,
        self::STRATEGY_GUARDIAN_CHANGE, self::STRATEGY_REMEDY_APPROVE,
    ];

    /**
     * What the figures of a group rest on: who belongs to it and how, the policy they are worked out
     * by, the group's own accounts with where each company's accounts go, and every entry the group
     * makes of its own.
     *
     * Four, because each is a different claim and is approved on its own. None is the approval of a
     * report: a report is worked out from what was approved and says which versions those were.
     */
    public const CONSOLIDATION_STRUCTURE_APPROVE = 'finance.consolidation_structure.approve';

    public const CONSOLIDATION_POLICY_APPROVE = 'finance.consolidation_policy.approve';

    public const CONSOLIDATION_CHART_APPROVE = 'finance.consolidation_chart.approve';

    public const CONSOLIDATION_ADJUSTMENT_APPROVE = 'finance.consolidation_adjustment.approve';

    public const FOR_A_GROUP = [
        self::CONSOLIDATION_STRUCTURE_APPROVE, self::CONSOLIDATION_POLICY_APPROVE,
        self::CONSOLIDATION_CHART_APPROVE, self::CONSOLIDATION_ADJUSTMENT_APPROVE,
    ];

    /**
     * §18's two: recording that a body decided something, and recording that an authority
     * registered it.
     *
     * They are two operations and not one because they are two claims. The first says *this is what
     * our board resolved*; the second says *this is the registrar's certificate and here is its
     * number*. A single approval covering both would let somebody who may minute a resolution also
     * attest that the state acted on it.
     *
     * Both need a **second person**, which only two other operations on this list do. §18 is the
     * section whose own sentence says that what happens here does not transfer ownership or dissolve
     * a company; dual control on the record of a decision about ownership is the smallest thing that
     * sentence implies. It is not about seniority — the owner is held to it too.
     */
    public const GOVERNANCE_ACT_RECORD = 'legal.governance_act.record';

    public const GOVERNANCE_REGISTRATION_ATTEST = 'legal.governance_registration.attest';

    /**
     * A §20 planning scenario is adopted as the plan — V4 R20.25.
     *
     * Not a legal determination, which is why it needs no qualified reviewer: what is being decided
     * is that this supposition is the one the business intends to act on. The law has not agreed to
     * anything, nothing has been filed, and an approved planning scenario enters no compliance
     * count — `LegalScenarioLibrary` says so on every payload it publishes.
     *
     * `legal.manage_entities` is the authority, the same key an expansion study's write costs: both
     * are questions about which legal person to create or change next.
     */
    public const PLANNING_SCENARIO_APPROVE = 'legal.planning_scenario.approve';

    /**
     * Taking either one back, which the database gates on the way in and not on the way out.
     *
     * `premier_governance_act_approval_is_real` and `premier_act_registration_approval_is_real`
     * demand a second person to put a decision or a certificate on the record, and nothing at all
     * to remove one. So without these two, one person could withdraw what two people recorded —
     * and a withdrawal of the proof is the write that can leave `legal_entities.kind` reading
     * `registered` with nothing behind it.
     *
     * Each costs what making the claim cost. Retracting *the registrar issued this certificate*
     * is a statement about the outside world in the same way asserting it was.
     */
    public const GOVERNANCE_ACT_WITHDRAW = 'legal.governance_act.withdraw';

    public const GOVERNANCE_REGISTRATION_WITHDRAW = 'legal.governance_registration.withdraw';

    /**
     * A tax provision is booked at the figure the business asserts — V4 R10.18.
     *
     * The only operation in this catalogue whose subject exists nowhere else: a provision is not
     * read from the mirror, computed by a rule or filed with anybody. It is the business saying
     * *we expect to owe this much*, which is why it needs a name against it before it enters a
     * figure anyone reads.
     *
     * `qualified_reviewer` is true. A provision is an accounting judgement about an unsettled
     * liability, and §33 keeps the qualification requirement on judgements of that kind — the same
     * reason §12's close review is a chartered accountant's.
     *
     * Not `single_use`: the provision is a state inside this platform, applied the moment it is
     * approved rather than an act that leaves the building. No `ttl_minutes`: the figure stands in
     * the accounts until a revised estimate supersedes it, and an approval that quietly expired
     * would leave a figure nobody had approved.
     *
     * A second person, always. Preparing a figure of tax and reviewing it are two permissions, and
     * holding both does not make one person into two: whoever asked for the approval does not give
     * it, and neither does whoever put the figure forward, whoever asked.
     */
    public const TAX_PROVISION_APPROVE = 'legal.tax_provision.approve';

    /**
     * A credit goes on the register with the eligibility somebody stated for it — V4 R10.16.
     *
     * Priced as the provision is, and the direction is why it is not priced any lower: an eligible
     * credit makes a computed liability smaller, so a wrong one is the mistake an authority comes
     * back for. `qualified_reviewer` is true because whether a relief is allowed is an
     * interpretation of a law, which is what that flag is for.
     *
     * The eligibility is signed along with the amount. Moving a credit from uncertain to eligible
     * is therefore not an edit: it is a revision, and costs an approval of its own, by somebody else
     * again.
     */
    public const TAX_CREDIT_APPROVE = 'legal.tax_credit.approve';

    /**
     * What a period's taxable result came to is accepted as a recorded fact — V4 R10.17.
     *
     * One figure with a long reach: every balance of losses after that period is worked out from
     * it. `qualified_reviewer` is true for that reason and for the provision's, since a taxable
     * result is accounting profit after adjustments somebody had to judge.
     *
     * No balance is stored, so superseding a result corrects every later period at once and leaves
     * no stale total behind. It takes two people all the same, like every figure of tax.
     */
    public const TAX_PERIOD_RESULT_APPROVE = 'legal.tax_period_result.approve';

    /**
     * An approved provision, credit or period result is taken off its register.
     *
     * A revision keeps the period of what it revises, so a figure approved against the wrong year
     * could be replaced by nothing. Taking one off changes what the accounts carry exactly as
     * putting it on did, so it costs what putting it on cost, the second person included.
     */
    public const TAX_LEDGER_RELEASE = 'legal.tax_ledger.release';

    /**
     * §12's two closing stages, which are two operations because they are two claims.
     *
     * The first says *somebody has reviewed this close*; the second says *this close is approved*.
     * §12 asks for them as separate stages with separate authorities, and a single operation covering
     * both would let whoever may record a review also sign the close off.
     *
     * They are also two people, and neither is one who prepared the period. The owner is not an
     * exception: one person who did all three would have checked nothing.
     *
     * Both bind to a digest of the period's state, which is what makes §12's hardest sentence
     * testable: reopening the period, or a figure moving inside it, changes the digest, and the
     * approval stops standing without anybody deleting it. Neither is `single_use` — a close is a
     * state inside this platform, applied the moment it is approved, not an act that leaves — and
     * neither expires on its own, for the reason the `ttl_minutes` note above gives. Whoever gave one
     * can take it back.
     *
     * `qualified_reviewer` is true on both. §12's review is a chartered accountant's and §33 keeps
     * qualified human review an external prerequisite: the stated standing is recorded as a claim,
     * and nothing in this codebase presents it as a verified licence.
     */
    public const CLOSING_REVIEW = 'legal.closing_period.review';

    public const CLOSING_APPROVE = 'legal.closing_period.approve';

    /**
     * The second signature, where one is not enough: on the close of a year, on opening a period
     * again and on accepting that something in it is missing.
     *
     * Raised by the first signature and never by hand, and given by somebody else than the first.
     * Two rows and not one with two names, so that each person's yes has its own moment, its own
     * stated standing and its own way back.
     */
    public const CLOSING_COUNTERSIGN = 'legal.closing_period.countersign';

    /** An approved period is opened again. Nothing happens to it before the second signature. */
    public const CLOSING_REOPEN = 'legal.closing_period.reopen';

    /**
     * Something that holds a close is accepted as it is, for a reason and until a day.
     *
     * It lifts that one thing and no other, and the review that comes after is of a period in which
     * it is known to be missing.
     */
    public const CLOSING_EXCEPTION = 'legal.closing_exception.accept';

    /** Accept a verdict on a marketing claim in one market, whoever or whatever put it forward. */
    public const PRODUCT_CLAIM_DECIDE = 'legal.product_claim.decide';

    /**
     * Let a person use a text drafted for an authority, for customers or for the public.
     *
     * It moves a draft to approved and does nothing else. There is no connector behind it.
     */
    public const RECALL_TEXT_APPROVE = 'legal.product_recall_text.approve';

    /**
     * Let records of two of the owner's own entities be read side by side.
     *
     * An authority over what may be shown together, not over access: each side still costs the
     * reader their own grant on it, and revoking this stops the link on the next read.
     */
    public const INTERCOMPANY_RELATE = 'legal.intercompany_relationship.approve';

    /** Accept a transfer pricing workpaper as the business's position, without touching a ledger. */
    public const TRANSFER_PRICING_APPROVE = 'legal.transfer_pricing_workpaper.approve';

    /** Put a verified treaty version in force, which is what lets a reduced rate be read from it. */
    public const TREATY_ACTIVATE = 'legal.treaty_version.activate';

    /**
     * Exchange rates an authority published, copied from its paper, may be worked with.
     *
     * Given to the paper as a whole, down to each currency and day on it, because that is how it was
     * published. It says that what was typed is what was printed. Whoever says so needs no
     * qualification for it, and holds the permission by which any law is put in force.
     */
    public const EXCHANGE_RATES_APPROVE = 'legal.exchange_rates.approve';

    /** Record a qualified person's conclusion on a permanent establishment in one country. */
    public const ESTABLISHMENT_CONCLUDE = 'legal.permanent_establishment.conclude';

    /** Somebody other than the recorder says a contract, a verified party or a declaration stands. */
    public const COMPLIANCE_RECORD_DECIDE = 'legal.compliance_record.decide';

    /** The exact text of a breach notice, or of an answer to a person about their own data. */
    public const COMPLIANCE_NOTICE_RELEASE = 'legal.compliance_notice.release';

    /** One step of a compliance workflow that needs a second person before the next can start. */
    public const WORKFLOW_STEP_APPROVE = 'legal.workflow_step.approve';

    /** A conclusion on tax residence, economic nexus or a supplier's claim to a treaty's rate. */
    public const TAX_STANDING_CONCLUDE = 'legal.tax_standing.conclude';

    /**
     * A risk leaves the open register, on the evidence the approver was shown.
     *
     * Resolved, accepted and withdrawn are one operation. Withdrawing is the quietest way to make a
     * finding disappear, so it asks for no less than the other two.
     */
    public const RISK_CLOSE = 'legal.risk.close';

    /**
     * An authority asks for less of a fine than what counts as imposed, or for nothing any more. Whoever
     * records it is not the one who agrees to it.
     */
    public const RISK_FINE_LOWER = 'legal.risk_fine.lower';

    /**
     * What is owed on a tax changes by something other than a payment: the authority set it, or it was
     * reversed, cancelled or settled another way. Also taking back a penalty or an assessment that is
     * on record, which lowers what is owed just as much.
     *
     * There is no other way for a recorded liability to leave the statements.
     */
    public const TAX_LIABILITY_RESOLVE = 'legal.tax_liability.resolve';

    /**
     * How a company's tax is set up: whether it is registered, under which number and since when, the
     * lines its return has, the line each tax goes on, and whether its tax reports are offered.
     *
     * Three operations for three records. What is asked for holds from the moment somebody else says
     * yes and not before, and whoever says yes sees what it was beside what it would become.
     */
    public const TAX_SETTINGS_CHANGE = 'legal.tax_settings.change';

    /** A legal entity's registration with a tax authority: a new one, or another number, state or day. */
    public const TAX_REGISTRATION_CHANGE = 'legal.tax_registration.change';

    /** Turn a register of tax off, or on again. */
    public const TAX_REGISTER_SWITCH = 'legal.tax_register.switch';

    /**
     * A filing's two stages, which are two for the reason a close has two: having read a document
     * and answering for it are different claims.
     *
     * Both are bound to the bytes of one file. Making the document again, or a figure moving under
     * it, leaves the signature on the file it was given for. Neither sends anything to anybody:
     * that is `FILING_SUBMIT_EXTERNAL`, which is asked for separately and spent once.
     *
     * Whoever opened the return, wrote in it or made its document gives none of the three. The
     * review is given by somebody else who may prepare a return, and the approval by whoever may
     * approve one, who can be the person who reviewed it.
     */
    public const FILING_REVIEW = 'legal.filing.review';

    public const FILING_APPROVE = 'legal.filing.approve';

    /**
     * Take a description of an authority's form, of its taxonomy or of its own layout for a file, as the
     * one filings are made on.
     *
     * A field described wrongly puts the right figure in the wrong box on every filing made from it,
     * so it costs what taking a source's text as authoritative costs.
     */
    public const FILING_FORM_ADOPT = 'legal.filing_form.adopt';

    public const TAXONOMY_ADOPT = 'legal.taxonomy.adopt';

    public const FILING_LAYOUT_ADOPT = 'legal.filing_layout.adopt';

    /**
     * Let somebody from outside the business into one legal entity's records, for a purpose and a
     * time. The exact terms are what is approved: a wider list or a later end is another request.
     *
     * One authorised person is enough unless the business says otherwise, which it does where every
     * other operation is given its second person.
     */
    public const ADVISER_ENGAGE = 'legal.advisor.engage';

    /**
     * An adviser puts their professional name under a version of a rule, or under a report.
     *
     * Decided by the one person who was asked and by nobody else, whatever they hold, so whoever
     * asked is never whoever signs. It puts no rule in force and files nothing: those are separate
     * operations and ask for people inside the business.
     */
    public const ADVISER_RULE_SIGN_OFF = 'legal.advisor.rule_sign_off';

    public const ADVISER_REPORT_APPROVAL = 'legal.advisor.report_approval';

    /**
     * Let somebody back into an account that is worth more than one administrator's word.
     *
     * Raised by a recovery and by nothing else. It is not the legal centre's business and stands in
     * none of its lists.
     */
    public const ACCOUNT_RECOVER = 'admin.account.recover';

    /** Asked and answered on the page of the record they belong to: {@see OnItsOwnPage}. */
    public const ON_THEIR_OWN_PAGE = [self::ACCOUNT_RECOVER];

    /**
     * Two decisions about running the business, taken here since before anything of the law was: money
     * somebody expects and no document holds yet, and what to buy next and how much of it.
     *
     * One person is enough for either, as it always was, unless the business asks for two. Nothing is
     * paid by the first and nothing is ordered by the second: the one puts a figure in the statement of
     * cash, the other is the go-ahead for an order somebody places in their own purchasing system.
     */
    public const PLANNED_CASH_APPROVE = 'finance.planned_cash.approve';

    public const REORDER_APPROVE = 'inventory.reorder.approve';

    /** What kind of expense an account is for, where Odoo does not say it. One person says it and another agrees. */
    public const EXPENSE_KIND_APPROVE = 'finance.expense_kind.approve';

    /** @var list<string> what is decided on the pages of the business, and by their rules */
    public const OF_THE_BUSINESS = [self::PLANNED_CASH_APPROVE, self::REORDER_APPROVE, self::EXPENSE_KIND_APPROVE, ...self::FOR_A_GROUP];

    /**
     * Say that something brought into the books a company keeps here counts: an entry, a file of them, a
     * reversal, or somebody's word that nothing was booked. Bound to the lines as they were handed in.
     */
    public const OWN_BOOKS_RECORD = 'legal.own_books.record';

    /** Say that such books are complete for one month, on the evidence and with the gaps that are named. */
    public const OWN_BOOKS_COMPLETE = 'legal.own_books.complete';

    /**
     * Every operation, with the four properties above.
     *
     * @return array<string, array{permission: string, second_person: bool, single_use: bool, ttl_minutes: int|null, qualified_reviewer: bool}>
     */
    public static function catalogue(): array
    {
        static $declared = null;

        return $declared ??= [
            /*
             * A second person, always: the one who did the work is the one least placed to say it
             * is finished. A business run by a single person therefore closes nothing here until
             * somebody else is given `legal.approve_actions`, and the risk stays open and visible
             * meanwhile, which is the safe direction for it to be wrong in.
             */
            self::RISK_CLOSE => [
                'permission' => Permissions::LEGAL_APPROVE_ACTIONS,
                'second_person' => true,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => false,
            ],
            // The same two people as for closing it: a fine recorded as nought is a way out of the figures.
            self::RISK_FINE_LOWER => [
                'permission' => Permissions::LEGAL_APPROVE_ACTIONS,
                'second_person' => true,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => false,
            ],
            // A second person for the same reason, and spent once: what it takes off a statement is one
            // liability at one amount, and saying yes to that says nothing about the next.
            self::TAX_LIABILITY_RESOLVE => [
                'permission' => Permissions::TAX_REVIEW_CALCULATIONS,
                'second_person' => true,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => true,
            ],
            // Whoever prepared an entry never says that it counts. Who reviewed it is kept from it by the books.
            self::OWN_BOOKS_RECORD => self::ofOwnBooks(),
            self::OWN_BOOKS_COMPLETE => self::ofOwnBooks(),
            // How tax is worked out for everybody rests on these, and none of them can be told from a
            // figure afterwards. So a second person always, the owner included.
            self::TAX_SETTINGS_CHANGE => self::changeOfTaxSettings(),
            self::TAX_REGISTRATION_CHANGE => self::changeOfTaxSettings(),
            self::TAX_REGISTER_SWITCH => self::changeOfTaxSettings(),
            // Every figure of tax takes two people: preparing one and reviewing it are two permissions,
            // and nobody reviews what they prepared, whatever they hold.
            self::TAX_PROVISION_APPROVE => [
                'permission' => Permissions::TAX_REVIEW_CALCULATIONS,
                'second_person' => true,
                'single_use' => false,
                'ttl_minutes' => null,
                'qualified_reviewer' => true,
            ],
            self::TAX_CREDIT_APPROVE => [
                'permission' => Permissions::TAX_REVIEW_CALCULATIONS,
                'second_person' => true,
                'single_use' => false,
                'ttl_minutes' => null,
                'qualified_reviewer' => true,
            ],
            self::TAX_PERIOD_RESULT_APPROVE => [
                'permission' => Permissions::TAX_REVIEW_CALCULATIONS,
                'second_person' => true,
                'single_use' => false,
                'ttl_minutes' => null,
                'qualified_reviewer' => true,
            ],
            self::TAX_LEDGER_RELEASE => [
                'permission' => Permissions::TAX_REVIEW_CALCULATIONS,
                'second_person' => true,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => true,
            ],
            self::RULE_ACTIVATE => [
                'permission' => Permissions::LEGAL_APPROVE_RULES,
                'second_person' => false,
                'single_use' => false,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => true,
            ],
            self::RULE_MERGE => [
                'permission' => Permissions::LEGAL_APPROVE_RULES,
                // A second person, unlike activating a single rule version. Activating says what
                // one rule requires; this says two rules are one question, and getting it wrong
                // removes a filing from every entity in the jurisdiction at once.
                'second_person' => true,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => true,
            ],
            self::SOURCE_ACCEPT => [
                'permission' => Permissions::LEGAL_APPROVE_RULES,
                'second_person' => false,
                'single_use' => false,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => true,
            ],
            self::SOURCE_CHANGE_ACCEPT => [
                'permission' => Permissions::LEGAL_APPROVE_RULES,
                'second_person' => false,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => false,
            ],
            // Somebody puts their name and their qualification to a country's file as it stands. It
            // lapses the moment the file is not that file any more.
            self::JURISDICTION_CERTIFY => [
                'permission' => Permissions::LEGAL_APPROVE_RULES,
                'second_person' => false,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => true,
            ],
            self::COUNTRY_PACK_PUBLISH => [
                'permission' => Permissions::LEGAL_APPROVE_RULES,
                'second_person' => false,
                'single_use' => false,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => true,
            ],
            self::OBLIGATION_CLOSE => [
                'permission' => Permissions::LEGAL_MANAGE_OBLIGATIONS,
                'second_person' => false,
                'single_use' => false,
                'ttl_minutes' => 60 * 24 * 7,
                'qualified_reviewer' => false,
            ],
            // The permission whose own words are "record the evidence that closes one". One person may
            // record and accept, because a business of one person has nobody else, and every reader
            // is told when that is what happened.
            self::EVIDENCE_ACCEPT => [
                'permission' => Permissions::LEGAL_MANAGE_OBLIGATIONS,
                'second_person' => false,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 7,
                'qualified_reviewer' => false,
            ],
            // Dearer than recording evidence: this is an opinion replacing what the evidence says.
            self::STATUS_OVERRIDE => [
                'permission' => Permissions::LEGAL_APPROVE_ACTIONS,
                'second_person' => false,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 7,
                'qualified_reviewer' => false,
            ],
            self::FILING_SUBMIT_EXTERNAL => [
                'permission' => Permissions::TAX_APPROVE_RETURNS,
                'second_person' => true,
                'single_use' => true,
                'ttl_minutes' => 60 * 24,
                'qualified_reviewer' => true,
            ],
            // It goes to an authority in the business's name.
            self::CORRESPONDENCE_SEND => [
                'permission' => Permissions::LEGAL_APPROVE_ACTIONS,
                'second_person' => false,
                'single_use' => true,
                'ttl_minutes' => 60 * 24,
                'qualified_reviewer' => false,
            ],
            // It stands for as long as the words do. Changing them ends it, and time does not.
            self::CONTRACT_TEXT_APPROVE => [
                'permission' => Permissions::LEGAL_APPROVE_ACTIONS,
                'second_person' => false,
                'single_use' => false,
                'ttl_minutes' => null,
                'qualified_reviewer' => false,
            ],
            self::DOCUMENT_SHARE_EXTERNAL => [
                'permission' => Permissions::LEGAL_APPROVE_ACTIONS,
                'second_person' => false,
                'single_use' => true,
                'ttl_minutes' => 60 * 8,
                'qualified_reviewer' => false,
            ],
            self::ADVISER_ENGAGE => [
                'permission' => Permissions::LEGAL_MANAGE_ADVISORS,
                'second_person' => false,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => false,
            ],
            self::ADVISER_RULE_SIGN_OFF => [
                'permission' => Permissions::LEGAL_APPROVE_RULES,
                'second_person' => true,
                'single_use' => false,
                'ttl_minutes' => null,
                'qualified_reviewer' => true,
                'for_the_one_named' => true,
            ],
            self::ADVISER_REPORT_APPROVAL => [
                'permission' => Permissions::LEGAL_APPROVE_ACTIONS,
                'second_person' => true,
                'single_use' => false,
                'ttl_minutes' => null,
                'qualified_reviewer' => true,
                'for_the_one_named' => true,
            ],
            self::PAYMENT_AUTHORISE => [
                'permission' => Permissions::LEGAL_APPROVE_ACTIONS,
                'second_person' => false,
                'single_use' => true,
                'ttl_minutes' => 60 * 24,
                'qualified_reviewer' => false,
            ],
            self::CONTRACT_SIGN => [
                'permission' => Permissions::LEGAL_APPROVE_ACTIONS,
                'second_person' => false,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 7,
                'qualified_reviewer' => false,
            ],
            self::PROCEDURE_PERFORM => [
                'permission' => Permissions::LEGAL_APPROVE_ACTIONS,
                'second_person' => false,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 7,
                'qualified_reviewer' => false,
            ],
            self::ENFORCEMENT_ACTIVATE => [
                'permission' => Permissions::LEGAL_APPROVE_RULES,
                'second_person' => true,
                'single_use' => false,
                'ttl_minutes' => 60 * 24 * 7,
                'qualified_reviewer' => true,
            ],
            /*
             * No second person, for the reason the header gives: a single-owner business has to be
             * able to change its own warnings. The change still waits, still names who agreed to
             * which words, and anything that turns a refusal on or off goes through the entry above
             * instead.
             */
            self::POLICY_CHANGE => [
                'permission' => Permissions::LEGAL_MANAGE_SETTINGS,
                'second_person' => false,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 7,
                'qualified_reviewer' => false,
            ],

            // A second person always: the hold exists so that somebody else looks, and a person who
            // could release their own would not have been held. Spent on use, so one release is one
            // operation.
            self::GUARDRAIL_RELEASE => [
                'permission' => Permissions::LEGAL_APPROVE_ACTIONS,
                'second_person' => true,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 3,
                'qualified_reviewer' => false,
            ],
            self::AI_PROPOSAL_ACCEPT => [
                'permission' => Permissions::LEGAL_MANAGE_ENTITIES,
                'second_person' => false,
                'single_use' => false,
                'ttl_minutes' => 60 * 24 * 7,
                'qualified_reviewer' => false,
            ],
            // Applied the moment it is approved, so there is nothing to spend and nothing to run out.
            // Always a second person, the owner included: whoever chose the rate or wrote the entry is
            // not the one who says it is right.
            ...array_fill_keys(self::FOR_A_GROUP, [
                'permission' => Permissions::FINANCE_APPROVE_CONSOLIDATION,
                'second_person' => true,
                'single_use' => false,
                'ttl_minutes' => null,
                'qualified_reviewer' => false,
            ]),

            /*
             * Recording a decision costs the permission that already lets somebody write this
             * entity's dated facts, because a governance act is the attributed cause of exactly
             * those facts and a second, parallel grant would be a side door around the first.
             * `single_use` is true: one approval, one act. `second_person` likewise, for §18's own
             * reason.
             */
            self::GOVERNANCE_ACT_RECORD => [
                'permission' => Permissions::LEGAL_MANAGE_ENTITIES,
                'second_person' => true,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 7,
                'qualified_reviewer' => false,
            ],

            /*
             * Attesting that an authority acted costs `legal.approve_actions`, the grant whose own
             * description is *"an act with an effect outside this platform"*. That is not quite what
             * this is — the external act has already happened and this is the record of it — but the
             * claim is about the outside world either way, and the person who may say *the registrar
             * issued this certificate* is the person who may deal with the registrar. A qualified
             * reviewer is required: somebody has to be answerable for having read the instrument.
             */
            self::GOVERNANCE_REGISTRATION_ATTEST => [
                'permission' => Permissions::LEGAL_APPROVE_ACTIONS,
                'second_person' => true,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 7,
                'qualified_reviewer' => true,
            ],

            // Each the exact inverse of the one above it, and priced the same. A withdrawal that
            // cost less than the record would make the record worth less than it looks.
            self::GOVERNANCE_ACT_WITHDRAW => [
                'permission' => Permissions::LEGAL_MANAGE_ENTITIES,
                'second_person' => true,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 7,
                'qualified_reviewer' => false,
            ],
            self::GOVERNANCE_REGISTRATION_WITHDRAW => [
                'permission' => Permissions::LEGAL_APPROVE_ACTIONS,
                'second_person' => true,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 7,
                'qualified_reviewer' => true,
            ],

            /*
             * Whoever asked does not decide. For a review that is somebody who prepared the period,
             * for the approval it is whoever sent the period on. Who prepared it and who reviewed it
             * are kept out as well, by the close itself: `ClosingDecision` names them.
             */
            self::CLOSING_REVIEW => [
                'permission' => Permissions::LEGAL_REVIEW_CLOSING,
                'second_person' => true,
                'single_use' => false,
                'ttl_minutes' => null,
                'qualified_reviewer' => true,
            ],

            // A key of its own, attached to no role: nobody but an owner signs a close until an owner says who.
            self::CLOSING_APPROVE => [
                'permission' => Permissions::LEGAL_APPROVE_CLOSING,
                'second_person' => true,
                'single_use' => false,
                'ttl_minutes' => null,
                'qualified_reviewer' => true,
            ],

            self::CLOSING_COUNTERSIGN => [
                'permission' => Permissions::LEGAL_APPROVE_CLOSING,
                'second_person' => true,
                'single_use' => false,
                'ttl_minutes' => null,
                'qualified_reviewer' => true,
            ],

            /*
             * Two signatures each, the second by `CLOSING_COUNTERSIGN`. `second_person` is false here
             * because the two are counted there: an approver who asks for the period to be opened
             * again may be the first of them, and is never both.
             */
            self::CLOSING_REOPEN => [
                'permission' => Permissions::LEGAL_APPROVE_CLOSING,
                'second_person' => false,
                'single_use' => false,
                'ttl_minutes' => null,
                'qualified_reviewer' => true,
            ],

            self::CLOSING_EXCEPTION => [
                'permission' => Permissions::LEGAL_APPROVE_CLOSING,
                'second_person' => false,
                'single_use' => false,
                'ttl_minutes' => null,
                'qualified_reviewer' => true,
            ],

            self::FILING_REVIEW => [
                'permission' => Permissions::TAX_PREPARE_RETURNS,
                'second_person' => true,
                'single_use' => false,
                'ttl_minutes' => null,
                'qualified_reviewer' => true,
            ],
            self::FILING_APPROVE => [
                'permission' => Permissions::TAX_APPROVE_RETURNS,
                'second_person' => true,
                'single_use' => false,
                'ttl_minutes' => null,
                'qualified_reviewer' => true,
            ],
            // Returns are made from all three, so nobody takes into use what they wrote or asked for.
            self::FILING_FORM_ADOPT => [
                'permission' => Permissions::LEGAL_APPROVE_RULES,
                'second_person' => true,
                'single_use' => false,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => true,
            ],
            self::TAXONOMY_ADOPT => [
                'permission' => Permissions::LEGAL_APPROVE_RULES,
                'second_person' => true,
                'single_use' => false,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => true,
            ],
            self::FILING_LAYOUT_ADOPT => [
                'permission' => Permissions::LEGAL_APPROVE_RULES,
                'second_person' => true,
                'single_use' => false,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => true,
            ],

            /*
             * Single-use, because an approval is of one supposition: editing the scenario clears it
             * rather than carrying a decision onto a different question. No second person and no
             * qualified reviewer, because adopting a plan is a business decision and not a legal
             * determination — §33 is that an AI reviewer role is not human legal sign-off, and the
             * converse holds too: a plan somebody chose is not a legal opinion.
             */
            // A second person on all three: a contract its author waved through, a notice nobody else
            // read and a workflow step approved by whoever did it are what these exist to prevent.
            self::COMPLIANCE_RECORD_DECIDE => [
                'permission' => Permissions::LEGAL_APPROVE_ACTIONS,
                'second_person' => true,
                // It stands for as long as the record says what it said, and its digest is what ends it.
                'single_use' => false,
                'ttl_minutes' => null,
                'qualified_reviewer' => false,
            ],

            self::COMPLIANCE_NOTICE_RELEASE => [
                'permission' => Permissions::LEGAL_APPROVE_ACTIONS,
                'second_person' => true,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 7,
                'qualified_reviewer' => false,
            ],

            self::WORKFLOW_STEP_APPROVE => [
                'permission' => Permissions::LEGAL_APPROVE_ACTIONS,
                'second_person' => true,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => false,
            ],

            self::PLANNING_SCENARIO_APPROVE => [
                'permission' => Permissions::LEGAL_MANAGE_ENTITIES,
                'second_person' => false,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => false,
            ],

            // Whether a claim may be made in a country is a reading of its law, so the decider says
            // what qualifies them to read it.
            self::PRODUCT_CLAIM_DECIDE => [
                'permission' => Permissions::LEGAL_APPROVE_ACTIONS,
                'second_person' => false,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => true,
            ],

            // A week. Words about a recall that nobody used in a week describe last week's recall.
            self::RECALL_TEXT_APPROVE => [
                'permission' => Permissions::LEGAL_APPROVE_ACTIONS,
                'second_person' => false,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 7,
                'qualified_reviewer' => false,
            ],

            self::INTERCOMPANY_RELATE => [
                'permission' => Permissions::LEGAL_APPROVE_ACTIONS,
                'second_person' => false,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => false,
            ],

            self::TRANSFER_PRICING_APPROVE => [
                'permission' => Permissions::TAX_REVIEW_CALCULATIONS,
                'second_person' => true,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => true,
            ],

            // The same terms as activating a rule: every rate read from it downstream rests on this.
            self::TREATY_ACTIVATE => [
                'permission' => Permissions::LEGAL_APPROVE_RULES,
                'second_person' => false,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => true,
            ],

            self::EXCHANGE_RATES_APPROVE => [
                'permission' => Permissions::LEGAL_APPROVE_RULES,
                'second_person' => false,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => false,
            ],

            self::ESTABLISHMENT_CONCLUDE => [
                'permission' => Permissions::LEGAL_APPROVE_ACTIONS,
                'second_person' => false,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => true,
            ],
            self::TAX_STANDING_CONCLUDE => [
                'permission' => Permissions::TAX_REVIEW_CALCULATIONS,
                'second_person' => true,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 14,
                'qualified_reviewer' => true,
            ],

            // It is asked for only where one administrator is not enough, so the second person is the
            // whole of it. Longer than a recovery stands after its yes: the recovery is what ends first.
            self::ACCOUNT_RECOVER => [
                'permission' => Permissions::ADMIN_RECOVER_ACCOUNTS,
                'second_person' => true,
                'single_use' => true,
                'ttl_minutes' => 60 * 24 * 4,
                'qualified_reviewer' => false,
            ],

            // Used at once, for the entry in the plans it was asked for.
            self::PLANNED_CASH_APPROVE => [
                'permission' => Permissions::FINANCE_PLAN_CASH,
                'second_person' => false,
                'single_use' => true,
                'ttl_minutes' => null,
                'qualified_reviewer' => false,
            ],
            self::EXPENSE_KIND_APPROVE => [
                'permission' => Permissions::FINANCE_APPROVE_CLASSIFICATION,
                'second_person' => true,
                'single_use' => true,
                'ttl_minutes' => null,
                'qualified_reviewer' => false,
            ],
            // One go-ahead is for one order. It has no last day, because it is for one quantity: once
            // the shelf asks for another, what was agreed to is not what would be ordered.
            self::REORDER_APPROVE => [
                'permission' => Permissions::INVENTORY_DECIDE_REORDER,
                'second_person' => false,
                'single_use' => true,
                'ttl_minutes' => null,
                'qualified_reviewer' => false,
            ],
            self::STRATEGY_PLAN_APPROVE => self::ofStrategy(Permissions::STRATEGY_APPROVE),
            self::STRATEGY_DECISION_APPROVE => self::ofStrategy(Permissions::STRATEGY_APPROVE),
            self::STRATEGY_OPPORTUNITY_ADVANCE => self::ofStrategy(Permissions::STRATEGY_APPROVE),
            self::STRATEGY_SCORE_MODEL_CHANGE => self::ofStrategy(Permissions::STRATEGY_ADMINISTER),
            self::STRATEGY_OFFICER_MANDATE => self::ofStrategy(Permissions::STRATEGY_ADMINISTER),
            self::RESEARCH_BUDGET_APPROVE => self::ofStrategy(Permissions::STRATEGY_MANAGE_RESEARCH),
            self::ENTERPRISE_CASE_ACCEPT => self::ofTwoPeople(Permissions::ENTERPRISE_RECONCILE),
            self::ENTERPRISE_TIE_DECIDE => self::ofTwoPeople(Permissions::ENTERPRISE_RECONCILE),
            self::ENTERPRISE_TOLERANCE_CHANGE => self::ofTwoPeople(Permissions::ENTERPRISE_ADMINISTER),
            self::ENTERPRISE_PRICE_RULE_CHANGE => self::ofTwoPeople(Permissions::ENTERPRISE_KEEP_TERMS),
            self::ENTERPRISE_TERM_VERIFY => self::ofTwoPeople(Permissions::ENTERPRISE_KEEP_TERMS),
            self::ENTERPRISE_SUPPLY_RULE_CHANGE => self::ofTwoPeople(Permissions::ENTERPRISE_KEEP_TERMS),
            self::ENTERPRISE_PROJECT_PLAN_APPROVE => self::ofTwoPeople(Permissions::ENTERPRISE_PLAN_BUDGETS),
            self::ENTERPRISE_BUDGET_APPROVE => self::ofTwoPeople(Permissions::ENTERPRISE_PLAN_BUDGETS),
            self::ENTERPRISE_COST_RULE_CHANGE => self::ofTwoPeople(Permissions::ENTERPRISE_PLAN_BUDGETS),
            self::ENTERPRISE_ASKING_BUDGET => self::ofTwoPeople(Permissions::ENTERPRISE_ADMINISTER),
            self::ENTERPRISE_PROCESS_AGREE => self::ofTwoPeople(Permissions::ENTERPRISE_IMPROVE),
            self::ENTERPRISE_IMPROVEMENT_APPROVE => self::ofTwoPeople(Permissions::ENTERPRISE_IMPROVE),
            self::ENTERPRISE_LEAK_ACCEPT => self::ofTwoPeople(Permissions::ENTERPRISE_RECONCILE),
            self::WORKFORCE_BUDGET_RAISE => self::ofStrategy(Permissions::WORKFORCE_MANAGE_BUDGETS),
            self::WORKFORCE_VERSION_APPROVE => self::ofAnEmployee(Permissions::WORKFORCE_APPOINT),
            self::WORKFORCE_GRANT_GIVE => self::ofAnEmployee(Permissions::WORKFORCE_GOVERN),
            // It holds for this piece of work with this aim, for as long as it takes, so it is not spent by one use.
            self::WORKFORCE_WORK_APPROVE => ['single_use' => false, 'ttl_minutes' => null] + self::ofAnEmployee(Permissions::WORKFORCE_GOVERN),
            self::WORKFORCE_PLAN_START => self::ofAnEmployee(Permissions::WORKFORCE_PLAN),
            self::WORKFORCE_LESSON_ADOPT => self::ofAnEmployee(Permissions::WORKFORCE_KNOWLEDGE),
            self::WORKFORCE_DELIVERABLE_ACCEPT => self::ofAnEmployee(Permissions::WORKFORCE_REVIEW),
            self::ENTERPRISE_AUTHORITY_APPROVE => ['permission' => Permissions::ENTERPRISE_SET_AUTHORITY, 'second_person' => true, 'single_use' => true, 'ttl_minutes' => 60 * 24 * 14, 'qualified_reviewer' => false],
            self::ENTERPRISE_CONNECTOR_APPROVE => ['permission' => Permissions::ENTERPRISE_APPROVE_CONNECTORS, 'second_person' => true, 'single_use' => true, 'ttl_minutes' => 60 * 24 * 14, 'qualified_reviewer' => false],
            self::ENTERPRISE_PLAN_APPROVE => self::ofTwoPeople(Permissions::ENTERPRISE_KEEP_CONTINUITY),
            self::ENTERPRISE_PROCEDURE_APPROVE => self::ofTwoPeople(Permissions::ENTERPRISE_KEEP_PROCEDURES),
            self::STRATEGY_GUARDIAN_CHANGE => self::ofStrategy(Permissions::STRATEGY_ADMINISTER),
            self::STRATEGY_REMEDY_APPROVE => self::ofStrategy(Permissions::STRATEGY_APPROVE),
        ];
    }

    /**
     * Preparing and approving are two permissions, and one person may hold both: what is decided here is
     * what the business wants, which its owner decides alone. A business that wants two people for it says
     * so in {@see self::SECOND_PERSON_SETTING}.
     *
     * @return array{permission: string, second_person: bool, single_use: bool, ttl_minutes: int|null, qualified_reviewer: bool}
     */
    private static function ofStrategy(string $permission): array
    {
        return ['permission' => $permission, 'second_person' => false, 'single_use' => true, 'ttl_minutes' => 60 * 24 * 14, 'qualified_reviewer' => false];
    }

    /**
     * A second person says yes, an owner who asked for it themselves is none.
     *
     * @return array{permission: string, second_person: bool, single_use: bool, ttl_minutes: int|null, qualified_reviewer: bool}
     */
    private static function ofTwoPeople(string $permission): array
    {
        return ['second_person' => true] + self::ofStrategy($permission);
    }

    /**
     * Nobody says yes to what they asked for themselves, an owner included: it would be the employee's own word,
     * because it was asked for on their behalf.
     *
     * @return array{permission: string, second_person: bool, single_use: bool, ttl_minutes: int|null, qualified_reviewer: bool}
     */
    private static function ofAnEmployee(string $permission): array
    {
        return ['permission' => $permission, 'second_person' => true, 'single_use' => true, 'ttl_minutes' => 60 * 24 * 14, 'qualified_reviewer' => false];
    }

    /** @return array{permission: string, second_person: bool, single_use: bool, ttl_minutes: int|null, qualified_reviewer: bool} */
    private static function ofOwnBooks(): array
    {
        return [
            'permission' => Permissions::BOOKS_APPROVE,
            'second_person' => true,
            'single_use' => true,
            // It is written with the decision, so nothing is left to run out but a request nobody answered.
            'ttl_minutes' => 60 * 24 * 14,
            'qualified_reviewer' => false,
        ];
    }

    /** @return array{permission: string, second_person: bool, single_use: bool, ttl_minutes: int|null, qualified_reviewer: bool} */
    private static function changeOfTaxSettings(): array
    {
        return [
            'permission' => Permissions::TAX_APPROVE_SETTINGS,
            'second_person' => true,
            'single_use' => true,
            // It is made with the decision, so nothing is left to run out but a change that was not.
            'ttl_minutes' => 60 * 24 * 7,
            'qualified_reviewer' => false,
        ];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::catalogue());
    }

    public static function exists(string $operation): bool
    {
        return array_key_exists($operation, self::catalogue());
    }

    /**
     * @return array{permission: string, second_person: bool, single_use: bool, ttl_minutes: int|null, qualified_reviewer: bool}|null
     */
    public static function describe(string $operation): ?array
    {
        return self::catalogue()[$operation] ?? null;
    }

    /** The permission a decider must hold. Null where the operation is not declared. */
    public static function permissionFor(string $operation): ?string
    {
        return self::catalogue()[$operation]['permission'] ?? null;
    }

    /**
     * What one costs beside its own permission, to be read as well as to be decided, where what it
     * states costs more wherever else it is shown.
     *
     * An entry of a group states amounts out of whole balance sheets. The page of the group asks for
     * every permission a balance sheet asks for, and the list of approvals is no cheaper way to them.
     * A plan of cash and a purchase are decided on pages that open with the dashboard.
     */
    private const ALSO_COSTS = [
        self::PLANNED_CASH_APPROVE => [Permissions::DASHBOARD_VIEW],
        self::REORDER_APPROVE => [Permissions::DASHBOARD_VIEW],
        self::EXPENSE_KIND_APPROVE => [Permissions::FINANCE_VIEW_EXPENSES],
        // Each states a budget.
        self::STRATEGY_PLAN_APPROVE => [Permissions::STRATEGY_VIEW_FINANCE],
        self::STRATEGY_DECISION_APPROVE => [Permissions::STRATEGY_VIEW_FINANCE],
        self::STRATEGY_OPPORTUNITY_ADVANCE => [Permissions::STRATEGY_VIEW_FINANCE],
        self::STRATEGY_REMEDY_APPROVE => [Permissions::STRATEGY_VIEW_FINANCE],
        // Each is a page of one area of the connectivity center, which opens with the right to that area.
        self::ENTERPRISE_PRICE_RULE_CHANGE => [Permissions::ENTERPRISE_VIEW_COMMERCE],
        self::ENTERPRISE_SUPPLY_RULE_CHANGE => [Permissions::ENTERPRISE_VIEW_SUPPLY],
        self::ENTERPRISE_PROJECT_PLAN_APPROVE => [Permissions::ENTERPRISE_VIEW_TECHNOLOGY],
        self::ENTERPRISE_COST_RULE_CHANGE => [Permissions::ENTERPRISE_VIEW_TECHNOLOGY],
        self::ENTERPRISE_PROCESS_AGREE => [Permissions::ENTERPRISE_VIEW_OPERATIONS],
        self::ENTERPRISE_IMPROVEMENT_APPROVE => [Permissions::ENTERPRISE_VIEW_OPERATIONS],
        self::ENTERPRISE_BUDGET_APPROVE => [Permissions::TARGETS_VIEW],
        self::CONSOLIDATION_ADJUSTMENT_APPROVE => [
            Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_EXPENSES, Permissions::FINANCE_VIEW_PAYROLL_EXPENSES, Permissions::FINANCE_VIEW_PROFIT,
            Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::FINANCE_VIEW_PAYABLES, Permissions::FINANCE_VIEW_BANK_BALANCES,
            Permissions::FINANCE_VIEW_COST_OF_SALES, Permissions::FINANCE_VIEW_TAX_JOURNALS, Permissions::FINANCE_VIEW_STOCK_JOURNALS, Permissions::FINANCE_VIEW_SENSITIVE_ACCOUNTS,
        ],
    ];

    /** @return list<string> permission keys, none for nearly all of them */
    public static function alsoCosts(string $operation): array
    {
        return self::ALSO_COSTS[$operation] ?? [];
    }

    /** The setting naming operations this business has decided also need a second person. */
    public const SECOND_PERSON_SETTING = 'legal.second_person_operations';

    /**
     * May the requester decide on their own request?
     *
     * The catalogue is the least that is asked. A business may ask for more, and nothing it records
     * can ask for less: an operation declared here as needing two people always does.
     */
    public static function needsASecondPerson(string $operation): bool
    {
        return (self::catalogue()[$operation]['second_person'] ?? true)
            || in_array($operation, (array) ReadOnce::of(self::SECOND_PERSON_SETTING, static fn (): mixed => AppSetting::get(self::SECOND_PERSON_SETTING, [])), true);
    }

    /**
     * The permissions whose holders decide what takes two people here, the business's own additions
     * among them. Whoever has one of these accounts in hand has the second yes in hand.
     *
     * @return list<string>
     */
    public static function permissionsOfASecondPerson(): array
    {
        $permissions = [];

        foreach (self::catalogue() as $operation => $declared) {
            if ($declared['permission'] !== null && self::needsASecondPerson($operation)) {
                $permissions[] = $declared['permission'];
            }
        }

        return array_values(array_unique($permissions));
    }

    /** Is this approval spent when it is acted on? Unknown operations read as single use. */
    public static function isSingleUse(string $operation): bool
    {
        return self::catalogue()[$operation]['single_use'] ?? true;
    }

    /**
     * How long the approval stands once granted, in minutes, or null for no expiry of its own.
     *
     * `??` cannot be used here: a declared `ttl_minutes` of null means "does not expire", and `??`
     * would turn it into the fallback. An *undeclared* operation returns 0 — already expired —
     * which is the safe reading, and {@see ApprovalGate} refuses it long before this is asked.
     */
    public static function ttlMinutes(string $operation): ?int
    {
        $entry = self::catalogue()[$operation] ?? null;

        return $entry === null ? 0 : $entry['ttl_minutes'];
    }

    /**
     * Is this one decided by the person it names, and by nobody else whatever they hold?
     *
     * For a statement about somebody: a professional who stands behind a text says so themselves.
     */
    public static function isForTheOneNamed(string $operation): bool
    {
        return (self::describe($operation)['for_the_one_named'] ?? false) === true;
    }

    /** Does §4's "qualified human review" apply to this operation? */
    public static function needsAQualifiedReviewer(string $operation): bool
    {
        return self::catalogue()[$operation]['qualified_reviewer'] ?? true;
    }
}
