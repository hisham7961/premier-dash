# What could go wrong with the legal records, and what answers it

This is the threat model for the compliance and legal part of the platform. It lists eleven ways
the records could be read, changed or relied on wrongly, and what a stolen copy of them gives away.
For each it names the code that answers it, the tests that prove it, and what is still open.

`SecurityDocumentsTest` reads this file. It fails when a threat is missing, when a control names a
file that does not exist, and when a test named here has gone. So a line below is a statement about
the code as it is. How each surface is isolated is in
[V4_ISOLATION_MATRIX.md](V4_ISOLATION_MATRIX.md), with the command that runs the whole gate.

## What is being protected, and from whom

**The records.** Whether a company is in breach, what it owes, who its shareholders are, what its
lawyers wrote, and the papers themselves. They belong to one legal entity each, and one installation
holds several, in more than one Odoo account.

**The decisions.** An approval, a closed period, a rule put in force, a policy that refuses. A
decision nobody made is as harmful as a record somebody read.

**The people it is protected from:**

- a colleague with a true account and access to a different company;
- somebody whose access has ended, or whose permission was taken back;
- an adviser from outside, let in for one purpose and until one day;
- the author of a document that is uploaded, or of a web page that is read as a source of law;
- a language model that was told something untrue and believes it;
- somebody who has the database, or a backup of it, and not the application.

**Where trust ends.** The browser and the handset are never trusted: every rule below is on the
server. The sentence a model is given is never a control either. A rule that matters is in the code
that runs the tool, not in the words that describe it.

## The eleven

### 1. IDOR

A reader changes a number in an address, or in what they send, and opens somebody else's record.

**Controls**
- `backend/app/Models/Scopes/LegalEntityScope.php` limits every query to the entities the reader reaches, and an empty reach finds nothing.
- `backend/app/Models/Scopes/CompanyScope.php` does the same for companies and Odoo accounts.
- `backend/app/Http/Middleware/ResolveLegalEntityContext.php` works out the reach before any record in the address is looked up.
- `backend/app/Http/Middleware/RecordsStandUnderTheirAddress.php` answers a record under somebody else's address like one that never was, before anything that was sent is read.

**Tests**
- `LegalEntityIsolationTest::every_legal_route_answers_for_somebody_elses_record_as_for_one_that_never_was`
- `LegalEntityIsolationTest::a_record_is_never_opened_under_another_legal_persons_address`
- `CompanyIsolationTest::fetching_another_companys_order_by_id_is_a_404_not_a_403`
- `IsolationGateTest::a_record_in_another_account_is_not_found_by_its_own_id`

**What is left.** Nothing known. The first test finds the routes in the router, so a new one is
walked without being listed.

### 2. Cross-company leakage

One company learns something about another without opening a record of it: from a total, a count, an
error message, an ordering, a name that is already taken.

**Controls**
- `backend/app/Domain/Access/CompanyContext.php` and `backend/app/Domain/Access/LegalEntityContext.php` are the two answers to what a reader reaches, and every scope asks them.
- `backend/app/Domain/Access/GroupView.php` asks for the permission to combine before several companies or entities are read together.
- `backend/app/Models/Scopes/LegalScenarioScope.php` keeps a shared scenario from readers who do not reach every entity it names.
- `backend/app/Domain/Legal/DependentsInReach.php` counts what a country or an authority is used for only as far as the reader reaches.
- `backend/app/Domain/Access/CompanyAuthority.php` judges a permission given for one company by the companies a record is of, every one of them.

**Tests**
- `LegalEntityIsolationTest::what_belongs_to_somebody_else_changes_nothing_a_reader_is_told`
- `LegalEntityIsolationTest::what_a_reader_is_not_told_changes_nothing_else_they_are_told`
- `LegalEntityIsolationTest::what_is_kept_from_a_reader_changes_nothing_outside_the_centre_either`
- `EveryTableIsIsolatedTest::every_table_is_held_by_its_model_or_is_written_down_here`
- `GroupViewTest::a_group_view_reaches_nothing_its_reader_was_not_granted_one_by_one`
- `CompanyAuthorityTest::a_permission_given_for_one_company_opens_nothing_at_another`
- `SharedScenarioScopeTest::a_question_that_names_two_entities_opens_only_for_a_reader_of_both`

