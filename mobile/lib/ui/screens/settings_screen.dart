/// Settings: who is signed in and which locks stand around that account, then the pages of the administration, how the
/// app looks, and what it speaks to. Nothing about the business lives here.
library;

import 'package:flutter/services.dart' show Clipboard, ClipboardData, HapticFeedback;
import 'package:material_ui/material_ui.dart';
import 'package:local_auth/local_auth.dart';

import '../../core/env.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../data/repositories.dart' show AuthRepository;
import '../../models/papers.dart' show Json, amidLine, rowsOf;
import '../../models/platform_errors.dart';
import '../../models/records.dart' show Company;
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/company_chip.dart' show companyAccent;
import '../widgets/own_page.dart';
import '../widgets/primitives.dart' show ScreenTitle, isolated;
import 'errors_screen.dart';
import 'files_set_aside_screen.dart';
import 'odoo_accounts_screen.dart';
import 'recoveries_screen.dart';
import 'second_factor_screen.dart';
import 'settings_pieces.dart';
import 'users_screen.dart';

/// The pages of the administration that Settings leads to and this reader may open: the icon, the name,
/// what is done there and the page. The search finds them by the same names.
///
/// The server says whose each is, so nobody is offered a page that refuses them.
List<(IconData, String, String, Widget Function())> administrationPages(AuthController auth) {
  const pages = <(String, IconData, String, String, Widget Function(AuthController))>[
    ('admin.users', Signs.people, 'settings.users', 'settings.usersBody', _users),
    ('admin.recoveries', Signs.lockReset, 'recovery.title', 'recovery.settingsBody', _recoveries),
    ('admin.files', Signs.shieldAlert, 'filesAside.title', 'filesAside.settingsBody', _files),
    ('admin.errors', Signs.alert, 'settings.errors', 'settings.errorsBody', _errors),
    ('admin.odoo', Signs.network, 'settings.odooAccounts', 'settings.odooAccountsBody', _odoo),
  ];

  return [
    for (final (id, icon, name, body, screen) in pages)
      if (auth.user?.opens(id) ?? false)
        (icon, name, body, () => OwnPage(auth: auth, page: id, called: name, child: screen(auth))),
  ];
}

Widget _users(AuthController auth) => UsersScreen(auth: auth);
Widget _recoveries(AuthController auth) => RecoveriesScreen(auth: auth);
Widget _files(AuthController auth) => FilesSetAsideScreen(auth: auth);
Widget _errors(AuthController auth) => ErrorsScreen(auth: auth);
Widget _odoo(AuthController auth) => OdooAccountsScreen(auth: auth);

class SettingsScreen extends StatefulWidget {
  const SettingsScreen({super.key, required this.auth, required this.settings});

  final AuthController auth;
  final SettingsController settings;

  @override
  State<SettingsScreen> createState() => _SettingsScreenState();
}

class _SettingsScreenState extends State<SettingsScreen> {
  /// V4-OPS. The Google and Apple accounts that can open this one.
  ///
  /// Loaded rather than taken from the session, because the session payload does not carry it
  /// and a revocation must be answered by the server rather than by a cached list.
  List<FederatedIdentity> _identities = const [];

  @override
  void initState() {
    super.initState();
    _checkBiometrics();
    // An adviser from outside signs in by the name they were invited under and by no other account.
    if (!(widget.auth.fromOutside)) _loadIdentities();
  }

  Future<void> _loadIdentities() async {
    try {
      final rows = await AuthRepository(widget.auth.api).federatedIdentities();
      if (!mounted) return;
      setState(() => _identities = rows);
    } catch (_) {
      // Silent, and the card simply does not appear. A reader who has linked nothing — which
      // is everybody until the provider flow ships — should not meet an error banner on a
      // screen they opened to change the theme.
      if (!mounted) return;
      setState(() => _identities = const []);
    }
  }

  Future<void> _unlink(String provider) async {
    final strings = Strings.of(context);

    final sure = await isSure(
      context,
      title: strings('settings.federated.remove'),
      about: strings('settings.federated.$provider'),
      follows: strings('settings.federated.confirmRemove'),
      act: strings('settings.federated.remove'),
    );
    if (!sure) return;

    try {
      await AuthRepository(widget.auth.api).unlinkFederated(provider);
      await _loadIdentities();
    } catch (_) {
      if (!mounted) return;
      toast(context, Strings.of(context)('settings.federated.removeFailed'), isRefused: true);
    }
  }

