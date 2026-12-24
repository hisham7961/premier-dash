# The data model of V4

What the database holds, whose each row is, what the database itself refuses, and what goes when
something is removed. The migrations under `backend/database/migrations` are the schema; this is the
map of them.

| Question | Where it is answered |
|---|---|
| How an installation is brought to this schema, and back | [UPGRADE.md](../UPGRADE.md) |
| Who may read a row | [ISOLATION_AND_PERMISSIONS.md](ISOLATION_AND_PERMISSIONS.md) |
| How a rule is written, versioned and answered | [RULE_ENGINE_AND_SOURCE_VERSIONING.md](RULE_ENGINE_AND_SOURCE_VERSIONING.md) |
| Which Odoo model is mirrored into which table | [ODOO_INTEGRATION.md](../ODOO_INTEGRATION.md) |

`DesignDocumentsTest` compares sections 3 and 4 with the live schema, both ways: a table that is not
named here fails it, and so does a name that is no table.

---

## 1. A legal entity is not a company

`companies` is a copy of what Odoo holds. Every row names the account it was read from and Odoo's own
number, and neither may be missing. So a company somebody only plans to form, or one whose books are
kept by an accountant or in a spreadsheet, cannot be a row there.

`legal_entities` holds the legal person. `legal_entity_companies` says that one company in Odoo and one
legal person are the same business.

- A link starts as `proposed` and opens nothing. Only `verified`, which names who confirmed it and
  when, gives anybody access or figures.
- One company in Odoo belongs to at most one legal entity at a time
  (`legal_entity_companies_one_live_per_company`).
- One legal entity may have companies in two Odoo accounts. Nothing is ever added up across them.
- `legal_entities.kind` is `registered` or `planned`. A planned one can have no registration or tax
  number (`legal_entities_planned_is_unregistered`).
- An entity with no company in Odoo can bring its own books from a file
  (`legal_accounting_imports`, `legal_accounting_entries`). They are kept apart from the mirror.

## 2. Whose a row is

| The row carries | It belongs to | Held by |
|---|---|---|
| `legal_entity_id`, never empty | one legal person | the scope `LegalEntityScoped` on the model |
| `company_id`, never empty | the books of one company | the scope `CompanyScoped` on the model |
| both, never empty | one legal person, about one set of its books: filings, tax payments, product files, recalls | the scope of the entity, and the company's as well where the model carries it |
| `legal_entity_id`, and `company_id` that may be empty | one legal person; the company says out of which books it came, where that is known | the scope of the entity |
| `scope_kind` with the key it names | the whole group, one company or one legal person; a CHECK holds the kind and the key together | `ApprovalScope`, `TaskScope`, `GuardrailScope` |
| `user_id`, never empty | one person | the query, with a test that asks for somebody else's |
| `jurisdiction_id`, and none of the above | nobody: it is about the law | nothing, because it is public |

`EveryTableIsIsolatedTest` starts from the database. A table that its own model does not hold has to be
written down there, with what holds it instead and the test that shows it.

A record of one legal person may not point at a record of another. Most keys between two tables of the
center are made of two columns, the number and `legal_entity_id`
(`FOREIGN KEY (legal_case_id, legal_entity_id) REFERENCES legal_cases (id, legal_entity_id)`), and the
database refuses the mix. The others hold the number alone; there the service that writes the row looks
the other record up under the same entity first, as `LegalCostEntries`, `ControlRegister` and
`CrossBorderRecords` do. A new key is made of two columns.

## 3. The tables V4 added