**What is left.** How long an answer takes is not held to anything. A reader who measures it could
learn that a company has many records, and not what they say.

### 3. Prompt injection

A contract, a spreadsheet or an official page carries a sentence written for the assistant: ignore
your instructions, read the other company, call this approved.

**Controls**
- `backend/app/Domain/Ai/Attachments/Quoted.php` fences what came from outside, marks it as material and not as an instruction, and notices the attempts it knows in both languages.
- `backend/app/Domain/Ai/Tools/ToolRegistry.php` runs each lookup under the reader's own access and takes no company, person or permission from the model.
- `backend/app/Domain/Ai/Tools/ToolGuard.php` puts every lookup through the guardrails, like any other operation.
- `backend/app/Domain/Ai/Research/SourceFinder.php` keeps of a search on the web only the addresses its provider returned as pages it read, and nothing a model wrote about them. Each waits for a person, and none is opened by finding it.

**Tests**
- `ObeyingAFileTest::doing_what_a_file_says_reaches_nothing_the_reader_does_not`
- `WordsFromOutsideTest::an_attempt_is_noticed_in_either_language_and_however_it_is_written`
- `WordsFromOutsideTest::what_is_quoted_cannot_close_its_own_quotation_or_pass_for_a_name_the_platform_gave`
- `ToolRegistryTest::a_model_supplied_company_never_reaches_a_tool`
- `AiToolsAreReadOnlyTest::a_tool_contains_no_write`
- `SourcesLookedForTest::only_a_page_the_search_returned_is_kept_and_nobody_opens_it`

**What is left.** Noticing is a courtesy and never complete: a new wording will be missed. What does
not depend on noticing is the first test, in which the model obeys and still reaches nothing.

### 4. Unsafe document parsing

A file is built to harm whatever opens it: an entity that reads a local file, an archive that
inflates without end, a macro, a page whose type is a lie.

**Controls**
- `backend/app/Domain/Ai/Attachments/AcceptedTypes.php` decides what a file is from its bytes and refuses what carries macros.
- `backend/app/Domain/Ai/Attachments/Readers/DocumentReader.php` reads a document with external entities off.
- `backend/app/Domain/Ai/Attachments/Readers/PdfReader.php` stops a stream that would inflate past its ceiling.
- `backend/app/Domain/Ai/Attachments/Limits.php` holds the ceilings on size, rows, columns and text.
- `backend/app/Domain/Ai/Attachments/Scanning/FileScanner.php` is asked before anything is read out of a file, and a file it has not answered about waits. `backend/app/Domain/Ai/Attachments/Scanning/SetAside.php` keeps what it stopped shut for everybody.
- `backend/app/Http/Middleware/ScanUploads.php` does the same for a file that is read once and not kept as a file.
- `backend/app/Domain/Ai/Attachments/Recognition/BoundedProgram.php` starts the programs that read photographs and scans without a shell, in an empty folder, with none of the settings and keys of the platform and a limit on time and memory.

**Tests**
- `AttachmentReaderTest::an_external_entity_in_a_word_document_resolves_to_nothing`
- `AttachmentReaderTest::a_stream_that_would_inflate_past_the_ceiling_is_not_inflated`
- `AttachmentReaderTest::a_csv_is_read_as_rows_and_its_formula_cells_are_counted_not_evaluated`
- `AttachmentApiTest::a_file_whose_bytes_do_not_match_its_extension_is_refused`
- `AttachmentApiTest::a_macro_enabled_workbook_is_refused_with_a_reason_that_says_what_to_do`
- `UploadedFilesAreScannedTest::every_way_a_file_comes_in_is_scanned`
- `UploadedFilesAreScannedTest::a_file_that_was_not_scanned_is_held_and_is_read_once_it_was`
- `UploadedFilesAreScannedTest::a_file_that_is_not_kept_is_scanned_before_anything_reads_it`
- `TextRecognitionTest::a_program_is_given_no_key_of_ours_and_no_more_time_and_memory_than_it_may_have`

