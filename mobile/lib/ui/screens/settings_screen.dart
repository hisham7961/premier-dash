/// Settings: how it looks, which language, whether to ask for a fingerprint, and who is
/// signed in. Nothing about the business lives here.
library;

import 'package:flutter/services.dart' show Clipboard, ClipboardData;
import 'package:material_ui/material_ui.dart';
import 'package:local_auth/local_auth.dart';

import '../../core/env.dart';
import '../../core/formats.dart';
import '../../l10n/strings.dart';
import '../../data/repositories.dart' show AuthRepository;
import '../../models/platform_errors.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/own_page.dart';
import '../widgets/primitives.dart';
import 'errors_screen.dart';
import 'files_set_aside_screen.dart';
import 'odoo_accounts_screen.dart';
import 'recoveries_screen.dart';
import 'second_factor_screen.dart';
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
        (icon, name, body, () => OwnPage(auth: auth, page: id, child: screen(auth))),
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

    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text(strings('settings.federated.remove')),
        content: ProseText(strings('settings.federated.confirmRemove')),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: Text(strings('app.cancel')),
          ),
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: Text(strings('settings.federated.remove')),
          ),
        ],
      ),
    );

    if (confirmed != true) return;

    try {
      await AuthRepository(widget.auth.api).unlinkFederated(provider);
      await _loadIdentities();
    } catch (_) {
      if (!mounted) return;
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(Strings.of(context)('settings.federated.removeFailed'))),
      );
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
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        title: Text(everywhere ? strings('settings.signOutAll') : strings('app.signOut')),
        actions: [
          TextButton(
            onPressed: () => Navigator.of(context).pop(false),
            child: Text(strings('app.cancel')),
          ),
          FilledButton(
            onPressed: () => Navigator.of(context).pop(true),
            child: Text(strings('app.signOut')),
          ),
        ],
      ),
    );
    if (confirmed == true) await widget.auth.signOut(everywhere: everywhere);
  }

  Future<void> _openSecondFactor() async {
    await openPage<void>(context, SecondFactorScreen(auth: widget.auth));
    if (mounted) setState(() {});
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final settings = widget.settings;
    final user = widget.auth.user;

    return Scaffold(
      appBar: HeadBar(title: Text(strings('settings.title'))),
      body: ListenableBuilder(
        listenable: settings,
        builder: (context, _) => ListView(
          padding: pageRoom(context),
          children: [
            if (user != null)
              Tile(
                block: (hues) => hues.orchid,
                title: strings('settings.account'),
                child: Builder(
                  builder: (context) => Column(
                    crossAxisAlignment: CrossAxisAlignment.stretch,
                    spacing: Space.three,
                    children: [
                      Row(
                        spacing: Space.three,
                        children: [
                          Initial(user.name, size: 58),
                          Expanded(
                            child: Column(
                              crossAxisAlignment: CrossAxisAlignment.start,
                              children: [
                                Text(user.name, style: context.type.titleLarge),
                                Text(
                                  _signInLabel(user.signInName, strings.call),
                                  style: context.type.bodySmall,
                                ),
                                if (user.roleName != null)
                                  Text(
                                    (strings.isArabic ? user.roleNameAr : null) ?? user.roleName!,
                                    style: context.type.labelLarge,
                                  ),
                              ],
                            ),
                          ),
                        ],
                      ),
                      if (user.companies.isNotEmpty)
                        Wrap(
                          spacing: Space.two,
                          runSpacing: Space.two,
                          children: [
                            for (final one in user.companies)
                              DecoratedBox(
                                decoration: BoxDecoration(
                                  color: context.hues.track,
                                  borderRadius: BorderRadius.circular(Corner.inner),
                                ),
                                child: Padding(
                                  padding: const EdgeInsets.symmetric(
                                    horizontal: Space.three,
                                    vertical: Space.one + 1,
                                  ),
                                  child: Text(one.displayName, style: context.type.labelMedium),
                                ),
                              ),
                          ],
                        ),
                    ],
                  ),
                ),
              ),
            const SizedBox(height: 14),

            // Administration destinations, where the role reaches them.
            //
            // Two gates, not one, exactly as `shell_screen.dart` derives them: `routes/api.php`
            // wraps the whole `/admin` prefix in `permission:admin.view` and then puts each
            // page's own key on the route inside it, so a role holding `admin.manage_odoo`
            // without `admin.view` would be offered a screen that answers 403 the moment it is
            // opened, with nothing on it to say whether it is broken or simply not theirs.
            //
            // Settings is where this lives because it is where the handset already answers
            // "who am I signed in as, and against which server" — the Integration Center is the
            // same question one level out, about which Odoo accounts this server reads. The
            // navigation sheet in `shell_screen.dart` should carry it too; that file belongs to
            // another cluster and the exact entry is in F4's handoffs.
            if (administrationPages(widget.auth) case final pages when pages.isNotEmpty) ...[
              SectionCard(
                title: strings('settings.administration'),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    for (final (icon, name, body, page) in pages)
                      ListTile(
                        contentPadding: EdgeInsets.zero,
                        leading: SignMark(icon),
                        title: Text(strings(name)),
                        subtitle: Text(strings(body)),
                        trailing: const Icon(Signs.onward, size: 18),
                        onTap: () => openPage<void>(context, page()),
                      ),
                  ],
                ),
              ),
              const SizedBox(height: 14),
            ],

            /*
             * V4-OPS. Shown only when something is linked, which until the provider flow ships
             * is never — and that is the honest state rather than a gap. Getting an ID token
             * needs Google's or Apple's native flow, which needs a platform plugin this app does
             * not depend on and a device to verify on; a "Sign in with Google" button that
             * cannot produce a token is worse than no button. Revoking a link does not wait on
             * any of that, so the half that can work is here and works.
             */
            if (_identities.isNotEmpty) ...[
              SectionCard(
                title: strings('settings.federated.title'),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    ProseText(strings('settings.federated.hint')),
                    for (final identity in _identities) ...[
                      const SizedBox(height: 10),
                      FigureRow(
                        start: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(
                              strings('settings.federated.${identity.provider}'),
                              style: const TextStyle(
                                fontWeight: FontWeight.w500,
                                fontSize: TypeStep.two,
                              ),
                            ),
                            // The address the provider gave when the link was made. Absent is
                            // ordinary: Apple lets a user hide behind a per-app relay address.
                            Text(
                              identity.emailAtLink ?? strings('settings.federated.noAddress'),
                              style: TextStyle(
                                fontSize: TypeStep.zero,
                                color: PremierColors.of(context).muted,
                              ),
                            ),
                          ],
                        ),
                        end: TextButton(
                          onPressed: () => _unlink(identity.provider),
                          child: Text(strings('settings.federated.remove')),
                        ),
                      ),
                    ],
                  ],
                ),
              ),
              const SizedBox(height: 14),
            ],

            SectionCard(
              title: strings('settings.appearance'),
              // The label sits above its control rather than beside it. A three-way
              // theme choice, and two language names, need the width of the card:
              // in the trailing slot of a row they were cut off at larger text sizes.
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  _Choice(
                    label: strings('settings.theme'),
                    child: SizedBox(
                      width: double.infinity,
                      child: Segments<ThemeMode>(
                        isWide: true,
                        choices: [
                          (ThemeMode.system, strings('settings.theme.system')),
                          (ThemeMode.light, strings('settings.theme.light')),
                          (ThemeMode.dark, strings('settings.theme.dark')),
                        ],
                        chosen: settings.themeMode,
                        onChoose: settings.setThemeMode,
                      ),
                    ),
                  ),
                  const SizedBox(height: 14),
                  _Choice(
                    label: strings('settings.language'),
                    child: SizedBox(
                      width: double.infinity,
                      child: Segments<String>(
                        isWide: true,
                        choices: const [('ar', 'العربية'), ('en', 'English')],
                        chosen: settings.locale.languageCode,
                        onChoose: (value) {
                          // The server writes alerts in both languages and answers in the
                          // one the request asks for, so the choice has to reach the client
                          // as well as the widget tree.
                          widget.auth.setApiLocale(value);
                          settings.setLocale(Locale(value));
                        },
                      ),
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 14),

            SectionCard(
              title: strings('settings.security'),
              child: Column(
                children: [
                  SwitchListTile.adaptive(
                    contentPadding: EdgeInsets.zero,
                    value: settings.biometricLock,
                    // Offering a lock the handset cannot perform would be a promise the app
                    // cannot keep, so the switch is live only where the device supports a
                    // biometric lock at all. Supports, not has enrolled: `LockScreen`
                    // authenticates with `biometricOnly: false`, so where nothing is
                    // enrolled the device passcode is what keeps the promise. This said
                    // "only where a biometric is enrolled", which the gate above has never
                    // asked and which no code in `lib/` asks anywhere.
                    onChanged: settings.biometricAvailable ? settings.setBiometricLock : null,
                    // Only the switch is quiet where it cannot be turned: what it is and why it cannot are read.
                    title: Text(strings('settings.biometric'), style: context.type.bodyLarge),
                    subtitle: Text(
                      settings.biometricAvailable
                          ? strings('settings.biometricBody')
                          : strings('metric.notConfigured'),
                      style: context.type.bodySmall,
                    ),
                  ),
                  const Divider(height: 20),
                  if (user != null)
                    ListTile(
                      contentPadding: EdgeInsets.zero,
                      title: Text(strings('secondFactor.settingsTitle')),
                      subtitle: Text(
                        strings(
                          user.twoFactorEnabled ? 'settings.twoFactorOn' : 'settings.twoFactorOff',
                        ),
                        style: TextStyle(
                          color: user.twoFactorEnabled ? null : PremierColors.of(context).warning,
                        ),
                      ),
                      leading: const SignMark(Signs.shield),
                      trailing: const Icon(Signs.onward, size: 18),
                      onTap: () => _openSecondFactor(),
                    ),
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    title: Text(strings('app.signOut')),
                    leading: const SignMark(Signs.leave),
                    onTap: () => _confirmSignOut(everywhere: false),
                  ),
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    title: Text(
                      strings('settings.signOutAll'),
                      style: TextStyle(
                        color: PremierColors.of(context).negative,
                        fontWeight: FontWeight.w500,
                      ),
                    ),
                    leading: SignMark(Signs.phone, hue: (hues) => hues.coral),
                    onTap: () => _confirmSignOut(everywhere: true),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 14),

            SectionCard(
              title: strings('settings.about'),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    strings('settings.aboutBody'),
                    style: Theme.of(context).textTheme.bodyMedium,
                  ),
                  const SizedBox(height: 12),
                  _Line(label: strings('settings.server'), value: widget.auth.serverBase ?? '—'),
                  _Line(label: strings('settings.build'), value: Env.buildFlavour),
                  // Both contract numbers, so a mismatch can be read off the screen rather
                  // than diagnosed. They agree in every healthy install.
                  _Line(
                    label: strings('settings.contract'),
                    value: strings('update.versions', {
                      'app': Env.contract,
                      'server': widget.auth.api.serverContract ?? '—',
                    }),
                  ),
                  _Line(label: strings('settings.timezone'), value: Formats.businessZone),
                  const SizedBox(height: 12),
                  // Every installation serves its own policy, so the address depends on
                  // which server this device is pointed at. Tapping copies it, because
                  // reading a URL off a phone screen and typing it elsewhere is worse.
                  _CopyLine(
                    label: strings('settings.privacy'),
                    value: _privacyUrl(widget.auth.serverBase),
                  ),
                  Transform.translate(
                    offset: Offset(
                      Directionality.of(context) == TextDirection.rtl ? Space.three : -Space.three,
                      0,
                    ),
                    child: WordLink.on(
                      strings('settings.licences'),
                      onPressed: () =>
                          showLicensePage(context: context, applicationName: strings('app.name')),
                    ),
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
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

class _CopyLine extends StatelessWidget {
  const _CopyLine({required this.label, required this.value});

  final String label;
  final String? value;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final address = value;

    if (address == null) return _Line(label: label, value: '\u2014');

    return InkWell(
      onTap: () async {
        await Clipboard.setData(ClipboardData(text: address));
        if (!context.mounted) return;
        ScaffoldMessenger.of(context)
            .showSnackBar(SnackBar(content: Text(strings('settings.privacyCopied'))));
      },
      borderRadius: BorderRadius.circular(Corner.mark),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 6),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(label, style: Theme.of(context).textTheme.bodySmall),
            const SizedBox(height: 2),
            Row(
              children: [
                Icon(Signs.copy, size: 15, color: Theme.of(context).colorScheme.primary),
                const SizedBox(width: 6),
                // An address reads left to right whichever way the page runs, and
                // without this the scheme and the path swap ends in Arabic.
                Expanded(
                  child: Text(
                    address,
                    textDirection: TextDirection.ltr,
                    style: Theme.of(context).textTheme.bodySmall
                        ?.copyWith(color: Theme.of(context).colorScheme.primary),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _Line extends StatelessWidget {
  const _Line({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 4),
    child: Row(
      children: [
        Expanded(
          child: Text(
            label,
            style: Theme.of(context).textTheme.bodySmall
                ?.copyWith(color: PremierColors.of(context).muted),
          ),
        ),
        Flexible(
          child: Directionality(
            textDirection: TextDirection.ltr,
            child: Text(
              value,
              style: Theme.of(context).textTheme.bodySmall?.copyWith(fontSize: TypeStep.zero),
              textAlign: TextAlign.end,
              maxLines: 4,
              overflow: TextOverflow.ellipsis,
            ),
          ),
        ),
      ],
    ),
  );
}

/// A setting whose control is wider than a trailing slot: the label on one line,
/// the control on the next, both reading from the start edge in either language.
class _Choice extends StatelessWidget {
  const _Choice({required this.label, required this.child});

  final String label;
  final Widget child;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      Padding(
        padding: const EdgeInsets.only(bottom: 6),
        child: Text(label, style: Theme.of(context).textTheme.bodyMedium),
      ),
      child,
    ],
  );
}
