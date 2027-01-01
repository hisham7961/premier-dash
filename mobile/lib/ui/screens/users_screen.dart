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
import '../../core/money.dart' show Decimal;
import '../../data/repositories.dart';
import '../../l10n/strings.dart';
import '../../models/papers.dart' show named;
import '../../models/records.dart' show SessionUser;
import '../../models/user_admin.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/primitives.dart';
import '../widgets/states.dart';
import 'access_pieces.dart';
import 'person_permissions_screen.dart';
import 'recoveries_screen.dart';
import 'settings_pieces.dart' show isSure;
import 'user_form_screen.dart';

/// Whether this reader may open user administration at all.
///
/// Both keys, and in the order the routes nest them. See the library comment.
bool canAdministerUsers(SessionUser? user) => user != null && user.opens('admin.users');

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

    toast(context, message, isRefused: !ok);
    if (ok) _reload();
  }

  /// It ends whatever they are in the middle of, so it is asked about by name first, as on the web.
  Future<void> _switchOff(AdminUser user) async {
    final strings = Strings.of(context);
    final sure = await isSure(
      context,
      title: strings('users.deactivate'),
      about: user.name,
      follows: strings('users.deactivateBody'),
      act: strings('users.deactivate'),
    );
    if (sure && mounted) {
      await _act(user.id, () => _repository.deactivate(user.id), 'users.deactivated.done');
    }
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
    await openBareSheet<void>(
      context: context,
      isScrollControlled: true,
      isDismissible: false,
      enableDrag: false,
      useSafeArea: true,
      builder: (_) => _OneTimePassword(name: user.name, password: password!),
    );
  }

  /// Of which company the list shows the readers: a company, [_none] for whoever reads none, or null for everybody.
  int? _reads;
  static const _none = -1;
  bool _hasAll = false;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      appBar: HeadBar(title: ScreenTitle(strings('users.title'))),
      body: AsyncView<UserDirectory>(
        key: _view,
        load: _load,
        builder: (context, directory, state) {
          final shown = [
            for (final user in directory.users)
              if (_isShown(user)) user,
          ];
          final lead = directory.users.isEmpty
              ? null
              : (Cuts? grip) => _lead(context, directory, grip);

          return PageBody(
            hasSides: true,
            doings: [Doing(strings('users.add'), Signs.personAdd, () => _openForm(null))],
            pieces: [
              if (lead == null)
                _list(context, directory, shown, null)
              else if (MediaQuery.sizeOf(context).width >= Sides.window)
                Sides([lead(null), Aside(_list(context, directory, shown, null))])
              else if (Gripping.isFor(context))
                Gripping(above: lead, below: (grip) => _list(context, directory, shown, grip))
              else ...[
                lead(null),
                _list(context, directory, shown, null),
              ],
            ],
          );
        },
      ),
    );
  }

  static bool _comesIn(AdminUser user) => user.isActive && !user.isDeactivated;

  static bool _readsNone(AdminUser user) =>
      !user.impliesEveryCompany && user.companies.isEmpty && user.otherCompanies == 0;

  static bool _readsCompany(AdminUser user, int company) =>
      user.impliesEveryCompany || user.companies.any((one) => one.id == company);

  bool _isShown(AdminUser user) => switch (_reads) {
    null => true,
    _ when !_comesIn(user) => false,
    _none => _readsNone(user),
    final company => _readsCompany(user, company),
  };

  /// How many can come in, and over that how many of them read each company. A company that is pressed narrows the list.
  Widget _lead(BuildContext context, UserDirectory directory, Cuts? grip) {
    final strings = Strings.of(context);
    final people = directory.users.where(_comesIn).toList();
    final companies = {
      for (final one in directory.options.companies) one.id: one.name,
      for (final user in people)
        for (final one in user.companies) one.id: one.name,
    };
    final lines = [
      for (final MapEntry(key: id, value: name) in companies.entries)
        (id, name, people.where((user) => _readsCompany(user, id)).length),
    ]..sort((a, b) => b.$3.compareTo(a.$3));
    final none = people.where(_readsNone).length;
    const few = 5;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      title: strings('users.canComeIn'),
      child: InHue(
        (hues) => hues.orchid,
        child: Builder(
          builder: (context) => Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Align(
                alignment: AlignmentDirectional.centerStart,
                child: Digits(
                  Decimal.tryParse(people.length),
                  style: FigureSize.lead.style(context),
                ),
              ),
              const SizedBox(height: Space.three),
              for (final (id, name, count) in [
                ...lines.take(_hasAll ? lines.length : few),
                if (none > 0) (_none, strings('users.noCompanies'), none),
              ])
                _Readers(
                  name: name,
                  count: count,
                  of: people.length,
                  isChosen: _reads == id,
                  isBeside: _reads != null && _reads != id,
                  onTap: () => setState(() => _reads = _reads == id ? null : id),
                ),
              if (lines.length > few)
                Align(
                  alignment: AlignmentDirectional.centerStart,
                  child: WordLink.folds(
                    strings(_hasAll ? 'users.fewerCompanies' : 'users.allCompanies'),
                    isOpen: _hasAll,
                    onPressed: () => setState(() => _hasAll = !_hasAll),
                  ),
                ),
              AboveGrip(
                grip,
                child: Text(strings('users.readsWhat'), style: context.type.bodySmall),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _list(BuildContext context, UserDirectory directory, List<AdminUser> shown, Cuts? grip) {
    final strings = Strings.of(context);
    final usual = _usualRole(shown);
    final chosen =
        [
          for (final one in directory.options.companies) one,
          for (final user in directory.users) ...user.companies,
        ].where((one) => one.id == _reads).firstOrNull?.name ??
        strings('users.noCompanies');

    return Tile(
      grip: grip,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          BesideGrip(
            grip,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Headline(
                  // Their number leads the page already where the list is narrowed by nothing.
                  _reads == null && shown.length == directory.users.where(_comesIn).length
                      ? strings('app.all')
                      : strings.plural('users.people', shown.length),
                ),
                if (_reads != null) NameText(chosen, style: context.type.bodySmall),
              ],
            ),
          ),
          const SizedBox(height: Space.two),
          Wrap(
            spacing: Space.two,
            runSpacing: Space.two,
            children: [
              FindPick(
                term: _search.text.trim(),
                says: strings('users.searchHint'),
                onFind: (term) {
                  setState(() => _search.text = term);
                  _reload();
                },
              ),
              Choice(
                strings('users.showDeactivated'),
                isOn: _includeDeactivated,
                onChange: (next) {
                  setState(() => _includeDeactivated = next);
                  _reload();
                },
              ),
            ],
          ),
          const SizedBox(height: Space.two),
          if (shown.isEmpty)
            Blank(title: strings('users.none'), body: strings('users.noneBody'))
          else
            for (final user in shown) _row(context, user, directory.options, usual),
          if (_includeDeactivated)
            Padding(
              padding: const EdgeInsets.only(top: Space.three),
              child: Text(strings('users.showDeactivatedHint'), style: context.type.bodySmall),
            ),
          if (usual != null)
            Padding(
              padding: const EdgeInsets.only(top: Space.three),
              child: Text(
                strings('users.usualRole', {'name': named(usual.label(arabic: strings.isArabic))}),
                style: context.type.bodySmall,
              ),
            ),
        ],
      ),
    );
  }

  /// The role more than half of them hold. It is said once, under the list.
  static AdminRole? _usualRole(List<AdminUser> users) {
    final held = <int, int>{};
    for (final user in users) {
      if (user.role case final role?) held.update(role.id, (n) => n + 1, ifAbsent: () => 1);
    }
    for (final user in users) {
      if (user.role case final role? when users.length > 3 && held[role.id]! * 2 > users.length) {
        return role;
      }
    }

    return null;
  }

  Widget _row(BuildContext context, AdminUser user, UserAdminOptions options, AdminRole? usual) {
    final may =
        mayRecoverAccounts(widget.auth.user) &&
        user.twoFactorEnabled &&
        user.id != widget.auth.user?.id;

    return _UserRow(
      key: ValueKey(user.id),
      user: user,
      isUsualRole: usual != null && user.role?.id == usual.id,
      isBusy: _busyUserId == user.id,
      isHeld: _busyUserId != null,
      onEdit: () => _openForm(user, options),
      onDeactivate: () => _switchOff(user),
      onRestore: () => _restore(user),
      onSetPassword: () => _openPassword(user, options),
      onPermissions: () => _openPermissions(user),
      onRecover: may ? () => _openRecovery(user) : null,
    );
  }

  Future<void> _openForm(AdminUser? user, [UserAdminOptions? options]) async {
    final resolved = options ?? _view.currentState?.value?.options;

    // No options means the list has not arrived, so there are no roles to choose from and no
    // companies to grant. Opening a form that cannot be completed is worse than saying so.
    if (resolved == null) {
      toast(context, Strings.of(context)('users.optionsPending'), isRefused: true);
      return;
    }

    final saved = await openPage<bool>(
      context,
      UserFormScreen(auth: widget.auth, options: resolved, existing: user),
    );

    if (saved == true) _reload();
  }

  Future<void> _openPassword(AdminUser user, UserAdminOptions options) async {
    final changed = await openPage<bool>(
      context,
      SetPasswordScreen(auth: widget.auth, user: user, policy: options.passwordPolicy),
    );

    if (changed == true) _reload();
  }

  Future<void> _openPermissions(AdminUser user) =>
      openPage<void>(context, PersonPermissionsScreen(auth: widget.auth, person: user));

  Future<void> _openRecovery(AdminUser user) =>
      openPage<void>(context, RecoveriesScreen(auth: widget.auth, person: user.id));
}

