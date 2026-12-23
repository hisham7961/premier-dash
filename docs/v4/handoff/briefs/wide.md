# wide: all the companies somebody may open, in one list

Gaps: `gaps.py --list wide` (S1.9, S22.15, S31.4, S31.9, S31.13). Prefix `2027_04_05_`.

- **S31.4, S22.15**: the chooser offers "all companies I may open" where the list allows it: papers, letters, filings, cases, risks, duties, registrations, tax ledger, registers, agreements, engagements, rooms. One company stays the default. Several at once cost `reports.view_combined` and go through `NamedEntities`; each line names its company; a record opens under its own company; nothing is added up across companies or currencies. A list that cannot do it says so in place of quietly showing one. The address carries the choice and is checked again on the server. Tests: a reader of two companies out of three sees two; without the permission none beyond the chosen one.
- **S31.9**: registers and what is asked there narrowed by country, activity, kind and state. **S1.9**: duties and companies by legal form. The filters stand where the page's others stand and survive a visit to a record.
- **S31.13**: the phone's list of companies: where each is registered, its number, whose books it has, its standing, search and country.
Both clients the same. `center` works on the search box and the menu beside you.
