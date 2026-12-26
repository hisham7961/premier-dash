<?php

declare(strict_types=1);

namespace App\Domain\Access;

/**
 * The complete permission catalogue.
 *
 * Permissions are declared here (not in the database) so that code can reference them as
 * constants and so that a review of what the platform can expose is a single file read.
 * The seeder mirrors this list into the `permissions` table.
 *
 * `sensitive` marks figures the owner may not want every viewer to see: unit costs, margin,
 * profit, bank and cash balances, supplier pricing, and the audit trail.
 *
 * ## The §27 examples with no key of their own
 *
 * V3 §27 lists thirty-one "example independent permissions". Three of them deliberately have no
 * separate key here, and the reason is recorded rather than left to be rediscovered:
 *
 * - **manage dashboards.** `dashboard.view` opens the builder. Every widget is gated by the
 *   figures it draws and `render` re-authorises each one against whoever asks, so rearranging a
 *   screen cannot reach a figure the reader was not already allowed. See `routes/api.php`.
 * - **view gross profit** and **view net profit.** Both are `finance.view_profit`, because the
 *   authority that actually separates them already exists. Net profit is gross profit less
 *   operating expenses, and `FinanceMetrics::netProfit()` reaches `operatingExpenses()`, which
 *   guards on `finance.view_expenses`. A reader holding `finance.view_profit` and not
 *   `finance.view_expenses` therefore gets a gross profit and a withheld net profit already. A
 *   second profit key would duplicate that guard rather than add one, and would let the two
 *   fall out of step with the expense grant the arithmetic actually depends on.
 *
 * `docs/v3/PERMISSION_MATRIX.md` §3 carries the same list for a reader who is not in the code.
 */
final class Permissions
{
    // Dashboard
    public const DASHBOARD_VIEW = 'dashboard.view';

    /**
     * V3 §27's "view forecasts": the projected half of the analytics module.
     *
     * `dashboard.view` opens the module and every measured figure in it. A forecast is a different
     * kind of statement — a number for a date that has not happened, produced by extrapolation
     * rather than by reading a ledger — and §27 lists it as an authority of its own because an
     * owner may perfectly well want a reader to see what the business did without seeing what a
     * model says it will do. A projection repeated outside the building is read as a commitment.
     *
     * It narrows rather than widens: a reader holding `dashboard.view` and not this one now sees
     * the history and is refused the projection by name.
     *
     * Not marked sensitive. Sensitive in this catalogue means *a figure the owner may not want
     * every viewer to see* — cost, margin, profit, bank balances — and a forecast of a figure the
     * reader is already entitled to discloses no new figure. Which metric may be forecast is still
     * decided by that metric's own permission inside the engine, so this grant cannot be used to
     * reach a revenue number a reader could not already read.
     */
    public const DASHBOARD_VIEW_FORECASTS = 'dashboard.view_forecasts';

    // Sales
    public const SALES_VIEW = 'sales.view';

    public const SALES_VIEW_ORDER_DETAIL = 'sales.view_order_detail';

    public const SALES_VIEW_CUSTOMERS = 'sales.view_customers';

    /**
     * V3 §27's "view subscriptions": the recurring-revenue book, separately from sales.
     *
     * Recurring revenue is revenue, which is why these routes keep `sales.view` as well. What
     * this adds is the authority over the *book*: how much of the business is contracted rather
     * than sold, what renews next month, and what churned. That is the figure an owner is least
     * willing to have carried to a competitor or a prospective buyer, and it is not derivable
     * from the order history a salesperson is entitled to.
     *
     * It narrows rather than widens: a reader holding `sales.view` and not this one keeps the
     * sales screen and is refused the subscription figures by name.
     */
    public const SALES_VIEW_SUBSCRIPTIONS = 'sales.view_subscriptions';

    // Finance
    public const FINANCE_VIEW = 'finance.view';

    public const FINANCE_VIEW_PROFIT = 'finance.view_profit';

    public const FINANCE_VIEW_EXPENSES = 'finance.view_expenses';

    /**
     * Payroll-related expenses, separately from the rest of the expense group.
     *
     * V3 §27 lists "View payroll-related expenses" as an independent permission and §26 qualifies
     * payroll with "where authorized". Salaries are the one expense a business routinely withholds
     * from the people who may otherwise see its whole cost base, and until this grant existed
     * `finance.view_expenses` opened them along with the rent.
     *
     * It narrows rather than widens: a reader holding `finance.view_expenses` and not this one now
     * sees less than before. What counts as payroll comes from the local account mapping, because
     * Odoo has no account type for it — so on an unmapped chart this withholds nothing, which is a
     * data-quality finding rather than a protection.
     */
    public const FINANCE_VIEW_PAYROLL_EXPENSES = 'finance.view_payroll_expenses';

    public const FINANCE_VIEW_RECEIVABLES = 'finance.view_receivables';

    public const FINANCE_VIEW_PAYABLES = 'finance.view_payables';

    public const FINANCE_VIEW_BANK_BALANCES = 'finance.view_bank_balances';

    /**
     * Enter and decide on a planning assumption in the cash flow forecast.
     *
     * V3 §35 asks for *local approved* planning assumptions, which makes approval an authority of
     * its own. Reading a cash statement and putting a figure into one are different acts: the first
     * reports what the records say, the second adds money to the forecast on nobody's evidence but
     * a person's word. A reader holding `finance.view` sees the plans and the statement; it takes
     * this grant to add one, approve one, reject one or withdraw one, and the row keeps the name of
     * whoever did.
     *
     * Deliberately on no system role but the owner's, exactly as `inventory.decide_reorder` is.
     * Granting it to Accountant or Manager on the morning this ships would hand every existing
     * holder of those roles a say over the cash forecast that nobody asked for. The owner grants it
     * per person, which is §27's "deny unless authorized" read as written.
     *
     * It is not marked sensitive: the grant creates figures rather than revealing any, and what a
     * plan is worth is already withheld behind the statement's own permissions.
     */
    public const FINANCE_PLAN_CASH = 'finance.plan_cash';

    /**
     * V3 §27's "view simulations": §36's what-if engine.
     *
     * Separate from `finance.view`, and separate again from `finance.plan_cash`. A cash
     * assumption is entered, approved and kept; a simulation is asked and thrown away. What
     * makes it an authority of its own is not the arithmetic but the question: a simulation is
     * where somebody asks what happens if the price moves, if volume halves, if the cost base
     * changes. The levers are a statement of what the business is considering, and §36's own
     * answer carries a baseline column drawn from the real ledger beside every supposed one.
     *
     * It narrows rather than widens: a reader holding `finance.view` and not this one keeps the
     * finance screen and the cash flow statement and is refused the simulator by name. Every
     * figure inside a simulation is still guarded by the permission that figure has on the
     * finance screen, so this grant reveals no measured number on its own — a reader without
     * `finance.view_profit` gets a withheld profit in the baseline and in the scenario alike.
     */
    public const FINANCE_VIEW_SIMULATIONS = 'finance.view_simulations';

    /**
     * V3 §27's "view tax reports": what the business has been charged and has charged.
     *
     * Tax sits inside finance and is read by different people from the rest of it. A tax
     * position is prepared for a filing, argued over with an authority and often handled by
     * somebody engaged for that alone, so §27 lists it as an independent permission rather than
     * as part of the finance module. The figures also disclose things the rest of the finance
     * screen does not: which jurisdictions the business is registered in, which fiscal positions
     * it applies, and where the owner's own record disagrees with what Odoo posted.
     *
     * It narrows rather than widens: a reader holding `finance.view` and not this one keeps the
     * finance screen and is refused the tax screen by name. Changing a tax setting is a separate
     * and administrative act which stays behind `admin.manage_settings`; nothing under either
     * grant is written to Odoo, and neither changes an amount Odoo posted.
     *
     * Not marked sensitive: a tax line is an amount already on a document the finance reader can
     * open, not a cost, a margin or a balance.
     */
    public const FINANCE_VIEW_TAX = 'finance.view_tax';

    /**
     * The consolidation of a group's books: reading it, preparing it and approving what it rests on.
     *
     * Three grants, because they are three people. None of them opens a company. A figure of the group
     * goes to whoever holds every company in it and may already read one company's own balance sheet,
     * and this adds the right to see them added together, which nothing else in the product does.
     *
     * On no role but the owner's. {@see self::REPORTS_VIEW_COMBINED} is about management figures of
     * companies kept in one Odoo account and says nothing about these.
     */
    public const FINANCE_VIEW_CONSOLIDATION = 'finance.view_consolidation';

    public const FINANCE_PREPARE_CONSOLIDATION = 'finance.prepare_consolidation';

    public const FINANCE_APPROVE_CONSOLIDATION = 'finance.approve_consolidation';

    /**
     * Saying what kind an expense is where Odoo does not say it. It is a proposal and changes no figure.
     *
     * Given for a company, like the yes to it below: one belongs to a chart of accounts.
     */
    public const FINANCE_CLASSIFY_ACCOUNTS = 'finance.classify_accounts';

    /** The second person's yes to it. Nobody approves what they said themselves, whatever else they hold. */
    public const FINANCE_APPROVE_CLASSIFICATION = 'finance.approve_classification';

    /**
     * What the owner decided to give out one by one, for named companies: the lines of the ledger that
     * say more than a figure on a page does.
     *
     * Reading an invoice, a tax page or the value of the stock opens none of it. Each of these rests on
     * the permission for the figure itself, and none is on a role: {@see self::overJournals()}.
     */
    public const FINANCE_VIEW_TAX_JOURNALS = 'finance.view_tax_journals';

    public const FINANCE_VIEW_STOCK_JOURNALS = 'finance.view_stock_journals';

    public const FINANCE_VIEW_COST_OF_SALES = 'finance.view_cost_of_sales';

    public const FINANCE_VIEW_SENSITIVE_ACCOUNTS = 'finance.view_sensitive_accounts';

    public const FINANCE_VIEW_RECONCILIATIONS = 'finance.view_reconciliations';

    public const FINANCE_VIEW_JOURNAL_DETAILS = 'finance.view_journal_details';

    public const FINANCE_EXPORT_SENSITIVE_JOURNALS = 'finance.export_sensitive_journals';

    // Inventory
    public const INVENTORY_VIEW = 'inventory.view';

    public const INVENTORY_VIEW_VALUATION = 'inventory.view_valuation';

    public const INVENTORY_MANAGE_THRESHOLDS = 'inventory.manage_thresholds';

    /**
     * Approving, rejecting and annotating a reorder recommendation (V3 §34).
     *
     * Separate from managing thresholds, which is the authority to say *when to warn me*. This is
     * the authority to say *buy this* — a purchasing judgement with the owner's money behind it, and
     * §27's rule is to deny unless authorised rather than to read one permission as implying
     * another. Nothing under it writes to Odoo or raises an order anywhere; it records what a named
     * person decided, which is what §34 means by an explicit local status.
     *
     * Deliberately on no system role but the owner's. Granting it to Manager or Inventory viewer
     * along with the thresholds they already manage would hand every existing holder of those roles
     * a new authority over spending that nobody asked for, on the morning this ships. The owner
     * grants it, per person, which is §27's "deny unless authorized" read as written.
     */
    public const INVENTORY_DECIDE_REORDER = 'inventory.decide_reorder';

    // Products and brands (brands are a local-only concept)
    public const PRODUCTS_VIEW = 'products.view';

    public const PRODUCTS_VIEW_COST = 'products.view_cost';

    public const PRODUCTS_MANAGE_BRANDS = 'products.manage_brands';

    // Purchases
    public const PURCHASES_VIEW = 'purchases.view';

    public const PURCHASES_VIEW_SUPPLIER_PRICING = 'purchases.view_supplier_pricing';

    // Reports
    public const REPORTS_VIEW = 'reports.view';

    public const REPORTS_EXPORT = 'reports.export';

    public const REPORTS_VIEW_COMBINED = 'reports.view_combined';

    // Targets
    public const TARGETS_VIEW = 'targets.view';

    public const TARGETS_MANAGE = 'targets.manage';

    // Notifications
    public const NOTIFICATIONS_MANAGE_RULES = 'notifications.manage_rules';

    // Administration
    public const ADMIN_VIEW = 'admin.view';

    public const ADMIN_MANAGE_USERS = 'admin.manage_users';

    public const ADMIN_MANAGE_ROLES = 'admin.manage_roles';

    public const ADMIN_MANAGE_COMPANIES = 'admin.manage_companies';

    public const ADMIN_MANAGE_ODOO = 'admin.manage_odoo';

    public const ADMIN_RUN_SYNC = 'admin.run_sync';

    public const ADMIN_VIEW_SYNC_HEALTH = 'admin.view_sync_health';

    public const ADMIN_VIEW_AUDIT_LOG = 'admin.view_audit_log';

    public const ADMIN_MANAGE_SETTINGS = 'admin.manage_settings';

    /**
     * Read the platform's own faults, in the error explorer.
     *
     * Separate from `admin.view_sync_health`, which is about the Odoo mirror, because a fault in
     * the platform and a stale dataset are different questions asked by different people. Sensitive
     * on purpose: a fault's title is a scrubbed message, but the ROUTE and the person who hit it
     * say which screen somebody was on and who was looking at it.
     */
    public const ADMIN_VIEW_ERRORS = 'admin.view_errors';

    /**
     * Triage a fault: acknowledge it, resolve it, set it aside.
     *
     * Its own key rather than folded into reading, because moving a fault to `ignored` is how a
     * live problem stops appearing on the screen that is meant to show live problems — and that is
     * not something every reader of the explorer should be able to do.
     */
    public const ADMIN_TRIAGE_ERRORS = 'admin.triage_errors';

    /**
     * Connect this platform to an outside service, and decide what may be sent to it.
     *
     * The highest-consequence key in the administrative group and marked sensitive accordingly:
     * whoever holds it can turn on an outbound flow of this platform's error reports, and widen
     * what those reports may carry. Deliberately NOT `admin.manage_settings` — a person who may set
     * a default currency is not thereby a person who may decide that customer data leaves the
     * building.
     */
    public const ADMIN_MANAGE_INTEGRATIONS = 'admin.manage_integrations';