  /// Whether this handset can perform the lock at all.
  ///
  /// `canCheckBiometrics` is a *capability* query — `deviceSupportsBiometrics()` in the
  /// package — not an enrolment one; enrolment is `getAvailableBiometrics()`, which nothing
  /// in `lib/` calls. The local variable here was named `enrolled` and the comment on the
  /// switch said the switch was live "only where a biometric is enrolled", neither of which
  /// was true.
  ///
  /// The gate is deliberately left as the capability. `LockScreen` authenticates with
  /// `biometricOnly: false`, so a handset that supports biometrics but has none enrolled
  /// still performs the lock through the device passcode — narrowing this to enrolment would
  /// take a working lock away from those readers. What was wrong was the description, so the
  /// description is what changed; see the comment on the switch below.
  Future<void> _checkBiometrics() async {
    try {
      final auth = LocalAuthentication();
      final supported = await auth.isDeviceSupported();
      final capable = await auth.canCheckBiometrics;
      if (!mounted) return;
      widget.settings.setBiometricAvailable(supported && capable);
    } catch (_) {
      if (!mounted) return;
      widget.settings.setBiometricAvailable(false);
    }
  }

  Future<void> _confirmSignOut({required bool everywhere}) async {
    final strings = Strings.of(context);
    final sure = await isSure(
      context,
      title: everywhere ? strings('settings.signOutAll') : strings('app.signOut'),
      about: _signInLabel(widget.auth.user?.signInName, strings.call),
      follows: strings(everywhere ? 'settings.signOutAllBody' : 'settings.signOutHere'),
      act: strings('app.signOut'),
      harms: everywhere,
    );
    if (sure) await widget.auth.signOut(everywhere: everywhere);
  }

  Future<void> _openSecondFactor() async {
    await openPage<void>(context, SecondFactorScreen(auth: widget.auth));
    if (mounted) setState(() {});
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: HeadBar(title: ScreenTitle(Strings.of(context)('settings.title'))),
    body: ListenableBuilder(
      listenable: widget.settings,
      builder: (context, _) {
        final hasUser = widget.auth.user != null;
        final waits = hasUser ? _waits(Strings.of(context)) : null;
        final comingIn = _comingIn(context);
        final looks = _looks(context);
        final about = _about(context);

        return PageBody(
          hasSides: true,
          pieces: MediaQuery.sizeOf(context).width >= Sides.window
              ? [
                  Sides([
                    if (hasUser) _locks(context, null),
                    if (waits != null) Aside(_waiting(waits)),
                    Aside(comingIn),
                    ?_administration(context),
                    ?_companies(),
                    Aside(looks),
                    Aside(about),
                  ]),
                ]
              : [
                  if (waits != null && Gripping.isFor(context))
                    Gripping(
                      above: (grip) => _locks(context, grip),
                      below: (grip) => _waiting(waits, grip),
                    )
                  else ...[
                    if (hasUser) _locks(context, null),
                    if (waits != null) _waiting(waits),
                  ],
                  comingIn,
                  ?_administration(context),
                  looks,
                  ?_companies(),
                  about,
                ],
        );
      },
    ),
  );

  Widget? _companies() => switch (widget.auth.user?.companies) {
    final companies? when companies.isNotEmpty => _Companies(companies),
    _ => null,
  };

  Widget? _administration(BuildContext context) {
    final strings = Strings.of(context);
    final pages = administrationPages(widget.auth);

    return pages.isEmpty
        ? null
        : RowPanel(
            title: strings('settings.administration'),
            children: [
              for (final (icon, name, body, page) in pages)
                EntryRow(
                  lead: SignMark(icon),
                  name: strings(name),
                  about: strings(body),
                  goesOn: true,
                  onTap: () => openPage<void>(context, page()),
                ),
            ],
          );
  }

  /// Which lock is missing, and the words that put it on.
  (String, String)? _waits(Strings strings) => switch (widget.auth.user!) {
    final user when !user.twoFactorEnabled => (
      strings('settings.secondWaits'),
      strings('secondFactor.enable'),
    ),
    final user when user.recoveryCodesLeft == 0 => (
      strings('settings.noCodesLeft'),
      strings('secondFactor.regenerate'),
    ),
    _ => null,
  };

