# V4 filing validation matrix

Required by `docs/specifications/MASTER_V4.md` §34. It is for somebody who has to trust a filing made here, or change how one is made. It describes what the code does **now**. Four things first:

- Every document of a filing is a **draft** until its authority's acceptance of it is recorded. The file says so, and says that it is a review aid and not a determination. `ReportRunner` puts that sentence (`ReviewAid`) in every file that names a legal entity or a rule.
- The platform ships no authority's form, layout, taxonomy, rate, address or connection. No document has been checked against an authority's own definition: every check that was tried was tried on invented ones.
- An XBRL or iXBRL document cannot go to review today. Only a maintained validator may call one valid, and none is installed.
- As shipped, nothing is sent. A person hands the filing in somewhere else and writes that down here.

## 1. What can be built, and what is checked in each format

A filing is what one legal entity owes one authority for one period, from one set of books (`LegalFiling`, table `legal_filings`). Each document made for it is a row of `legal_filing_artifacts` and points at one file in `report_exports`.

| What | Made by | Files | Class printed on it |
|---|---|---|---|
| A filing on an authority's form, field by field (`form`) | `FilingDocuments` | CSV, XLSX, PDF, XML, JSON | Draft, not filed with anybody |
| The same, laid out as its authority takes it (`form`, with `layout_id`) | `FilingDocuments`, `LaidOutFilings` | The one file its layout describes: XML, lines of fixed width, CSV or XLSX | Draft, not filed with anybody. An XML file says so in a remark. The others have no place for one, so the page beside them says it |
| A filing whose form is not described here: ten lines of tax, as recorded and as the rules give it (`statement`) | `FilingDocuments`, from `FilingDraft` | CSV, XLSX, PDF, XML, JSON | Draft, not filed with anybody |
| A filing written in a taxonomy (`instance`) | `FilingDocuments` | XBRL, iXBRL | Draft, not filed with anybody |
| Returns: `vat_return`, `sales_tax`, `withholding_tax` | `RuleReportRows` | CSV, XLSX, PDF, XML, JSON | Draft, not filed with anybody |
| Workings: `corporate_tax`, `related_party`, `transfer_pricing`, `tax_working_paper` | `RuleReportRows`, `RelatedDealingsRows`, `TransferPricingRows`, `TaxWorkingPaper` | CSV, XLSX, PDF, XML, JSON | Workpaper |
| Statements: `trial_balance`, `general_ledger`, `balance_sheet`, `profit_and_loss`, `cash_flow_statement` | `ReportCatalogue` | CSV, XLSX, PDF, XML, JSON | Accounting statement, not audited |
| Packages of a close: `audit_package`, `annual_report` | `ClosingPackages` | ZIP of CSV tables, with an index and a copy to read | Workpaper, and accounting statement |
| Other packages: `tax_workpaper`, `evidence_package`, `advisor_pack` | `TaxWorkpapers`, `EvidencePackages`, `AdvisorPacks` | ZIP, the same | Workpaper, and management report for the other two |
| A report somebody puts together from the figures there are | `CustomReport` | CSV, XLSX, PDF, XML, JSON | Draft, not filed with anybody |

