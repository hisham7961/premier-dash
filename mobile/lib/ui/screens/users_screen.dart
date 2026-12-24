/// User administration on the handset: who can sign in, and what each of them reaches.
///
/// ## The owner's note ٤
///
/// In his words: create a colleague's account without an e-mail address, with a simple
/// password he chooses and hands over. The server was built for it and the web screen does
/// it. The handset had nothing — not a list, not a form — and the reason was not an oversight
/// about forms: every act that grants access sits behind `reauth`, and this app had no way to
/// clear that window, so the honest thing was to ship no screen rather than one whose buttons
/// all answered 403.
///
/// [ReauthSheet] is that way. This screen asks for nothing to be relaxed: the routes keep
/// their gate, `ApiClient` turns the 403 into a password prompt, and the act is retried only
/// after the server has confirmed. A reader who dismisses the prompt sees the act not happen,
/// which is the correct outcome and is reported as such rather than as a failure.
///
/// ## Two gates, read the way the routes declare them
///
/// `admin.view` to reach the section at all, then `admin.manage_users` for this page, exactly
/// as `routes/api.php` nests them. A role holding the second without the first would be
/// offered a screen that answers 403 the moment it opens, with nothing on it to say whether
/// it is broken or simply not theirs — which is why [canAdministerUsers] asks for both.
///
/// ## What this screen will not do
///
/// It will not show a password. Not one the owner typed, not a generated one, not four
/// characters of one. The server stopped echoing passwords back in a response body and
/// nothing here would have anywhere to put one.
///
/// It will not hide a deactivated account while offering to restore it. The list asks for
/// deactivated rows explicitly and sends both spellings of the flag the server has accepted
/// over its life, because the web screen's "restore" button spent a release unreachable from
/// the list that drew it.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../data/repositories.dart';
import '../../l10n/strings.dart';
import '../../models/papers.dart' show named;
import '../../models/records.dart' show SessionUser;
import '../../models/user_admin.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'access_pieces.dart';
import 'person_permissions_screen.dart';
import 'recoveries_screen.dart';
import 'user_form_screen.dart';

/// Whether this reader may open user administration at all.
///
/// Both keys, and in the order the routes nest them. See the library comment.
bool canAdministerUsers(SessionUser? user) =>
    user != null && user.can('admin.view') && user.can('admin.manage_users');

class UsersScreen extends StatefulWidget {
  const UsersScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<UsersScreen> createState() => _UsersScreenState();
}

class _UsersScreenState extends State<UsersScreen> {
  final _view = GlobalKey<AsyncViewState<UserDirectory>>();
  final _search = TextEditingController();

  /// Whether switched-off accounts are listed. Off by default, because the ordinary question
  /// is "who can sign in", and a deactivated account answers no.
  bool _includeDeactivated = false;

  /// The act in flight, so one row's spinner does not appear on every row.
  int? _busyUserId;

  UserAdminRepository get _repository => UserAdminRepository(widget.auth.api);

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  Future<UserDirectory> _load() => _repository.directory(
    includeDeactivated: _includeDeactivated,
    search: _search.text.trim().isEmpty ? null : _search.text.trim(),
  );

  void _reload() => _view.currentState?.refresh();

  /// Runs an administrative act, reporting what happened in words either way.
  ///
  /// A dismissed password prompt arrives here as the original `reauth_required`, and is
  /// reported as "not confirmed" rather than as a failure: nothing went wrong, the reader
  /// chose not to confirm, and a red "something went wrong" would send them looking for a
  /// fault that is not there.
  Future<void> _act(int userId, Future<void> Function() act, String successKey) async {
    if (_busyUserId != null) return;
    setState(() => _busyUserId = userId);

    final strings = Strings.of(context);
    String message;
    bool ok = true;

    try {
      await act();
      message = strings(successKey);
    } on ApiException catch (refusal) {
      ok = false;
      message = refusal.needsReauth
          ? strings('users.notConfirmed')
          : (refusal.message.isEmpty ? strings('app.failed') : refusal.message);
    }

    if (!mounted) return;
    setState(() => _busyUserId = null);

    final colors = PremierColors.of(context);
    ScaffoldMessenger.of(
      context,
    ).showSnackBar(SnackBar(content: Text(message), backgroundColor: ok ? null : colors.negative));

    if (ok) _reload();
  }

