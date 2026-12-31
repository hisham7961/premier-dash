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
import '../kit/kit.dart';
import 'door.dart';

class LockScreen extends StatefulWidget {
  const LockScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<LockScreen> createState() => _LockScreenState();
}

class _LockScreenState extends State<LockScreen> {
  final _localAuth = LocalAuthentication();
  bool _asking = false;

  /// The phone was asked and did not say that it is them.
  bool _isRefused = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _ask());
  }

  Future<void> _ask() async {
    if (_asking) return;
    setState(() {
      _asking = true;
      _isRefused = false;
    });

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
    setState(() {
      _asking = false;
      _isRefused = !passed;
    });
    if (passed) widget.auth.unlock();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    // Whose phone this is and what is in the house stays behind it: only the house itself is seen.
    return Door(
      asks: strings('auth.biometricPrompt'),
      says: _isRefused ? null : strings('auth.biometricReason'),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          if (_isRefused)
            Padding(
              padding: const EdgeInsets.only(bottom: Space.two),
              child: DoorSays(strings('auth.notConfirmed')),
            ),
          Act(
            strings('auth.unlock'),
            sign: Signs.fingerprint,
            kind: ActKind.main,
            isWide: true,
            isUnderWay: _asking,
            onPressed: _ask,
          ),
          Act(
            strings('app.signOut'),
            kind: ActKind.plain,
            isWide: true,
            onPressed: () => widget.auth.signOut(),
          ),
        ],
      ),
    );
  }
}