| Format | What is checked, and by which class | What a failure looks like | What it names |
|---|---|---|---|
| CSV, XLSX | That every field has a source and something in it (`FilingChecks::ofFields`). The file is not read back. An XLSX holds its figures as text, so no digit is lost on opening. | The document is made and marked "Some fields are not filled". Where the value would be it says "Unmapped", "Not filled in" or "Unavailable", with the reason beside it. | The field: `unmapped:D1`, `unanswered:C1` |
| PDF | The same, and that the printed file is not empty. | The same. On a server with no browser: 503 `pdf_unavailable`. | The field |
| XML | The same, with the state in a column of its own and the value left empty. The whole file is then read back against the schema this platform declares for it (`ReportShape`, through libxml). | The request fails and no file is kept. The list of exports says "The file did not come out as this report declares it, so it was not kept." | The line of the file, in `report_exports.error` |
| JSON | The same, row by row (`ReportShape`, `JsonShape`). | The same. | The row and the field, in `report_exports.error`: `row 3.amount: does not read as declared` |
| XBRL, iXBRL | Before writing, that every amount has a concept (`InstanceFacts`). Afterwards the bytes are read back beside the taxonomy (`InstanceCheck`), and by a maintained validator where there is one (`TaxonomyValidator`; what is bound is `NoTaxonomyValidator`). An iXBRL is a page a person can read, with the digits of the printed table. | Before: refused, and no file. After: the document is kept, marked "Invalid" or "Not validated", and cannot go to review. | The field, `figure_not_mapped:B1`, or the concept, `calculation:NetTax` |
| A file in an authority's own layout | Before writing, that every place takes what the filing says (`LayoutFill`). An XML file is then held against the schema on record for its layout, where there is one (`LayoutSchema`). | Before: refused, and no file. After: the document is kept, marked "Invalid". One that departs nowhere is still not called valid. | Before, the place: `layout_has_no_room:P1`, `layout_needs:P1`, `layout_takes_no_minus:P1`, `layout_would_round:P1`, `layout_lacks_a_character:P1`, `layout_would_be_a_formula:P1`, `layout_filling_changes_the_number:P1`. After, the element and the line |
| ZIP | `manifest.json` gives the SHA-256 of every table and one digest over them all. In `tax_workpaper` every figure is worked out again from its steps. | A figure that does not come out the same is marked. | The figure |
| Custom report | That each figure and grouping still exists, can be split that way and is open to this reader. An XML or JSON file is read back like the others. Where the engine could not answer, the file says why. | 422, with the reason in words. | The figure, with a code such as `a_figure_was_withdrawn`. One the reader may not see is not named. |

- The check of fields is for a filing, and B1, C1 and D1 stand for the keys of fields on its form, P1 for what a place of a layout is called. A return, a working or a statement in CSV or XLSX is not checked again once it is written.
- In an XML or JSON filing only the layout is checked, because every column of it is text. In a return or a statement each amount must also read as a decimal and each date as a date.
- XBRL leaves out a field that has nothing in it, and a text, date or plain number with no concept. iXBRL prints both and marks up neither. The file and the page beside it name each one with the reason. An empty field still holds the filing (row 10 of section 2).
- An amount that a person types takes a concept for money (`TypedAnswers`). With no concept at all it stops an XBRL or iXBRL document, like any other amount.
- A figure can be a line of the balance sheet, of profit and loss or of the cash flow, for the period or for the year before (`BooksFilingFigures`). A line the statement does not have is not reported as nought: it is left out and named.
- A file is in an authority's own layout only where somebody described that layout here (section 3) and it was named when the document was made. Any other XML or JSON is in this platform's layout, and any other CSV or XLSX is a table to read and not an authority's upload sheet.
- A return that cannot be worked out has no figures in it. A CSV, XLSX or PDF gives the reason in its only column, Note. An XML or JSON has no rows and gives the reason in `about`. A single line with no figure says why, and a total that rests on it has none either.

What `InstanceCheck` can find in an XBRL or iXBRL document. X is the concept.

| Rule | What was found |
|---|---|
| `not_xml` | The bytes cannot be read as XML, or declare a document type. |
| `schema_reference` | It does not point at the taxonomy it is written in. |
| `no_facts` | It reports nothing. |
| `concept:X` | The taxonomy declares nothing to report under X. |
| `context:X`, `period:X` | X names a context that is not there, or one for the wrong kind of period. |
| `unit:X`, `decimals:X` | X is not in the unit asked for, or does not say how exact it is. |
| `value:X` | X does not hold a value of its kind. |
| `contradiction:X` | X is reported twice with two values. |
| `dimension:X` | X is reported for a part of a breakdown the taxonomy does not allow there, or for none where it asks for one. |
| `calculation:X` | "NetTax is 39.000 for November 2026, and the parts the taxonomy adds up to it come to 51." |

It reads schemas, calculation links and the definition links that say how a concept is broken down. It does not read formula rules, and it never says "valid": where it finds nothing the document is still `not_validated`.

## 2. The checks, in the order they run