  /// It comes back with a password that nobody has yet, so whoever brought it back is shown it.
  Future<void> _restore(AdminUser user) async {
    String? password;
    await _act(
      user.id,
      () async => password = await _repository.restore(user.id),
      'users.restored',
    );
    if (password == null || !mounted) return;

    // Put away by its own button, so that a slip of the finger does not lose it.
    await showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      isDismissible: false,
      enableDrag: false,
      useSafeArea: true,
      builder: (_) => _OneTimePassword(name: user.name, password: password!),
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: AppBar(
        title: ScreenTitle(strings('users.title')),
        actions: [
          IconButton(
            tooltip: strings('users.add'),
            icon: const Icon(Icons.person_add_alt_1_outlined),
            onPressed: () => _openForm(null),
          ),
        ],
      ),
      body: SafeArea(
        child: Column(
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 4),
              child: TextField(
                controller: _search,
                textInputAction: TextInputAction.search,
                decoration: InputDecoration(
                  prefixIcon: const Icon(Icons.search, size: 18),
                  labelText: strings('users.search'),
                  // The server searches name, e-mail **and** username. Saying so matters:
                  // an account created by hand may have no address at all, and a reader who
                  // believed this searched addresses would conclude the colleague the owner
                  // just created does not exist.
                  helperText: strings('users.searchHint'),
                  helperMaxLines: 3,
                ),
                onSubmitted: (_) => _reload(),
              ),
            ),
            SwitchListTile(
              value: _includeDeactivated,
              title: Text(strings('users.showDeactivated')),
              subtitle: Text(strings('users.showDeactivatedHint')),
              onChanged: (next) {
                setState(() => _includeDeactivated = next);
                _reload();
              },
            ),
            const Divider(height: 1),
            Expanded(
              child: AsyncView<UserDirectory>(
                key: _view,
                load: _load,
                builder: (context, directory, state) {
                  if (directory.users.isEmpty) {
                    return StateBlock(
                      state: LoadState.empty,
                      title: strings('users.none'),
                      body: strings('users.noneBody'),
                      onRetry: () async => _reload(),
                    );
                  }

                  return RefreshIndicator(
                    onRefresh: () async => _reload(),
                    child: ListView.separated(
                      padding: const EdgeInsets.symmetric(vertical: 8),
                      itemCount: directory.users.length,
                      separatorBuilder: (_, _) => const Divider(height: 1),
                      itemBuilder: (context, index) => _UserRow(
                        user: directory.users[index],
                        options: directory.options,
                        busy: _busyUserId == directory.users[index].id,
                        anyBusy: _busyUserId != null,
                        onEdit: () => _openForm(directory.users[index], directory.options),
                        onDeactivate: () => _act(
                          directory.users[index].id,
                          () => _repository.deactivate(directory.users[index].id),
                          'users.deactivated.done',
                        ),
                        onRestore: () => _restore(directory.users[index]),
                        onSetPassword: () =>
                            _openPassword(directory.users[index], directory.options),
                        onPermissions: () => _openPermissions(directory.users[index]),
                        // Without two-factor authentication there is nothing to recover, and nobody
                        // recovers their own account.
                        onRecover:
                            mayRecoverAccounts(widget.auth.user) &&
                                directory.users[index].twoFactorEnabled &&
                                directory.users[index].id != widget.auth.user?.id
                            ? () => _openRecovery(directory.users[index])
                            : null,
                      ),
                    ),
                  );
                },
              ),
            ),
          ],
        ),
      ),
    );
  }

  Future<void> _openForm(AdminUser? user, [UserAdminOptions? options]) async {
    final resolved = options ?? _view.currentState?.value?.options;

    // No options means the list has not arrived, so there are no roles to choose from and no
    // companies to grant. Opening a form that cannot be completed is worse than saying so.
    if (resolved == null) {
      ScaffoldMessenger.of(context)
          .showSnackBar(SnackBar(content: Text(Strings.of(context)('users.optionsPending'))));
      return;
    }

    final saved = await Navigator.of(context).push<bool>(
      MaterialPageRoute<bool>(
        builder: (_) => UserFormScreen(auth: widget.auth, options: resolved, existing: user),
      ),
    );

    if (saved == true) _reload();
  }

  Future<void> _openPassword(AdminUser user, UserAdminOptions options) async {
    final changed = await Navigator.of(context).push<bool>(
      MaterialPageRoute<bool>(
        builder: (_) =>
            SetPasswordScreen(auth: widget.auth, user: user, policy: options.passwordPolicy),
      ),
    );

    if (changed == true) _reload();
  }

  Future<void> _openPermissions(AdminUser user) => Navigator.of(context).push<void>(
    MaterialPageRoute<void>(
      builder: (_) => PersonPermissionsScreen(auth: widget.auth, person: user),
    ),
  );

  Future<void> _openRecovery(AdminUser user) => Navigator.of(context).push<void>(
    MaterialPageRoute<void>(
      builder: (_) => RecoveriesScreen(auth: widget.auth, person: user.id),
    ),
  );
}