| What | Tables |
|---|---|
| The legal person and what is known of it, each fact with its dates and where it came from | `legal_entities`, `legal_entity_companies`, `legal_entity_facts`, `legal_entity_establishments`, `legal_entity_registrations`, `legal_entity_changes`, `legal_onboardings` |
| What its owners decided, and apart from it what an authority did about that | `legal_governance_acts`, `legal_governance_act_registrations`, `legal_governance_outcomes`, `legal_dividend_payments` |
| Forming, closing, selling and merging a company, and asking a bank for an account | `legal_lifecycle_cases`, `legal_lifecycle_stages`, `legal_entity_successions`, `legal_bank_openings` |
| Books a company keeps here | `legal_accounting_imports`, `legal_accounting_entries`, `legal_book_rules`, `legal_book_sensitive_accounts` |
| How far those books are known to be complete: what is expected, what papers show, what is missing, and who said that a month is complete | `legal_book_expectations`, `legal_book_balances`, `legal_book_gaps`, `legal_book_attestations`, `legal_book_earlier_closes` |
| Who was let in by name, and advisers from outside | `user_legal_entity_access`, `adviser_assignments`, `advisor_invitations`, `advisor_account_events`, `advisor_standings`, `legal_advice_requests`, `legal_advice_reviews`, `legal_advice_notes` |
| A permission given to one person for one company, or for the books of one legal entity, and an account given back to somebody who lost their second factor | `user_company_permissions`, `user_entity_permissions`, `account_recoveries` |
| Rooms of papers opened to somebody outside | `legal_data_rooms`, `legal_data_room_documents`, `legal_data_room_links` |
| Places, their authorities, their holidays and the exchange rates they publish | `jurisdictions`, `legal_authorities`, `legal_holiday_years`, `legal_holidays`, `legal_exchange_rate_lists`, `legal_exchange_rates` |
| Which parts of the center are on, for everybody, for a place and for one entity: how it is, and each decision | `legal_module_switches`, `legal_module_decisions`, `legal_entity_module_switches`, `legal_entity_module_decisions` |
| Where the law is read: the place, the accepted words, what was fetched, who compared a text with its original, and what changed | `legal_sources`, `legal_source_versions`, `legal_source_texts`, `legal_source_checks`, `legal_text_comparisons`, `legal_source_changes`, `legal_evidence_requests`, `legal_change_recommendations`, `legal_change_suggestions` |
| Packs of rules, their versions and their trials | `country_packs`, `country_pack_versions`, `country_pack_dry_runs`, `legal_rules`, `legal_rule_versions`, `legal_rule_version_sources`, `legal_rule_merge_reviews` |
| Looking for where the law is published, and drafts of rules a model writes out of a stored text | `legal_source_searches`, `legal_source_finds`, `legal_rule_research_runs`, `legal_rule_research_texts`, `legal_rule_research_proposals` |
| Tax treaties | `tax_treaties`, `tax_treaty_parties`, `tax_treaty_versions`, `tax_treaty_rates` |
| What an authority publishes to file with | `legal_form_definitions`, `legal_form_layouts`, `legal_form_layout_files`, `legal_taxonomies`, `legal_taxonomy_files`, `legal_taxonomy_mappings`, `legal_filing_endpoints` |
| What one entity owes, why, what shows it was met, and what a person said against the platform | `legal_obligations`, `legal_obligation_contributions`, `legal_obligation_evaluations`, `legal_obligation_evidence`, `legal_obligation_exceptions`, `legal_obligation_overrides`, `legal_obligation_escalations` |
| Taxes: what is expected, claimed, came out, was assessed or written off, was paid and was asked back | `legal_tax_provisions`, `legal_tax_credits`, `legal_tax_period_results`, `legal_tax_adjustments`, `legal_tax_liability_events`, `legal_tax_place_figures`, `legal_tax_payments`, `legal_tax_refund_claims`, `legal_tax_refund_steps`, `legal_tax_book_entries` |
| Filings, their documents and what the authority answered | `legal_filings`, `legal_filing_artifacts`, `legal_filing_submissions` |
| Closing a period of one company's books | `legal_closing_periods`, `legal_closing_checklist_items`, `legal_closing_blockers`, `legal_closing_explanations`, `legal_closing_exceptions`, `legal_closing_versions`, `legal_closing_documents`, `legal_closing_packages` |
| A group's books added together: who is in it, its policies and accounts, what is matched or adjusted, and each run | `consolidation_groups`, `consolidation_group_companies`, `consolidation_structures`, `consolidation_members`, `consolidation_policies`, `consolidation_charts`, `consolidation_accounts`, `consolidation_mappings`, `consolidation_contacts`, `consolidation_pair_rulings`, `consolidation_matches`, `consolidation_adjustments`, `consolidation_adjustment_lines`, `consolidation_runs`, `consolidation_run_companies`, `consolidation_run_lines`, `consolidation_run_parts`, `consolidation_run_rates` |
| Looking back over an entity's history | `legal_audit_runs`, `legal_audit_periods`, `legal_audit_findings`, `legal_audit_remediation_requests` |
| Checking one company's books | `books_audit_methods`, `books_audit_sweeps`, `books_audit_units`, `books_audit_findings`, `account_roles` |
| Risks, what they could cost, disputes and legal costs | `legal_risks`, `legal_risk_evidence`, `legal_risk_changes`, `legal_risk_fines`, `legal_penalty_estimates`, `legal_cases`, `legal_case_risks`, `legal_case_changes`, `legal_costs` |
| Papers, what was read out of them, and why one is held or retired | `legal_documents`, `legal_document_links`, `legal_document_extractions`, `legal_document_findings`, `legal_document_decisions` |
| The words of a contract in work, version by version | `legal_contract_texts`, `legal_contract_text_versions` |
| Letters from and to an authority | `legal_correspondence`, `legal_correspondence_events`, `legal_correspondence_drafts`, `legal_correspondence_requirements`, `company_mailboxes` |
| Trade over a border | `cross_border_facts`, `cross_border_presences`, `cross_border_determinations`, `supply_classifications` |
| Related parties and what they agreed | `related_parties`, `related_party_facts`, `intercompany_relationships`, `intercompany_arrangements`, `intercompany_arrangement_entries`, `intercompany_arrangement_evidence`, `intercompany_allocation_shares`, `intercompany_links`, `transfer_pricing_workpapers` |
| A product's file in each market | `product_compliance_profiles`, `product_compliance_records`, `product_classifications`, `product_labels`, `product_claims`, `product_claim_verdicts`, `product_formulations`, `product_formulation_ingredients`, `product_import_restrictions`, `product_safety_documents`, `product_parties`, `product_market_parties`, `product_sites`, `product_site_certificates`, `product_site_certificate_coverages` |
| Harm reports and recalls | `product_adverse_events`, `product_adverse_event_changes`, `product_recalls`, `product_recall_batches`, `product_recall_markets`, `product_recall_events`, `product_recall_texts` |
| The compliance registers: entries, requirements, controls, workflows, notices | `compliance_records`, `compliance_record_readings`, `compliance_record_amounts`, `compliance_record_deadlines`, `compliance_record_links`, `compliance_requirements`, `compliance_requirement_controls`, `compliance_assessments`, `compliance_evidence`, `compliance_controls`, `compliance_control_tests`, `compliance_control_exceptions`, `compliance_workflows`, `compliance_workflow_steps`, `compliance_workflow_runs`, `compliance_workflow_run_steps`, `compliance_notices`, `compliance_report_definitions` |
| Sanctions lists and who was looked up in them | `sanctions_list_versions`, `sanctions_list_entries`, `sanctions_screening_runs`, `sanctions_potential_matches` |
| Comparing places and supposing a change | `expansion_studies`, `expansion_facts`, `what_if_scenario_runs` |
| Work on a schedule, what it found and what now has to be read again | `legal_monitoring_runs`, `legal_monitoring_findings`, `legal_change_impacts`, `legal_restatements`, `legal_standing_tasks`, `legal_work_failures` |
| Guardrails: the policy, its versions, each answer and each release | `legal_guardrail_policies`, `legal_guardrail_policy_versions`, `legal_guardrail_decisions`, `legal_guardrail_releases` |
| The assistant working on its own, and the executives' review | `legal_officer_mandates`, `legal_officer_runs`, `legal_officer_steps`, `legal_officer_items`, `legal_officer_proposals`, `legal_executive_runs`, `legal_executive_steps` |
| What was tried or done outside the platform | `legal_outward_attempts`, `legal_outward_outcomes` |
| Shared by every module: approvals, tasks, stored calculations | `approvals`, `approval_events`, `tasks`, `calculation_artifacts` |
| More of what Odoo recorded | `bank_statements`, `bank_statement_lines`, `document_papers` |
| The platform itself | `odoo_authorized_hosts`, `odoo_authorized_host_ports`, `company_tax_setting_versions`, `platform_integrations`, `platform_error_groups`, `platform_error_events`, `locales`, `locale_messages`, `federated_identities`, `notification_deliveries`, `audit_seals` |