| # | What is checked | Class | What it stops |
|---|---|---|---|
| 1 | The duty was not ruled out for the entity, the authority can take it, the books are the entity's, the period is the duty's | `FilingRegister::open` | The filing is not opened: `obligation_does_not_apply`, `unknown:authority`, `entity_has_no_books`, `name_the_books`, `period_not_the_obligations`, `already_open` |
| 2 | The form is approved, belongs to this authority and is for a period that ends on this day | `FilingWords::whyNotUsable` | The form is not used: `form_not_approved`, `form_retired`, `form_of_another_authority`, `form_not_for_this_period` |
| 3 | What a person types is of the field's kind | `FilingRegister::answer` | It is not kept: `answer_unknown:C9`, `answer_not_readable:C1` |
| 4 | The filing is not handed in, the reader may have every figure in it, a taxonomy is named and usable where one is needed, and a layout is usable and of this form where one is named | `FilingDocuments::problemsMaking` | No document, before any figure is worked out: `already_filed`, `not_permitted`, `taxonomy_not_named`, `taxonomy_not_approved`, `layout_not_approved`, `layout_of_another_form` |
| 5 | Each line is filled from a figure, a fact on record, an answer, or nowhere | `FilingContents` | Nothing yet. A line with no value keeps which it is and why (`FilingLine`) |
| 6 | Every figure the filing needs could be worked out | `FilingSheet::refusals` | No file in any format: `unavailable:B3`, with the field's name and the reason |
| 7 | XBRL and iXBRL: every amount has a concept, and the entity's number is on record. An authority's own layout: every place takes what the filing says | `InstanceFacts`, `LayoutFill` | No file: `figure_not_mapped:B1`, `identifier_not_on_record`, `nothing_to_report`, `layout_has_no_room:P1` and the others of section 1 |
| 8 | XML and JSON in this platform's layout: the written file has the declared shape | `ReportShape` | The file is deleted (`FileShapeMismatch`) |
| 9 | The finished document, which is kept with its SHA-256 and a digest of its figures | `FilingChecks` | Nothing is deleted. The outcome is kept: `complete`, `incomplete`, `invalid`, `not_validated` or `valid` |
| 10 | Before a review: every field is filled, the document holds the figures as they are now, and its outcome is `complete` or `valid` | `FilingReadiness` | The review cannot be asked for: `held_by_fields`, `held_by_document`, `held_by_validation` |
| 11 | When the review is decided: the file is read from storage again and the figures are worked out again | `FilingDecision` | The signature is refused: `document_changed`, `digest_mismatch`, or any reason of row 10 |
| 12 | Before the approval: row 10 again, the review stands on this same file, and every day of the period is under an approved close | `FilingReadiness`, `FilingCloses` | The approval cannot be asked for: `review_not_standing`, `held_by_closes` |
| 13 | When the approval is decided: rows 11 and 12 again | `FilingDecision` | The signature is refused |
| 14 | Every hour, each filing in review or approved, unless filings are switched off for the entity | `premier:recheck-filings`, `FilingRegister::lapse` | It goes back to a draft where its figures or its file changed, and once approved where a close under it no longer stands |
| 15 | Every hour, each filing that was sent from here and nobody has decided, once its turn has come (section 5) | `premier:ask-about-filings`, `SubmissionGate::askInTurn` | Nothing. A decision is recorded as the authority's. Any other answer waits for a person |

After row 13 the filing is `ready_to_submit`. `FilingReadiness` gives a state and every reason in words, and never a score. Every refusal carries its codes and a sentence for each in Arabic and English (`FilingWords`): 403 where it is not the reader's to do, 409 where what they were looking at has changed, otherwise 422.

The business's own guardrails come on top (`EnforceGuardrail`). A policy can refuse or hold the making of a document and the deciding of both signatures.

| A line of a form with no value | Where the value would be | Holds the filing |
|---|---|---|
| No source is described for it | "Unmapped" | Always, even where the field is optional |
| Nobody has typed it | "Not filled in" | Where it is required |
| A fact that is not on the entity's record | "Unavailable" | Where it is required |
| A figure that could not be worked out | "Unavailable". Where it is required no file is made | Where it is required |

A `statement` has no typed lines. A figure it needs and cannot work out stops the file, and any other says why in its place.

## 3. Forms, layouts and taxonomies