class _UserRow extends StatelessWidget {
  const _UserRow({
    required this.user,
    required this.options,
    required this.busy,
    required this.anyBusy,
    required this.onEdit,
    required this.onDeactivate,
    required this.onRestore,
    required this.onSetPassword,
    required this.onPermissions,
    required this.onRecover,
  });

  final AdminUser user;
  final UserAdminOptions options;
  final bool busy;
  final bool anyBusy;
  final VoidCallback onEdit;
  final VoidCallback onDeactivate;
  final VoidCallback onRestore;
  final VoidCallback onSetPassword;
  final VoidCallback onPermissions;

  /// Null where this reader cannot let this person back in.
  final VoidCallback? onRecover;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);

    // The identifier the server says this person types, never a string assembled here from
    // two columns either of which may be absent. An account with no address showed the word
    // "null" under its owner's name before this was read from `sign_in_identifier`.
    final identifier = user.signInIdentifier.isEmpty
        ? strings('users.noIdentifier')
        : user.signInIdentifier;

    final companies = user.impliesEveryCompany
        ? strings('users.everyCompany')
        : user.companies.isEmpty && user.otherCompanies == 0
        ? strings('users.noCompanies')
        : [
            for (final company in user.companies) company.name,
            if (user.otherCompanies > 0)
              strings.plural('permissions.otherCompanies', user.otherCompanies),
          ].join('، ');

    return Opacity(
      // A deactivated account is drawn, and drawn as inactive. The alternative the web
      // screen shipped with — leaving it out of the list — made its own "restore" button
      // unreachable.
      opacity: user.isDeactivated ? 0.62 : 1,
      child: ListTile(
        isThreeLine: true,
        title: Row(
          children: [
            Flexible(
              // A colleague's name is typed in whichever language the owner typed it, so it
              // takes its direction from itself and its alignment from the screen. See
              // `isolated` — an Arabic name in a Latin list otherwise jumps to the far side.
              child: Text(isolated(user.name), style: Theme.of(context).textTheme.titleSmall),
            ),
            if (user.isOwner) ...[
              const SizedBox(width: 6),
              StatusChip(strings('users.owner'), tone: colors.info),
            ],
            if (user.isDeactivated) ...[
              const SizedBox(width: 6),
              StatusChip(strings('users.deactivated'), tone: colors.negative),
            ] else if (!user.isActive) ...[
              const SizedBox(width: 6),
              StatusChip(strings('users.inactive'), tone: colors.warning),
            ],
          ],
        ),
        subtitle: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const SizedBox(height: 2),
            // `breakable`, because an e-mail address is one token and two thirds of a phone
            // cannot hold one: without a legal break point the line is cut between two
            // arbitrary letters, which reads as a typo in the owner's own records.
            Text(
              breakable(identifier),
              style: Theme.of(context).textTheme.bodySmall,
              textDirection: TextDirection.ltr,
            ),
            const SizedBox(height: 2),
            FactsLine([
              user.role?.label(arabic: strings.isArabic) ?? strings('users.noRole'),
              companies,
            ], style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted)),
            // Whoever gave somebody their password is no second person beside them until they have
            // chosen another.
            if (user.passwordGivenBy != null) ...[
              const SizedBox(height: 2),
              Text(
                strings('users.passwordGivenBy', {'name': named(user.passwordGivenBy)}),
                style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
              ),
            ],
            if (user.mustChangePassword || user.twoFactorEnabled) ...[
              const SizedBox(height: 4),
              Wrap(
                spacing: 6,
                runSpacing: 4,
                children: [
                  if (user.mustChangePassword)
                    StatusChip(strings('users.mustChange'), tone: colors.warning),
                  if (user.twoFactorEnabled)
                    StatusChip(strings('users.twoFactor'), tone: colors.positive),
                ],
              ),
            ],
          ],
        ),
        trailing: busy
            ? const SizedBox(
                height: 18,
                width: 18,
                child: CircularProgressIndicator(strokeWidth: 2),
              )
            : PopupMenuButton<String>(
                enabled: !anyBusy,
                onSelected: (choice) => switch (choice) {
                  'edit' => onEdit(),
                  'permissions' => onPermissions(),
                  'password' => onSetPassword(),
                  'recover' => onRecover?.call(),
                  'deactivate' => onDeactivate(),
                  'restore' => onRestore(),
                  _ => null,
                },
                itemBuilder: (context) => [
                  if (!user.isDeactivated)
                    PopupMenuItem(value: 'edit', child: Text(strings('users.edit'))),
                  if (!user.isDeactivated)
                    PopupMenuItem(value: 'permissions', child: Text(strings('users.role'))),
                  if (!user.isDeactivated)
                    PopupMenuItem(value: 'password', child: Text(strings('users.setPassword'))),
                  if (!user.isDeactivated && onRecover != null)
                    PopupMenuItem(value: 'recover', child: Text(strings('users.recover'))),
                  // The owner's own account cannot be switched off — the server refuses it,
                  // and offering the action only to have it refused teaches nothing.
                  if (!user.isDeactivated && !user.isOwner)
                    PopupMenuItem(value: 'deactivate', child: Text(strings('users.deactivate'))),
                  if (user.isDeactivated)
                    PopupMenuItem(value: 'restore', child: Text(strings('users.restore'))),
                ],
              ),
      ),
    );
  }
}

/// What a restored account is signed in to with, once.
class _OneTimePassword extends StatelessWidget {
  const _OneTimePassword({required this.name, required this.password});

  final String name;
  final String password;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return SingleChildScrollView(
      padding: const EdgeInsets.all(20),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: 14,
        children: [
          ProseText(
            strings('users.restoredTitle', {'name': named(name)}),
            style: Theme.of(context).textTheme.titleLarge,
          ),
          CarryOver(
            title: strings('users.oneTimePassword'),
            note: strings('users.oneTimePasswordHint'),
            copied: password,
            copy: strings('users.copyPassword'),
            child: Letters(password),
          ),
          FilledButton(
            onPressed: () => Navigator.of(context).pop(),
            child: Text(strings('app.close')),
          ),
        ],
      ),
    );
  }
}