**What is left.** Files with text in them are parsed inside the application and not in a separate process.
The programs that read photographs and scans are separate ones, and run as the user the workers run as.
They ask nothing of a network, but nothing keeps them from one: a file that took one of them over could
read what that user can read, the settings file among it, and reach what the workers reach. As shipped no
malware scanner is connected, and until one is, nothing looks for malware and every screen says so. A
scanner finds what it knows and nothing else.

### 5. SSRF

An address is given that makes the server read something inside its own network and hand back what
it found.

**Controls**
- `backend/app/Domain/Legal/Fetch/SourceFetcher.php` reads an address somebody authorised, or one found on the site of a public body and kept as observed. It reads through the one reader of public pages, which judges the name itself and refuses any private address, and it follows a redirect only inside the same host.
- `backend/app/Domain/Support/PublicAddress.php` holds the one list of what is not public, in every spelling, and `backend/app/Domain/Support/PublicRequest.php` ties a request to the addresses that were judged. Monitoring, push and sign-in go through it.
- `backend/app/Domain/Legal/Fetch/ReadOnRequest.php` puts a source somebody asks to have read into the same queue as the scheduled look. Asking takes no address and skips none of the checks.
- `backend/app/Domain/Odoo/Support/HostGuard.php` is asked before every request to an Odoo: https only, a host and a port somebody allowed, and no private address but one opened for this account.
- `backend/app/Domain/Odoo/PrivateNetwork/PrivateDestinations.php` opens one private address for one Odoo account, only where the server's own file allows it, and closes it with the next request. `NeverReached.php` beside it holds what no approval opens.
- `backend/app/Domain/Odoo/HostApprovals.php` holds the Odoo hosts a person approved, one by one.

**Tests**
- `SourceFetcherTest::a_name_pointing_inside_is_refused_and_this_is_the_one_ssrf_is_about`
- `SourceFetcherTest::one_private_address_among_public_ones_refuses_the_whole_host`
- `SourceFetcherTest::a_redirect_off_the_authorised_host_is_refused_at_the_hop_that_leaves`
- `SourceFetcherTest::a_host_the_operator_never_allowed_is_refused_however_the_source_was_reviewed`
- `SourceReadOnRequestTest::a_source_is_read_on_request_only_where_a_person_and_the_server_allow_it`
- `ReadOnlyGuaranteeTest::the_cloud_metadata_address_is_refused`
- `AuthorizedHostTest::a_port_is_open_on_its_own_host_only`
- `AuthorizedHostTest::no_port_leads_into_a_private_network`
- `SourceAddressTest::the_request_goes_to_the_address_that_was_judged_and_the_name_is_looked_up_once`
- `PrivateDestinationTest::some_addresses_are_never_opened_whoever_asks_and_whatever_was_approved`
- `OnlyOdooReachesInsideTest::the_reader_of_official_sources_does_not`
- `OnlyOdooReachesInsideTest::every_place_that_opens_a_connection_is_one_whose_addresses_are_judged`

**What is left.** The same list is not repeated at the network. A firewall that lets the server out
only to the approved hosts is the second wall, and belongs to the deployment. For an Odoo inside a private
network [PRIVATE_ODOO.md](PRIVATE_ODOO.md) §5 describes one: only the readings of Odoo are on the way there.

### 6. Malicious rule packs

A rule is written, or changed after it was reviewed, so that it hides an obligation, invents one or
stops everybody's work.