    /**
     * Letting a colleague back in who lost their telephone and their codes.
     *
     * Apart from `admin.manage_users`, and in no role as shipped: whoever holds it can end somebody
     * else's sessions and hand over the link their next second factor is set up with.
     */
    public const ADMIN_RECOVER_ACCOUNTS = 'admin.recover_accounts';

    /**
     * Opening the way to one Odoo inside a private network, for one account.
     *
     * Apart from `admin.manage_odoo`, which it needs, and in no role as shipped: whoever asks for such an
     * address is not by that the one who opens it. Closing it takes no more than managing Odoo.
     */
    public const ADMIN_APPROVE_PRIVATE_ODOO = 'admin.approve_private_odoo';

    /**
     * Deciding what becomes of a file the malware scan found something in.
     *
     * In no role as shipped. It opens no such file, and it says nothing about any other: whoever holds
     * it can keep one shut or destroy it, and destroying is for good.
     */
    public const ADMIN_DECIDE_FILES = 'admin.decide_files';

    /** Ask the AI questions. Separate from configuring it, which is an owner's decision. */
    public const AI_USE = 'ai.use';

    /**
     * V3 §27's "use AI attachments": putting a file in front of the model.
     *
     * `ai.use` says a reader may ask a question about the business. This says they may hand the
     * assistant a document — a workbook, a PDF, a bank statement a colleague emailed — and have
     * its contents read. That is a different act in the one way §27 cares about: it is the route
     * by which a document the platform never mirrored from Odoo is read by a model, and
     * §27 names "uploaded attachments" in its own list of channels through which a figure must
     * not escape. An owner who is content for a manager to ask about last month's sales is not
     * thereby content for them to upload a spreadsheet of salaries.
     *
     * It gates the whole group — attaching, downloading and detaching — rather than the upload
     * alone. §27 requires that "permissions revoked after report creation also prevent
     * subsequent unauthorized report access", and a file already attached is exactly that case:
     * revoking the grant has to close the download too, or the revocation is cosmetic.
     *
     * It narrows rather than widens: a reader holding `ai.use` and not this one keeps the
     * assistant and is refused attachments by name.
     */
    public const AI_USE_ATTACHMENTS = 'ai.use_attachments';

    /**
     * V3 §27's "use AI voice": asking out loud.
     *
     * Transcription sends the reader's recorded voice to a provider, which `ai.use` on its own
     * does not: a typed question leaves as the words the reader chose, and a recording leaves as
     * a recording, carrying whatever else was audible in the room. It is also the one AI route
     * that spends money without producing an answer — a transcript comes back and the reader
     * still has to press Ask — so an owner metering the assistant has a reason to grant the two
     * separately.
     *
     * It narrows rather than widens: a reader holding `ai.use` and not this one keeps the
     * assistant and is refused the microphone by name. The transcript route returns words and
     * never asks the question, so this grant reaches no business figure of its own.
     */
    public const AI_USE_VOICE = 'ai.use_voice';

    /**
     * Configure the AI Core: the gateway, which providers exist, what each is approved to
     * receive, and what may be spent. Sensitive — approving a provider decides what leaves the
     * building.
     */
    public const AI_MANAGE = 'ai.manage';

    // Legal, tax and compliance — V4 §3's one unified centre
    //
    // Eleven keys for thirty-five owner sections, which is deliberate. §3 asks for ONE main
    // navigation destination with internal modules, so a key per module would be thirty-five
    // grants nobody could administer, and §29 asks for least privilege, so one `legal.*`
    // master key would hand a reader the beneficial owners, the bank accounts and the authority
    // to activate a tax rule in a single click. These eleven are cut along the lines §29 and
    // §5 name as boundaries: who may *see* the centre, who may see the two classes of figure
    // inside it the owner may not want every reader to see, who may *change* each kind of
    // record, and who may *approve* — approval being the act §7, §28 and §35 all put beyond the
    // reach of the AI and beyond an ordinary edit.
    //
    // None is granted to any system role. Every one of them opens something that did not exist
    // before V4, so leaving them out of `Roles::catalogue()` removes nothing from anybody —
    // the contrast is `finance.plan_cash` and `inventory.decide_reorder`, left out for the same
    // reason, against the six §27 keys that were carved out of grants people already held and
    // so had to be handed back. The owner holds all eleven through `is_owner` and grants them
    // per person.
    //
    // The existing tax permissions are untouched. §3 makes the centre the canonical destination
    // for tax-compliance workflows, and the tax *reports* stay behind `finance.view_tax` where
    // §27 put them: consolidating navigation must not re-gate a screen a reader already holds,
    // which would be a silent revocation dressed as a reorganisation.

    /**
     * Open the Legal & Compliance Center: the Control Tower, the obligations, the calendar and
     * the jurisdictions that apply to the companies the reader can already see.
     *
     * Not marked sensitive on its own. What it opens is the fact that an obligation exists and
     * what state it is in, which is the compliance equivalent of `sales.view` — useful to
     * anybody doing the work and not, by itself, a figure the owner would withhold. The two
     * classes of figure that ARE withheld have their own keys below.
     *
     * It is not an authorization over companies. §29: "Jurisdiction filter is not an
     * authorization grant." A reader holding this key sees the legal records of the legal
     * entities their existing company access reaches, and of no others.
     */
    public const LEGAL_VIEW = 'legal.view';

    /**
     * §5's "Protect beneficial owner, bank and advisor data with field-level access and
     * masking": the people and accounts behind a legal entity.
     *
     * Shareholders and their dated percentages, ultimate beneficial owners, bank and accounting
     * sources, and the advisors assigned to an entity. This is the most disclosive content in
     * the whole centre and the least needed for the day-to-day work of meeting a deadline, so
     * it is carved out rather than bundled: a reader may perfectly well be the person who files
     * the returns and have no business knowing who owns the company.
     *
     * It narrows rather than widens: a reader holding `legal.view` and not this one sees the
     * entity, its jurisdictions and its obligations, and sees the ownership and banking fields
     * masked by name rather than absent without explanation.
     */
    public const LEGAL_VIEW_SENSITIVE_PARTIES = 'legal.view_sensitive_parties';

    /**
     * Papers a lawyer's privilege protects. A reader without this is not told that one exists: a
     * row saying "withheld" would already say that advice was taken, when and about whom.
     */
    public const LEGAL_VIEW_PRIVILEGED = 'legal.view_privileged';

    /**
     * §4's estimated tax liability, potential penalty exposure and legal cost forecast.
     *
     * Three figures that are money and are not posted anywhere: a modelled statutory liability,
     * an exposure that would arise if a breach were enforced, and a forecast of what compliance
     * will cost. §4 requires them kept apart from confirmed amounts, and they are kept behind
     * their own key for the reason `finance.view_profit` is: a number describing what the
     * business might owe is read outside the building as a number describing what it does owe.
     *
     * It narrows rather than widens: a reader holding `legal.view` and not this one sees every
     * obligation, its deadline and its status, and sees the money columns withheld by name.
     * Sensitive.
     */
    public const LEGAL_VIEW_FINANCIAL_EXPOSURE = 'legal.view_financial_exposure';

    /**
     * §5's onboarding: create and edit legal entities, their dated facts, their establishments
     * and their registrations, and link or unlink an ERP company.
     *
     * Linking is the consequential half. A link says "this Odoo company and this legal person
     * are the same thing", and every figure the centre reads as evidence follows it, so §5 asks
     * for "explicit verified linking/unlinking with audit history" rather than a dropdown.
     *
     * Not marked sensitive: the grant creates and corrects records rather than revealing a
     * figure, and the fields within it that ARE disclosive are gated by
     * `legal.view_sensitive_parties` on the way out, whoever wrote them.
     */
    public const LEGAL_MANAGE_ENTITIES = 'legal.manage_entities';

    /**
     * §6's Dynamic Global Country Builder: jurisdictions, their hierarchy, authorities, entity
     * forms, tax types and the draft rule packs that hang off them.
     *
     * Public legal knowledge rather than company facts — §29: "Public legal knowledge may be
     * shared without company facts" — so this grant reaches no company's data at all. It is
     * separate from `legal.approve_rules` below because drafting a rule and putting it into
     * force are different acts by different people: §6 requires that a draft rule cannot
     * activate, and two keys is how that stays true when one person holds both.
     */
    public const LEGAL_MANAGE_JURISDICTIONS = 'legal.manage_jurisdictions';

    /**
     * §6 and §7's activation: put a reviewed rule version into force, supersede it, or roll it
     * back.
     *
     * The narrowest and most consequential key in the group. An active rule version is what
     * every statutory calculation in the centre is computed from, so activating one decides
     * what the platform tells the owner they owe. §7 forbids the AI from doing this at all —
     * "AI may propose rules ... but may not directly activate rules" — and this key is where
     * that line is drawn in the permission system rather than only in the agent's prompt.
     *
     * Sensitive. Holding it is holding the authority over every legal figure downstream.
     */
    public const LEGAL_APPROVE_RULES = 'legal.approve_rules';

    /**
     * §9's lifecycle: create, assign, progress and close an obligation and its tasks, and
     * record the evidence that closes one.
     *
     * Not marked sensitive: this is the work of compliance rather than a figure withheld from
     * it, and §9's rule that "Compliant requires evidence and applicable approved rule
     * coverage" is enforced in the engine, not by withholding the key — a reader who may close
     * an obligation still cannot mark one compliant without the evidence.
     */
    public const LEGAL_MANAGE_OBLIGATIONS = 'legal.manage_obligations';

    /**
     * §13, §23, §28 and §35's approval of an act with an effect outside this platform: a
     * filing, a payment instruction, a government correspondence, an external submission.
     *
     * §35: "No automatic legal/financial external actions." Every such act is approval-bound
     * and every approval is bound to the exact payload it was taken on, so this key is what
     * stands between a draft and an effect in the world. It is deliberately separate from
     * `legal.approve_rules`: one decides what the law is taken to say, the other decides to act
     * on it, and an owner may well want those in different hands.
     *
     * Sensitive.
     */
    public const LEGAL_APPROVE_ACTIONS = 'legal.approve_actions';

    /**
     * The three steps of a financial close, a permission each: the work on a period, the review of
     * what somebody else prepared, and the final word on it, which also opens a signed period again
     * and accepts that something is missing.
     *
     * Holding all three still makes one person: whoever prepared a period neither reviews nor
     * approves it, the owner included. That is asked of the person and the period, in
     * `Legal\Closing\ClosingDuties`, and no permission lifts it.
     *
     * The last is attached to no role, so nobody but an owner signs a close until an owner says who.
     * It is not `legal.approve_actions`: that one lets something leave this platform, and a person
     * who may close the books is not, for that reason, a person who may file them.
     *
     * The two that decide are sensitive.
     */
    public const LEGAL_PREPARE_CLOSING = 'legal.prepare_closing';

    public const LEGAL_REVIEW_CLOSING = 'legal.review_closing';

    public const LEGAL_APPROVE_CLOSING = 'legal.approve_closing';

    /**
     * §22's document centre: upload, classify, version and retire legal documents, contracts,
     * licences and the immutable evidence attached to an obligation.
     *
     * Not marked sensitive: a document's *content* carries whatever classification it carries
     * and is gated where it is read, including by `legal.view_sensitive_parties` for an
     * extracted shareholding and by the existing document permissions for a file the AI may
     * open. This key is the authority to curate the shelf, not a key to everything on it.
     */
    public const LEGAL_MANAGE_DOCUMENTS = 'legal.manage_documents';

    /**
     * §28's advisor portal and virtual data room: invite an accountant or a lawyer, grant them
     * a scoped and expiring view, and revoke it.
     *
     * The only key in the group that can disclose this business's records to somebody outside
     * it. §29 asks for "expiring grants and strong revocation", and the grant to issue one is
     * held apart from every other administrative authority for that reason.
     *
     * Sensitive.
     */
    public const LEGAL_MANAGE_ADVISORS = 'legal.manage_advisors';

    /**
     * §3 and §28's legal settings: the guardrail mode, the AI legal officer's autonomy level,
     * retention and legal holds, and which sources the centre is allowed to read.
     *
     * Not marked sensitive, matching `admin.manage_settings`: it reveals no figure. It does
     * decide how the centre behaves, including whether a guardrail advises or enforces, so it
     * belongs with the administrative keys rather than the reading ones.
     */
    public const LEGAL_MANAGE_SETTINGS = 'legal.manage_settings';

    /**
     * Who was hurt by a product, who reported it and what happened to them.
     *
     * Its own key because no other one means it. An owner's shareholding and a patient's symptoms
     * are both personal and there is no reason the person cleared for one is cleared for the other.
     * Without it a reader still sees that a report exists, about which product and market, on what
     * date and how serious: everything that decides whether a recall is needed, and nobody's name.
     *
     * Sensitive.
     */
    public const LEGAL_VIEW_ADVERSE_EVENTS = 'legal.view_adverse_events';

    /*
     * Tax, apart from the rest of finance and of the legal centre: who may see that a company is
     * registered, who may see what its tax comes to, who prepares and who answers for it.
     *
     * Where a page belongs to finance or to the legal centre, that module's own permission is still
     * asked for, and one of these besides. `finance.view_tax` opens the tax part of finance and
     * `legal.view_financial_exposure` whatever is estimated; an amount of tax needs
     * {@see self::TAX_VIEW_EXPOSURE} on top of the one it falls under.
     *
     * Every one of them can be given for a single company: {@see self::givenByCompany()}.
     */
    public const TAX_VIEW_REGISTRATIONS = 'tax.view_registrations';

    public const TAX_VIEW_EXPOSURE = 'tax.view_exposure';

    public const TAX_MANAGE_SETTINGS = 'tax.manage_settings';

    public const TAX_MANAGE_REGISTRATIONS = 'tax.manage_registrations';

    public const TAX_PREPARE_CALCULATIONS = 'tax.prepare_calculations';

    /** Nobody reviews what they prepared themselves, whatever else they hold. */
    public const TAX_REVIEW_CALCULATIONS = 'tax.review_calculations';