| Question | Answer |
|---|---|
| Where does a definition come from? | A person describes it here from what the authority published, and says where they read it (`published_at`). Tables: `legal_form_definitions`, `legal_form_layouts`, `legal_form_layout_files`, `legal_taxonomies`, `legal_taxonomy_files`, `legal_taxonomy_mappings`. |
| What is a layout? | What an authority wants in its own file, place by place: an XML file, lines of fixed width or an upload sheet (`LayoutPlace`, `LayoutRules`). It belongs to one version of a form. Its preview is written from invented figures by the same writer, and nothing of it is kept (`LaidOutFilings::preview`). The files of its XML schema are uploaded as published, 8 MB at most together. |
| What is taken in for a taxonomy? | Its schemas and linkbases, uploaded as published, 24 MB at most together (`TaxonomyLibrary`). A file that declares a document type is refused, and nothing a file points at is fetched (`TaxonomyReader`). |
| What names a figure in a taxonomy? | A mapping somebody made in that version: concept, decimals, sign, and which of the entity's numbers identifies it. A figure can have one more for each part of a breakdown, with the members that say which part (`TaxonomyDimensions`). A breakdown by values that are typed in cannot be written here. An amount fits only a concept for money. A new version starts with no mappings. |
| Who describes one, and who approves it? | Whoever holds `legal.manage_jurisdictions` describes it (`PublishedLibrary`). Whoever holds `legal.approve_rules` approves it, stating their qualification, and is neither the one who asked nor anybody who wrote in it (`written_by_you`). The approval is of the whole definition by its digest (`AdoptionDecision`). A layout is approved after its form. |
| Can an approved one change? | No. A change is another version beside it. One that is withdrawn is used for nothing new. |
| Which version is used? | The one that is named, and only if it is in use on the day the period ends. No other is put in its place. |
| When is one proven right? | When its authority accepted a document made with it and the authority's own paper or answer is on record (`PublishedProof`, `proven_on`). For a taxonomy the document must also have been found `valid`. |

**None of an authority's is shipped.** The tables are empty on a new installation. The tests use an invented place (`ZZ`), authority, form (`FX-1`), layouts and taxonomy (`FX-TAX`), at an address nobody can own (`taxonomy.example.invalid`): `tests/Support/PreparesFilings.php`.

| An invented definition may be used to | It may not be used to |
|---|---|
| show that the writer, the reader and the checks do what they say, with a document that passes and one that fails | call a document valid, or a version proven |
| fill a demonstration database | say that a place is supported, or that a form is its authority's (section 7) |

**The tables hold it.** A form, a layout and a taxonomy say from the day they are described whether they were made up (`test_only`), and nothing here changes that afterwards. A layout of an invented form is invented as well. What was made up says so with its name wherever it is named. The database refuses to call it proven, no document made with it is called valid, none is sent, and it does not count as the authorities' forms being there (`WhatIsThere`).

## 4. The states of a filing

| State | Shown as | Who moves it there |
|---|---|---|
| `draft` | Draft | Whoever opens it, with `tax.prepare_returns`. The legal officer can too, see below |
| `in_review` | In review | Whoever asks for the review, with `tax.prepare_returns`. It stays here once reviewed, until the approval |
| `approved` | Approved, not submitted | Whoever gives the approval, with `tax.approve_returns` |
| `submitted` | Submitted, no answer yet | Whoever records that it was handed in, with `tax.prepare_returns`, or a connection (section 5) |
| `accepted`, `rejected` | Accepted by the authority, Rejected by the authority | Whoever records the answer, or the authority's own system where it was asked (section 5). It is kept whether they had the authority's own paper (`authority_evidence`) or were told (`manual_entry`) |

- **Back to a draft.** A changed answer, another form, another document, a refused signature, or row 14 of section 2. Earlier documents and decisions stay on record.
- **Signatures.** The review is decided with `tax.prepare_returns` and the approval with `tax.approve_returns`, both with the password again. Each names the SHA-256 of one file and the qualification of whoever signed. Neither is given by the one who asked for it, nor by whoever opened this version, wrote in it or made a document of it (`FilingDecision::preparers`).
- **What freezes it.** From `submitted` on nothing in it changes: `already_filed`. Every document of a filing is kept past the ordinary 48 hours (`report_exports.held_for`). An acceptance changes the class of the file and none of its bytes, and the database refuses that class without an acceptance on record.
- **An acceptance somebody was only told of** changes the state and the class of the file as well. It proves no form and gives no place a better word.
- **Amendments.** Only a filing that was handed in is amended, and each is replaced once. The amendment is another row with the next `version`, `supersedes_id` and a reason. It starts as a draft with the earlier answers, and with the earlier form if that is still in use. The earlier filing keeps its documents, its state and its answer.
- **The legal officer** (`Officer\Steps\Filings`) may open a draft by itself, from 60 days before it is due, where the duty's rule names a form approved here and the entity has one set of books. It works on the leave of a person who holds `legal.manage_settings` and `legal.manage_obligations`, with that person's rights, and the server's answer for the filing says that it was opened that way (`from_the_officer`). It makes no document, asks for no signature and sends nothing.