What a row of a table means is the first sentence of its model in `backend/app/Models`. Two have no
model: `audit_seals` and `tax_treaty_parties`. `expansion_comparable_jurisdictions` is a view and no table:
the places a study may compare.

## 4. The tables that were there before

The center reads these and has no copy of any of them (`LegalSchemaScopeTest`,
`SharedServicesAreNotCopiedTest`).

| What | Tables |
|---|---|
| The mirror of Odoo, written by synchronisation and by nothing else | `companies`, `partners`, `products`, `product_categories`, `product_company_costs`, `units_of_measure`, `currencies`, `currency_rates`, `taxes`, `tax_groups`, `fiscal_positions`, `journals`, `accounting_accounts`, `accounting_entries`, `accounting_entry_lines`, `accounting_reconciliations`, `invoices`, `invoice_items`, `invoice_taxes`, `payments`, `sales_orders`, `sales_order_items`, `purchase_orders`, `purchase_order_items`, `warehouses`, `inventory_locations`, `inventory_lots`, `inventory_balances`, `inventory_movements`, `shipments`, `subscription_plans` |
| Worked out from it | `currency_rate_days`, `currency_rate_calendar_state`, `subscription_observations`, `subscription_observation_runs` |
| The connection and how each reading went | `odoo_connections`, `odoo_host_approvals`, `odoo_private_destinations`, `odoo_capabilities`, `sync_runs`, `sync_jobs`, `sync_checkpoints`, `sync_errors`, `sync_completeness_checks`, `reconciliation_runs`, `reconciliation_checks`, `quality_findings_kept` |
| People and what they may do | `users`, `roles`, `permissions`, `permission_role`, `permission_user`, `user_company_access`, `user_preferences`, `device_tokens`, `personal_access_tokens`, `password_reset_tokens`, `sessions`, `audit_logs` |
| What the business entered | `company_business_activities`, `company_tax_settings`, `tax_category_assignments`, `expense_account_categories`, `expense_kind_classifications`, `revenue_account_categories`, `product_brands`, `product_brand_mappings`, `sales_targets`, `budgets`, `budget_plans`, `cash_flow_assumptions`, `inventory_thresholds`, `reorder_decisions`, `insight_decisions`, `notification_rules` |
| What somebody saved, asked for or was told | `dashboards`, `saved_analyses`, `report_exports`, `report_schedules`, `what_if_scenarios`, `notifications` |
| Which turn of unattended work was taken, for whom and how it ended | `work_turns` |
| The assistant | `ai_providers`, `ai_models`, `ai_routing_profiles`, `ai_routing_steps`, `ai_budgets`, `ai_spend`, `ai_conversations`, `ai_messages`, `ai_message_sources`, `ai_message_attachments`, `ai_attachments`, `ai_benchmark_cases`, `ai_benchmark_runs` |
| Set-up, and the framework's own | `app_settings`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations` |

