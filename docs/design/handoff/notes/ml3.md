# ml3: companies, their papers and letters (the app)

**Stands:** EntitiesScreen (`company_overview.dart`): what runs out first leads (`EndsDrawn`, `endingOf`), or how much of the record is there; what is missing grips in on lime. Look at `/legal/entities?entity=1` (full), 4 (planned), 5 (nothing on record).
CompaniesScreen (`TAP='كل الشركات'` from there): bars by the facts on record. EntitiesComparedScreen (`/legal/cross-border/entities`): a dot for each open matter, every company a line that opens.
CompanyLifeScreen (`/legal/entities/N/lifecycle`): 4 is being formed and late, 6 is being closed, 1 has only its history. CompanyDayScreen: `/legal/entities/1/on` and `/legal/entities/1/on/2026-05-15`.
CompanyPartScreen (`TAP` with the name of the part): `PartLead` answers by part, `PartLacks` grips into it (`company_part_lead.dart`).

**Shared:** `kit/draw/asked.dart` (`AskedMarks`: a mark for each thing asked for), `shares.dart` (`ShareBand`), `life.dart` (`LifeLine`: years with beads, or whole up to a day). `RecordPanel`, `RecordFold`, `SaidInstead`, `HoldingsPanel` are drawn with the kit and stand in a `RowPanel` as well as in an old `Panel`; `bareTogether` gathers lists with nothing in them.

**Not thought anew inside the money, activities and ownership parts:** `BankRequests`, `BooksFootprint`, `DividendsPanel`, `booksOf`. **Not looked at:** the first day (`pd_first`), `AS=reader`.
