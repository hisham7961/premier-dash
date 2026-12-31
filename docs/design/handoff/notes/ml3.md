# ml3: companies, their papers and letters (the app)

**Stands:** EntitiesScreen (`company_overview.dart`): what runs out first leads (`EndsDrawn`, `endingOf`), or how much of the record is there; what is missing grips in on lime. Look at `/legal/entities?entity=1` (full), 4 (planned), 5 (nothing on record).
CompaniesScreen (`TAP='كل الشركات'` from there): bars by the facts on record. EntitiesComparedScreen (`/legal/cross-border/entities`): a dot for each open matter, every company a line that opens.
CompanyLifeScreen (`/legal/entities/N/lifecycle`): 4 is being formed and late, 6 is being closed, 1 has only its history. CompanyDayScreen: `/legal/entities/1/on` and `/legal/entities/1/on/2026-05-15`.
CompanyPartScreen (`TAP` with the name of the part): `PartLead` answers by part, `PartLacks` grips into it (`company_part_lead.dart`).

**Shared:** `kit/draw/asked.dart` (`AskedMarks`: a mark for each thing asked for), `shares.dart` (`ShareBand`), `life.dart` (`LifeLine`: years with beads, or whole up to a day). `RecordPanel`, `RecordFold`, `SaidInstead`, `HoldingsPanel` are drawn with the kit and stand in a `RowPanel` as well as in an old `Panel`; `bareTogether` gathers lists with nothing in them.

**Not thought anew inside the money, activities and ownership parts:** `BankRequests`, `BooksFootprint`, `DividendsPanel`, `booksOf`. **Not looked at:** the first day (`pd_first`), `AS=reader`.

BookScreen (`company_books.dart`) and MonthScreen (`company_months.dart`, steps from month to month on its head): company 3, `/legal/entities?entity=3` with `HEIGHT=5000 TAP='الحسابات البنكية والدفاتر|holding-2026-q1.csv'`, `…|نوفمبر 2026` (nothing recorded), `…|مارس 2026` (booked). A name that stands in the panel of what is on its way as well is pressed there and opens nothing: `holding-2026-q2.csv` (a line nobody could read) was therefore not seen, nor both pages in the dark, on a tablet and with large letters.
**Thought through, not begun** (what each is meant to lead with): EntityAccessScreen: how many people reach the company, a dot for each by the way they came in, who is let in by name gripping into it. RelatedPartiesScreen: the parties with what was done with each as bars, what waits for a yes on lime. RelatedPartyScreen: entries that do not agree against those that do as one band, each kind of movement as two bars on one scale. EntityFileScreen: the three steps of a file, choose, look, take in. OnboardingScreen: the company somebody left half entered on lime, then how the next one comes in. OnboardingStepsScreen: the nine parts as marks that can be pressed, what this one lacks gripping into it.
Under load `phone.sh ml3 PORT` says after 150 seconds that it did not come up and goes on all the same: wait for `ask.json.done`, a second start ends the first.
