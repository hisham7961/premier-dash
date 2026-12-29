/// Sign in, then the second factor if the account carries one.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../state/app_state.dart';
import 'access_pieces.dart';
import 'way_back_screens.dart';
import '../kit/kit.dart';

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
    final auth = widget.auth;

    return _Door(
      title: strings('app.name'),
      about: strings('auth.lead'),
      below: [
        Text(strings('auth.private')),
        // An address runs from left to right in either language, and stands after its name.
        Text('${strings('settings.server')}: \u2066${auth.serverBase ?? '—'}\u2069'),
      ],
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Text(strings('auth.signIn'), style: context.type.titleLarge),
          const SizedBox(height: Space.four),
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
              floatingLabelBehavior: nameGoes(context),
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
                tooltip: strings(_obscure ? 'auth.showPassword' : 'auth.hidePassword'),
                onPressed: () => setState(() => _obscure = !_obscure),
                icon: Icon(_obscure ? Signs.eye : Signs.eyeOff),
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
                fontSize: TypeStep.one,
                fontWeight: FontWeight.w500,
              ),
            ),
          ],
          if (auth.lastError == 'inRecovery') InRecovery(auth: auth, name: _email.text.trim()),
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
        ],
      ),
    );
  }
}

/// The front door: whose house this is before anybody is asked for a word. The water of the house stands over the form,
/// black in both themes, and the form grips into it.
class _Door extends StatelessWidget {
  const _Door({
    required this.title,
    required this.about,
    required this.child,
    this.sign = Signs.insight,
    this.below = const [],
  });

  final String title;
  final String about;
  final IconData sign;
  final Widget child;

  /// Quiet, under the form.
  final List<Widget> below;

  @override
  Widget build(BuildContext context) {
    Widget over(Cuts? grip) => Tile(
      rank: Rank.lead,
      grip: grip,
      padding: EdgeInsets.zero,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(22, 22, 22, 18),
            child: Builder(
              builder: (context) => Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                spacing: Space.two,
                children: [
                  Container(
                    height: 50,
                    width: 50,
                    margin: const EdgeInsets.only(bottom: Space.two),
                    decoration: BoxDecoration(color: context.shades.signal, shape: BoxShape.circle),
                    child: Icon(sign, color: context.shades.onSignal, size: 25),
                  ),
                  Text(title, style: context.type.headlineSmall),
                  Text(
                    about,
                    style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
                  ),
                ],
              ),
            ),
          ),
          const BrandWater(),
        ],
      ),
    );

    return Scaffold(
      body: SafeArea(
        bottom: false,
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(Space.three, Space.three, Space.three, Space.six),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 460),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                spacing: Space.two,
                children: [
                  over(null),
                  Tile(padding: const EdgeInsets.fromLTRB(20, 22, 20, 20), child: child),
                  if (below.isNotEmpty)
                    Padding(
                      padding: const EdgeInsets.symmetric(
                        horizontal: Space.four,
                        vertical: Space.two,
                      ),
                      child: DefaultTextStyle.merge(
                        style: context.type.bodySmall?.copyWith(color: context.shades.text3),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          spacing: Space.two,
                          children: below,
                        ),
                      ),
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

    return _Door(
      title: strings('auth.twoFactor'),
      about: _recovery ? strings('auth.recoveryCode') : strings('auth.twoFactorBody'),
      sign: Signs.shield,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          TextField(
            controller: _code,
            keyboardType: _recovery ? TextInputType.text : TextInputType.number,
            autocorrect: false,
            textDirection: TextDirection.ltr,
            decoration: InputDecoration(
              labelText: _recovery ? strings('auth.recoveryCode') : strings('auth.twoFactor'),
            ),
            onSubmitted: (_) => _submit(),
          ),
          if (auth.lastError != null) ...[
            const SizedBox(height: 12),
            Text(
              authErrorText(strings.call, auth.lastError),
              style: TextStyle(
                color: PremierColors.of(context).negative,
                fontSize: TypeStep.one,
                fontWeight: FontWeight.w500,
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
              textAlign: TextAlign.center,
            ),
          ),
          auth.lastError == 'inRecovery' ? InRecovery(auth: auth) : LostBoth(auth: auth),
          // The way out. This screen is the app's whole `home:`, so there is no
          // AppBar to carry a back arrow and system back closes the app; and on a
          // deactivated or locked account verifying cannot succeed, so without this
          // there is no exit at all.
          TextButton(
            onPressed: auth.busy ? null : auth.cancelTwoFactor,
            child: Text(
              strings('auth.backToSignIn'),
              textAlign: TextAlign.center,
              style: context.type.bodyMedium?.copyWith(color: context.shades.text2),
            ),
          ),
        ],
      ),
    );
  }
}
