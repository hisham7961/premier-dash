# mc0 — the app: the settings (15 screens)

Stand: `SettingsScreen`, `UsersScreen`, `SetPasswordScreen`, `UserFormScreen`, `PersonPermissionsScreen`, `OdooAccountsScreen`, `AccountSyncScreen`, `RecoveriesScreen`, `RecoveryScreen`, `FilesSetAsideScreen`, `ErrorsScreen`, `DataQualityScreen`, `AlertRulesScreen`, `BrandsScreen`, `ComparisonScreen` (1 January 2027): all fifteen.

Settled, for whoever takes the next pages:
- `isSure(context, title:, about:, follows:, act:, harms:)` of `settings_pieces.dart` is the question before something ends: it names what it is about under its title. What harms is in the red ink on a quiet button, never on lime.
- What can be done with somebody or something of a list stands as buttons under its name (`FoldRow(within:)`), not in a menu of three dots. What needs the owner (switched off, has to change the password, a password given by somebody) stays in the closed row.
- What nearly all rows agree on (the role) is said once under the list.
- From 780 wide a page lays its pieces in `Sides([...Aside(...)])`; below that the first two grip.

- A form about somebody opens on what it makes (`_pass` in `user_form_screen.dart`): it fills as one writes, what is missing keeps its empty place, a press on a line leads to its field, and an edit says beside a changed line what it was before. The button is lime only once nothing is missing. Leaving with something written asks (`askToLeave`).
- `Lamps` of `settings_pieces.dart` is one lamp for each of what is counted, lit ones first: lit, half, refused, out.
- Decided by the lead (1 January, 02:45): a new account starts with no role; the empty place on its pass and the box both say Choose a role, as the web does, and the button waits for it. The comparison keeps its largest difference as the release before.
- `CompanyGrantRow` was drawn with answers by hand (counts, begins later, ran out, taken back) on both pages: the permission leads, its company has a line of its own, the lane of one that was taken back ends on that day, what is over lies in a `FoldRow` on both pages.
- An account of Odoo takes the hue of its stream (`AccountOutlet` in `account_pieces.dart`: whole teal, torn coral, dots aqua, held still) and its block amber where something is to be watched. Its health, its failures and its two ways on are one block. What its reading rests on is a panel of `FoldRow`s that each say where they stand; one that can be closed or could not be read stands open itself.
- The data sets lie under their state: the state, their number and a moment they share are said once. `Lamps(hue:)` takes the matter of what is counted. The button is lime only while no step stands in the way.
- `Cedarline Warehouse` is the account that is blocked: TAP='Cedarline Warehouse' on the accounts, 'odoo.which|Cedarline Warehouse' on the sync. Not seen in the app: a run under way, failing data sets, the ladder of an account that was tested (a test holds the ladder and the failures of the accounts; nothing holds those of the sync).

How to look: no address leads here. `phone.sh mc0 draw 'menu:app.settings' … TAP='settings.users'`, with `HEIGHT=1900`, for the list is built as it is read and a row under the window is not found. The form: `TAP='settings.users|users.add'`, an edit `'settings.users|Example Accountant|users.edit'`, the permissions `…|users.role`, the owner's by `'settings.users|Every company|users.role'`. Odoo accounts `menu:nav.odooAccounts`, the sync `menu:nav.synchronisation`.

Left: the settings read nothing of the administration. The piece asks that they open on what is connected and when it last answered; those addresses (`/admin/odoo`, `/admin/errors`) were never read by the page of the web, so the rule of the addresses forbids it. The lead decides.


The page of what is found, decided or broken (recoveries, files, faults) has one shape: the state of it all on black with its drawing, the one thing that waits gripping in on lime with what the decision rests on over the answer, the rest as `FoldRow`s. What leads is taken out of the rows in `_load`, never in the builder, for `PagedRows` begins anew with every new answer. A record nobody can act on here has no second piece: its sentence moves into the black one.

Addresses: `/admin/recoveries/1`, `/admin/files`, `/admin/errors` open in `phone.sh` directly; the list of recoveries by `menu:app.settings` with `TAP='recovery.title'`. Data quality: `menu:nav.dataQuality`; alert rules: `menu:nav.notifications` with `TAP='key:alert-rules'`. Brands `menu:nav.brands`, the comparison `menu:reconciliation.title`. Answers by hand for what the invented world has not (a scanner that answers, a fault that came back, a recovery that is over) go through `SHOT_GIVE` where `phone.sh` starts.

Settled with the data quality and the alerts: what one cause did many times is one row (`QualityMatter.of` in `quality_pieces.dart`, the rule of the web's `lib/qualityMatters.js`, and findings of one title as well). A long list of switches stands by its matter with `Lamps`, and what is off is named in the closed row. The gravest finding is on lime only where it has a page this reader can open, else in the colour of its grade. The matter of an alert is read from the beginning of its code (`_Matter` in `alert_rules_screen.dart`); a new one falls to the business. `xserve.sh` refuses writes: a switch answers "could not be done" there.

Settled with the brands and the comparison: a sheet that writes stays open until the server has taken it, and says a refusal inside itself (`_Sends` in `brands_screen.dart`). An act that stands on the page while there is nothing yet stands at its foot only afterwards, never in both places. A brand is known by its letter on its own colour (`WhoseMark`), and by that of goods where it has none. `LeadOfBooks` draws the two sides: dotted and hatched until somebody has compared. The invented house has neither a brand nor a comparison: `SHOT_GIVE=/admin/brands=FILE` with `tools/screens/fixtures/admin-brands.json`, `SHOT_GIVE=/admin/reconciliation=FILE` with `reconciliation.json` of the same folder, to which an account, its accounts and a few rows that differ have to be written.

Answers by hand lie in `/tmp/premier-v4/tmp/design/give-mc0` (`make.mjs` writes them): `SHOT_GIVE="/company-permissions=$G/person.json,/legal/closing/authority=$G/authority.json,/admin/brands=$G/brands.json,/admin/reconciliation=$G/recon.json,/admin/data-quality=$G/dq.json"` where `phone.sh` starts. A file is read at each question, so another state is copied over it (`recon-running.json` over `recon.json`) and drawn without a new start. A number in a name is set apart by signs nobody sees: TAP wants the words after it.

Settled on 1 January: while a comparison is under way its act is there and not on lime; where several findings stand as one, what to do and the way there stand over them only if all share them, else each says its own; a limit of an alert is written without the noughts the server keeps and goes back as it came.

Run 53072439791 is read, and nothing of DataQualityScreen is left without a reason.
