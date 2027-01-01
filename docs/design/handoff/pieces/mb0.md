Read `_phone.md` beside this file first, and what the piece `ma0` settled in `docs/design/PHONE.md`, if it is there.

**Trade, the assistant, and the way in: 30 screens.** Centres `sales`, `customers`, `stock`, `supply`, `forecasts`, `assistant`, `entrance` (each with its own files in `done/` and `known/`).
SalesScreen, OrdersScreen; CustomersScreen, CustomerDetailScreen; InventoryScreen, ProductsScreen, StockScreen; DeliveriesScreen, PurchaseOrdersScreen, PurchaseOrderDetailScreen, SuppliersScreen, SupplierDetailScreen; BudgetsScreen, OutlookScreen, ReorderScreen, WhatIfScreen; AssistantScreen, ConversationScreen, NotificationsScreen; LockScreen, LoginScreen, TwoFactorScreen, SecondFactorScreen, ForcePasswordScreen, SetupScreen, ShellScreen (the frame of the whole app: its bar, its map, its switch of companies), UnreachedScreen, UpdateScreen, WayBackScreen, StopRecoveryScreen. With every dialog, sheet, filter, step, tab, file and state that `phone.md` lists under them.

What to watch:
- What the web settled for these pages is in `docs/design/pages/sales.md` and its siblings of the piece `dg0`, and for the assistant, the notices and the entrance of the piece `de0`.
- A customer or a supplier is a person who calls: who they are, what they owe or are owed and since when, the way to call or write under the thumb, then what they bought.
- Stock: what runs out first and on which day, as bars with what is promised beside what is there; an order for more is one act away.
- The assistant is a conversation: the answer first with its figures as the kit draws them, what it rests on one press away, the field under the thumb with the keyboard up, and what it may not do said once.
- Notices: what wants somebody before what merely happened, read or answered on the row.
- The way in: one field at a time, the right keyboard, what is wrong said at its field, the six digits pasted whole, face or finger where it is allowed. No rule of the entrance changes, nor any of its words that a test holds for safety.
- The frame: the map of the whole house in one sheet, searched with the thumb; the centre that is open named; changing the company never loses the place.

**The parts that the whole app shares** (`mobile/lib/ui/kit`, `mobile/lib/ui/widgets` and what no centre owns) belong to this piece too: `mine.mjs mb0` names their lines. What those who judged the first pages of the app found on many at once, to be settled here once:
- At rest a drawing reads its last day, often "0.000", right under the large total. It says nothing, or the strongest day, until a finger is on it (`Readout`).
- `PanelSkeleton`, what `AsyncView` shows when a page names nothing else, still waits with a white lead where the page leads in black: `PageShape` of the kit is what a page waits in.
- The page without a connection says that what stands below is the last that was loaded, also where nothing stands below (`state.offlineBody`).
- A save that is refused without words of the server shows "HTTP 405": the number of the protocol is not for the reader.
- The picker of a day outside the kit is the plain one of the system and closes with "OK": one picker in the clothes of the kit, whose button says what it does.
- About fifty-five parts that the whole app shares have no words or no judge yet: `Once`, `Later`, `Spark`, `Reach`, `Strata`, `Pillars`, `Swipe`, `ToTop`, `MoreRows`, `FindPick`, `Panes`, `NamedPicks`, `CenterFrame`, `KeptViews`, the parts of the analyses, `AskAboutButton`, `FreshnessBanners`, `FactsLine`. Each is seen in the screens that stand on it.
- A row that can be pressed shows that it opens: a row with an `onTap` and no `goesOn` looks like one that only tells. A test over `EntryRow` and what is built of it holds that.
- A date of this year stands without its year in the quiet line of a row: with it the line breaks at 390.

On the pages of the way in (`login_screen`, `way_back_screens`) the names of the fields stand inside the boxes and go away once something is written: `NamedField` keeps them over the box, as on the pages of one's own access. The parts of an account (`AccountHealthChip`, `CarryOver`, the key of an authenticator) wear the new clothes already, and the pages of synchronising, of comparing and of the accounts stand on old cards around them.

What was seen since (30 December): in an answer of the assistant the blocks that are whole reports come after all others (`assistant_screen.dart`, where the blocks of an answer are laid out, and `ConversationScreen`), as on the web: the sentence that answers is not read under a page of figures.

**Words said before and nowhere now (31 December).** For each: say in what words and where the page tells the same now (look at the page), or it goes back. The piece is not closed before this is done.
- `suppliers.committedNote`, `ordersCount`, `lifetimeCommitted`, `periodCommitted`, `periodBilled`, `periodPaid`, `openCommitments`, `recentBills`: eight of one page, the names of its figures.
- `purchases.receiptStatus`; `whatIf.changePercent`, `breakEvenTitle`; `products.trend`; `segments.selectHint`; `explorer.nothingYet`, `nothingYetBody`; `exports.starting`; `auth.lead`.

`calls.py` (every call of the server the app could make before) and `unsaid-phone.py /tmp/premier-v4/wt/before .` are run in the tree of the piece before it is closed.

**Every page once more against the release before (31 December, 18:15 UTC).** Until now each fetched proof laid a light walk of the release before over the full records, so `still.mjs CENTER --phone` held no press, form, filter or fold against them and called pages whole too early. That is mended, and the full records of the runs up to then stand on this machine again (`told.sh --before RUN…` for a run whose words were fetched before 18:15).
- `node /tmp/premier-v4/tools/still.mjs CENTER '^(…)$' --phone` over EVERY page of the piece, those a judge has passed too. A page with open lines is not passed, whoever judged it.
- What a line names goes back on the page, or gets a reason that names it exactly; no pattern that would swallow a whole form. Many lines are one thing named many times.
- What is the same on every page (the chip of the companies, the days and the tax; the picker of days of the system; "clear" and "apply" of a filter) is written once for the whole app in `known/shared.phone.json` by the first machine: leave those lines.
- Counted with the newest proofs: StockScreen 257 (among them the day of the last count of every row, «آخر جرد», and the buttons of the warehouses), OutlookScreen 237, enterprise/ties/CasesScreen 147, DeliveriesScreen 118, SalesScreen 91, WayScreen 62, SupplierDetailScreen 61, ReorderScreen 60, WhatIfScreen 45, SecondFactorScreen 37, PurchaseOrdersScreen 23, SuppliersScreen 20, OrdersScreen 14, enterprise/ties/CaseScreen 12, SettingsScreen 11, InventoryScreen 10, PurchaseOrderDetailScreen 1.
