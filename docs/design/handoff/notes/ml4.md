# ml4: products, borders and the advisers (the app)

**Stands (31 December):** ProductsScreen (`products_screen.dart`), ProductMarketsScreen (`product_markets_screen.dart`, its black piece `SellsWhere` in `product_places.dart`).

**Shared by the pages of the products**, in `product_pieces.dart`: `PapersAlong` (papers on one line of days, each opening its record; `grip` and `foot` for the foot of a black piece), `BesideAnswers` (small answers beside the one that leads), `CountedWays` (counts on a block, each the way to its list), `newsOfSignal`. `DayOf(onOpen:)` of the kit makes a line of `DaysAround` a button.

**Settled**
- What ended leads, then what is open on coral; coral bars are sales without a file in force, teal with one.
- A record carries its name on its black piece. Code and category keep a line each (a test reads them so).
- What is usual in a list has no word: a product without a file only names where it is sold, and `legal.products.unnamed` says once what that means.
- An open case stands on coral and not again in the fold of what happened, which keeps the closed ones (`openCases`, `isOpenCase` in `models/legal_products.dart`).
- Words of the web that the app lacks are copied under the same key into both tables of `strings.dart`.

**Meant for the rest of the part, with what the web shows**
- ProductFileScreen (`/legal/products/files/1`): the answer in a word ("Not yet"), the limit on imports on amber, `AskedMarks` for what the market asks, the first thing missing with "assign to somebody" gripping in on lime; what is met is one line of names (`CalmLine`).
- ProductMakersScreen (`/legal/products/parties?entity=1`): certificates in force with `PapersAlong`, sites with none in force on lime, where the sites are on sky.
- ProductReportsScreen, ProductReportScreen, ProductRecallsScreen, ProductRecallScreen (all in `product_cases_screen.dart`, 967 lines: divide it): the lists lead with how many are open, a report by severity over its days, a recall with `WayMarks`; the worst grips in on coral. A record leads with severity or the day it was opened over its steps with their days, the next step on lime, then batches and who has them. `CaseWork` and `CaseFollows` in `product_case_parts.dart`.

**Look at it:** `drawn.sh ml4 OUT.jpg '/legal/products?entity=1,/legal/products/39,/legal/products/10' ar-light-390,en-dark-390 HEIGHT=1500`. TAP presses one after another, so one language at a time.

**Not seen:** the first day and a reader without rights on both pages; large letters (SCALE=1.5 changed nothing in the drawing); the file opened from a country's own line; `/legal/products` with nothing that ends (only its test).
