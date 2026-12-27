/// The biometric gate, when the owner has asked for one.
///
/// It guards the screen, not the token: the token is in the Keychain either way. What this
/// stops is the case the owner actually described — a phone handed to someone for a moment,
/// with the company's figures one tap away.
library;

import 'package:material_ui/material_ui.dart';
import 'package:local_auth/local_auth.dart';

import '../../l10n/strings.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/signs.dart';

class LockScreen extends StatefulWidget {
  const LockScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<LockScreen> createState() => _LockScreenState();
}

class _LockScreenState extends State<LockScreen> {
  final _localAuth = LocalAuthentication();
  bool _asking = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _ask());
  }

  Future<void> _ask() async {
    if (_asking) return;
    setState(() => _asking = true);

    var passed = false;
    try {
      passed = await _localAuth.authenticate(
        localizedReason: Strings.of(context)('auth.biometricReason'),
        biometricOnly: false,
        persistAcrossBackgrounding: true,
      );
    } catch (_) {
      // No enrolled biometric, or the platform refused. The owner can still sign out and
      // sign back in with a password; what must not happen is silently opening the app.
      passed = false;
    }

    if (!mounted) return;
    setState(() => _asking = false);
    if (passed) widget.auth.unlock();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Scaffold(
      body: SafeArea(
        child: Center(
          child: Padding(
            padding: const EdgeInsets.all(24),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Icon(Signs.fingerprint, size: 52, color: PremierColors.of(context).brand),
                const SizedBox(height: 18),
                Text(
                  strings('auth.biometricPrompt'),
                  style: Theme.of(context).textTheme.titleLarge,
                ),
                const SizedBox(height: 8),
                Text(
                  strings('auth.biometricReason'),
                  style: Theme.of(context).textTheme.bodyMedium,
                  textAlign: TextAlign.center,
                ),
                const SizedBox(height: 24),
                FilledButton(onPressed: _asking ? null : _ask, child: Text(strings('auth.unlock'))),
                TextButton(
                  onPressed: () => widget.auth.signOut(),
                  child: Text(strings('app.signOut')),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
