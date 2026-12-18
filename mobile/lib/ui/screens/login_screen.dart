/// Sign in, then the second factor if the account carries one.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';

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
                        TextField(
                          controller: _email,
                          keyboardType: TextInputType.emailAddress,
                          autofillHints: const [AutofillHints.username],
                          autocorrect: false,
                          textDirection: TextDirection.ltr,
                          decoration: InputDecoration(labelText: strings('auth.email')),
                        ),
                        const SizedBox(height: 12),
                        TextField(
                          controller: _password,
                          obscureText: _obscure,
                          autofillHints: const [AutofillHints.password],
                          decoration: InputDecoration(
                            labelText: strings('auth.password'),
                            suffixIcon: IconButton(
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