    public const TAX_PREPARE_RETURNS = 'tax.prepare_returns';

    /** Nobody approves a return they prepared themselves, whatever else they hold. */
    public const TAX_APPROVE_RETURNS = 'tax.approve_returns';

    public const TAX_EXPORT = 'tax.export';

    /** Attached to no role. A change that waits for it waits for the owner until the owner gives it. */
    public const TAX_APPROVE_SETTINGS = 'tax.approve_settings';

    /*
     * The books a company keeps here by hand. Writing them and reading what they come to are different
     * rights: whoever types entries sees the ones they typed, and no balance, no month and no statement.
     *
     * Asked at the legal entity whose books they are, and given for a single one of them:
     * {@see self::givenByEntity()}. No company on Odoo stands behind these books, so giving one for a
     * company would open nothing.
     */
    public const BOOKS_PREPARE = 'books.prepare';

    public const BOOKS_RECORD = 'books.record';

    /** Nobody reviews what they prepared themselves, whatever else they hold. */
    public const BOOKS_REVIEW = 'books.review';

    /** Nobody approves what they prepared themselves, whatever else they hold. */
    public const BOOKS_APPROVE = 'books.approve';

    public const BOOKS_VIEW_STATEMENTS = 'books.view_statements';

    public const BOOKS_VIEW_SENSITIVE = 'books.view_sensitive';

    public const BOOKS_EXPORT = 'books.export';

    /*
     * The Strategic Intelligence Center. All of them rest on the first, none is on a role, and an
     * adviser from outside reaches no page of it.
     */
    public const STRATEGY_VIEW = 'strategy.view';

    public const STRATEGY_MANAGE_PROFILE = 'strategy.manage_profile';

    public const STRATEGY_MANAGE_ASSETS = 'strategy.manage_assets';

    public const STRATEGY_MANAGE_WATCHLISTS = 'strategy.manage_watchlists';

    public const STRATEGY_VIEW_SOURCES = 'strategy.view_sources';

    public const STRATEGY_VIEW_FINANCE = 'strategy.view_finance';

    public const STRATEGY_USE_AI = 'strategy.use_ai';

    public const STRATEGY_EVALUATE_SOURCES = 'strategy.evaluate_sources';

    public const STRATEGY_PREPARE = 'strategy.prepare';

    public const STRATEGY_APPROVE = 'strategy.approve';

    public const STRATEGY_EXPORT = 'strategy.export';

    public const STRATEGY_VIEW_PORTFOLIO = 'strategy.view_portfolio';

    public const STRATEGY_MANAGE_RESEARCH = 'strategy.manage_research';

    public const STRATEGY_ADMINISTER = 'strategy.administer';

    public const WORKFORCE_VIEW = 'workforce.view';

    public const WORKFORCE_VIEW_GROUP = 'workforce.view_group';

    public const WORKFORCE_USE_AI = 'workforce.use_ai';

    public const WORKFORCE_ASSIGN = 'workforce.assign';

    public const WORKFORCE_PLAN = 'workforce.plan';

    public const WORKFORCE_REVIEW = 'workforce.review';

    public const WORKFORCE_STAFF = 'workforce.staff';

    public const WORKFORCE_APPOINT = 'workforce.appoint';

    public const WORKFORCE_TRAIN = 'workforce.train';

    public const WORKFORCE_KNOWLEDGE = 'workforce.knowledge';

    public const WORKFORCE_VIEW_COSTS = 'workforce.view_costs';

    public const WORKFORCE_MANAGE_BUDGETS = 'workforce.manage_budgets';

    public const WORKFORCE_SCHEDULE = 'workforce.schedule';

    public const WORKFORCE_DESIGN_OFFICE = 'workforce.design_office';

    public const WORKFORCE_VIEW_AUDIT = 'workforce.view_audit';

    public const WORKFORCE_STOP = 'workforce.stop';

    public const WORKFORCE_GOVERN = 'workforce.govern';

    public const WORKFORCE_ADMINISTER = 'workforce.administer';

    public const ENTERPRISE_VIEW = 'enterprise.view';

    public const ENTERPRISE_VIEW_MARKETING = 'enterprise.view_marketing';

    public const ENTERPRISE_VIEW_COMMERCE = 'enterprise.view_commerce';

    public const ENTERPRISE_VIEW_CUSTOMERS = 'enterprise.view_customers';

    public const ENTERPRISE_VIEW_TREASURY = 'enterprise.view_treasury';

    public const ENTERPRISE_VIEW_BANK_DETAILS = 'enterprise.view_bank_details';

    public const ENTERPRISE_VIEW_SUPPLY = 'enterprise.view_supply';

    public const ENTERPRISE_VIEW_TECHNOLOGY = 'enterprise.view_technology';

    public const ENTERPRISE_VIEW_OPERATIONS = 'enterprise.view_operations';

    public const ENTERPRISE_VIEW_TRUST = 'enterprise.view_trust';

    public const ENTERPRISE_SIMULATE = 'enterprise.simulate';

    public const ENTERPRISE_CONNECT = 'enterprise.connect';

    public const ENTERPRISE_ASSIGN_SOURCES = 'enterprise.assign_sources';

    public const ENTERPRISE_BUILD_CONNECTORS = 'enterprise.build_connectors';

    public const ENTERPRISE_APPROVE_CONNECTORS = 'enterprise.approve_connectors';

    public const ENTERPRISE_REPROCESS = 'enterprise.reprocess';

    public const ENTERPRISE_MATCH = 'enterprise.match';

    public const ENTERPRISE_RECONCILE = 'enterprise.reconcile';

    public const ENTERPRISE_SET_AUTHORITY = 'enterprise.set_authority';

    public const ENTERPRISE_IMPROVE = 'enterprise.improve';

    public const ENTERPRISE_VERIFY_VALUE = 'enterprise.verify_value';

    public const ENTERPRISE_PLAN_BUDGETS = 'enterprise.plan_budgets';

    public const ENTERPRISE_KEEP_TERMS = 'enterprise.keep_terms';

    public const ENTERPRISE_KEEP_PROCEDURES = 'enterprise.keep_procedures';

    public const ENTERPRISE_KEEP_CONTINUITY = 'enterprise.keep_continuity';

    public const ENTERPRISE_ADMINISTER = 'enterprise.administer';

    /**
     * key => [group, name, name_ar, sensitive, description, description_ar]
     *
     * Both descriptions are here rather than only in the `permissions` table, because §28 asks
     * for "understandable permission descriptions" on a screen that is read in Arabic by
     * default, and a column seeded in English is not that.
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: bool, 4: string, 5: string}>
     */
    /**
     * The keys that refine another key rather than standing on their own.
     *
     * §27 asks for finely separated permissions, and six of the examples it names were carved
     * out of a coarser key that already existed: AI attachments and AI voice out of `ai.use`,
     * the subscription book out of `sales.view`, forecasts out of `dashboard.view`, what-if and
     * the tax reports out of `finance.view`. Each is a refinement **inside** its parent's area,
     * not a separate authority — "may see the subscription book" has no meaning for a reader
     * who may not see sales at all.
     *
     * So holding one requires holding its parent, and `hasPermission()` enforces that in one
     * place rather than at each gate. Without it, a per-person override granting only the
     * narrow key would open the AI tool and the report definition — which run in process and
     * consult the key directly — while the route, which stacks both middlewares, refused. An
     * adversarial review of the §27 work found exactly those two escapes, and this is the line
     * that closes the class rather than the two instances.
     *
     * @return array<string, string> narrowed key => the key it refines
     */
    public static function refinements(): array
    {
        return [
            self::AI_USE_ATTACHMENTS => self::AI_USE,
            self::AI_USE_VOICE => self::AI_USE,
            self::SALES_VIEW_SUBSCRIPTIONS => self::SALES_VIEW,
            self::DASHBOARD_VIEW_FORECASTS => self::DASHBOARD_VIEW,
            self::FINANCE_VIEW_SIMULATIONS => self::FINANCE_VIEW,
            self::FINANCE_VIEW_TAX => self::FINANCE_VIEW,
            self::FINANCE_VIEW_CONSOLIDATION => self::FINANCE_VIEW,
            self::FINANCE_PREPARE_CONSOLIDATION => self::FINANCE_VIEW_CONSOLIDATION,
            self::FINANCE_APPROVE_CONSOLIDATION => self::FINANCE_VIEW_CONSOLIDATION,
            self::FINANCE_CLASSIFY_ACCOUNTS => self::FINANCE_VIEW_EXPENSES,
            self::FINANCE_APPROVE_CLASSIFICATION => self::FINANCE_VIEW_EXPENSES,
            self::FINANCE_VIEW_TAX_JOURNALS => self::FINANCE_VIEW_TAX,
            self::FINANCE_VIEW_STOCK_JOURNALS => self::INVENTORY_VIEW_VALUATION,
            self::FINANCE_VIEW_COST_OF_SALES => self::FINANCE_VIEW_EXPENSES,
            self::FINANCE_VIEW_SENSITIVE_ACCOUNTS => self::FINANCE_VIEW,
            self::FINANCE_VIEW_RECONCILIATIONS => self::FINANCE_VIEW,
            self::FINANCE_VIEW_JOURNAL_DETAILS => self::FINANCE_VIEW,
            self::FINANCE_EXPORT_SENSITIVE_JOURNALS => self::REPORTS_EXPORT,
            // V4 §4 and §5: the two classes of content inside the Legal Center that the owner
            // may not want every reader of it to see. Each is a refinement INSIDE the centre,
            // not a separate authority — "may see the beneficial owners" has no meaning for a
            // reader who may not open the centre at all — so holding one requires holding
            // `legal.view`, enforced here rather than at each of the centre's many routes.
            self::LEGAL_VIEW_SENSITIVE_PARTIES => self::LEGAL_VIEW,
            self::LEGAL_VIEW_FINANCIAL_EXPOSURE => self::LEGAL_VIEW,
            self::LEGAL_VIEW_ADVERSE_EVENTS => self::LEGAL_VIEW,
            self::LEGAL_VIEW_PRIVILEGED => self::LEGAL_VIEW,
            self::ADMIN_APPROVE_PRIVATE_ODOO => self::ADMIN_MANAGE_ODOO,
            self::STRATEGY_MANAGE_PROFILE => self::STRATEGY_VIEW,
            self::STRATEGY_MANAGE_ASSETS => self::STRATEGY_VIEW,
            self::STRATEGY_MANAGE_WATCHLISTS => self::STRATEGY_VIEW,
            self::STRATEGY_VIEW_SOURCES => self::STRATEGY_VIEW,
            self::STRATEGY_VIEW_FINANCE => self::STRATEGY_VIEW,
            self::STRATEGY_USE_AI => self::STRATEGY_VIEW,
            self::STRATEGY_EVALUATE_SOURCES => self::STRATEGY_VIEW,
            self::STRATEGY_PREPARE => self::STRATEGY_VIEW,
            self::STRATEGY_APPROVE => self::STRATEGY_VIEW,
            self::STRATEGY_EXPORT => self::STRATEGY_VIEW,
            self::STRATEGY_VIEW_PORTFOLIO => self::STRATEGY_VIEW,
            self::STRATEGY_MANAGE_RESEARCH => self::STRATEGY_VIEW,
            self::STRATEGY_ADMINISTER => self::STRATEGY_VIEW,
            self::WORKFORCE_VIEW_GROUP => self::WORKFORCE_VIEW,
            self::WORKFORCE_USE_AI => self::WORKFORCE_VIEW,
            self::WORKFORCE_ASSIGN => self::WORKFORCE_VIEW,
            self::WORKFORCE_PLAN => self::WORKFORCE_VIEW,
            self::WORKFORCE_REVIEW => self::WORKFORCE_VIEW,
            self::WORKFORCE_STAFF => self::WORKFORCE_VIEW,
            self::WORKFORCE_APPOINT => self::WORKFORCE_VIEW,
            self::WORKFORCE_TRAIN => self::WORKFORCE_VIEW,
            self::WORKFORCE_KNOWLEDGE => self::WORKFORCE_VIEW,
            self::WORKFORCE_VIEW_COSTS => self::WORKFORCE_VIEW,
            self::WORKFORCE_MANAGE_BUDGETS => self::WORKFORCE_VIEW,
            self::WORKFORCE_SCHEDULE => self::WORKFORCE_VIEW,
            self::WORKFORCE_DESIGN_OFFICE => self::WORKFORCE_VIEW,
            self::WORKFORCE_VIEW_AUDIT => self::WORKFORCE_VIEW,
            self::WORKFORCE_STOP => self::WORKFORCE_VIEW,
            self::WORKFORCE_GOVERN => self::WORKFORCE_VIEW,
            self::WORKFORCE_ADMINISTER => self::WORKFORCE_VIEW,
            self::ENTERPRISE_VIEW_MARKETING => self::ENTERPRISE_VIEW,
            self::ENTERPRISE_VIEW_COMMERCE => self::ENTERPRISE_VIEW,
            self::ENTERPRISE_VIEW_CUSTOMERS => self::ENTERPRISE_VIEW_COMMERCE,
            self::ENTERPRISE_VIEW_TREASURY => self::ENTERPRISE_VIEW,
            self::ENTERPRISE_VIEW_BANK_DETAILS => self::ENTERPRISE_VIEW_TREASURY,
            self::ENTERPRISE_VIEW_SUPPLY => self::ENTERPRISE_VIEW,
            self::ENTERPRISE_VIEW_TECHNOLOGY => self::ENTERPRISE_VIEW,
            self::ENTERPRISE_VIEW_OPERATIONS => self::ENTERPRISE_VIEW,
            self::ENTERPRISE_VIEW_TRUST => self::ENTERPRISE_VIEW,
            self::ENTERPRISE_SIMULATE => self::ENTERPRISE_VIEW,
            self::ENTERPRISE_CONNECT => self::ENTERPRISE_VIEW,
            self::ENTERPRISE_ASSIGN_SOURCES => self::ENTERPRISE_VIEW,
            self::ENTERPRISE_BUILD_CONNECTORS => self::ENTERPRISE_VIEW,
            self::ENTERPRISE_APPROVE_CONNECTORS => self::ENTERPRISE_VIEW,
            self::ENTERPRISE_REPROCESS => self::ENTERPRISE_VIEW,
            self::ENTERPRISE_MATCH => self::ENTERPRISE_VIEW,
            self::ENTERPRISE_RECONCILE => self::ENTERPRISE_VIEW,
            self::ENTERPRISE_SET_AUTHORITY => self::ENTERPRISE_VIEW,
            self::ENTERPRISE_IMPROVE => self::ENTERPRISE_VIEW,
            self::ENTERPRISE_VERIFY_VALUE => self::ENTERPRISE_VIEW,
            self::ENTERPRISE_PLAN_BUDGETS => self::ENTERPRISE_VIEW,
            self::ENTERPRISE_KEEP_TERMS => self::ENTERPRISE_VIEW,
            self::ENTERPRISE_KEEP_PROCEDURES => self::ENTERPRISE_VIEW,
            self::ENTERPRISE_KEEP_CONTINUITY => self::ENTERPRISE_VIEW,
            self::ENTERPRISE_ADMINISTER => self::ENTERPRISE_VIEW,
        ];
    }

