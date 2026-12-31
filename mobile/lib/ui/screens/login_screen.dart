/// Sign in, then the second factor if the account carries one.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../state/app_state.dart';
import '../widgets/primitives.dart' show readersEdge;
import 'access_pieces.dart';
import 'door.dart';
import 'way_back_screens.dart';
import '../kit/kit.dart';

class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key, required this.auth, this.settings});

  final AuthController auth;

  /// Where the language is kept that is chosen at the door.
  final SettingsController? settings;

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _first = FocusNode();
  final _second = FocusNode();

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
    _first.dispose();
    _second.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    FocusScope.of(context).unfocus();
    await widget.auth.signIn(
      email: _email.text.trim(),
      password: _password.text,
      deviceName: _deviceName(),
    );
    if (!mounted || widget.auth.lastError == null) return;
    Feel.refuse();
    // The box that is typed again has the keyboard, and what stands in it goes with the next letter.
    if (widget.auth.lastError != 'failed') return;
    _second.requestFocus();
    _password.selection = TextSelection(baseOffset: 0, extentOffset: _password.text.length);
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
    final wrong = auth.lastError;
    // Refused for what was typed: it is said at the field that is typed again. Everything else is about all of it.
    final isRefused = wrong == 'failed';

    return Door(
      asks: strings('auth.signIn'),
      foot: [
        if (widget.settings case final settings?) DoorLanguages(auth: auth, settings: settings),
        Text(strings('auth.private')),
        // An address runs from left to right in either language, and stands after its name.
        Text('${strings('settings.server')}: \u2066${auth.serverBase ?? '—'}\u2069'),
      ],
      child: AutofillGroup(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            if (wrong != null && !isRefused) ...[
              DoorSays(
                authErrorText(strings.call, wrong),
                isWrong: wrong != 'expired' && wrong != 'offline',
              ),
              if (wrong == 'inRecovery') InRecovery(auth: auth, name: _email.text.trim()),
            ],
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
            NamedField(
              strings('auth.signInName'),
              child: TextField(
                controller: _email,
                focusNode: _first,
                keyboardType: TextInputType.text,
                textInputAction: TextInputAction.next,
                autofillHints: const [AutofillHints.username],
                autocorrect: false,
                enableSuggestions: false,
                textDirection: TextDirection.ltr,
                textAlign: readersEdge(context),
              ),
            ),
            SecretField(
              label: strings('auth.password'),
              controller: _password,
              focus: _second,
              error: isRefused ? authErrorText(strings.call, wrong) : null,
              onChanged: (_) {},
              onDone: _submit,
            ),
            const SizedBox.shrink(),
            Act(
              key: const ValueKey('signIn'),
              strings('auth.signIn'),
              kind: ActKind.main,
              isWide: true,
              isUnderWay: auth.busy,
              onPressed: _submit,
            ),
          ],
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

    return Door(
      asks: strings('auth.twoFactor'),
      says: _recovery ? strings('auth.recoveryCode') : strings('auth.twoFactorBody'),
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
