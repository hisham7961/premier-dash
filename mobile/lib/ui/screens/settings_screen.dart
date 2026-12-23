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
import '../../models/records.dart' show SessionUser;
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../widgets/primitives.dart';
import 'errors_screen.dart';
import 'files_set_aside_screen.dart';
import 'odoo_accounts_screen.dart';
import 'recoveries_screen.dart';
import 'second_factor_screen.dart';
import 'users_screen.dart';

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
    await Navigator.of(context)
        .push(MaterialPageRoute<void>(builder: (_) => SecondFactorScreen(auth: widget.auth)));
    if (mounted) setState(() {});
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final settings = widget.settings;
    final user = widget.auth.user;

    return Scaffold(
      appBar: AppBar(title: Text(strings('settings.title'))),
      body: ListenableBuilder(
        listenable: settings,
        builder: (context, _) => ListView(
          padding: const EdgeInsets.fromLTRB(16, 12, 16, 32),
          children: [
            if (user != null)
              SectionCard(
                title: strings('settings.account'),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(user.name, style: Theme.of(context).textTheme.titleMedium),
                    Text(
                      _signInLabel(user.signInName, strings.call),
                      style: Theme.of(context).textTheme.bodySmall,
                    ),
                    if (user.roleName != null) ...[
                      const SizedBox(height: 8),
                      StatusChip(
                        (strings.isArabic ? user.roleNameAr : null) ?? user.roleName!,
                        tone: PremierColors.of(context).brand,
                      ),
                    ],
                    if (user.companies.isNotEmpty) ...[
                      const SizedBox(height: 10),
                      Wrap(
                        spacing: 8,
                        runSpacing: 8,
                        children: [for (final c in user.companies) StatusChip(c.displayName)],
                      ),
                    ],
                  ],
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
            if (_canAdministerOdoo(user) ||
                canAdministerUsers(user) ||
                mayRecoverAccounts(user) ||
                mayDecideFiles(user)) ...[
              SectionCard(
                title: strings('settings.administration'),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    // Note ٤: creating a colleague's account from the phone. Gated on both
                    // keys the routes nest — `admin.view` then `admin.manage_users` — so a
                    // role holding only the second is not offered a screen that answers 403
                    // the moment it opens.
                    if (canAdministerUsers(user))
                      ListTile(
                        contentPadding: EdgeInsets.zero,
                        title: Text(strings('settings.users')),
                        subtitle: Text(strings('settings.usersBody')),
                        trailing: const Icon(Icons.group_outlined, size: 18),
                        onTap: () => Navigator.of(context).push(
                          MaterialPageRoute<void>(builder: (_) => UsersScreen(auth: widget.auth)),
                        ),
                      ),
                    if (mayRecoverAccounts(user))
                      ListTile(
                        contentPadding: EdgeInsets.zero,
                        title: Text(strings('recovery.title')),
                        subtitle: Text(strings('recovery.settingsBody')),
                        trailing: const Icon(Icons.lock_reset_rounded, size: 18),
                        onTap: () => Navigator.of(context).push(
                          MaterialPageRoute<void>(
                            builder: (_) => RecoveriesScreen(auth: widget.auth),
                          ),
                        ),
                      ),
                    if (mayDecideFiles(user))
                      ListTile(
                        contentPadding: EdgeInsets.zero,
                        title: Text(strings('filesAside.title')),
                        subtitle: Text(strings('filesAside.settingsBody')),
                        trailing: const Icon(Icons.gpp_maybe_outlined, size: 18),
                        onTap: () => Navigator.of(context).push(
                          MaterialPageRoute<void>(
                            builder: (_) => FilesSetAsideScreen(auth: widget.auth),
                          ),
                        ),
                      ),
                    if ((user?.can('admin.view') ?? false) &&
                        (user?.can('admin.view_errors') ?? false))
                      ListTile(
                        contentPadding: EdgeInsets.zero,
                        title: Text(strings('settings.errors')),
                        subtitle: Text(strings('settings.errorsBody')),
                        trailing: const Icon(Icons.error_outline_rounded, size: 18),
                        onTap: () => Navigator.of(context).push(
                          MaterialPageRoute<void>(builder: (_) => ErrorsScreen(auth: widget.auth)),
                        ),
                      ),
                    if (_canAdministerOdoo(user))
                      ListTile(
                        contentPadding: EdgeInsets.zero,
                        title: Text(strings('settings.odooAccounts')),
                        subtitle: Text(strings('settings.odooAccountsBody')),
                        trailing: const Icon(Icons.hub_outlined, size: 18),
                        onTap: () => Navigator.of(context).push(
                          MaterialPageRoute<void>(
                            builder: (_) => OdooAccountsScreen(auth: widget.auth),
                          ),
                        ),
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
                              style: const TextStyle(fontWeight: FontWeight.w600, fontSize: 14),
                            ),
                            // The address the provider gave when the link was made. Absent is
                            // ordinary: Apple lets a user hide behind a per-app relay address.
                            Text(
                              identity.emailAtLink ?? strings('settings.federated.noAddress'),
                              style: TextStyle(
                                fontSize: 12,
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
                    child: DropdownButton<ThemeMode>(
                      value: settings.themeMode,
                      isExpanded: true,
                      underline: const SizedBox.shrink(),
                      items: [
                        DropdownMenuItem(
                          value: ThemeMode.system,
                          child: Text(strings('settings.theme.system')),
                        ),
                        DropdownMenuItem(
                          value: ThemeMode.light,
                          child: Text(strings('settings.theme.light')),
                        ),
                        DropdownMenuItem(
                          value: ThemeMode.dark,
                          child: Text(strings('settings.theme.dark')),
                        ),
                      ],
                      onChanged: (mode) => mode == null ? null : settings.setThemeMode(mode),
                    ),
                  ),
                  const SizedBox(height: 14),
                  _Choice(
                    label: strings('settings.language'),
                    child: SizedBox(
                      width: double.infinity,
                      child: SegmentedButton<String>(
                        segments: const [
                          ButtonSegment(value: 'ar', label: Text('العربية')),
                          ButtonSegment(value: 'en', label: Text('English')),
                        ],
                        selected: {settings.locale.languageCode},
                        onSelectionChanged: (value) {
                          // The server writes alerts in both languages and answers in the
                          // one the request asks for, so the choice has to reach the client
                          // as well as the widget tree.
                          widget.auth.setApiLocale(value.first);
                          settings.setLocale(Locale(value.first));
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
                    title: Text(strings('settings.biometric')),
                    subtitle: Text(
                      settings.biometricAvailable
                          ? strings('settings.biometricBody')
                          : strings('metric.notConfigured'),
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
                      trailing: const Icon(Icons.phonelink_lock_rounded, size: 18),
                      onTap: () => _openSecondFactor(),
                    ),
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    title: Text(strings('app.signOut')),
                    trailing: const Icon(Icons.logout_rounded, size: 18),
                    onTap: () => _confirmSignOut(everywhere: false),
                  ),
                  ListTile(
                    contentPadding: EdgeInsets.zero,
                    title: Text(
                      strings('settings.signOutAll'),
                      style: TextStyle(
                        color: PremierColors.of(context).negative,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    trailing: Icon(
                      Icons.phonelink_erase_rounded,
                      size: 18,
                      color: PremierColors.of(context).negative,
                    ),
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
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

/// Whether this reader may open the Integration Center at all.
///
/// `admin.view` reaches the administration section; `admin.manage_odoo` is what the connection
/// routes themselves are gated on. Both, or the entry is absent rather than present and refused.
bool _canAdministerOdoo(SessionUser? user) =>
    user != null && user.can('admin.view') && user.can('admin.manage_odoo');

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
      borderRadius: BorderRadius.circular(8),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 6),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(label, style: Theme.of(context).textTheme.bodySmall),
            const SizedBox(height: 2),
            Row(
              children: [
                Icon(Icons.copy_rounded, size: 15, color: Theme.of(context).colorScheme.primary),
                const SizedBox(width: 6),
                // An address reads left to right whichever way the page runs, and
                // without this the scheme and the path swap ends in Arabic.
                Expanded(
                  child: Text(
                    address,
                    textDirection: TextDirection.ltr,
                    overflow: TextOverflow.ellipsis,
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
              style: Theme.of(context).textTheme.bodySmall?.copyWith(fontSize: 11.5),
              textAlign: TextAlign.end,
              maxLines: 2,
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