## 5. Handing it to an authority

**By hand** (`FilingSubmissions::record`). Only a document that was approved, and whose file is still those bytes. Where there is neither the authority's number for it nor its receipt, whoever records it says so (`nothing_to_show_for_it`), and `submitted` rests on their word. An approved document can still be recorded after the books have moved. A day typed here is a day where the filing is owed: by the clock its deadline names, otherwise the place's own, otherwise the business's (`EntityClock`). One that has not come there yet is refused, and so is an answer dated before the hand-in: `submitted_in_the_future`, `outcome_in_the_future`, `outcome_before_submission`.

**From this platform** (`SubmissionGate`, `FilingCarrier`, `OutwardDoor`). Closed as shipped. All of this has to be true. Whatever is missing is named at once, before anybody is asked for a password, and the last row is looked at again as the file leaves. Each attempt is a row of `legal_outward_attempts`.

| What is needed | Code when it is missing |
|---|---|
| Sending is switched on: `LEGAL_EXTERNAL_SUBMISSION`, off unless set | `sending_is_off` |
| The person holds `tax.approve_returns` and `legal.approve_actions` | `not_permitted` |
| A live address of this authority is on record (`legal_filing_endpoints`) | `no_endpoint` |
| Somebody confirmed that it is the authority's own, and said where they saw it | `endpoint_not_verified` |
| Somebody allowed this platform to talk to it, with `legal.manage_settings` | `host_not_approved` |
| It is a public https address | `address_not_public` |
| There is a connection to it (`FilingConnectors`; none is registered) | `no_connector` |
| The filing is approved on the document it has now | `not_approved`, `held_by_…`, `approval_not_standing` |
| No earlier sending of it stands without an answer: the task to find out whether it arrived is closed | `earlier_sending_unanswered` |
| This sending is approved: this file to this address (`legal.filing.submit_external`) | `sending_not_approved` |
| The file in storage is still the one that was approved | `held_by_document`, and as it leaves `file_not_as_approved` |

- The approval names who gave it, is good for one sending within 24 hours, and is spent before the file leaves.
- It is tried once and never again by itself. Only a person can send. A schedule or the assistant is turned away. The address for other acts outside (`OutwardController`) cannot send a filing: there one is always stopped, with `approval_missing`.
- With no answer, nobody knows whether it arrived. The filing is not called submitted, and whoever sent it gets a task to find out. Until that task is closed it cannot be sent again, and whoever approves a second sending is shown the day of the first.
- `submitted` is written only from what the authority's system answered, which is kept as it came. A connection has to fail where there was no answer, because the platform does not judge what is in one.
- An acknowledgement is not an acceptance. `accepted` takes a decision.
- It is written down as handed in however long the authority's number for it is, and in whatever letters it answered.

**What became of it** (`SubmissionGate::ask`, `AskAboutFiling`). A filing that was sent from here is asked about through the connection it went through: by whoever holds the two permissions for sending, and by this platform itself, an hour after the hand-in at first, then after as long as it has waited, a day at most.

- Only an acceptance with its day, or a rejection with its day and its reason, is recorded as the authority's. That the asking ran decides nothing.
- Any other answer is kept as it came and decides nothing (`answer_not_understood`). Whoever may record an answer is told and reads it. Nobody records the opposite of what it says without naming a paper (`its_system_said_otherwise`).
- With no answer (`asked_and_not_answered`) the filing stays where it was.
- As shipped there is no connection, so nothing is offered and nothing is asked.

## 6. Adjustments, attachments, rounding, currency and period