    /** The key this one refines, or null when it stands on its own. */
    public static function refines(string $key): ?string
    {
        return self::parentsOf($key)[0] ?? null;
    }

    /**
     * The keys of which one at least has to be open for this one to open anything.
     *
     * Most refine one other. A tax permission can be reached from finance or from the legal centre,
     * so either of the two is enough for it.
     *
     * @return list<string> empty for a permission that stands on its own
     */
    public static function parentsOf(string $key): array
    {
        return match ($key) {
            self::TAX_VIEW_REGISTRATIONS => [self::FINANCE_VIEW_TAX, self::LEGAL_VIEW],
            self::TAX_VIEW_EXPOSURE => [self::FINANCE_VIEW_TAX, self::LEGAL_VIEW_FINANCIAL_EXPOSURE],
            self::TAX_MANAGE_SETTINGS, self::TAX_MANAGE_REGISTRATIONS, self::TAX_APPROVE_SETTINGS => [self::TAX_VIEW_REGISTRATIONS],
            self::TAX_PREPARE_CALCULATIONS, self::TAX_REVIEW_CALCULATIONS,
            self::TAX_PREPARE_RETURNS, self::TAX_APPROVE_RETURNS,
            // Every page of a close is one of the legal centre's.
            self::LEGAL_PREPARE_CLOSING, self::LEGAL_REVIEW_CLOSING, self::LEGAL_APPROVE_CLOSING,
            // And so is every page of the books kept here. Money elsewhere in the business is not needed for them.
            self::BOOKS_PREPARE, self::BOOKS_RECORD, self::BOOKS_REVIEW, self::BOOKS_APPROVE,
            self::BOOKS_VIEW_STATEMENTS, self::BOOKS_VIEW_SENSITIVE, self::BOOKS_EXPORT => [self::LEGAL_VIEW],
            self::TAX_EXPORT => [self::REPORTS_EXPORT],
            default => array_values(array_intersect_key(self::refinements(), [$key => true])),
        };
    }

    /**
     * Every permission a reader needs for a figure that is declared behind this one.
     *
     * The permission on a report, a metric or a check names the part of the business it belongs to.
     * For tax that is not enough: `finance.view_tax` opens the tax part of finance, and an amount in
     * it needs the permission to see amounts of tax as well. Asked through
     * `User::mayReadFiguresOf()`, so that a figure added later is behind both from the start.
     *
     * @param  bool  $inAFile  whether it is to leave in a file, which for anything about tax is a
     *                         permission of its own
     * @return non-empty-list<string>
     */
    public static function figuresNeed(string $permission, bool $inAFile = false): array
    {
        $needs = match (true) {
            $permission === self::FINANCE_VIEW_TAX => [$permission, self::TAX_VIEW_EXPOSURE],
            // Whoever may see one part of the center may see nothing of it before the center itself is open to them.
            str_starts_with($permission, 'enterprise.') => array_values(array_unique([$permission, self::ENTERPRISE_VIEW])),
            default => [$permission],
        };

        return $inAFile && array_filter($needs, self::isAboutTax(...)) !== []
            ? array_values(array_unique([...$needs, self::TAX_EXPORT]))
            : $needs;
    }

    /**
     * Every permission it takes to have a file of figures, by the permissions they are declared behind:
     * the one to export at all, and what each figure needs in a file.
     *
     * Asked where a file is made, where it is handed over and where one is offered, so that the three
     * cannot come to differ.
     *
     * @param  list<string>  $permissions
     * @return non-empty-list<string>
     */
    public static function filesNeed(array $permissions): array
    {
        return array_values(array_unique([
            self::REPORTS_EXPORT,
            ...array_merge(...array_map(static fn (string $one): array => self::figuresNeed($one, inAFile: true), $permissions)),
        ]));
    }

    /** Whether a permission is one of those on tax. */
    public static function isAboutTax(string $key): bool
    {
        return (self::catalogue()[$key][0] ?? null) === 'tax';
    }

    /**
     * Whether a key opens something beside these others: it stands on its own, or one it refines is
     * open as well.
     *
     * @param  array<string, mixed>  $held  by key
     */
    public static function opensWith(string $key, array $held): bool
    {
        $parents = self::parentsOf($key);

        foreach ($parents as $parent) {
            if (array_key_exists($parent, $held) && self::opensWith($parent, $held)) {
                return true;
            }
        }

        return $parents === [];
    }

    /**
     * The permissions that can be given to one person for named companies, beside what a role gives
     * for every company its holder reaches.
     *
     * A closed list. Each of these is asked where the company is known, and one given for a single
     * company opens nothing at another. Any other permission is asked without naming a company, so
     * giving it for one would open it for all of them.
     *
     * @return list<string>
     */
    public static function givenByCompany(): array
    {
        return [
            self::LEGAL_PREPARE_CLOSING,
            self::LEGAL_REVIEW_CLOSING,
            self::LEGAL_APPROVE_CLOSING,
            self::TAX_VIEW_REGISTRATIONS,
            self::TAX_VIEW_EXPOSURE,
            self::TAX_MANAGE_SETTINGS,
            self::TAX_MANAGE_REGISTRATIONS,
            self::TAX_PREPARE_CALCULATIONS,
            self::TAX_REVIEW_CALCULATIONS,
            self::TAX_PREPARE_RETURNS,
            self::TAX_APPROVE_RETURNS,
            self::TAX_EXPORT,
            self::TAX_APPROVE_SETTINGS,
            self::FINANCE_CLASSIFY_ACCOUNTS,
            self::FINANCE_APPROVE_CLASSIFICATION,
            ...self::overJournals(),
        ];
    }

    /**
     * The ones over the lines of the ledger that are given one by one.
     *
     * @return list<string>
     */
    public static function overJournals(): array
    {
        return [
            self::FINANCE_VIEW_TAX_JOURNALS,
            self::FINANCE_VIEW_STOCK_JOURNALS,
            self::FINANCE_VIEW_COST_OF_SALES,
            self::FINANCE_VIEW_SENSITIVE_ACCOUNTS,
            self::FINANCE_VIEW_RECONCILIATIONS,
            self::FINANCE_VIEW_JOURNAL_DETAILS,
            self::FINANCE_EXPORT_SENSITIVE_JOURNALS,
        ];
    }

    /**
     * The permissions that can be given to one person for a named legal entity, for the books it keeps
     * here. A closed list, for the reason the one above is.
     *
     * @return list<string>
     */
    public static function givenByEntity(): array
    {
        return [
            self::BOOKS_PREPARE,
            self::BOOKS_RECORD,
            self::BOOKS_REVIEW,
            self::BOOKS_APPROVE,
            self::BOOKS_VIEW_STATEMENTS,
            self::BOOKS_VIEW_SENSITIVE,
            self::BOOKS_EXPORT,
        ];
    }

    /**
     * The ones that only an owner hands out: with a role, to a person, or for named companies.
     *
     * Each is the yes somebody else has to give before an act of two people goes ahead, or lets a
     * person back into an account. Whoever was trusted with such a decision does not pass it on, so
     * the second person is never of the first one's choosing. {@see Escalation} holds everybody else
     * to it.
     *
     * @return list<string>
     */
    public static function givenByAnOwnerOnly(): array
    {
        return [
            self::LEGAL_REVIEW_CLOSING,
            self::LEGAL_APPROVE_CLOSING,
            self::LEGAL_APPROVE_ACTIONS,
            self::LEGAL_APPROVE_RULES,
            self::FINANCE_APPROVE_CONSOLIDATION,
            self::FINANCE_APPROVE_CLASSIFICATION,
            self::TAX_REVIEW_CALCULATIONS,
            self::TAX_APPROVE_RETURNS,
            self::TAX_APPROVE_SETTINGS,
            self::BOOKS_APPROVE,
            self::ENTERPRISE_APPROVE_CONNECTORS,
            self::ENTERPRISE_SET_AUTHORITY,
            self::ENTERPRISE_VERIFY_VALUE,
            self::ADMIN_RECOVER_ACCOUNTS,
            self::ADMIN_APPROVE_PRIVATE_ODOO,
        ];
    }

    /**
     * The ones that administer: they decide who gets in, what the platform is connected to and how it
     * works, or open what is kept about everybody.
     *
     * Named one by one, because not every permission that begins with `admin` is one of them. Seeing
     * how old the figures are is something a manager and an accountant need for their own work.
     *
     * @return list<string>
     */
    public static function thatAdminister(): array
    {
        return [
            self::ADMIN_VIEW,
            self::ADMIN_MANAGE_USERS,
            self::ADMIN_MANAGE_ROLES,
            self::ADMIN_MANAGE_COMPANIES,
            self::ADMIN_MANAGE_ODOO,
            self::ADMIN_APPROVE_PRIVATE_ODOO,
            self::ADMIN_RUN_SYNC,
            self::ADMIN_VIEW_AUDIT_LOG,
            self::ADMIN_MANAGE_SETTINGS,
            self::ADMIN_VIEW_ERRORS,
            self::ADMIN_TRIAGE_ERRORS,
            self::ADMIN_MANAGE_INTEGRATIONS,
            self::ADMIN_RECOVER_ACCOUNTS,
            self::ADMIN_DECIDE_FILES,
        ];
    }

    /**
     * The ones that open the books of several companies added together.
     *
     * @return list<string>
     */
    public static function overAGroup(): array
    {
        return [self::FINANCE_VIEW_CONSOLIDATION, self::FINANCE_PREPARE_CONSOLIDATION, self::FINANCE_APPROVE_CONSOLIDATION];
    }

