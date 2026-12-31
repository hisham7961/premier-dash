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
    if (_code.text.trim().isEmpty || widget.auth.busy) return;
    FocusScope.of(context).unfocus();
    final value = _code.text.trim();
    await widget.auth.submitTwoFactor(
      code: _recovery ? null : value,
      recoveryCode: _recovery ? value : null,
    );
    if (!mounted || widget.auth.lastError == null) return;
    Feel.refuse();
    // What was refused goes with the next digit.
    _code.selection = TextSelection(baseOffset: 0, extentOffset: _code.text.length);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final auth = widget.auth;
    final wrong = auth.lastError;
    // What is about the account or the way there is said over the field, and what is about the code at it.
    final isOfAll = const {
      'locked',
      'disabled',
      'inRecovery',
      'offline',
      'expired',
      'unavailable',
      'malformed',
    }.contains(wrong);
    final atCode = wrong == null || isOfAll ? null : authErrorText(strings.call, wrong);

    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (popped, _) => popped || auth.busy ? null : auth.cancelTwoFactor(),
      child: Door(
        // The password was right and brought it half way. Each digit takes it on.
        reach: _recovery ? 0.56 : 0.56 + 0.27 * _code.text.length / CodeField.length,
        // The way out. This screen is the app's whole `home:`, so there is no route to go back to, and on a
        // deactivated or locked account verifying cannot succeed, so without this there is no exit at all.
        head: DoorBack(
          says: strings('auth.backToSignIn'),
          onBack: auth.busy ? null : auth.cancelTwoFactor,
        ),
        asks: strings(_recovery ? 'auth.recoveryCode' : 'auth.twoFactor'),
        says: strings(_recovery ? 'reauth.recoveryHint' : 'auth.twoFactorBody'),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (isOfAll) ...[
              DoorSays(
                authErrorText(strings.call, wrong),
                isWrong: wrong != 'expired' && wrong != 'offline',
              ),
              const SizedBox(height: Space.four),
            ],
            if (_recovery)
              NamedField(
                strings('auth.recoveryCode'),
                wrong: atCode,
                child: TextField(
                  key: const ValueKey('recovery'),
                  controller: _code,
                  autofocus: true,
                  autocorrect: false,
                  enableSuggestions: false,
                  textCapitalization: TextCapitalization.characters,
                  textInputAction: TextInputAction.done,
                  textDirection: TextDirection.ltr,
                  textAlign: readersEdge(context),
                  onChanged: (_) => setState(() {}),
                  onSubmitted: (_) => _submit(),
                ),
              )
            else
              CodeField(
                key: const ValueKey('code'),
                controller: _code,
                label: strings('auth.twoFactor'),
                isNamed: false,
                isFirst: true,
                error: atCode,
                onChanged: (_) => setState(() {}),
                onDone: _submit,
                // Nothing is left to be asked once the sixth is there.
                onFull: _submit,
              ),
            const SizedBox(height: Space.five),
            Act(
              strings('auth.verify'),
              kind: ActKind.main,
              isWide: true,
              isUnderWay: auth.busy,
              onPressed: _submit,
            ),
            const SizedBox(height: Space.two),
            Act(
              strings(_recovery ? 'auth.usePassword' : 'auth.useRecovery'),
              kind: ActKind.plain,
              isWide: true,
              onPressed: () => setState(() {
                _recovery = !_recovery;
                _code.clear();
              }),
            ),
            wrong == 'inRecovery' ? InRecovery(auth: auth) : LostBoth(auth: auth),
          ],
        ),
      ),
    );
  }
}
