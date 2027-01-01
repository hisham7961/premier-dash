# mc0 — the app: the settings (15 screens)

Stand: `SettingsScreen`, `UsersScreen`, `SetPasswordScreen` (1 January 2027). Everything else of the piece is as it was.

Settled, for whoever takes the next pages:
- `isSure(context, title:, about:, follows:, act:, harms:)` of `settings_pieces.dart` is the question before something ends: it names what it is about under its title. What harms is in the red ink on a quiet button, never on lime.
- What can be done with somebody or something of a list stands as buttons under its name (`FoldRow(within:)`), not in a menu of three dots. What needs the owner (switched off, has to change the password, a password given by somebody) stays in the closed row.
- What nearly all rows agree on (the role) is said once under the list.
- From 780 wide a page lays its pieces in `Sides([...Aside(...)])`; below that the first two grip.

`UserFormScreen` shares its file with `SetPasswordScreen` and still has the old form: `_ToBeSaid` beside it shows a password sign by sign and fits its own password too.

How to look: no address leads here. `phone.sh mc0 draw 'menu:app.settings' … TAP='settings.users'`, with `HEIGHT=1900`, for the list is built as it is read and a row under the window is not found. Odoo accounts `menu:nav.odooAccounts`, the sync `menu:nav.synchronisation`.

Left: the settings read nothing of the administration. The piece asks that they open on what is connected and when it last answered; those addresses (`/admin/odoo`, `/admin/errors`) were never read by the page of the web, so the rule of the addresses forbids it. The lead decides.

The screens as they were, for the next pages: `OdooAccountsScreen` says in eleven boxes what two lines could (which of the accounts answers, its key, its host); `AccountSyncScreen` repeats "behind" and the same hour in every row, and the web leads with how many data sets are on time over five matters that can be pressed.
