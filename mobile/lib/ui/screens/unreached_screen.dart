/// The server did not answer when the app was opened, and there is a session to go on with.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/signs.dart';

/// Nobody is asked for a password they need not type: it is tried again by itself.
class UnreachedScreen extends StatefulWidget {
  const UnreachedScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<UnreachedScreen> createState() => _UnreachedScreenState();
}

class _UnreachedScreenState extends State<UnreachedScreen> {
  static const _every = Duration(seconds: 15);

  late final Timer _again = Timer.periodic(_every, (_) => _try());
  bool _trying = false;

  @override
  void initState() {
    super.initState();
    _again;
  }

  @override
  void dispose() {
    _again.cancel();
    super.dispose();
  }

  Future<void> _try() async {
    if (_trying) return;
    setState(() => _trying = true);
    await widget.auth.refreshSession();
    if (mounted) setState(() => _trying = false);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final offline = widget.auth.lastError == 'offline';

    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: Column(
              mainAxisSize: MainAxisSize.min,
              spacing: 12,
              children: [
                Icon(Signs.cloudOff, size: 52, color: PremierColors.of(context).warning),
                Text(
                  strings('session.unreachedTitle'),
                  style: text.titleLarge,
                  textAlign: TextAlign.center,
                ),
                Text(
                  strings(offline ? 'session.unreachedOffline' : 'session.unreachedBody'),
                  style: text.bodyMedium,
                  textAlign: TextAlign.center,
                ),
                const SizedBox(height: 8),
                FilledButton(onPressed: _trying ? null : _try, child: Text(strings('app.retry'))),
                TextButton(
                  onPressed: widget.auth.signInAgain,
                  child: Text(strings('session.signInAgain')),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
