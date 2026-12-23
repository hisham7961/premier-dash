/// Sign in, then the second factor if the account carries one.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import 'legal/act_sheet.dart' show openPage;
import 'way_back_screens.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _email = TextEditingController();
  final _password = TextEditingController();
  bool _obscure = true;

  @override
  void initState() {
    super.initState();
    _goOnWithRecovery();
  }

  /// The phone may have put this app away while its reader was in the authenticator app, setting up a
  /// new one. They find themselves where they were.
  Future<void> _goOnWithRecovery() async {
    if (await widget.auth.keptRecovery() == null || !mounted) return;
    await openPage<void>(context, WayBackScreen(auth: widget.auth));
  }

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    FocusScope.of(context).unfocus();
    await widget.auth.signIn(
      email: _email.text.trim(),
      password: _password.text,
      deviceName: _deviceName(),
    );
  }

  /// A name the owner will recognise in the device list, without reading anything off the
  /// handset that the backend has no business storing.
  String _deviceName() {
    final platform = Theme.of(context).platform;
    return switch (platform) {
      TargetPlatform.iOS => 'iPhone',
      TargetPlatform.android => 'Android phone',
      _ => 'Mobile',
    };
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final auth = widget.auth;

    // A front door rather than a form floating in the middle of an empty screen: the brand
    // band states whose system this is before anyone is asked for a password, and the form
    // sits under it on the page's own surface. The web dashboard opens the same way.
    return Scaffold(
      body: SafeArea(
        bottom: false,
        child: SingleChildScrollView(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              Container(
                padding: const EdgeInsets.fromLTRB(24, 36, 24, 32),
                decoration: const BoxDecoration(
                  gradient: LinearGradient(
                    colors: [Tone.brand, Tone.brandDeep],
                    begin: Alignment.topLeft,
                    end: Alignment.bottomRight,
                  ),
                ),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Container(
                      height: 46,
                      width: 46,
                      decoration: BoxDecoration(
                        color: Colors.white.withValues(alpha: 0.18),
                        borderRadius: BorderRadius.circular(12),
                      ),
                      child: const Icon(Icons.insights_rounded, color: Colors.white, size: 24),
                    ),
                    const SizedBox(height: 18),
                    Text(
                      strings('app.name'),
                      style: Theme.of(context).textTheme.headlineSmall
                          ?.copyWith(color: Colors.white),
                    ),
                    const SizedBox(height: 6),
                    Text(
                      strings('auth.lead'),
                      style: Theme.of(context).textTheme.bodyMedium
                          ?.copyWith(color: Colors.white.withValues(alpha: 0.86)),
                    ),
                  ],
                ),
              ),
              Center(
                child: ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 420),
                  child: Padding(
                    padding: const EdgeInsets.fromLTRB(24, 28, 24, 32),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(strings('auth.signIn'), style: Theme.of(context).textTheme.titleLarge),
                        const SizedBox(height: 18),
                        // The identifier, which since note ٤ is a username as often as an
                        // address: the owner creates the accounts by hand and hands them over
                        // in person, so an e-mail address is optional and most of them have
                        // none. Two things here were about an address and had to stop being:
                        //
                        //  - `TextInputType.emailAddress` puts an iOS and Android keyboard
                        //    into its address layout, which is a keyboard with an `@` and a
                        //    `.com` and — on iOS — no space bar. It does not refuse a bare
                        //    username the way the web's `type="email"` did, but it tells the
                        //    person they are in the wrong box, which on the one screen that
                        //    stands between them and the app is reason enough.
                        //  - The label said "Email". A field that takes either and names one
                        //    of them is how somebody concludes their username is not accepted
                        //    and stops.
                        //
                        // `AutofillHints.username` was already right and stays: it is the hint
                        // for a sign-in identifier of either kind, and the password manager
                        // pairing below it depends on it.
                        //
                        // What did NOT change is the controller's name or the payload key. The
                        // field goes on the wire as `email`, carrying either identifier,
                        // because the server's login rate limiter buckets per account by
                        // reading `email` off the request — renaming it would drop every
                        // request into one shared bucket. `LoginController`'s docblock is the
                        // authority on that and `test/auth_payload_test.dart` pins it.
                        TextField(
                          controller: _email,
                          keyboardType: TextInputType.text,
                          autofillHints: const [AutofillHints.username],
                          autocorrect: false,
                          textDirection: TextDirection.ltr,
                          decoration: InputDecoration(
                            labelText: strings('auth.signInName'),
                            // Large text is longer than the field, and on its edge there is more room.
                            floatingLabelBehavior: MediaQuery.textScalerOf(context).scale(16) < 18
                                ? null
                                : FloatingLabelBehavior.always,
                          ),
                        ),
                        const SizedBox(height: 12),
                        TextField(
                          controller: _password,
                          obscureText: _obscure,
                          autofillHints: const [AutofillHints.password],
                          decoration: InputDecoration(
                            labelText: strings('auth.password'),
                            suffixIcon: IconButton(
                              tooltip: strings(
                                _obscure ? 'auth.showPassword' : 'auth.hidePassword',
                              ),
                              onPressed: () => setState(() => _obscure = !_obscure),
                              icon: Icon(
                                _obscure
                                    ? Icons.visibility_outlined
                                    : Icons.visibility_off_outlined,
                              ),
                            ),
                          ),
                          onSubmitted: (_) => _submit(),
                        ),
                        if (auth.lastError != null) ...[
                          const SizedBox(height: 12),
                          Text(
                            authErrorText(strings.call, auth.lastError),
                            style: TextStyle(
                              color: PremierColors.of(context).negative,
                              fontSize: 13,
                              fontWeight: FontWeight.w600,
                            ),
                          ),
                        ],
                        if (auth.lastError == 'inRecovery')
                          InRecovery(auth: auth, name: _email.text.trim()),
                        const SizedBox(height: 18),
                        FilledButton(
                          onPressed: auth.busy ? null : _submit,
                          child: auth.busy
                              ? const SizedBox(
                                  height: 18,
                                  width: 18,
                                  child: CircularProgressIndicator(strokeWidth: 2),
                                )
                              : Text(strings('auth.signIn')),
                        ),
                        const SizedBox(height: 16),
                        Text(
                          strings('auth.private'),
                          style: Theme.of(context).textTheme.bodySmall
                              ?.copyWith(color: colors.subtle),
                        ),
                        const SizedBox(height: 10),
                        Text(
                          '${strings('settings.server')}: ${auth.serverBase ?? '—'}',
                          style: Theme.of(context).textTheme.bodySmall
                              ?.copyWith(color: colors.subtle, fontSize: 11),
                          textDirection: TextDirection.ltr,
                        ),
                      ],
                    ),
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

class TwoFactorScreen extends StatefulWidget {
  const TwoFactorScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<TwoFactorScreen> createState() => _TwoFactorScreenState();
}

class _TwoFactorScreenState extends State<TwoFactorScreen> {
  final _code = TextEditingController();
  bool _recovery = false;

  @override
  void dispose() {
    _code.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    FocusScope.of(context).unfocus();
    final value = _code.text.trim();
    await widget.auth.submitTwoFactor(
      code: _recovery ? null : value,
      recoveryCode: _recovery ? value : null,
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final auth = widget.auth;

    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 420),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Icon(Icons.shield_outlined, size: 34, color: PremierColors.of(context).brand),
                  const SizedBox(height: 16),
                  Text(strings('auth.twoFactor'), style: Theme.of(context).textTheme.headlineSmall),
                  const SizedBox(height: 8),
                  Text(
                    _recovery ? strings('auth.recoveryCode') : strings('auth.twoFactorBody'),
                    style: Theme.of(context).textTheme.bodyMedium,
                  ),
                  const SizedBox(height: 20),
                  TextField(
                    controller: _code,
                    keyboardType: _recovery ? TextInputType.text : TextInputType.number,
                    autocorrect: false,
                    textDirection: TextDirection.ltr,
                    decoration: InputDecoration(
                      labelText: _recovery
                          ? strings('auth.recoveryCode')
                          : strings('auth.twoFactor'),
                    ),
                    onSubmitted: (_) => _submit(),
                  ),
                  if (auth.lastError != null) ...[
                    const SizedBox(height: 12),
                    Text(
                      authErrorText(strings.call, auth.lastError),
                      style: TextStyle(
                        color: PremierColors.of(context).negative,
                        fontSize: 13,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ],
                  const SizedBox(height: 18),
                  FilledButton(
                    onPressed: auth.busy ? null : _submit,
                    child: auth.busy
                        ? const SizedBox(
                            height: 18,
                            width: 18,
                            child: CircularProgressIndicator(strokeWidth: 2),
                          )
                        : Text(strings('auth.verify')),
                  ),
                  const SizedBox(height: 10),
                  TextButton(
                    onPressed: () => setState(() {
                      _recovery = !_recovery;
                      _code.clear();
                    }),
                    child: Text(
                      _recovery ? strings('auth.usePassword') : strings('auth.useRecovery'),
                    ),
                  ),
                  auth.lastError == 'inRecovery' ? InRecovery(auth: auth) : LostBoth(auth: auth),
                  // The way out. This screen is the app's whole `home:`, so there is no
                  // AppBar to carry a back arrow and system back closes the app; and on a
                  // deactivated or locked account verifying cannot succeed, so without this
                  // there is no exit at all.
                  TextButton(
                    onPressed: auth.busy ? null : auth.cancelTwoFactor,
                    child: Text(strings('auth.backToSignIn')),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
