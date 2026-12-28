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
import '../../theme/app_theme.dart';
import '../kit/signs.dart';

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
    final colors = PremierColors.of(context);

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
                  Icon(Signs.server, size: 36, color: PremierColors.of(context).brand),
                  const SizedBox(height: 18),
                  Text(strings('setup.title'), style: Theme.of(context).textTheme.headlineSmall),
                  const SizedBox(height: 8),
                  Text(strings('setup.body'), style: Theme.of(context).textTheme.bodyMedium),
                  const SizedBox(height: 22),
                  TextField(
                    controller: _controller,
                    keyboardType: TextInputType.url,
                    autocorrect: false,
                    textDirection: TextDirection.ltr,
                    decoration: InputDecoration(
                      labelText: strings('setup.field'),
                      hintText: strings('setup.hint'),
                      errorText: _error,
                    ),
                    onSubmitted: (_) => _submit(),
                  ),
                  const SizedBox(height: 18),
                  FilledButton(
                    onPressed: _busy ? null : _submit,
                    child: _busy
                        ? const SizedBox(
                            height: 18,
                            width: 18,
                            child: CircularProgressIndicator(strokeWidth: 2),
                          )
                        : Text(strings('setup.connect')),
                  ),
                  const SizedBox(height: 14),
                  Text(
                    strings('auth.private'),
                    style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.subtle),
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