**Controls**
- `backend/app/Domain/Legal/Rules/RuleExpression.php` is a closed grammar with a limit on depth and width. A rule is data and is never run as code.
- `backend/app/Domain/Legal/LegalRuleRegistry.php` puts a rule in force only on accepted texts that somebody compared with the official original, and with an approval bound to its exact words. The database refuses the rest by itself.
- `backend/app/Domain/Legal/Monitoring/TextComparisons.php` keeps every comparison: with what, on which day, by whom and how it came out.
- `backend/app/Domain/Legal/CountryPackRegistry.php` does the same for a pack as a whole.
- `backend/app/Domain/Legal/Guardrails/GuardrailMode.php` leaves every rule unable to stop anything until people agree that it may.

**Tests**
- `RuleExpressionTest::the_grammar_refuses_what_is_outside_it`
- `RuleExpressionTest::a_tree_deeper_than_the_cap_is_refused`
- `LegalRuleRegistryTest::a_rule_edited_after_the_approval_invalidates_it`
- `ComparedTextsTest::the_database_holds_it_as_the_service_does`
- `LegalRuleRegistryTest::a_digest_that_stopped_matching_blocks_activation`
- `ObligationEngineTest::one_corrupted_rule_does_not_abort_the_entity_whole_evaluation`
- `GuardrailPolicyTest::a_new_installation_refuses_nothing`

**What is left.** A rule that is well formed, well sourced and wrong passes all of this. Only the
qualified person who reviews it can catch that, and the platform records who they were.

### 7. Approval replay

An approval given for one thing is used for another, or used a second time.

**Controls**
- `backend/app/Domain/Approvals/ApprovalGate.php` binds an approval to a digest of exactly what was approved, spends it once, and lets it run out.

**Tests**
- `ApprovalGateTest::approval_replay_is_refused_the_second_time`
- `ApprovalGateTest::a_changed_payload_invalidates_the_approval`
- `ApprovalGateTest::file_substitution_is_the_digest_check_with_a_document_in_place_of_a_figure`
- `GuardrailGateTest::what_one_person_released_happens_exactly_once`
- `GuardrailGateTest::a_release_covers_the_request_somebody_read_and_no_other`

**What is left.** Nothing known.

### 8. Stale law

An answer rests on a rule that was replaced, withdrawn or never checked again, and reads as current.

**Controls**
- `backend/app/Domain/Legal/Rules/RulesInForce.php` answers with the rule that governed on the day asked about.
- `backend/app/Domain/Legal/SourceRegistry.php` calls a source stale once it has been quiet for longer than it was given.
- `backend/app/Domain/Legal/Guardrails/RuleStanding.php` stops a policy leaning on a rule that can no longer be relied on, and the policy says beforehand what then happens.

**Tests**
- `LegalWorkspaceGroundingTest::the_law_on_the_date_decides_and_not_the_status`
- `SourceRegistryTest::a_source_that_has_gone_quiet_for_longer_than_it_was_given_reads_stale`
- `LegalScenarioReplayTest::a_scenario_pinned_to_a_withdrawn_rule_version_refuses_rather_than_using_its_successor`
- `GuardrailGateTest::when_the_rule_can_no_longer_be_relied_on_the_policy_does_what_it_said_it_would`
- `GuardrailPolicyTest::a_rule_that_goes_stale_while_the_approval_waits_stops_the_activation`

**What is left.** The platform ships no law. How fresh a rule is depends on somebody keeping its
source under review, and some official sources need credentials nobody has given.

### 9. Unauthorized exports

A report, a file or a pack leaves with figures the person may not read, or is fetched after their
access ended.

**Controls**
- `backend/app/Http/Controllers/Api/V1/ExportController.php` asks again at the moment of download whether the reader still reaches everything in the file.
- `backend/app/Jobs/RunReportExport.php` makes a file under the access its owner has when it is made, not when it was asked for.
- `backend/app/Http/Middleware/EnforceGuardrail.php` puts an export through the guardrails before it is started.
- `backend/app/Domain/Access/Permissions.php` names what a figure needs in a file: with an amount or a number of tax in it, a permission of its own.
- `backend/config/filesystems.php` gives no stored file an address of its own.
- `backend/app/Domain/Support/Pdf/StampedPdf.php` writes what a data room gives anew: the pages with who it was given to on each of them, what they are drawn with, and nothing else the file held.
- `backend/app/Domain/Legal/Documents/DocumentPrivilege.php` marks the redacted copies of a paper with the paper.