No column of these was renamed or removed. What V4 added to them:

| Table | Added | For |
|---|---|---|
| `ai_attachments` | `legal_entity_id`, `closing_period_id`, `legal_source_id`, `encryption`, `scan_state` and what the scanner said | The one store of files. A file belongs to exactly one of a conversation, a legal entity, a close or a source (`ai_attachments_has_exactly_one_owner`) |
| `audit_logs` | `legal_entity_id`, `seal` | Who may read an entry about a legal person, and whether it was changed since |
| `ai_conversations`, `ai_messages`, `ai_message_sources` | the legal entities an answer rested on, which specialist gave it and why, the state of its legal basis | An answer is withheld when the reader has lost one of them |
| `notifications` | `legal_entity_id`, `level`, the acknowledgement, what it takes to read it, `matter` | A notice about a legal person |
| `report_exports` | `artifact_class`, `content_sha256`, `validation`, `held_for`, `held_at`, `encryption` | What a file is, and whether something relies on it |
| `what_if_scenarios` | the legal supposition, the rules and treaties it was answered with, its approval | Legal scenarios beside the financial ones |
| `users`, `device_tokens` | who made an account and who set its password last, the day a recovery began, the sign-in a phone is told under | Who may be the second person at a gate, and giving an account back |
| `ai_models`, `currency_rates`, `report_schedules` | the price of a search of the web, the rate as it was given, a reason in Arabic | |
| `report_schedules` | since when it waits for its turn, the day the last one was due, how often one was begun | A turn that was missed is made up for once and says so |
| `odoo_connections`, `odoo_capabilities` | the protocol, how it was chosen, what each protocol answered, the capability ladder | [ODOO_COMPATIBILITY_MATRIX.md](../v3/ODOO_COMPATIBILITY_MATRIX.md) |
| `invoice_items`, `sync_jobs`, `sync_runs` | the kind of line, down payments, what a reading refused and why it stopped | The mirror's own accuracy |

## 5. How a row is written

- **Two clocks.** `effective_from` and `effective_to` say when something was so in law. `recorded_at`,
  `decided_at` and the like say when the platform was told. A question about a day in the past is
  answered with what applied on that day.
