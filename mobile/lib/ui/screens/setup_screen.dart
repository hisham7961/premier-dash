/// First launch: which server. **Unreachable in the shipped app.**
///
/// This screen is drawn for `AuthStage.needsServer`, and nothing enters that stage:
/// `AuthController.bootstrap()` attaches `Env.apiBaseUrl` — a host compiled into the build —
/// before the first frame, so the app goes to sign-in and never here. It used to say "the app
/// ships with no address baked in", which was true when it was written and is not now.
///
/// Kept rather than deleted because which way to resolve it is a decision for the owner:
/// remove this screen, `setServer`, the `premier.server_base` preference and the
/// `needsServer` stage; or keep them and move the host to a `--dart-define` so a build can be
/// made for one person again. See FLT-006. What is not kept is a comment that says the
/// second while the code does the first.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/env.dart';
import '../../l10n/strings.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/primitives.dart' show readersEdge;
import 'door.dart';

class SetupScreen extends StatefulWidget {
  const SetupScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<SetupScreen> createState() => _SetupScreenState();
}

class _SetupScreenState extends State<SetupScreen> {
  final _controller = TextEditingController(text: 'https://');
  String? _error;
  bool _busy = false;

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    final strings = Strings.of(context);
    final value = _controller.text.trim();

    if (!Env.isAcceptableBase(value)) {
      setState(() => _error = strings('setup.invalid'));
      return;
    }

    setState(() {
      _busy = true;
      _error = null;
    });

    final accepted = await widget.auth.setServer(value);
    if (!mounted) return;
    setState(() {
      _busy = false;
      if (!accepted) _error = strings('setup.invalid');
    });
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return Door(
      // Nothing comes from anywhere until it is known from where.
      reach: _busy ? 0.33 : 0.2,
      asks: strings('setup.title'),
      says: strings('setup.body'),
      foot: [Text(strings('auth.private'))],
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.five,
        children: [
          NamedField(
            strings('setup.field'),
            help: strings('setup.hint'),
            wrong: _error,
            child: TextField(
              controller: _controller,
              keyboardType: TextInputType.url,
              textInputAction: TextInputAction.go,
              autocorrect: false,
              enableSuggestions: false,
              textDirection: TextDirection.ltr,
              textAlign: readersEdge(context),
              onChanged: (_) => _error == null ? null : setState(() => _error = null),
              onSubmitted: (_) => _submit(),
            ),
          ),
          Act(
            strings('setup.connect'),
            kind: ActKind.main,
            isWide: true,
            isUnderWay: _busy,
            onPressed: _submit,
          ),
        ],
      ),
    );
  }
}