| Subject | What happens |
|---|---|
| Adjustments to the profit | `legal_tax_adjustments`, for one set of books and exactly one period. Only the share an approved rule states is counted. With no rule or no amount it is unknown, and so are the taxable profit and the tax. An approved rule nobody has answered stays open, and nought has to be recorded too. One that is taken out is kept with who and why. |
| Adjustments on a value added tax return | Credits on record (`TaxCredits`), counted once they are approved and eligible. Tax on purchases comes back only by an approved rule. |
| Attachments | A document carries none. A submission can name two papers from the entity's own file: the receipt and the authority's answer. A receipt on record is not replaced. Other papers are linked to the duty and not to the filing. |
| Rounding | Each line is rounded half up to its currency's own decimals, and totals add up the lines as printed. In XBRL a sum is compared to the decimals its total states. |
| Currency | The one the approved rule says the tax is worked out in, otherwise the books'. Rules that name two leave the figure unavailable. A rule that asks for the authority's own exchange rates takes them from what is on record of them here (`RateLists`), and where none is on record for a currency the figure is unavailable as well. Lines in different currencies each name their own. |
| Period | The duty's own, or the one a person states where the duty has none. One filing for one duty, one set of books and one period. Two sets of books are two filings and nothing adds them together. |
| Place | A form states its own place's tax. Where no approved rule works that out from these books, the line says so. |

## 7. Coverage as it is

| Format | Checked against an invented definition | Checked against an authority's own |
|---|---|---|
| CSV, XLSX | Yes: the invented form, filled and with a field missing | **None** |
| PDF | Yes: the invented form, and that every page says it is a draft | **None** |
| XML, JSON | Yes: the invented form, in this platform's own layout | **None** |
| XBRL | Yes: written in the invented taxonomy and read back. One document fails on a sum. One passes, with a stand-in for the validator | **None** |
| iXBRL | Yes: the same digits as the printed table | **None** |
| An authority's own layout | Yes: an XML file, lines of fixed width and a sheet in invented layouts, and what does not fit them. The XML file is held against an invented schema | **None** |
| ZIP, custom report | There is no definition to check against | Not applicable |

| Jurisdiction | Invented form or taxonomy | The authority's own |
|---|---|---|
| Fixtureland (`ZZ`), in the tests only | `FX-1`, `FX-TAX` | None. **Not verified** |
| Kuwait, in the demonstration database only | `EXAMPLE-VAT-RETURN`, `EXAMPLE-TAXONOMY` | None. **Not verified** |
| United Arab Emirates, in the demonstration database only | `EXAMPLE-LICENCE-RENEWAL` | None. **Not verified** |
| Every other country and state, and these two anywhere else | None | None. **Not verified** |

The demonstration (`tools/screens/demo`) puts its forms under authorities called Example so that the screens can be looked at. It says nothing about either country. What the platform says about a place comes from `PlaceSupport`, which works it out from what is on record: Nothing held, Software tried, Texts held, Rules approved, Certified. "Certified" needs approved rules that are not marked as invented, a qualified person's signature that still covers them, and a filing the authority accepted with its own paper on record. Adding a place gives it none of these.

## 8. The tests that hold each part