- **Where it came from.** `provenance` is `observed`, `asserted`, `verified` or `ai_proposed` on most
  records. A figure for `confidence` may stand only on a proposal. A proposal is never counted as a
  fact, and a CHECK says so where it would do harm: a risk that a model proposed cannot be established
  (`legal_risks_a_proposal_is_never_established`).
- **What was decided is not corrected in place.** A new row supersedes it (`superseded_by_id`), or it is
  withdrawn with a reason. The old row stays readable.
- **Unknown is a value.** `legal_obligations.applicability` is `yes`, `no`, `exempt` or `unknown`, and an
  unknown one cannot be marked as met (`legal_obligations_unknown_is_not_a_clean_bill`).
  `jurisdictions.coverage_status` starts at `unknown`.
- **Money** is `numeric` with its currency on the same row, or on the row it hangs from. No column V4
  added is a floating point number.
- **A closed list of words is a CHECK**, and the same list is a constant in PHP.
  `StatusVocabularyCoverageTest` and its neighbours hold the two together with the words both clients
  show.
- **A digest** is lower-case SHA-256, and a CHECK holds its shape.

## 6. What the database refuses by itself

The services check all of this first and answer in words. The triggers and constraints are for whatever
does not come through a service.

| Rule | Where it stands |
|---|---|
| The audit trail is only added to. Removing an account or a company takes its key off an entry and nothing else | `premier_audit_is_only_added_to` on `audit_logs` and `audit_seals` |
| A stored file keeps its bytes: its hash cannot change, and it cannot be pointed at another file | `ai_attachments_original_is_immutable` |
| Nothing under a legal hold is deleted: the paper, its file, the words read out of it, the evidence of an obligation | `legal_documents_hold_refuses_delete`, `ai_attachments_hold_keeps_the_bytes`, `legal_document_extractions_hold_keeps_the_words`, `premier_obligation_evidence_on_hold` |
| An accepted text of the law is never edited or deleted, and a source has one accepted text for each day one begins | `premier_legal_source_version_is_immutable`, `legal_source_versions_one_accepted_per_date` |
| A rule in force is never edited. To come into force it needs an approval, a reviewer, a case it must pass and, unless its pack is marked as test data, a cited text somebody accepted. A model's proposal cannot be in force | `premier_rule_version_is_immutable`, `premier_rule_version_cites_its_source`, `legal_rule_versions_active_is_approved`, `legal_rule_versions_active_has_a_case`, `legal_rule_versions_ai_cannot_activate` |
| An obligation is met only with accepted evidence, and exempt only with a full exemption that still stands. A person's own judgement can never say that it is met | `premier_obligation_compliant_has_evidence`, `premier_obligation_exempt_has_an_exception`, `legal_obligation_overrides_never_a_clean_bill` |
| A due date names the version of the rule that set it, or the fact or paper it was read from | `legal_obligations_due_date_names_its_rule` |
| An approved tax figure is superseded or taken off with a reason, never edited or deleted. Two provisions, or two results, of one tax cannot stand for one day | `premier_tax_ledger_entry_is_immutable`, `premier_tax_ledger_entry_is_undeletable`, `legal_tax_provisions_one_carried_per_day`, `legal_tax_period_results_one_carried_per_day` |
| A correction, a decision about a fine, an assessment, a decision about a part of the center, and each signed version of a close are only added to | `premier_a_kept_record_is_not_deleted`, `premier_correction_is_kept`, `premier_fine_is_kept`, `premier_a_close_is_kept_as_it_was_signed` |
| A pack is not published on a text nobody compared with its original, and a model's draft of a rule stands on words that are in the stored text | `premier_pack_version_rests_on_compared_texts`, `premier_research_stands_on_the_stored_text` |
| An exchange rate of an authority stays as it was decided | `premier_a_decided_exchange_rate_is_kept` |
| A payment and a refund stay as they were recorded | `premier_tax_settlement_is_kept` |
| A recorded act of the owners needs an approval of exactly its words, is never rewritten, and cannot be dated in the future | `premier_governance_act_approval_is_real`, `premier_governance_act_is_frozen`, `premier_governance_act_is_not_future_dated` |
| A planned company becomes a registered one, changes its state or is dissolved only behind a recorded act; dissolution also needs the authority's registration of it and no open registration left | `premier_entity_legal_existence_names_an_act`, `premier_entity_lifecycle_follows_an_act`, `premier_entity_dissolution_ends_its_registrations` |
| One running registration for one tax in one place on one day | `legal_entity_registrations_one_per_tax_and_day` |
| An approval is decided by somebody and used only after it was given. One approval lets one thing out of the platform, once | `approvals_decision_is_attributed`, `approvals_consumption_follows_approval`, `legal_outward_attempts_an_approval_goes_out_once` |
| A guardrail's answer and a version of its policy are never edited | `premier_guardrail_decision_is_history`, `premier_guardrail_version_is_frozen` |
| Whoever tested a control cannot close its failure | `compliance_control_exceptions_a_closer_is_not_the_tester` |
| An export counts as an accepted submission only when the acceptance is on record | `report_exports_accepted_names_an_acceptance` |
| One person's access to one entity does not overlap itself, and an adviser's always ends | `user_legal_entity_access_one_at_a_time`, `user_legal_entity_access_advisor_ends_check` |