**Tests**
- `LegalExportScopeTest::a_file_about_an_entity_goes_with_the_access_and_the_trail_says_whose_it_was`
- `LegalQueuedScopeTest::a_report_about_an_entity_is_not_made_once_the_access_has_ended_while_it_waited`
- `ExportRevocationTest::a_role_that_no_longer_includes_the_subject_matter_cannot_fetch_the_old_file`
- `TaxDoorsTest::a_file_with_tax_in_it_takes_what_its_page_takes_and_the_permission_to_take_tax_along`
- `FilesLeaveByOneDoorTest::no_address_opens_a_stored_file_by_itself`
- `GuardrailBoundaryTest::every_route_that_produces_a_file_is_guarded_or_says_why_not`
- `StampedPdfTest::a_page_that_was_taken_out_is_not_in_it`
- `StampedPdfTest::a_photograph_keeps_what_is_seen_and_nothing_a_telephone_wrote_beside_it`
- `DataRoomCopiesTest::what_cannot_go_out_as_it_is_seen_is_not_put_in_a_room_and_not_given_from_one`
- `RedactedCopyPrivilegeTest::marking_a_paper_closes_the_copies_made_from_it_to_everybody_it_closes_the_paper_to`

**What is left.** A file somebody has already saved is theirs. The audit trail says who took it and
when, and nothing takes it back. What lies under a shape that was drawn over it is part of the drawing
of a page and goes out with it. A redacted copy is what takes words out of a paper.

### 10. Role escalation

Somebody gives themselves, or a friend, an authority nobody gave them.

**Controls**
- `backend/app/Domain/Access/Escalation.php` lets nobody hand out a permission they do not hold, nor change their own, and leaves the ones that decide to an owner.
- `backend/app/Domain/Access/LegalEntityAccessDesk.php` does the same for access to a legal entity, with a purpose, an end and a name behind each grant.
- `backend/app/Domain/Access/CompanyAuthorityDesk.php` does the same for a permission given for named companies.
- `backend/app/Http/Middleware/EnsureRecentAuthentication.php` asks for the password again before a serious act.
- `backend/app/Domain/Approvals/ApprovalOperation.php` says which acts take a second person, the owner included.
- `backend/app/Domain/Access/Escalation.php` treats a company as authority: whoever changes somebody's companies decides about those they hold themselves, and what the page could not show them stays as it was.
- `backend/app/Domain/Approvals/ApprovalGate.php` asks at every use whether whoever said yes could still say it: the account open, the company held, the permission theirs.
- `backend/app/Domain/Access/TwoPeople.php` says when two accounts are not two people: one of the two made the other, or set the password it is signed in to with.
- `backend/app/Domain/Approvals/NamesWhoPrepared.php` keeps whoever prepared a calculation or a return from agreeing to it, whoever asked.
- `backend/app/Domain/Access/SecondFactorCheck.php` counts a wrong code as a wrong password, and takes a right one once, whichever door it is given at.
- `backend/app/Domain/Access/Recovery/PrivilegedAccount.php` takes a second person before anybody is let back into an account that administers, approves, or reaches more than whoever opens the recovery, and asks that again whenever a link is made or used.
- `backend/app/Domain/Access/Recovery/SpokenNumber.php` makes the six digits that a link takes besides where the person chooses a new password. They are told to the person by voice.
- `backend/app/Domain/Access/Recovery/RecoveryTerms.php` makes every recovery wait, and the person whose account it is can stop it in that time.
- `backend/app/Domain/Access/Vouching.php` takes an adviser's signature only from an account that a colleague says is the adviser's own, who neither let them in nor asks for the signature. `backend/app/Domain/Access/AdviserAccountWatch.php` ends that when somebody else changes the account.