    public static function catalogue(): array
    {
        return [
            self::DASHBOARD_VIEW => ['dashboard', 'View dashboard', 'عرض لوحة التحكم', false, 'Open the executive dashboard and its summary cards.', 'فتح اللوحة الرئيسية وبطاقاتها الموجزة.'],
            self::DASHBOARD_VIEW_FORECASTS => ['dashboard', 'View forecasts', 'عرض التوقعات', false, 'Projected figures for dates that have not happened, extrapolated from the measured history. Each metric still needs its own permission.', 'أرقام متوقَّعة لتواريخ لم تأتِ بعد، مستخرَجة من التاريخ المقاس. ويظل كل مؤشر محتاجاً إلى صلاحيته الخاصة.'],

            self::SALES_VIEW => ['sales', 'View sales', 'عرض المبيعات', false, 'Sales totals, trends and order counts.', 'إجمالي المبيعات واتجاهها وعدد الطلبات.'],
            self::SALES_VIEW_ORDER_DETAIL => ['sales', 'View order detail', 'عرض تفاصيل الطلب', false, 'Individual order lines and amounts.', 'بنود كل طلب ومبالغها.'],
            self::SALES_VIEW_CUSTOMERS => ['sales', 'View customers', 'عرض العملاء', false, 'Customer names, ranking and purchase history.', 'أسماء العملاء وترتيبهم وسجل شرائهم.'],
            self::SALES_VIEW_SUBSCRIPTIONS => ['sales', 'View subscriptions', 'عرض الاشتراكات', false, 'The recurring-revenue book: what is contracted, what renews, what churned, and the cohorts behind it.', 'دفتر الإيراد المتكرر: ما هو متعاقد عليه، وما يُجدَّد، وما انقطع، والأفواج التي وراءه.'],

            self::FINANCE_VIEW => ['finance', 'View finance', 'عرض المالية', false, 'Invoiced sales, collections and financial summaries.', 'المبيعات المفوترة والتحصيلات والملخّصات المالية.'],
            self::FINANCE_VIEW_PROFIT => ['finance', 'View profit and margin', 'عرض الأرباح والهوامش', true, 'Gross profit, net profit and margin percentages.', 'الربح الإجمالي وصافي الربح ونسب الهامش.'],
            self::FINANCE_VIEW_EXPENSES => ['finance', 'View expenses', 'عرض المصروفات', true, 'Operating expense totals and breakdown.', 'إجمالي المصروفات التشغيلية وتفصيلها.'],
            self::FINANCE_VIEW_PAYROLL_EXPENSES => ['finance', 'View payroll expenses', 'عرض مصروفات الرواتب', true, 'Salaries and other employment costs, within the expense breakdown.', 'الرواتب وتكاليف التوظيف الأخرى ضمن تفصيل المصروفات.'],
            self::FINANCE_VIEW_RECEIVABLES => ['finance', 'View receivables', 'عرض الذمم المدينة', false, 'Outstanding customer balances and ageing.', 'أرصدة العملاء المستحقة وأعمارها.'],
            self::FINANCE_VIEW_PAYABLES => ['finance', 'View payables', 'عرض الذمم الدائنة', true, 'Outstanding supplier balances and ageing.', 'أرصدة الموردين المستحقة وأعمارها.'],
            self::FINANCE_VIEW_BANK_BALANCES => ['finance', 'View bank and cash balances', 'عرض أرصدة البنوك والنقد', true, 'Balances recorded in Odoo for bank and cash accounts.', 'الأرصدة المسجّلة في أودو لحسابات البنوك والنقد.'],
            self::FINANCE_PLAN_CASH => ['finance', 'Plan cash flow assumptions', 'إدارة افتراضات التدفق النقدي', false, 'Enter, approve, reject or withdraw a planning assumption in the cash flow forecast. Local only: nothing is written to Odoo and no accounting record is created.', 'إدخال افتراض تخطيطي في توقّع التدفق النقدي أو اعتماده أو رفضه أو سحبه. محلي فقط: لا يُكتب شيء إلى أودو ولا يُنشأ قيد محاسبي.'],
            self::FINANCE_VIEW_SIMULATIONS => ['finance', 'View simulations', 'عرض المحاكاة', false, 'Ask what happens if a price, a volume or a cost moves, and save the suppositions. Every figure inside still needs its own permission, and nothing is written.', 'سؤال عمّا يحدث لو تغيّر سعر أو حجم أو تكلفة، وحفظ تلك الافتراضات. ويظل كل رقم بداخلها محتاجاً إلى صلاحيته الخاصة، ولا يُكتب شيء.'],
            self::FINANCE_VIEW_TAX => ['finance', 'View tax', 'عرض الضريبة', false, 'The tax pages and tax reports of finance. The registrations on them need "View tax registrations and settings", and the amounts need "View amounts of tax".', 'صفحات الضريبة وتقاريرها في المالية. وتحتاج التسجيلات فيها إلى «عرض التسجيلات والإعدادات الضريبية»، والمبالغ إلى «عرض المبالغ الضريبية».'],
            self::FINANCE_VIEW_CONSOLIDATION => ['finance', 'View group consolidation', 'عرض توحيد المجموعة', true, 'The books of several companies of a group added together, with what was eliminated and adjusted. It opens no company: the reader must hold every company in it, and hold what one company\'s own balance sheet takes.', 'دفاتر عدة شركات في المجموعة مجموعةً معاً، مع ما استُبعد وما سُوّي. لا تفتح أي شركة: يجب أن تكون كل شركة فيها ضمن صلاحيات القارئ، ومعها ما تتطلبه ميزانية الشركة الواحدة.'],
            self::FINANCE_PREPARE_CONSOLIDATION => ['finance', 'Prepare group consolidation', 'إعداد توحيد المجموعة', true, 'Draft who belongs to the group, the policy, the group accounts and the adjustments, and verify or refuse dealings between its companies. Nothing drafted governs a figure until somebody else approves it, and nothing is written to Odoo.', 'صياغة عضوية المجموعة وسياستها وحساباتها وتسوياتها، وتوثيق التعاملات بين شركاتها أو رفضها. لا تحكم أي مسودة رقماً حتى يعتمدها شخص آخر، ولا يُكتب شيء في أودو.'],
            self::FINANCE_APPROVE_CONSOLIDATION => ['finance', 'Approve group consolidation', 'اعتماد توحيد المجموعة', true, 'Approve or refuse what somebody else prepared for the group: its members, its policy, its accounts and its adjustments. Nobody approves their own, the owner included.', 'اعتماد ما أعدّه شخص آخر للمجموعة أو رفضه: أعضاؤها وسياستها وحساباتها وتسوياتها. ولا يعتمد أحد ما أعدّه بنفسه، والمالك كذلك.'],
            self::FINANCE_CLASSIFY_ACCOUNTS => ['finance', 'Say what kind an expense is', 'تحديد صنف المصروف', false, 'Propose what kind of expense an account is for where Odoo does not say it: a cost of sales, everyday, other, or depreciation. It counts once somebody else agrees, and nothing is written to Odoo.', 'اقتراح صنف المصروف الذي يخصه حساب لم يحدد أودو صنفه: تكلفة مبيعات أو مصروف معتاد أو مصروف آخر أو إهلاك. ولا يُحتسب إلا بموافقة شخص آخر، ولا يُكتب شيء في أودو.'],
            self::FINANCE_APPROVE_CLASSIFICATION => ['finance', 'Agree to the kind of an expense', 'اعتماد صنف المصروف', true, 'Agree or refuse when somebody else says what kind of expense an account is for. It moves amounts between the cost of sales, the operating expenses and what is of no known kind.', 'الموافقة أو الرفض حين يحدد شخص آخر صنف المصروف الذي يخصه حساب. وينقل ذلك مبالغ بين تكلفة المبيعات والمصروفات التشغيلية وما لم يُعرف صنفه.'],
            self::FINANCE_VIEW_TAX_JOURNALS => ['finance', 'View tax journal lines', 'عرض بنود قيود الضريبة', true, 'The journal lines posted to tax accounts, from an invoice, a settlement or an entry made by hand. The tax pages and their amounts do not open them.', 'بنود القيود المرحَّلة إلى حسابات الضريبة، من فاتورة أو تسوية أو قيد يدوي. ولا تفتحها صفحات الضريبة ولا مبالغها.'],
            self::FINANCE_VIEW_STOCK_JOURNALS => ['finance', 'View stock valuation entries', 'عرض قيود تقييم المخزون', true, 'The journal lines on the accounts named as stock valuation. The value of the stock itself needs "View inventory valuation".', 'بنود القيود على الحسابات المسمّاة لتقييم المخزون. أما قيمة المخزون نفسها فتحتاج إلى «عرض تقييم المخزون».'],
            self::FINANCE_VIEW_COST_OF_SALES => ['finance', 'View cost of sales in detail', 'عرض تفاصيل تكلفة المبيعات', true, 'The accounts and journal lines behind the cost of what was sold. The total and gross profit stay with "View profit and margin", so whoever sees revenue and gross profit can work out the total.', 'الحسابات وبنود القيود التي تقف خلف تكلفة ما بيع. ويبقى الإجمالي ومجمل الربح مع «عرض الأرباح والهوامش»، فمن يرى الإيراد ومجمل الربح يستطيع حساب الإجمالي.'],
            self::FINANCE_VIEW_SENSITIVE_ACCOUNTS => ['finance', 'View owners\' and loan accounts', 'عرض حسابات الملّاك والقروض', true, 'Capital and other equity, partners\' current accounts, drawings, dividends and loans. With the other permissions on journal lines it opens the balance sheet, the trial balance, the general ledger and the cash flow statement.', 'رأس المال وسائر حقوق الملكية، وجاري الشركاء، والمسحوبات، وتوزيعات الأرباح، والقروض. ومع بقية صلاحيات بنود القيود تفتح الميزانية العمومية وميزان المراجعة ودفتر الأستاذ العام وقائمة التدفقات النقدية.'],
            self::FINANCE_VIEW_RECONCILIATIONS => ['finance', 'View amounts compared with Odoo', 'عرض مبالغ المقارنة مع أودو', true, 'The two amounts and the difference where the platform is compared with Odoo. Each figure also needs its own permission. Whether the two agree is shown without it.', 'المبلغان والفرق بينهما حيث تُقارن المنصة بأودو. ويحتاج كل رقم أيضاً إلى صلاحيته. أما تطابقهما أو اختلافهما فيظهر من دونها.'],
            self::FINANCE_VIEW_JOURNAL_DETAILS => ['finance', 'View journal lines', 'عرض بنود القيود', true, 'The journal lines behind a figure or an invoice: the entry, the account, the wording and the other party. Which lines appear still depends on the permission for each kind of account.', 'بنود القيود خلف رقم أو فاتورة: القيد والحساب والبيان والطرف المقابل. ويبقى ظهور كل بند مرهوناً بصلاحية نوع حسابه.'],
            self::FINANCE_EXPORT_SENSITIVE_JOURNALS => ['finance', 'Export sensitive journals', 'تصدير القيود الحساسة', true, 'Take away in a file what the permissions on journal lines, on cost of sales, on owners\' accounts and on the comparison with Odoo open on a page. Asked again whenever the file is downloaded.', 'أخذ ما تفتحه على الشاشة صلاحيات بنود القيود وتكلفة المبيعات وحسابات الملّاك والمقارنة مع أودو في ملف. وتُطلب من جديد عند كل تنزيل للملف.'],

            self::INVENTORY_VIEW => ['inventory', 'View inventory', 'عرض المخزون', false, 'Stock on hand, movements and low-stock alerts.', 'الكميات المتوفرة وحركات المخزون وتنبيهات النقص.'],
            self::INVENTORY_VIEW_VALUATION => ['inventory', 'View inventory valuation', 'عرض تقييم المخزون', true, 'Stock value based on cost.', 'قيمة المخزون محسوبةً على التكلفة.'],
            self::INVENTORY_MANAGE_THRESHOLDS => ['inventory', 'Manage stock thresholds', 'إدارة حدود المخزون', false, 'Set the local low-stock thresholds and the replenishment policy: service level, coverage, lead times, packaging and purchase budgets.', 'ضبط حدود النقص المحلية وسياسة التجديد: مستوى الخدمة والتغطية ومُدد التوريد والتعبئة وميزانيات الشراء.'],
            self::INVENTORY_DECIDE_REORDER => ['inventory', 'Decide on reorder recommendations', 'البتّ في توصيات إعادة الطلب', false, 'Approve, reject or annotate a reorder recommendation. Local only: nothing is written to Odoo and no purchase order is raised.', 'اعتماد توصية إعادة طلب أو رفضها أو التعليق عليها. محلي فقط: لا يُكتب شيء إلى أودو ولا يُنشأ أمر شراء.'],

            self::PRODUCTS_VIEW => ['products', 'View products', 'عرض المنتجات', false, 'Product catalogue and sales performance.', 'كتالوج المنتجات وأداء مبيعاتها.'],
            self::PRODUCTS_VIEW_COST => ['products', 'View product cost', 'عرض تكلفة المنتج', true, 'Unit cost and purchase price.', 'تكلفة الوحدة وسعر الشراء.'],
            self::PRODUCTS_MANAGE_BRANDS => ['products', 'Manage brands', 'إدارة العلامات التجارية', false, 'Create brands and assign products to them.', 'إنشاء العلامات التجارية وربط المنتجات بها.'],

            self::PURCHASES_VIEW => ['purchases', 'View purchases', 'عرض المشتريات', false, 'Purchase orders and supplier activity.', 'أوامر الشراء ونشاط الموردين.'],
            self::PURCHASES_VIEW_SUPPLIER_PRICING => ['purchases', 'View supplier pricing', 'عرض أسعار الموردين', true, 'Unit prices agreed with suppliers.', 'أسعار الوحدة المتفق عليها مع الموردين.'],

            self::REPORTS_VIEW => ['reports', 'View reports', 'عرض التقارير', false, 'Open the reporting module.', 'فتح وحدة التقارير.'],
            self::REPORTS_EXPORT => ['reports', 'Export reports', 'تصدير التقارير', false, 'Download reports as PDF or Excel.', 'تنزيل التقارير بصيغة PDF أو Excel.'],
            self::REPORTS_VIEW_COMBINED => ['reports', 'View combined reports', 'عرض التقارير المجمعة', false, 'Aggregated management figures across companies.', 'أرقام إدارية مجمّعة عبر أكثر من شركة.'],

            self::TARGETS_VIEW => ['targets', 'View targets', 'عرض الأهداف', false, 'Sales targets and progress.', 'أهداف المبيعات ونسب تحقّقها.'],
            self::TARGETS_MANAGE => ['targets', 'Manage targets', 'إدارة الأهداف', false, 'Create and edit sales targets.', 'إنشاء أهداف المبيعات وتعديلها.'],

            self::NOTIFICATIONS_MANAGE_RULES => ['notifications', 'Manage alert rules', 'إدارة قواعد التنبيهات', false, 'Create and edit the conditions that raise alerts.', 'إنشاء الشروط التي ترفع التنبيهات وتعديلها.'],

            self::ADMIN_VIEW => ['admin', 'Open admin panel', 'فتح لوحة الإدارة', false, 'Access the administration area.', 'الدخول إلى منطقة الإدارة.'],
            self::ADMIN_MANAGE_USERS => ['admin', 'Manage users', 'إدارة المستخدمين', false, 'Invite, edit, suspend and remove users.', 'دعوة المستخدمين وتعديلهم وإيقافهم وحذفهم.'],
            self::ADMIN_MANAGE_ROLES => ['admin', 'Manage roles', 'إدارة الأدوار', false, 'Create roles and change their permissions.', 'إنشاء الأدوار وتغيير صلاحياتها.'],
            self::ADMIN_MANAGE_COMPANIES => ['admin', 'Manage companies', 'إدارة الشركات', false, 'Enable companies and set display names and colours.', 'تفعيل الشركات وضبط أسماء العرض والألوان.'],
            self::ADMIN_MANAGE_ODOO => ['admin', 'Manage Odoo connection', 'إدارة اتصال أودو', true, 'Install API keys and change connection settings.', 'تركيب مفاتيح واجهة البرمجة وتغيير إعدادات الاتصال.'],
            self::ADMIN_RUN_SYNC => ['admin', 'Run synchronisation', 'تشغيل المزامنة', false, 'Trigger a manual sync.', 'تشغيل مزامنة يدوية.'],
            self::ADMIN_VIEW_SYNC_HEALTH => ['admin', 'View sync health', 'عرض حالة المزامنة', false, 'Sync history, freshness and errors.', 'سجل المزامنة وحداثة البيانات وأخطاؤها.'],
            self::ADMIN_VIEW_AUDIT_LOG => ['admin', 'View audit log', 'عرض سجل التدقيق', true, 'Who did what, and when.', 'من فعل ماذا، ومتى.'],
            self::ADMIN_MANAGE_SETTINGS => ['admin', 'Manage settings', 'إدارة الإعدادات', false, 'Application settings and defaults.', 'إعدادات التطبيق وقيمه الافتراضية.'],
            self::ADMIN_VIEW_ERRORS => ['admin', 'View errors', 'عرض الأعطال', true, 'The platform\'s own faults, grouped, with the screen each one happened on.', 'أعطال المنصة نفسها، مجمَّعة، مع الشاشة التي وقع فيها كل عطل.'],
            self::ADMIN_TRIAGE_ERRORS => ['admin', 'Triage errors', 'فرز الأعطال', true, 'Acknowledge, resolve or set aside a fault.', 'الإقرار بعطل أو حلّه أو تنحيته.'],
            self::ADMIN_MANAGE_INTEGRATIONS => ['admin', 'Manage outside services', 'إدارة الخدمات الخارجية', true, 'Connect monitoring and sign-in providers, and decide what may be sent to them.', 'ربط خدمات المراقبة وتسجيل الدخول، وتحديد ما يجوز إرساله إليها.'],
            self::ADMIN_APPROVE_PRIVATE_ODOO => ['admin', 'Open a private Odoo address', 'فتح عنوان أودو في شبكة خاصة', true, 'Approve and open one address inside a private network for one Odoo account. The server has to allow it first.', 'اعتماد عنوان واحد داخل شبكة خاصة وفتحه لحساب أودو واحد. ويجب أن يسمح الخادم بذلك أولاً.'],
            self::ADMIN_RECOVER_ACCOUNTS => ['admin', 'Recover accounts', 'استعادة الحسابات', true, 'Let a colleague back in who lost their phone and their recovery codes, after checking who they are, and agree to a recovery somebody else opened.', 'إعادة زميل فقد هاتفه ورموز الاسترداد إلى حسابه بعد التحقق من هويته، والموافقة على استعادة فتحها غيره.'],
            self::ADMIN_DECIDE_FILES => ['admin', 'Decide about files set aside', 'البتّ في الملفات المعزولة', true, 'See the files a malware scan found something in and keep each one shut or destroy it. It opens none of them.', 'الاطلاع على الملفات التي عثر فيها فحص البرمجيات الخبيثة على شيء، وإبقاء كل منها معزولاً أو إتلافه. ولا تفتح هذه الصلاحية أياً منها.'],

            self::AI_USE => ['ai', 'Ask the AI', 'سؤال الذكاء الاصطناعي', false, 'Ask business questions in the AI assistant.', 'طرح أسئلة عن العمل على المساعد الذكي.'],
            self::AI_USE_ATTACHMENTS => ['ai', 'Use AI attachments', 'استخدام مرفقات الذكاء الاصطناعي', false, 'Attach a file to a question and have the assistant read it, and open a file already attached. The route by which a document the platform never mirrored from Odoo is read by a model.', 'إرفاق ملف بالسؤال ليقرأه المساعد، وفتح ملف مرفَق من قبل. وهو السبيل الذي يقرأ به النموذج مستنداً لم يُنسَخ إلى هذه المنصة من أودو.'],
            self::AI_USE_VOICE => ['ai', 'Use AI voice', 'استخدام الصوت في الذكاء الاصطناعي', false, 'Record a spoken question and have it turned into words. The transcript comes back to the composer; nothing is asked on the reader\'s behalf.', 'تسجيل سؤال منطوق وتحويله إلى كلمات. يعود النص إلى صندوق الكتابة، ولا يُطرح أي سؤال نيابةً عن القارئ.'],
            self::AI_MANAGE => ['ai', 'Configure the AI', 'ضبط الذكاء الاصطناعي', true, 'The gateway, the providers, what each may receive, and what may be spent.', 'البوابة والمزوّدون، وما يجوز أن يصل كلّاً منهم، وما يجوز إنفاقه.'],

            self::LEGAL_VIEW => ['legal', 'Open the Legal & Compliance Center', 'فتح مركز الشؤون القانونية والامتثال', false, 'The Control Tower, obligations, deadlines and jurisdictions, for the companies this reader already reaches.', 'برج المراقبة والالتزامات والمواعيد والولايات القضائية، للشركات التي يصل إليها هذا القارئ أصلاً.'],
            self::LEGAL_VIEW_SENSITIVE_PARTIES => ['legal', 'View owners, banks and advisors', 'عرض المُلّاك والبنوك والمستشارين', true, 'Shareholders and their dated percentages, ultimate beneficial owners, bank and accounting sources, and assigned advisors. Masked without this.', 'المساهمون ونسبهم المؤرَّخة، والمستفيدون النهائيون، ومصادر البنوك والمحاسبة، والمستشارون المعيَّنون. تُحجب هذه الحقول بدونها.'],
            self::LEGAL_VIEW_FINANCIAL_EXPOSURE => ['legal', 'View estimated liability and exposure', 'عرض الالتزام المقدَّر والتعرُّض', true, 'Modelled statutory tax liability, potential penalty exposure and the legal cost forecast. None of these is a posted amount.', 'الالتزام الضريبي النظامي المُنمذَج، والتعرُّض المحتمل للغرامات، وتوقُّع التكلفة القانونية. ولا شيء منها مبلغ مُرحَّل.'],
            self::LEGAL_VIEW_PRIVILEGED => ['legal', 'Open privileged documents', 'فتح المستندات ذات السرية القانونية', true, 'Documents protected by a lawyer\'s privilege. Without this they do not appear at all, and every time one is opened is recorded.', 'أوراق تحميها سرية العلاقة بين المحامي وموكله. لا تظهر إطلاقاً بدون هذه الصلاحية، ويُسجَّل كل فتح لها.'],
            self::LEGAL_MANAGE_ENTITIES => ['legal', 'Manage legal entities', 'إدارة الكيانات القانونية', false, 'Onboard and edit legal entities, their dated facts, establishments and registrations, and link or unlink an ERP company.', 'تسجيل الكيانات القانونية وتعديلها، ووقائعها المؤرَّخة ومنشآتها وتسجيلاتها، وربط شركة في نظام الموارد أو فكّ ربطها.'],
            self::LEGAL_MANAGE_JURISDICTIONS => ['legal', 'Manage jurisdictions and rules', 'إدارة الولايات القضائية والقواعد', false, 'The Country Builder: jurisdictions, authorities, entity forms, tax types and draft rule packs. Public legal knowledge, no company facts.', 'بنّاء الدول: الولايات القضائية والجهات وأشكال الكيانات وأنواع الضرائب وحزم القواعد المسوّدة. معرفة قانونية عامة، بلا وقائع شركات.'],
            self::LEGAL_APPROVE_RULES => ['legal', 'Activate reviewed rules', 'تفعيل القواعد المراجَعة', true, 'Put a reviewed rule version into force, supersede it or roll it back. Every statutory calculation downstream is computed from what this decides.', 'وضع نسخة قاعدة مراجَعة موضع التنفيذ أو إحلالها أو التراجع عنها. وكل حساب نظامي لاحق يُحتسب مما يقرره هذا.'],
            self::LEGAL_MANAGE_OBLIGATIONS => ['legal', 'Manage obligations', 'إدارة الالتزامات', false, 'Create, assign, progress and close an obligation and its tasks, and record the evidence that closes one.', 'إنشاء الالتزام ومهامه وإسنادها ومتابعتها وإغلاقها، وتسجيل الدليل الذي يُغلقه.'],
            self::LEGAL_APPROVE_ACTIONS => ['legal', 'Approve external legal actions', 'اعتماد الإجراءات القانونية الخارجية', true, 'Approve an act with an effect outside this platform: a filing, a submission, a correspondence. Nothing leaves without it.', 'اعتماد إجراء له أثر خارج هذه المنصة: إقرار أو تقديم أو مراسلة. ولا يخرج شيء بدونها.'],
            self::LEGAL_PREPARE_CLOSING => ['legal', 'Prepare a financial close', 'إعداد الإقفال المالي', false, 'Open a month, quarter or year, work through its steps, ask for what is missing, and ask for its review and approval. Whoever prepared a period neither reviews nor approves it.', 'فتح شهر أو ربع أو سنة وإنجاز خطوات إقفاله وطلب ما ينقصه، ثم طلب مراجعته واعتماده. ومن أعدّ فترة لا يراجعها ولا يعتمدها.'],
            self::LEGAL_REVIEW_CLOSING => ['legal', 'Review a financial close', 'مراجعة الإقفال المالي', true, 'Record the review of a period somebody else prepared, or send it back.', 'تسجيل مراجعة فترة أعدّها شخص آخر، أو إعادتها إليه.'],
            self::LEGAL_APPROVE_CLOSING => ['legal', 'Approve a financial close', 'اعتماد الإقفال المالي', true, 'Approve a period that was reviewed, accept that something in it is missing, or let an approved one be opened again. A year, an exception and a reopening take two people. Only the owner holds it until the owner gives it.', 'اعتماد فترة رُوجعت، أو قبول نقص فيها، أو الإذن بإعادة فتح فترة معتمدة. وتحتاج السنة والاستثناء وإعادة الفتح إلى شخصين. ولا يملكها إلا المالك حتى يمنحها.'],
            self::BOOKS_PREPARE => ['legal', 'Prepare entries in books kept here', 'إعداد القيود في الدفاتر المحفوظة هنا', false, 'For a company that is not on Odoo: write entries, bring in a file and hand them in for review, and say which balances and papers there are. Shows their own records only, and no balance, month or statement.', 'لشركة ليست على أودو: كتابة القيود وإدخال ملف وتسليمها للمراجعة، وذكر ما يوجد من أرصدة ومستندات. ولا تعرض إلا ما سجّله صاحبها، بلا رصيد ولا شهر ولا قائمة مالية.'],
            self::BOOKS_RECORD => ['legal', 'Correct entries others prepared', 'تصحيح قيود أعدّها غيره', false, 'Work on the drafts of others too, correct them and hand them in, and ask for a booked entry to be reversed. Nothing counts until it is reviewed and approved.', 'العمل على مسودات الآخرين أيضاً وتصحيحها وتسليمها، وطلب عكس قيد مسجّل. ولا يُحتسب شيء قبل مراجعته واعتماده.'],
            self::BOOKS_REVIEW => ['legal', 'Review entries in books kept here', 'مراجعة القيود في الدفاتر المحفوظة هنا', true, 'Read what was handed in, send it back with a reason or pass it on for approval. Nobody reviews what they prepared.', 'قراءة ما سُلّم، وإعادته مع السبب أو إحالته للاعتماد. ولا يراجع أحد ما أعدّه بنفسه.'],
            self::BOOKS_APPROVE => ['legal', 'Approve entries in books kept here', 'اعتماد القيود في الدفاتر المحفوظة هنا', true, 'Say that an entry, a file, a reversal or a quiet month counts, that a month is complete, or take a file back. Never what they prepared themselves. Only the owner holds it until the owner gives it.', 'اعتماد احتساب قيد أو ملف أو عكس أو شهر بلا حركة، واعتماد اكتمال شهر، وسحب ملف. ولا يعتمد أحد ما أعدّه بنفسه. ولا يملكها إلا المالك حتى يمنحها.'],
            self::BOOKS_VIEW_STATEMENTS => ['legal', 'View statements of books kept here', 'عرض قوائم الدفاتر المحفوظة هنا', true, 'For a company that is not on Odoo: its profit and loss, balance sheet and trial balance, what each month came to, every booked entry and what the checks found.', 'لشركة ليست على أودو: قائمة الدخل والمركز المالي وميزان المراجعة وحصيلة كل شهر وكل قيد مسجّل ونتائج الفحوص.'],
            self::BOOKS_VIEW_SENSITIVE => ['legal', 'View sensitive accounts of books kept here', 'عرض الحسابات الحساسة في الدفاتر المحفوظة هنا', true, 'The accounts somebody marked as sensitive, with their entries and balances. Without it they are left out, and so is every total they are part of.', 'الحسابات التي وُسمت حساسة مع قيودها وأرصدتها. ومن دونها تُترك هذه الحسابات وكل مجموع تدخل فيه.'],
            self::BOOKS_EXPORT => ['legal', 'Export books kept here', 'تصدير الدفاتر المحفوظة هنا', true, 'Take the entries or a statement of a company that is not on Odoo away in a file, as far as they may read it. Needs the permission to export reports as well.', 'أخذ قيود شركة ليست على أودو أو إحدى قوائمها في ملف، بقدر ما يحق الاطلاع عليه. وتلزم معها صلاحية تصدير التقارير.'],
            self::LEGAL_MANAGE_DOCUMENTS => ['legal', 'Manage legal documents', 'إدارة المستندات القانونية', false, 'Upload, classify, version and retire legal documents, contracts, licences and obligation evidence.', 'رفع المستندات القانونية والعقود والرخص وأدلة الالتزامات وتصنيفها وإصدارها وإخراجها من الخدمة.'],
            self::LEGAL_MANAGE_ADVISORS => ['legal', 'Manage advisors and the data room', 'إدارة المستشارين وغرفة البيانات', true, 'Invite an accountant or a lawyer, grant them a scoped and expiring view, and revoke it. The one key that discloses records outside this business.', 'دعوة محاسب أو محامٍ ومنحه اطّلاعاً محدوداً ومنتهي الصلاحية وسحبه. وهي الصلاحية الوحيدة التي تُفصح بسجلات خارج هذا العمل.'],
            self::LEGAL_MANAGE_SETTINGS => ['legal', 'Manage legal settings', 'إدارة الإعدادات القانونية', false, 'The guardrail mode, the AI legal officer\'s autonomy level, retention and legal holds, and which sources the centre may read.', 'نمط الضوابط، ومستوى استقلالية المدير القانوني الذكي، والاحتفاظ والحجز القانوني، والمصادر التي يجوز للمركز قراءتها.'],
            self::LEGAL_VIEW_ADVERSE_EVENTS => ['legal', 'View who was harmed by a product', 'الاطلاع على هوية من تضرّر من منتج', true, 'The names, contact details and medical description in a report of harm. Without it a reader sees the product, the market, the date and how serious it was, and nobody\'s name.', 'الأسماء وبيانات الاتصال والوصف الطبي في بلاغ الضرر. وبدونها يرى القارئ المنتج والسوق والتاريخ ودرجة الخطورة، ولا يرى اسم أحد.'],

            self::TAX_VIEW_REGISTRATIONS => ['tax', 'View tax registrations and settings', 'عرض التسجيلات والإعدادات الضريبية', true, 'Where each company is registered for tax, its number and dates, and the tax settings on record. No amount of tax.', 'أين سُجّلت كل شركة ضريبياً، ورقم التسجيل وتواريخه، والإعدادات الضريبية المسجّلة. ولا يُظهر أي مبلغ ضريبي.'],
            self::TAX_VIEW_EXPOSURE => ['tax', 'View amounts of tax', 'عرض المبالغ الضريبية', true, 'What tax comes to, in the books and as the approved rules work it out, and what is still owed. Tax in the books also needs "View tax" in finance; an estimate also needs "View estimated liability and exposure".', 'كم تبلغ الضريبة، في الدفاتر وبحسب القواعد المعتمدة، وكم بقي منها مستحقاً. وتحتاج ضريبة الدفاتر أيضاً إلى «عرض الضريبة» في المالية، ويحتاج التقدير إلى «عرض الالتزام المقدَّر والتعرُّض».'],
            self::TAX_MANAGE_SETTINGS => ['tax', 'Change tax settings', 'تعديل الإعدادات الضريبية', false, 'The tax settings of a company and the category of each tax. A change that alters what is worked out or shown waits for somebody else to approve it.', 'الإعدادات الضريبية للشركة وفئة كل ضريبة. والتغيير الذي يمسّ ما يُحتسب أو يُعرض ينتظر اعتماد شخص آخر.'],
            self::TAX_MANAGE_REGISTRATIONS => ['tax', 'Manage tax registrations', 'إدارة التسجيلات الضريبية', false, 'Record a tax registration, its number, its state and its dates. A change waits for somebody else to approve it.', 'تسجيل قيد ضريبي ورقمه وحالته وتواريخه. وينتظر التغيير اعتماد شخص آخر.'],
            self::TAX_PREPARE_CALCULATIONS => ['tax', 'Prepare tax calculations', 'إعداد الحسابات الضريبية', false, 'Keep a working, and record the adjustments, credits, provisions, results and payments behind it. Whoever prepared one does not review it.', 'حفظ حساب ضريبي، وتسجيل ما وراءه من تعديلات وأرصدة دائنة ومخصصات ونتائج ومدفوعات. ومن أعدّ حساباً لا يراجعه.'],
            self::TAX_REVIEW_CALCULATIONS => ['tax', 'Review tax calculations', 'مراجعة الحسابات الضريبية', true, 'Approve or turn down a calculation somebody else prepared.', 'اعتماد حساب ضريبي أعدّه شخص آخر أو رفضه.'],
            self::TAX_PREPARE_RETURNS => ['tax', 'Prepare returns', 'إعداد الإقرارات', false, 'Open a return for an authority, fill it in, make its document and record what was handed in. Whoever prepared one does not approve it.', 'فتح إقرار لجهة رسمية وتعبئته وإنشاء مستنده وتسجيل ما سُلِّم. ومن أعدّ إقراراً لا يعتمده.'],
            self::TAX_APPROVE_RETURNS => ['tax', 'Approve returns', 'اعتماد الإقرارات', true, 'Approve a return somebody else prepared. Approving one sends nothing.', 'اعتماد إقرار أعدّه شخص آخر. والاعتماد لا يُرسل شيئاً.'],
            self::TAX_EXPORT => ['tax', 'Export tax information', 'تصدير المعلومات الضريبية', true, 'Take tax out of here in a file: a report, a working paper, a return or a package that carries it. Needs the permission to export as well.', 'إخراج المعلومات الضريبية في ملف: تقرير أو ورقة عمل أو إقرار أو حزمة تتضمنها. ويحتاج أيضاً إلى صلاحية التصدير.'],
            self::TAX_APPROVE_SETTINGS => ['tax', 'Approve changes to tax settings', 'اعتماد تغيير الإعدادات الضريبية', true, 'Decide on a change to a registration or a tax setting that somebody else asked for. Only the owner holds it until the owner gives it.', 'البتّ في تغيير على تسجيل أو إعداد ضريبي طلبه شخص آخر. ولا يملكها إلا المالك حتى يمنحها.'],

            self::STRATEGY_VIEW => ['strategy', 'View the strategic center', 'عرض مركز الذكاء الاستراتيجي', false, 'Open the Strategic Intelligence Center for the companies this person holds whole: every book of the company, and not one of two. Figures, sources and drafts inside it ask for their own permissions.', 'فتح مركز الذكاء الاستراتيجي للشركات التي بين يدي هذا الشخص بكل دفاترها، لا بدفتر واحد من اثنين. وللأرقام والمصادر والمسودات داخله صلاحياتها.'],
            self::STRATEGY_MANAGE_PROFILE => ['strategy', 'Manage the company profile', 'إدارة ملف الشركة وعلاماتها', false, 'Write down what the company is: activities, brands, offers, markets, goals and limits, and approve a version of it for the center to work from.', 'كتابة ما هي الشركة: أنشطتها وعلاماتها وما تعرضه وأسواقها وأهدافها وحدودها، واعتماد نسخة منه يعمل عليها المركز.'],
            self::STRATEGY_MANAGE_ASSETS => ['strategy', 'Manage digital assets', 'إدارة الأصول الرقمية', false, 'The company\'s own websites, shops, social accounts and application pages, and what may be read there.', 'مواقع الشركة ومتاجرها وحساباتها الاجتماعية وصفحات تطبيقاتها، وما يجوز قراءته فيها.'],
            self::STRATEGY_MANAGE_WATCHLISTS => ['strategy', 'Manage watchlists and ask for research', 'إدارة قوائم المتابعة وطلب البحث', false, 'Choose what is followed on the public web and what is left out, and ask for research. It spends out of the budget for research.', 'اختيار ما يُتابع على الويب العام وما يُستثنى، وطلب البحث. ويُصرف ذلك من ميزانية البحث.'],
            self::STRATEGY_VIEW_SOURCES => ['strategy', 'View sources and research runs', 'عرض المصادر وعمليات البحث', false, 'Which public pages were read, what was searched for, when, and what could not be read.', 'الصفحات العامة التي قُرئت، وما بُحث عنه ومتى، وما تعذّرت قراءته.'],
            self::STRATEGY_VIEW_FINANCE => ['strategy', 'View finance in the strategic center', 'عرض الأرقام المالية في المركز', true, 'Figures out of the books inside the center: in papers, plans, findings and scores. Each figure also needs the permission it needs everywhere else.', 'الأرقام المأخوذة من الدفاتر داخل المركز: في الدراسات والخطط والملاحظات والدرجات. ولكل رقم أيضاً صلاحيته المطلوبة في غير هذا الموضع.'],
            self::STRATEGY_USE_AI => ['strategy', 'Use the strategic assistant', 'استخدام المساعد الاستراتيجي', false, 'Ask the strategic officer and have finished work put into words. Needs the permission to use the assistant as well.', 'سؤال المسؤول الاستراتيجي وصياغة ما اكتمل من عمل بالكلمات. ويحتاج أيضاً إلى صلاحية استخدام المساعد.'],
            self::STRATEGY_EVALUATE_SOURCES => ['strategy', 'Confirm sources, parties and matches', 'تأكيد المصادر والأطراف والمطابقات', false, 'Say that a public source, a competitor, a supplier or a matched product is really what it was taken for, or turn it down.', 'الحكم بأن مصدراً عاماً أو منافساً أو مورّداً أو منتجاً مطابقاً هو فعلاً ما ظُنّ، أو رفضه.'],
            self::STRATEGY_PREPARE => ['strategy', 'Prepare opportunities, plans and decisions', 'إعداد الفرص والخطط والقرارات', false, 'Draft opportunities, plans, decisions and the tasks that follow from them. Nothing drafted counts until it is approved.', 'صياغة الفرص والخطط والقرارات وما يتبعها من مهام. ولا يُعتدّ بمسودة حتى تُعتمد.'],
            self::STRATEGY_APPROVE => ['strategy', 'Approve strategy', 'اعتماد الاستراتيجية', true, 'Approve a plan, a decision or the next stage of an opportunity, with its budget and its assumptions. Approving one carries nothing out.', 'اعتماد خطة أو قرار أو المرحلة التالية من فرصة، بميزانيتها وافتراضاتها. والاعتماد لا ينفّذ شيئاً.'],
            self::STRATEGY_EXPORT => ['strategy', 'Export from the strategic center', 'تصدير من المركز الاستراتيجي', true, 'Take a paper, a plan, a comparison or a briefing out of here in a file. Needs the permission to export as well.', 'إخراج دراسة أو خطة أو مقارنة أو إحاطة في ملف. ويحتاج أيضاً إلى صلاحية التصدير.'],
            self::STRATEGY_VIEW_PORTFOLIO => ['strategy', 'View several companies side by side', 'عرض عدة شركات جنباً إلى جنب', true, 'The companies this person holds whole, beside one another. Needs the permission to combine companies as well.', 'الشركات التي بين يدي هذا الشخص بكل دفاترها، جنباً إلى جنب. ويحتاج أيضاً إلى صلاحية عرض الشركات مجتمعة.'],
            self::STRATEGY_MANAGE_RESEARCH => ['strategy', 'Manage research budgets and providers', 'إدارة ميزانيات البحث ومزوّديه', true, 'How much research may cost, who provides it, and stopping it.', 'كم يجوز أن يكلّف البحث، ومن يقدّمه، وإيقافه.'],
            self::STRATEGY_ADMINISTER => ['strategy', 'Administer the strategic center', 'إدارة المركز الاستراتيجي', true, 'Turn the center on or off, for everybody and for each company, and set what the officer may do, what is guarded and how much each part of a score weighs.', 'تشغيل المركز أو إيقافه للجميع ولكل شركة، وتحديد ما يجوز للمسؤول الاستراتيجي، وما يُحرس، ووزن كل جزء من الدرجات.'],

            self::WORKFORCE_VIEW => ['workforce', 'View the workforce center', 'عرض مركز القوى العاملة', false, 'Open the AI Workforce Center for the companies this person holds whole: who works there, on what and with which result. Figures and papers inside it ask for their own permissions.', 'فتح مركز القوى العاملة الذكية للشركات التي بيد هذا الشخص كاملة: من يعمل فيها وعلى ماذا وبأي نتيجة. وللأرقام والأوراق داخله صلاحياتها.'],
            self::WORKFORCE_VIEW_GROUP => ['workforce', 'View the office of a group', 'عرض مكتب المجموعة', true, 'The office of several companies, for whoever holds every one of them whole. Needs the permission to view companies together as well.', 'مكتب عدة شركات، لمن بيده كل واحدة منها كاملة. ويحتاج أيضاً إلى صلاحية عرض الشركات مجتمعة.'],
            self::WORKFORCE_USE_AI => ['workforce', 'Talk to employees of the center', 'التحدث مع موظفي المركز', false, 'Have an employee answer and put finished work into words with a model. Needs the permission for the assistant as well.', 'أن يجيب الموظف ويصوغ العمل المنجز بنموذج لغوي. ويحتاج أيضاً إلى صلاحية المساعد.'],
            self::WORKFORCE_ASSIGN => ['workforce', 'Give work to employees', 'إسناد العمل إلى الموظفين', false, 'Give a piece of work to an employee or a colleague, answer its questions, change its direction, pause it and take it back. It is done with the rights of whoever gives it and no others.', 'إسناد عمل إلى موظف أو زميل والإجابة عن أسئلته وتغيير وجهته وإيقافه مؤقتاً واسترداده. ويُنجز بصلاحيات من أسنده وحدها.'],
            self::WORKFORCE_PLAN => ['workforce', 'Plan projects', 'تخطيط المشاريع', false, 'Ask for a plan of several steps, change it and start it.', 'طلب خطة من عدة خطوات وتعديلها وبدء تنفيذها.'],
            self::WORKFORCE_REVIEW => ['workforce', 'Review results', 'مراجعة النتائج', false, 'Accept a result somebody else made, send it back or turn it down.', 'قبول نتيجة أعدّها غيرك أو إعادتها أو رفضها.'],
            self::WORKFORCE_STAFF => ['workforce', 'Prepare employees', 'إعداد الموظفين', false, 'Draft an employee, its duties, skills and limits, and have it tested. Nobody begins to work by this.', 'إعداد مسودة موظف ومهامه ومهاراته وحدوده واختباره. ولا يبدأ أحد العمل بذلك.'],
            self::WORKFORCE_APPOINT => ['workforce', 'Appoint employees', 'تعيين الموظفين', true, 'Approve what an employee may do and let it begin, suspend it and retire it. Whoever wrote a version does not approve it.', 'اعتماد ما يجوز للموظف وبدء عمله وتعليقه وإنهاء خدمته. ومن كتب نسخة لا يعتمدها.'],
            self::WORKFORCE_TRAIN => ['workforce', 'Train employees', 'تدريب الموظفين', false, 'Write exercises, run tests, and turn a correction into a lesson that somebody else adopts.', 'كتابة التمارين وإجراء الاختبارات وتحويل التصحيح إلى درس يعتمده شخص آخر.'],
            self::WORKFORCE_KNOWLEDGE => ['workforce', 'Manage what employees remember', 'إدارة ما يتذكره الموظفون', false, 'See what an office keeps for its employees, correct it, set an end to it and remove it.', 'الاطلاع على ما يحفظه المكتب لموظفيه وتصحيحه وتحديد نهايته وحذفه.'],
            self::WORKFORCE_VIEW_COSTS => ['workforce', 'View what the workforce costs', 'عرض تكلفة القوى العاملة', false, 'What models and research cost for each employee, piece of work and project, and what is left of each budget.', 'ما كلّفته النماذج والبحث لكل موظف وعمل ومشروع، وما بقي من كل ميزانية.'],
            self::WORKFORCE_MANAGE_BUDGETS => ['workforce', 'Manage budgets of the workforce', 'إدارة ميزانيات القوى العاملة', true, 'Set how much an office, a department, an employee or a project may spend. Without a budget nothing that costs money is done.', 'تحديد ما يجوز أن ينفقه مكتب أو قسم أو موظف أو مشروع. وبلا ميزانية لا يُنجز ما يكلّف مالاً.'],
            self::WORKFORCE_SCHEDULE => ['workforce', 'Set schedules of employees', 'جدولة عمل الموظفين', false, 'Set when an employee looks at something by itself, and what it hears of.', 'تحديد متى ينظر الموظف في أمر من تلقاء نفسه وما الذي يُبلَّغ به.'],
            self::WORKFORCE_DESIGN_OFFICE => ['workforce', 'Arrange the office', 'ترتيب المكتب', false, 'Rooms, desks and where everybody sits. It changes nothing in what anybody may do.', 'الغرف والمكاتب ومكان جلوس كل واحد. ولا يغيّر شيئاً مما يجوز لأحد.'],
            self::WORKFORCE_VIEW_AUDIT => ['workforce', 'View the trail of the workforce', 'عرض سجل القوى العاملة', false, 'Who asked for what, what was allowed or refused and why, and what each employee did.', 'من طلب ماذا، وما سُمح به أو رُفض ولماذا، وما فعله كل موظف.'],
            self::WORKFORCE_STOP => ['workforce', 'Stop work', 'إيقاف العمل', false, 'Stop a piece of work, an employee, a department or the whole office at once, and let it go on again.', 'إيقاف عمل أو موظف أو قسم أو المكتب كله فوراً، والسماح بمواصلته.'],
            self::WORKFORCE_GOVERN => ['workforce', 'Govern the workforce', 'حوكمة القوى العاملة', true, 'How much an employee may do by itself, what an office forbids or wants approved, and permissions given for a time.', 'مقدار ما يجوز للموظف من تلقاء نفسه، وما يمنعه المكتب أو يشترط اعتماده، والصلاحيات المؤقتة.'],
            self::WORKFORCE_ADMINISTER => ['workforce', 'Administer the workforce center', 'إدارة مركز القوى العاملة', true, 'Turn the center on or off, for everybody and for each office, and open an office for a company or a group.', 'تشغيل المركز أو إيقافه للجميع ولكل مكتب، وفتح مكتب لشركة أو لمجموعة.'],

            self::ENTERPRISE_VIEW => ['enterprise', 'View connectivity and operational intelligence', 'عرض التكاملات والذكاء التشغيلي', false, 'Open the center for the companies this person holds whole: what is connected, how fresh it is and what was found. Each area and every figure inside it asks for its own permission.', 'فتح المركز للشركات التي بيد هذا الشخص كاملة: ما هو موصول ومدى حداثته وما عُثر عليه. ولكل مجال ورقم داخله صلاحيته.'],
            self::ENTERPRISE_VIEW_MARKETING => ['enterprise', 'View marketing and growth', 'عرض التسويق والنمو', false, 'Campaigns, what they cost and what the platforms claim for themselves, beside what was really sold.', 'الحملات وكلفتها وما تنسبه المنصات إلى نفسها، إلى جانب ما بيع فعلاً.'],
            self::ENTERPRISE_VIEW_COMMERCE => ['enterprise', 'View commerce', 'عرض التجارة', false, 'Orders of the stores, returns, listings and what is left of a sale. Cost and profit ask for their own permissions as well.', 'طلبات المتاجر والمرتجعات والمعروض وما يتبقى من كل بيع. وللتكلفة والربح صلاحياتهما أيضاً.'],
            self::ENTERPRISE_VIEW_CUSTOMERS => ['enterprise', 'View how customers of the stores buy', 'عرض سلوك عملاء المتاجر', false, 'Who comes back, when and what for, as groups. It names nobody: the center keeps no name, address or number of a customer.', 'من يعود ومتى ولأي شيء، في مجموعات. ولا يسمّي أحداً: فالمركز لا يحفظ اسم عميل ولا عنوانه ولا رقمه.'],
            self::ENTERPRISE_VIEW_TREASURY => ['enterprise', 'View payments and treasury', 'عرض المدفوعات والخزينة', false, 'What was collected, what the gateways and carriers still owe and what reached the bank. Balances ask for the permission to view them as well.', 'ما حُصّل وما بقي لدى بوابات الدفع وشركات التوصيل وما وصل إلى البنك. وللأرصدة صلاحية عرضها أيضاً.'],
            self::ENTERPRISE_VIEW_BANK_DETAILS => ['enterprise', 'View the lines of bank statements', 'عرض تفاصيل كشوف البنك', true, 'The text and reference the bank wrote beside each movement. It can name people, so it is given apart.', 'النص والمرجع اللذان كتبهما البنك بجانب كل حركة. وقد يذكران أشخاصاً، ولذلك تُمنح منفصلة.'],
            self::ENTERPRISE_VIEW_SUPPLY => ['enterprise', 'View supply and logistics', 'عرض التوريد والخدمات اللوجستية', false, 'Consignments, parcels, stock in every place, lots with their expiry and what bringing goods in cost.', 'الشحنات والطرود والمخزون في كل مكان والتشغيلات وتواريخ صلاحيتها وكلفة إيصال البضاعة.'],
            self::ENTERPRISE_VIEW_TECHNOLOGY => ['enterprise', 'View technology and subscriptions', 'عرض التقنية والاشتراكات', false, 'Services and whether they were seen running, projects, what clouds, models and tools cost, and the subscribers of a product.', 'الخدمات وهل شوهدت تعمل، والمشاريع، وكلفة السحابة والنماذج والأدوات، ومشتركو المنتج.'],
            self::ENTERPRISE_VIEW_OPERATIONS => ['enterprise', 'View how work runs', 'عرض سير العمل', false, 'The ways work really takes, where it waits, what it costs and what could be saved. It ranks no person.', 'المسارات التي يسلكها العمل فعلاً وأين ينتظر وكم يكلّف وما يمكن توفيره. ولا يرتّب الأشخاص.'],
            self::ENTERPRISE_VIEW_TRUST => ['enterprise', 'View how far the data can be trusted', 'عرض موثوقية البيانات', false, 'Where a figure comes from, how complete and fresh its sources are and where they contradict each other.', 'من أين يأتي الرقم ومدى اكتمال مصادره وحداثتها وأين تتعارض.'],
            self::ENTERPRISE_SIMULATE => ['enterprise', 'Try out changes', 'تجربة السيناريوهات', false, 'Work out what would follow if something were different. It changes no record and nothing outside.', 'حساب ما سيترتب لو تغيّر أمر ما. ولا يغيّر سجلاً ولا شيئاً في الخارج.'],
            self::ENTERPRISE_CONNECT => ['enterprise', 'Connect accounts of providers', 'ربط حسابات المزوّدين', true, 'Enter, renew and take back the right to read an account, bring in files, and pause, stop and disconnect. Everything is only ever read.', 'إدخال حق قراءة حساب وتجديده وسحبه، وإدخال الملفات، والإيقاف المؤقت والإيقاف والفصل. وكل شيء للقراءة فقط.'],
            self::ENTERPRISE_ASSIGN_SOURCES => ['enterprise', 'Say whose a source is', 'إسناد المصادر إلى الشركات', true, 'Give a store, an ad account or a bank account that was found to one company. Everything read from it belongs to that company.', 'إسناد متجر أو حساب إعلاني أو حساب بنكي عُثر عليه إلى شركة واحدة. وكل ما يُقرأ منه يخص تلك الشركة.'],
            self::ENTERPRISE_BUILD_CONNECTORS => ['enterprise', 'Write connectors', 'إعداد الموصلات', true, 'Describe how a system is read and how its fields are understood, and try it out. Nothing written is in force before somebody else approves it.', 'وصف طريقة قراءة نظام وفهم حقوله وتجربتها. ولا يسري ما كُتب قبل أن يعتمده شخص آخر.'],
            self::ENTERPRISE_APPROVE_CONNECTORS => ['enterprise', 'Approve connectors', 'اعتماد الموصلات', true, 'Approve a connector or a change to one that somebody else wrote: where it asks, what it may read and what its fields mean.', 'اعتماد موصل كتبه شخص آخر أو تعديل عليه: أين يسأل وما يجوز له قراءته وما تعنيه حقوله.'],
            self::ENTERPRISE_REPROCESS => ['enterprise', 'Read and play again', 'إعادة القراءة والمعالجة', true, 'Read a span of days again or run what was read through a newer mapping. No fact is doubled by it, and the trail says what changed.', 'إعادة قراءة فترة أو تمرير ما قُرئ على ربط أحدث للحقول. ولا تتكرر به واقعة، ويبيّن السجل ما تغيّر.'],
            self::ENTERPRISE_MATCH => ['enterprise', 'Link what belongs together', 'ربط السجلات المتطابقة', false, 'Say that a product, a customer, a supplier or an order in two sources is the same one, or that it is not, and take that back.', 'تقرير أن منتجاً أو عميلاً أو مورداً أو طلباً في مصدرين واحدٌ أو ليس كذلك، والتراجع عن ذلك.'],
            self::ENTERPRISE_RECONCILE => ['enterprise', 'Settle differences', 'معالجة الفروق', false, 'Explain, accept and reopen what does not agree between orders, payments, payouts, the bank, stock and carriers. No entry is booked by it.', 'تفسير ما لا يتطابق بين الطلبات والمدفوعات والتحويلات والبنك والمخزون وشركات التوصيل، وقبوله وإعادة فتحه. ولا يُقيَّد به قيد.'],
            self::ENTERPRISE_SET_AUTHORITY => ['enterprise', 'Decide which source is believed', 'تحديد المصدر المعتمد', true, 'Propose and approve which source speaks for a kind of figure and since when. Whoever proposed it does not approve it.', 'اقتراح المصدر الذي يُعتمد عليه لنوع من الأرقام ومنذ متى، واعتماده. ومن اقترحه لا يعتمده.'],
            self::ENTERPRISE_IMPROVE => ['enterprise', 'Work on savings and missing revenue', 'متابعة التوفير والإيراد المفقود', false, 'Open what could be saved or was not collected, say what it rests on and see it through. An amount counts as realised only once somebody else verified it.', 'فتح ما يمكن توفيره أو ما لم يُحصَّل، وبيان ما يستند إليه ومتابعته حتى نهايته. ولا يُعدّ المبلغ متحققاً إلا بعد أن يتحقق منه شخص آخر.'],
            self::ENTERPRISE_VERIFY_VALUE => ['enterprise', 'Verify what was really won', 'التحقق من القيمة المحققة', true, 'Confirm what a saving or a recovery that somebody else worked on really brought, after what it cost. A negative result is kept as well.', 'تأكيد ما جلبه فعلاً توفير أو استرداد عمل عليه شخص آخر، بعد خصم كلفته. وتُحفظ النتيجة السلبية أيضاً.'],
            self::ENTERPRISE_PLAN_BUDGETS => ['enterprise', 'Plan budgets and outlooks', 'إعداد الموازنات والتوقعات', false, 'Prepare versions of a budget with its drivers, revisions and commitments. A version counts once somebody else approved it.', 'إعداد نسخ الموازنة بعواملها ومراجعاتها والتزاماتها. ولا يُعتدّ بنسخة حتى يعتمدها شخص آخر.'],
            self::ENTERPRISE_KEEP_TERMS => ['enterprise', 'Keep the terms of contracts', 'متابعة شروط العقود', false, 'Take prices, rebates, service levels and dates out of contracts, confirm them and follow what they oblige both sides to.', 'استخراج الأسعار والخصومات ومستويات الخدمة والمواعيد من العقود وتأكيدها ومتابعة ما تُلزم به الطرفين.'],
            self::ENTERPRISE_KEEP_PROCEDURES => ['enterprise', 'Keep procedures', 'إدارة إجراءات العمل', false, 'Write and review the procedures people and employees of the center follow, and end those that are out of date.', 'كتابة الإجراءات التي يتبعها الأشخاص وموظفو المركز ومراجعتها، وإنهاء ما لم يعد صالحاً.'],
            self::ENTERPRISE_KEEP_CONTINUITY => ['enterprise', 'Plan for when something fails', 'التخطيط لاستمرارية العمل', false, 'Say what the business depends on, how long it may be gone, how it is brought back and what an exercise showed.', 'بيان ما يعتمد عليه العمل وكم يجوز أن يغيب وكيف يُستعاد وما أظهره التمرين.'],
            self::ENTERPRISE_ADMINISTER => ['enterprise', 'Administer the connectivity center', 'إدارة مركز التكاملات', true, 'Turn the center on or off, for everybody and for each company, stop all reading at once and set what is kept how long.', 'تشغيل المركز أو إيقافه للجميع ولكل شركة، وإيقاف كل قراءة فوراً، وتحديد مدة حفظ البيانات.'],
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_keys(self::catalogue());
    }

    /**
     * What people call these permissions. The key is for a program.
     *
     * @param  array<array-key, string>  $keys
     * @return array<string, array{name: string, name_ar: string}>
     */
    public static function namesOf(array $keys): array
    {
        return array_map(
            static fn (array $row): array => ['name' => $row[1], 'name_ar' => $row[2]],
            array_intersect_key(self::catalogue(), array_flip($keys)),
        );
    }

    /**
     * The names to show beside figures declared behind these permissions. A figure of tax takes two,
     * and naming only the one it is declared behind would send a reader for the wrong key.
     *
     * @param  array<array-key, string>  $keys
     * @return array<string, array{name: string, name_ar: string}> by the permission it is declared behind
     */
    public static function namesForFigures(array $keys): array
    {
        $names = [];

        foreach (array_unique($keys) as $key) {
            $needed = self::namesOf(self::figuresNeed($key));

            if ($needed !== []) {
                $names[$key] = ['name' => implode(', ', array_column($needed, 'name')), 'name_ar' => implode('، ', array_column($needed, 'name_ar'))];
            }
        }

        return $names;
    }

    /** @return list<string> */
    public static function sensitive(): array
    {
        return array_keys(array_filter(self::catalogue(), fn (array $p) => $p[3] === true));
    }

    /**
     * The modules the catalogue is grouped into, in the order it lists them.
     *
     * §28 asks the permission matrix to let an administrator "enable or disable modules" — so
     * the grouping has to be something the screen can act on, not a label it invents. It is the
     * first field of each catalogue entry, and this is that field read in order so that the two
     * cannot fall out of step.
     *
     * @return list<string>
     */
    public static function groups(): array
    {
        $seen = [];

        foreach (self::catalogue() as [$group]) {
            $seen[$group] = true;
        }

        return array_keys($seen);
    }
}
