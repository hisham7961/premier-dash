# ml4: products, borders and the advisers (the app)

**Stands (31 December):** ProductsScreen (`products_screen.dart`), ProductMarketsScreen (`product_markets_screen.dart`, its black piece `SellsWhere` in `product_places.dart`), ProductFileScreen (`product_file_screen.dart`; its lead, what is missing, what a person decides and what is met in `product_file_lead.dart`; what is on file, part by part, in `product_file_parts.dart`).

ProductMakersScreen (`product_makers_screen.dart`), ProductReportsScreen and ProductRecallsScreen (`product_cases_screen.dart`), ProductReportScreen, ProductRecallScreen (a file each; the sheets that begin one in `product_case_sheets.dart`).

**Shared by a report and a recall** (`product_case_lead.dart`): `CaseWay` (the steps with the day each was reached; names without room under their mark give way to those reached), `CaseNext` (the authority whose day comes first, or the next step, on lime for who may; how it ended, on teal). The act stands there, so `RecordPage(next:)` is not given.

**A list that leads:** `FindList(lead:)` in `market_pieces.dart` draws the answer out of the rows the list opened with, keeps it while the rows are narrowed, and puts search and segments into the head of the rows. For CrossBorderScreen as well.

**Not seen in reports and recalls:** a case with a duty that has a day, one that is over, a reader without rights (tests hold the last); a site without a certificate (its test).

**Shared by the pages of the products**, in `product_pieces.dart`: `PapersAlong` (papers on one line of days, each opening its record; `grip` and `foot` for the foot of a black piece), `BesideAnswers` (small answers beside the one that leads), `CountedWays` (counts on a block, each the way to its list), `newsOfSignal`. `DayOf(onOpen:)` of the kit makes a line of `DaysAround` a button.

**Settled**
- What ended leads, then what is open on coral; coral bars are sales without a file in force, teal with one.
- A record carries its name on its black piece. Code and category keep a line each (a test reads them so).
- What is usual in a list has no word: a product without a file only names where it is sold, and `legal.products.unnamed` says once what that means.
- An open case stands on coral and not again in the fold of what happened, which keeps the closed ones (`openCases`, `isOpenCase` in `models/legal_products.dart`).
- Words of the web that the app lacks are copied under the same key into both tables of `strings.dart`.

**Settled with the file (31 December):** `RecordPage(hasSides: true)` only makes the room: its regions are laid in `Sides([... Aside(...)])` by the page. A part with nothing in it yet is one line with what begins it (`_NoneYet` in `product_case_parts.dart`), `CaseWork` and `CaseFollows` are rows of the kit now and wait for the look on the pages of a report and a recall. A value stands once on a page (`legal_products_test.dart` counts the class and the holder). What each folded part holds is said by names (`liesIn`).

**Not reached in the file:** the button of the first missing thing touches the edge of a window of 844; the reader without rights and `sold here without a file` (coral in the lead) are held by the tests and were not looked at.

**Look at it:** `drawn.sh ml4 OUT.jpg '/legal/products?entity=1,/legal/products/39,/legal/products/10' ar-light-390,en-dark-390 HEIGHT=1500`. TAP presses one after another, so one language at a time.

**Not seen:** the first day and a reader without rights on both pages; large letters (SCALE=1.5 changed nothing in the drawing); the file opened from a country's own line; `/legal/products` with nothing that ends (only its test).