  Widget _waiting((String, String) waits, [Cuts? grip]) => Tile(
    rank: Rank.signal,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: Space.three,
        children: [
          BesideGrip(grip, child: Text(waits.$1, style: context.type.titleMedium)),
          Act(waits.$2, kind: ActKind.main, onPressed: _openSecondFactor),
        ],
      ),
    ),
  );

  /// Whose account it is and which locks stand around it.
  Widget _locks(BuildContext context, Cuts? grip) {
    final strings = Strings.of(context);
    final settings = widget.settings;
    final user = widget.auth.user!;
    final off = strings('settings.lock.off');
    final locks = <Lock>[
      (name: strings('settings.lock.password'), isOn: true, off: null),
      (name: strings('secondFactor.title'), isOn: user.twoFactorEnabled, off: off),
      (
        name: strings('settings.lock.phone'),
        isOn: settings.biometricLock && settings.biometricAvailable,
        off: settings.biometricAvailable ? off : strings('metric.notConfigured'),
      ),
    ];
    final role = (strings.isArabic ? user.roleNameAr : null) ?? user.roleName;

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                NameText(user.name, style: context.type.headlineSmall),
                NameText(
                  _signInLabel(user.signInName, strings.call),
                  style: context.type.bodySmall,
                ),
                if (role != null) NameText(role, style: context.type.bodySmall),
              ],
            ),
            LockRings(locks, name: user.name),
            AboveGrip(
              grip,
              child: Text(
                strings('settings.locks', {
                  'on': locks.where((lock) => lock.isOn).length,
                  'all': locks.length,
                }),
                style: context.type.titleMedium,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _comingIn(BuildContext context) {
    final strings = Strings.of(context);
    final settings = widget.settings;
    final user = widget.auth.user;

    return RowPanel(
      title: strings('settings.comeIn'),
      foot: _identities.isEmpty
          ? null
          : Text(
              // Under all the ways in, so it names which of them it speaks of.
              '${strings('settings.federated.title')}: ${amidLine(strings('settings.federated.hint'))}',
              style: context.type.bodySmall,
            ),
      children: [
        MergeSemantics(
          child: EntryRow(
            lead: const SignMark(Signs.fingerprint),
            name: strings('settings.biometric'),
            // Offering a lock the handset cannot perform would be a promise the app cannot keep, so the switch is
            // live only where the device supports one. Supports, not has enrolled: `LockScreen` authenticates with
            // `biometricOnly: false`, so where nothing is enrolled the passcode of the device keeps the promise.
            about: strings(
              settings.biometricAvailable ? 'settings.biometricBody' : 'metric.notConfigured',
            ),
            figure: Switch.adaptive(
              value: settings.biometricLock,
              onChanged: settings.biometricAvailable
                  ? (value) {
                      HapticFeedback.selectionClick();
                      settings.setBiometricLock(value);
                    }
                  : null,
            ),
          ),
        ),
        if (user != null)
          Later<Json>(
            beside: user.id,
            load: AuthRepository(widget.auth.api).sessions,
            builder: (context, found) => _secondFactor(context, found),
            refused: (context) => _secondFactor(context, null),
            failed: (context, missed) => Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [_secondFactor(context, null), missed],
            ),
          ),
        for (final one in _identities)
          EntryRow(
            lead: const SignMark(Signs.link),
            name: strings('settings.federated.${one.provider}'),
            // The address the provider gave when the link was made. Absent is ordinary: Apple lets somebody hide
            // behind an address of the app's own.
            about: one.emailAtLink ?? strings('settings.federated.noAddress'),
            beneath: Align(
              alignment: AlignmentDirectional.centerStart,
              child: Act(
                strings('settings.federated.remove'),
                kind: ActKind.plain,
                onPressed: () => _unlink(one.provider),
              ),
            ),
          ),
        EntryRow(
          lead: const SignMark(Signs.leave),
          name: strings('app.signOut'),
          onTap: () => _confirmSignOut(everywhere: false),
        ),
        EntryRow(
          lead: SignMark(Signs.phone, hue: (hues) => hues.coral),
          name: strings('settings.signOutAll'),
          onTap: () => _confirmSignOut(everywhere: true),
        ),
      ],
    );
  }

  /// The way to the second step and to the devices, with how many of them are signed in once that is known.
  Widget _secondFactor(BuildContext context, Json? found) {
    final strings = Strings.of(context);
    final devices = found == null ? null : rowsOf(found['data']).length;

    return EntryRow(
      lead: const SignMark(Signs.shield),
      name: strings('secondFactor.settingsTitle'),
      about: [
        strings(
          widget.auth.user!.twoFactorEnabled ? 'settings.twoFactorOn' : 'settings.twoFactorOff',
        ),
        if (devices != null && devices > 0) strings.plural('settings.devices', devices),
      ].join('\n'),
      goesOn: true,
      onTap: _openSecondFactor,
    );
  }

  Widget _looks(BuildContext context) {
    final strings = Strings.of(context);
    final settings = widget.settings;

    return Tile(
      title: strings('settings.appearance'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.four,
        children: [
          ThemePages(chosen: settings.themeMode, onChoose: settings.setThemeMode),
          Semantics(
            container: true,
            label: strings('settings.language'),
            child: Segments<String>(
              isWide: true,
              choices: const [('ar', 'العربية'), ('en', 'English')],
              chosen: settings.locale.languageCode,
              onChoose: (value) {
                // The server writes alerts in both languages and answers in the one the request asks for, so the
                // choice has to reach the client as well as the widget tree.
                widget.auth.setApiLocale(value);
                settings.setLocale(Locale(value));
              },
            ),
          ),
        ],
      ),
    );
  }

  /// What the app speaks to and in which version: asked once a year, so it is folded and says the server alone.
  Widget _about(BuildContext context) {
    final strings = Strings.of(context);
    final server = widget.auth.serverBase ?? '—';

    return Tile(
      padding: const EdgeInsets.symmetric(horizontal: Space.four, vertical: Space.two),
      child: FoldRow(
        lead: const SignMark(Signs.info),
        name: strings('settings.about'),
        about: Uri.tryParse(server)?.host ?? server,
        within: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          spacing: Space.three,
          children: [
            Text(strings('settings.aboutBody'), style: context.type.bodyMedium),
            Pairs([
              (strings('settings.server'), isolated(server)),
              (strings('settings.build'), Env.buildFlavour),
              // Both contract numbers, so a mismatch can be read off the screen rather than diagnosed.
              (
                strings('settings.contract'),
                strings('update.versions', {
                  'app': Env.contract,
                  'server': widget.auth.api.serverContract ?? '—',
                }),
              ),
              (strings('settings.timezone'), isolated(Formats.businessZone)),
            ]),
            _CopyLine(
              label: strings('settings.privacy'),
              value: _privacyUrl(widget.auth.serverBase),
            ),
            WordLink.on(
              strings('settings.licences'),
              onPressed: () =>
                  showLicensePage(context: context, applicationName: strings('app.name')),
            ),
          ],
        ),
      ),
    );
  }
}

