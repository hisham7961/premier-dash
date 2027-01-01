# mc0 — the app: the settings (15 screens)

Stand: `SettingsScreen`, `UsersScreen`, `SetPasswordScreen`, `UserFormScreen`, `PersonPermissionsScreen` (1 January 2027). Everything else of the piece is as it was.

Settled, for whoever takes the next pages:
- `isSure(context, title:, about:, follows:, act:, harms:)` of `settings_pieces.dart` is the question before something ends: it names what it is about under its title. What harms is in the red ink on a quiet button, never on lime.
- What can be done with somebody or something of a list stands as buttons under its name (`FoldRow(within:)`), not in a menu of three dots. What needs the owner (switched off, has to change the password, a password given by somebody) stays in the closed row.
- What nearly all rows agree on (the role) is said once under the list.
- From 780 wide a page lays its pieces in `Sides([...Aside(...)])`; below that the first two grip.

- A form about somebody opens on what it makes (`_pass` in `user_form_screen.dart`): it fills as one writes, what is missing keeps its empty place, a press on a line leads to its field, and an edit says beside a changed line what it was before. The button is lime only once nothing is missing. Leaving with something written asks (`askToLeave`).
- `Lamps` of `settings_pieces.dart` is one lamp for each of what is counted, lit ones first: lit, half, refused, out.
- A new account still starts with the first role the server names (the owner in the invented world), as the release before did; the web asks for the role instead. The black pass shows it at once. Whether the app shall ask as well is for the lead.
- `CompanyGrantRow` belongs to the law and stands as it was; the invented world gives nobody anything for one company alone, so it was not seen here.
- Left to do after these two: `OdooAccountsScreen`, `AccountSyncScreen`, then the third part of the piece.

How to look: no address leads here. `phone.sh mc0 draw 'menu:app.settings' … TAP='settings.users'`, with `HEIGHT=1900`, for the list is built as it is read and a row under the window is not found. The form: `TAP='settings.users|users.add'`, an edit `'settings.users|Example Accountant|users.edit'`, the permissions `…|users.role`, the owner's by `'settings.users|Every company|users.role'`. Odoo accounts `menu:nav.odooAccounts`, the sync `menu:nav.synchronisation`.

Left: the settings read nothing of the administration. The piece asks that they open on what is connected and when it last answered; those addresses (`/admin/odoo`, `/admin/errors`) were never read by the page of the web, so the rule of the addresses forbids it. The lead decides.

The screens as they were, for the next pages: `OdooAccountsScreen` says in eleven boxes what two lines could (which of the accounts answers, its key, its host); `AccountSyncScreen` repeats "behind" and the same hour in every row, and the web leads with how many data sets are on time over five matters that can be pressed.