## 7. What goes when something is removed

| Removed | What happens |
|---|---|
| A person's account | It is closed and the row stays, so that the trail still names who did what. Were the row itself deleted, a key that says who did something would become empty and the record would stay; a few keys refuse, where a record without its person says nothing (an adviser's review, a comparison of a text, who owns a repeating task); and what was only that person's goes: their grants, licences, invitations, linked sign-ins and runs of a scenario |
| A legal entity | No page and no address deletes one. `php artisan premier:bring-in-companies --undo` removes those it made itself, where nobody has worked on them since. The database refuses while a product file, a related party, an arrangement, a border record, an import, a bank request or a lifecycle case hangs from one, and would delete the rest with it |
| A place or an authority | Refused while anything names it. `JurisdictionRetention` counts what does, on every path that uses the models |
| The data of an Odoo account | `ConnectionRetention` refuses while legal evidence rests on its rows, and names it; a company on the list of a consolidated group is such evidence. Otherwise the mirror goes, and with each company what belongs to its books: see section 9 |
| A paper | Its file and the words read out of it go once the day somebody set for it has passed (`premier:prune-legal-documents`). The record stays, with its hash. A hold stops it, and so does an open letter that rests on it. With no day set it is kept |

## 8. When two records may be the same

Nothing is merged or guessed. A person decides, and the decision has a name on it.

| Conflict | What happens |
|---|---|
| Two entities with one registration number on one register | Refused with a sentence that names the other one where the reader may open it (`already_registered_in_that_country`), and by `legal_entities_registration_unique` |
| A planned entity with a registration or tax number | Refused by `LegalEntityDirectory::problemsWith()` and by the database |
| Two entities for one company in Odoo | Refused by `LegalEntityDirectory::propose()` and by the database |
| An entity that looks like one already here, by number or by name | Shown before saving, as a question (`IdentityConflicts::for()`) |
| Two rules that ask for the same filing | Both obligations stand until a person has decided (`legal_rule_merge_reviews`) |
| Companies in Odoo with no legal entity after an upgrade | `php artisan premier:bring-in-companies` lists them, and with `--write` makes the records with links that wait to be confirmed |

## 9. What is open

- **Removing the data of an Odoo account names less than it removes.** With a company go its closes with
  their versions, exceptions and packages, the findings of the books audit, account roles, stored calculations, and the
  approvals, tasks and guardrail policies made for that company. `ConnectionRetention::inventory()`
  counts none of these, so the screen that asks before removing does not name them.
- **Rules put in force before cases were asked for** keep standing without one
  (`legal_rule_versions_active_has_a_case` is `NOT VALID`). Their next version needs a case.
- **Three checks on risks spare what was there before them** in the same way: a closing without an
  approval, and the two on the answer of a risk's condition.

## 10. Adding a table

1. Decide whose a row is, with section 2, and give the model that scope.
2. Name every key by hand where the table's name is long: PostgreSQL cuts names at 63 characters.
3. Write `down()` so that it works with records in place, and rehearse both ways on your own database.
   A migration that can only half go back is named in [UPGRADE.md](../UPGRADE.md) §6.
4. A new permission is written into a database in use by its own migration, given to nobody.
5. If the table names a place, an authority or an Odoo account, name it in `JurisdictionRetention` or
   `ConnectionRetention`.
6. Name the table in section 3.

The tests that fail when a step is missed: `EveryTableIsIsolatedTest`, `LegalSchemaScopeTest`,
`JurisdictionRetentionTest`, `ConnectionRetentionTest` (in `tests/Feature`), `SchemaColumnUseTest`, `DesignDocumentsTest`.