/// One company on the black piece: a bead for everybody who can come in, lit for each who reads it.
class _Readers extends StatelessWidget {
  const _Readers({
    required this.name,
    required this.count,
    required this.of,
    required this.isChosen,
    required this.isBeside,
    required this.onTap,
  });

  final String name;
  final int count;
  final int of;
  final bool isChosen;
  final bool isBeside;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final hue = isChosen ? context.hues.lime : context.hues.orchid;

    return Semantics(
      button: true,
      selected: isChosen,
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(Corner.small),
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: Space.two),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.two,
            children: [
              Row(
                spacing: Space.three,
                children: [
                  Expanded(child: NameText(name, style: context.type.titleSmall)),
                  Digits(Decimal.tryParse(count), style: context.type.titleSmall),
                ],
              ),
              Opacity(
                opacity: isBeside ? 0.45 : 1,
                child: CustomPaint(
                  size: const Size.fromHeight(12),
                  painter: _Beads(
                    lit: count,
                    of: of,
                    hue: hue.hue,
                    track: context.hues.track,
                    isRight: Directionality.of(context) == TextDirection.rtl,
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

class _Beads extends CustomPainter {
  const _Beads({
    required this.lit,
    required this.of,
    required this.hue,
    required this.track,
    required this.isRight,
  });

  final int lit;
  final int of;
  final Color hue;
  final Color track;
  final bool isRight;

  @override
  void paint(Canvas canvas, Size size) {
    // So many that a bead is no longer one: then it is a length, and the figure beside the name counts.
    const most = 80;
    if (of == 0) return;
    final beads = of > most ? most : of;
    final full = of > most ? (lit * most / of).round() : lit;
    final step = size.width / beads;
    final wide = step * 0.72 > size.height ? size.height : step * 0.72;

    for (var at = 0; at < beads; at++) {
      final middle = (at + 0.5) * step;
      canvas.drawRRect(
        RRect.fromRectAndRadius(
          Rect.fromCenter(
            center: Offset(isRight ? size.width - middle : middle, size.height / 2),
            width: wide,
            height: size.height,
          ),
          Radius.circular(wide / 2),
        ),
        Paint()..color = at < full ? hue : track,
      );
    }
  }

  @override
  bool shouldRepaint(_Beads old) =>
      lit != old.lit ||
      of != old.of ||
      hue != old.hue ||
      track != old.track ||
      isRight != old.isRight;
}

/// One person: the name and what differs about them. Pressed, it opens on how they sign in and what can be done.
class _UserRow extends StatelessWidget {
  const _UserRow({
    super.key,
    required this.user,
    required this.isUsualRole,
    required this.isBusy,
    required this.isHeld,
    required this.onEdit,
    required this.onDeactivate,
    required this.onRestore,
    required this.onSetPassword,
    required this.onPermissions,
    required this.onRecover,
  });

  final AdminUser user;
  final bool isUsualRole;
  final bool isBusy;

  /// Something is being done to somebody, so nothing else is begun.
  final bool isHeld;
  final VoidCallback onEdit;
  final VoidCallback onDeactivate;
  final VoidCallback onRestore;
  final VoidCallback onSetPassword;
  final VoidCallback onPermissions;

  /// To the pages of the recoveries, for this person. Null where nobody is to be let back in from here.
  final VoidCallback? onRecover;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final names = [
      for (final company in user.companies) isolated(company.name),
      if (user.otherCompanies > 0)
        strings.plural('permissions.otherCompanies', user.otherCompanies),
    ];
    final count = user.companies.length + user.otherCompanies;
    final companies = user.impliesEveryCompany
        ? strings('users.everyCompany')
        : count == 0
        ? strings('users.noCompanies')
        : names.length == 1
        ? names.single
        : strings.plural('users.companyCount', count);
    final news = [
      if (user.isDeactivated)
        NewsMark(strings('users.deactivated'), news: News.critical)
      else if (!user.isActive)
        NewsMark(strings('users.inactive'), news: News.watch)
      else if (user.mustChangePassword)
        NewsMark(strings('users.mustChange'), news: News.watch),
    ].firstOrNull;

    return FoldRow(
      lead: Initial(user.name, hue: (hues) => hues.orchid),
      name: user.name,
      about: [
        [
          if (user.isOwner)
            strings('users.owner')
          else if (!isUsualRole)
            user.role?.label(arabic: strings.isArabic) ?? strings('users.noRole'),
          companies,
        ].join(' · '),
        // Whoever gave it knows it, so it is said in the list until the person has chosen one.
        if (user.passwordGivenBy != null)
          strings('users.passwordGivenBy', {'name': named(user.passwordGivenBy)}),
      ].join('\n'),
      state: news,
      within: (context) => Padding(
        padding: const EdgeInsets.only(bottom: Space.three),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.three,
          children: [
            Pairs([
              (
                strings('users.signsInWith'),
                user.signInIdentifier.isEmpty
                    ? strings('users.noIdentifier')
                    : isolated(breakable(user.signInIdentifier)),
              ),
              if (names.length > 1)
                (strings('users.companies'), names.join(strings.isArabic ? '، ' : ', ')),
              if (isUsualRole || user.isOwner)
                (
                  strings('users.roleLabel'),
                  user.role?.label(arabic: strings.isArabic) ?? strings('users.noRole'),
                ),
            ]),
            if (user.twoFactorEnabled) NewsMark(strings('users.twoFactor'), news: News.good),
            if (user.mustChangePassword && (user.isDeactivated || !user.isActive))
              NewsMark(strings('users.mustChange'), news: News.watch),
            Wrap(
              spacing: Space.two,
              runSpacing: Space.two,
              children: [
                if (user.isDeactivated)
                  _act(strings('users.restore'), onRestore, isUnderWay: isBusy)
                else ...[
                  _act(strings('users.edit'), onEdit),
                  _act(strings('users.role'), onPermissions),
                  _act(strings('users.setPassword'), onSetPassword),
                  if (onRecover case final recover?) _act(strings('users.recover'), recover),
                  // The owner's own account is not switched off from any screen: the server refuses it.
                  if (!user.isOwner)
                    _act(
                      strings('users.deactivate'),
                      onDeactivate,
                      isUnderWay: isBusy,
                      harms: true,
                    ),
                ],
              ],
            ),
          ],
        ),
      ),
    );
  }

  Widget _act(String words, VoidCallback act, {bool isUnderWay = false, bool harms = false}) =>
      Act(words, harms: harms, isUnderWay: isUnderWay, onPressed: isHeld ? null : act);
}

/// The one-time password of an account that was opened again. It is said once and is nowhere to be read later, so the
/// sheet is left by its button alone.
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
        spacing: Space.two,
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
          Act(
            strings('app.close'),
            kind: ActKind.main,
            isWide: true,
            onPressed: () => Navigator.of(context).pop(),
          ),
        ],
      ),
    );
  }
}