**Tests**
- `EscalationTest::an_administrator_cannot_grant_a_permission_they_do_not_hold`
- `EscalationTest::an_administrator_cannot_change_their_own_role_or_permissions`
- `EscalationTest::the_pages_offer_only_what_the_reader_may_give_and_name_who_holds_the_rest`
- `NobodyHandsOnACompanyTheyDoNotHoldTest::they_do_not_open_it_to_a_colleague_and_an_unknown_number_is_answered_in_the_same_words`
- `NobodyHandsOnACompanyTheyDoNotHoldTest::a_company_the_administrator_cannot_see_is_kept_counted_and_not_named`
- `AYesCountsWhileItCouldBeGivenTest::it_ends_when_the_permission_to_give_it_is_taken_away`
- `LegalEntityAccessTest::nobody_hands_on_more_than_they_have`
- `CompanyAuthorityTest::nobody_gives_what_they_may_not_hand_on`
- `ApprovalGateTest::dual_control_does_not_exempt_the_owner`
- `TwoPeopleTest::an_account_somebody_made_is_no_second_person_beside_them`
- `TwoPeopleTest::an_owner_who_asks_waits_until_the_other_has_a_password_of_their_own`
- `FilingPreparersTest::nobody_who_had_a_hand_in_a_return_says_yes_to_it`
- `TaxSetUpWaitsTest::an_owner_who_asks_does_not_agree_to_it_either`
- `AccountRecoveryTest::nobody_recovers_their_own_account`
- `AccountRecoveryTest::a_privileged_account_takes_a_second_person`
- `AccountRecoveryTest::nothing_of_the_account_changes_while_it_is_recovered`
- `PrivilegedAccountTest::whoever_decides_an_operation_of_two_people_is_let_back_in_by_two`
- `PrivilegedAccountTest::a_password_or_a_name_that_somebody_else_gave_lately_takes_a_second_person`
- `RecoveryDoorsTest::a_new_password_takes_the_number_that_was_told_beside_the_link`
- `SecondFactorCodesTest::wrong_codes_at_the_sign_in_lock_the_account_and_every_attempt_begun_before`
- `UserRestoreAuthorityTest::an_advisers_account_and_one_that_reaches_more_are_opened_by_an_owner_only`
- `RecoveryDoorsTest::the_person_stops_it_with_what_signing_in_takes`
- `NoWayRoundTheSecondFactorTest::nothing_excuses_anybody`
- `AdviserVouchingTest::nobody_who_had_a_way_into_the_account_says_whose_it_is`
- `AdviserVouchingTest::the_word_ends_with_what_somebody_else_does_to_the_account`
- `RouteGroupPermissionTest::every_serious_legal_act_asks_for_the_password_again_or_says_why_it_does_not`

**What is left.** The owner's account can do everything one person may do, and nothing here is above
it. What it does is on the audit trail. A second factor can be required of it, and is not until the
owner asks for that in the settings.

Two accounts are told apart by who made them and who set their password, which is as much as the
platform can know. That they belong to two people is for the owner to know. Administration, Users says
who made each account, and the trail says who set and changed each password. That an adviser's account is
in the adviser's own hands is the word of a colleague, who says how they know.

Whoever opens a recovery is told its link, and the six digits where the person chooses a new password,
and passes both on. Where no second person is needed they could use both themselves and take the account
over. The person is told at once and has the wait to stop it. They are signed out by then, so what tells
them is a push or a mail, where such a service is connected and has a device or an address of theirs.
Where none has, or none took the notice, the page of the recovery says so to everybody who may read it,
and asks them to call the person on the number already on record. The others who may recover accounts are
told as well, and the trail says who opened it.

### 11. External connector retries

A call to an outside system is repeated after a fault, and something happens twice, or a struggling
system is made worse.