/// The companies this reader reads, and from which Odoo account each comes. Where all of them come from one, that is
/// said once under them.
class _Companies extends StatelessWidget {
  const _Companies(this.companies);

  final List<Company> companies;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final from = {for (final one in companies) one.connectionName};
    final isOne = from.length == 1 && from.first != null;
    String readFrom(String name) => strings('settings.readFrom', {'name': isolated(name)});

    return RowPanel(
      title: strings('settings.companiesRead'),
      foot: isOne ? Text(readFrom(from.first!), style: context.type.bodySmall) : null,
      children: [
        for (final one in companies)
          EntryRow(
            lead: WhoseMark(one.displayName, colour: companyAccent(one)),
            name: one.displayName,
            about: isOne || one.connectionName == null ? null : readFrom(one.connectionName!),
          ),
      ],
    );
  }
}

/// What to print under the signed-in person's name.
///
/// Note ٤ made the e-mail address optional, because the owner creates each account by hand and
/// hands it over in person; most of the accounts he creates now have a username and no address
/// at all. `SessionUser.email` is non-nullable and built with `'${user['email']}'`, so for such
/// an account it holds the four letters n-u-l-l — which is what this card printed, under the
/// person's own name, on the one screen that tells them who they are signed in as.
///
/// The model now carries a nullable `email`, a `username` and the server's own
/// `sign_in_identifier`, so what arrives here is either a real identifier or nothing. The
/// empty case is still handled, because an account can have neither on an older server.
String _signInLabel(String? identifier, String Function(String, [Map<String, Object?>?]) strings) {
  final trimmed = identifier?.trim() ?? '';
  if (trimmed.isEmpty) return strings('settings.noEmail');

  return trimmed;
}

/// The address this installation publishes its privacy policy at, or null when no
/// server has been chosen yet. `serverBase` carries the API path; the policy is a page
/// on the same host rather than an endpoint, so that suffix comes off.
String? _privacyUrl(String? serverBase) {
  if (serverBase == null || serverBase.isEmpty) return null;

  return '${serverBase.replaceFirst(RegExp(r'/api/v1/?$'), '')}/legal/privacy';
}

/// The address of the policy, copied with a touch: every installation serves its own, and reading an address off a
/// phone to type it elsewhere is worse.
class _CopyLine extends StatelessWidget {
  const _CopyLine({required this.label, required this.value});

  final String label;
  final String? value;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return EntryRow(
      name: label,
      about: value == null ? '—' : isolated(value!),
      way: value == null ? null : Signs.copy,
      goesOn: value != null,
      onTap: switch (value) {
        null => null,
        final address => () async {
          await Clipboard.setData(ClipboardData(text: address));
          if (context.mounted) toast(context, strings('settings.privacyCopied'));
        },
      },
    );
  }
}