| Part | Class | Among them |
|---|---|---|
| Opening, readiness, signatures, freezing, amendments | `FilingRegisterTest` | `a_filing_names_everything_that_holds_it`, `a_period_with_one_unknown_is_not_ready`, `an_approval_waits_for_the_books_to_be_closed_and_signed`, `a_file_that_is_not_the_one_that_was_made_cannot_be_approved`, `figures_that_moved_send_an_approved_filing_back`, `every_printed_page_and_the_sheet_say_it_is_a_draft`, `an_amendment_is_another_filing_and_the_first_one_stays_as_it_was` |
| Forms, taxonomies, XBRL, iXBRL | `FilingTaxonomyTest` | `an_unmapped_field_is_marked_in_the_document_and_holds_the_filing`, `a_form_is_approved_whole_and_does_not_change_afterwards`, `a_figure_without_a_name_in_this_version_is_listed_and_stops_the_document`, `the_readable_document_holds_the_same_figures_as_the_printed_one`, `a_sum_that_does_not_add_up_makes_the_document_invalid`, `without_a_maintained_validator_nothing_is_called_valid` |
| Handing in, the answer, and sending, with a stand-in that has no network (`StandInConnector`) | `FilingSubmissionTest` | `as_shipped_every_way_of_sending_refuses_and_says_why`, `what_is_missing_is_named_one_by_one`, `only_a_recorded_submission_can_say_submitted`, `a_day_is_the_day_where_the_business_is`, `a_filing_goes_out_once_on_an_approval_of_its_own`, `no_answer_is_not_a_submission`, `an_acceptance_somebody_was_only_told_of_proves_no_form`, `no_file_is_called_an_accepted_submission_without_its_acceptance` |
| A filing with no form | `FilingDraftTest` | `an_unavailable_figure_blocks_the_export`, `with_no_approved_rate_in_force_the_real_position_cannot_be_filed` |
| Returns, adjustments, credits | `RuleReportsTest` | `every_line_of_a_return_names_the_approved_rule_it_was_worked_out_from`, `tax_on_purchases_is_not_assumed_to_come_back`, `an_adjustment_with_no_approved_rule_leaves_no_final_liability`, `an_approved_adjustment_nobody_answered_is_open_and_nought_answers_it`, `a_credit_counts_once_it_is_approved_and_eligible`, `a_file_with_nothing_in_it_says_why` |
| XML and JSON | `DataFormatsTest` | `a_file_that_departs_from_its_shape_is_not_kept`, `an_xml_file_is_what_the_published_schema_says_it_is`, `a_json_file_is_what_the_published_schema_says_it_is` |
| Lines of a statement, the year before, parts of a breakdown, and what the check finds | `FilingStatementLinesTest`, `TaxonomyBreakdownTest`, `InstanceCheckTest` | `each_line_is_reported_for_its_own_days_and_one_without_a_figure_is_left_out_and_named`, `what_is_written_for_each_part_and_each_year_is_read_back_with_nothing_wrong`, `what_is_wrong_names_the_concept_the_days_and_the_part`, `every_fault_names_the_field_it_is_in` |
| An authority's own layout | `FilingLayoutTest`, `LayoutFillTest` | `a_filing_is_written_the_way_the_authority_lays_it_out`, `what_does_not_fit_stops_the_file_and_is_named_by_its_place`, `an_xml_file_is_held_against_the_schema_somebody_put_on_record`, `a_layout_is_taken_into_use_by_somebody_who_did_not_write_it_and_after_its_form` |
| What became of a filing that was sent | `FilingAnswersTest` | `this_platform_asks_by_itself_after_growing_pauses_until_there_is_a_decision`, `an_answer_that_is_no_decision_is_kept_as_it_came_and_a_person_reads_it`, `without_a_connection_nothing_is_offered_and_nothing_is_asked` |
| What was made up | `InventedFormsProveNothingTest` | `what_was_invented_does_not_become_the_authoritys_own`, `nothing_made_on_an_invented_form_is_sent`, `an_acceptance_of_something_invented_proves_nothing` |
| Packages, custom reports | `ClosingPackageTest`, `TaxWorkpaperTest`, `EvidencePackageTest`, `CustomReportTest` | `made_again_from_the_same_figures_it_is_the_same_package`, `a_figure_that_no_longer_follows_from_its_steps_is_marked_in_the_file`, `a_figure_that_was_withdrawn_stops_the_report_and_is_named`, `a_figure_a_reader_may_not_see_is_not_named_to_them` |
| The business's own guardrails | `GuardedDoorsTest` | `a_filing_is_neither_reviewed_nor_approved_on_its_own_page_while_a_policy_refuses` |
| What a place is said to support, what may act outside | `CapabilityRegisterTest`, `ExternalActionBoundaryTest` | `the_highest_word_for_a_place_needs_real_rules_a_signature_and_an_accepted_filing`, `any_outward_act_in_the_compliance_centre_needs_the_external_action_key` |
| The pages | `filingPages.test.mjs`, `filingDesk.test.mjs`, `legal_filings_test.dart` | |

**No test holds these today:** an entity whose number is not on record (`identifier_not_on_record`), a document with nothing to report (`nothing_to_report`), a hand-in dated in a place with a clock of its own, and a file that says it is a review aid.

The result of the last full run is recorded in `docs/v4/REQUIREMENT_COMPLETION_MATRIX.md` and not here.