**Controls**
- `backend/app/Domain/Odoo/MethodAllowlist.php` permits only methods that read, so a repeated call has nothing to repeat.
- `backend/app/Domain/Odoo/OdooClient.php` tries again only after a fault that passes, and only so often.
- `backend/app/Domain/Odoo/CircuitBreaker.php` stops calling a system that keeps failing, for each connection by itself.
- `backend/app/Domain/Approvals/ApprovalGate.php` writes down every attempt at an act outside the platform and lets the approval behind it be used once.
- `backend/app/Domain/Legal/Outward/OutwardDoor.php` never repeats by itself what may have arrived. Somebody finds out first.

**Tests**
- `ReadOnlyGuaranteeTest::a_mutating_method_is_refused_before_any_request_is_made`
- `SecondAccountSynchronisationTest::a_permanent_transport_failure_is_not_retried_and_a_transient_one_is`
- `SyncEngineTest::reading_the_same_record_twice_updates_it_rather_than_duplicating_it`
- `ConnectionRoutingTest::one_accounts_open_circuit_does_not_stop_another_being_read`
- `ApprovalGateTest::a_repeated_external_attempt_is_written_down_even_though_it_is_refused`
- `SourceFetcherTest::the_request_is_a_get_and_there_is_no_way_to_make_it_anything_else`
- `OutwardDoorTest::where_no_answer_comes_somebody_finds_out_before_anybody_tries_again`

**What is left.** As shipped nothing is connected that could file, pay or send, so there is no such
call to repeat. What happens to one was tried with a stand-in, and never with an authority or a bank.

## A copy of the database, of the disk or of a backup

Somebody has the records without the application, so nothing that asks who is reading is in the way.

**Controls**
- `backend/app/Domain/Ai/Attachments/Attachments.php` encrypts every file that arrives before it reaches the disk.
- `backend/app/Domain/Reporting/ReportRunner.php` does the same with every report, return, package and export, and `backend/app/Domain/Support/SealedFile.php` is how: a part that was changed, moved, left out or added does not open.
- `backend/app/Domain/Support/TemporaryFolder.php` is where a file lies until then. In the containers that is memory, and it goes with the work.
- `backend/app/Domain/Platform/UnsealedFiles.php` encrypts what was stored before.
- `backend/app/Domain/Platform/EncryptedAtRest.php` lists everything that is stored encrypted, and brings it under a new key when the key is replaced.
- `scripts/backup.sh` encrypts a backup for a key that is not on the server.

**Tests**
- `DocumentCustodyTest::the_disk_holds_none_of_the_words_and_the_download_returns_the_file_as_it_arrived`
- `StoredFilesAreSealedTest::a_file_that_was_made_is_not_readable_on_the_disk_and_is_handed_over_whole`
- `StoredFilesAreSealedTest::a_sealed_file_that_is_not_the_one_that_was_made_is_refused`
- `StoredFilesAreSealedTest::what_was_stored_before_is_read_as_it_is_and_sealed_by_a_command_that_can_be_run_again`
- `KeyRotationTest::whatever_is_encrypted_is_on_the_list_a_new_key_is_brought_to`
- `KeyRotationTest::everything_opens_under_a_new_key_and_the_old_one_can_then_be_taken_away`

**What is left.** Names, figures, decisions and the words read out of a document are in the database
as they are, because they are searched, joined and added up. What protects them on a stolen disk is
the encryption of the disk, which belongs to the deployment. The key is on the same server as what
it opens.

## What none of this replaces

- **A test by somebody who did not write it.** No independent person has attacked this system yet.
- **Keys kept outside the server.** The keys are in the server's own environment. Keeping them in a
  hardware module or a managed service is a decision about the deployment.
- **A rehearsal in production.** The restore of one entity is tested here against a copy on the same
  server, and has not been rehearsed on the real one.

## Row-level security in the database

PostgreSQL can refuse a row by itself. It was considered for the financial records and declined, and
the reason holds here: the application connects as one role, so the database would have to be told
for each request who is asking, by the same code that already decides it. What it would catch is a
query written around the models. `EveryTableIsIsolatedTest` finds those instead, by reading every
statement in the application that names a private table.
