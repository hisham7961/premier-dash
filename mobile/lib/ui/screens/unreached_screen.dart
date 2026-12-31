/// The server did not answer when the app was opened, and there is a session to go on with.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/primitives.dart' show isolated;
import 'legal/act_sheet.dart' show formatsOf;
import 'door.dart';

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

  /// When it was asked last, so that whoever waits sees that somebody goes on asking.
  DateTime _last = DateTime.now();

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
    if (!mounted) return;
    setState(() {
      _trying = false;
      _last = DateTime.now();
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final isOffline = widget.auth.lastError == 'offline';

    return Door(
      // It comes in from outside and stops before the letter; while it is asked again it comes nearer.
      reach: _trying ? 0.42 : 0.26,
      asks: strings('session.unreachedTitle'),
      says: strings(isOffline ? 'session.unreachedOffline' : 'session.unreachedBody'),
      foot: [
        Text(
          strings('session.lastTried', {
            'when': isolated(formatsOf(context).time(_last.toUtc().toIso8601String())),
          }),
        ),
        Text('${strings('settings.server')}: \u2066${widget.auth.serverBase ?? '—'}\u2069'),
      ],
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.two,
        children: [
          Act(
            strings('app.retry'),
            sign: Signs.sync,
            kind: ActKind.main,
            isWide: true,
            isUnderWay: _trying,
            onPressed: _try,
          ),
          Act(
            strings('session.signInAgain'),
            kind: ActKind.plain,
            isWide: true,
            onPressed: widget.auth.signInAgain,
          ),
        ],
      ),
    );
  }
}
