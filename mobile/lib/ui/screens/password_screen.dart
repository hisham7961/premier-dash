/// The password the owner was given has to be replaced before anything else opens.
///
/// The API enforces this too — it refuses every other endpoint while the flag is set — so
/// this screen is the courteous half of a rule that is kept on the server.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../state/app_state.dart';
import '../../theme/app_theme.dart';
import '../kit/head.dart';

class ForcePasswordScreen extends StatefulWidget {
  const ForcePasswordScreen({super.key, required this.auth});

  final AuthController auth;

  @override
  State<ForcePasswordScreen> createState() => _ForcePasswordScreenState();
}

class _ForcePasswordScreenState extends State<ForcePasswordScreen> {
  final _current = TextEditingController();
  final _next = TextEditingController();
  final _confirm = TextEditingController();

  @override
  void dispose() {
    _current.dispose();
    _next.dispose();
    _confirm.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    FocusScope.of(context).unfocus();
    await widget.auth.changePassword(
      current: _current.text,
      next: _next.text,
      confirmation: _confirm.text,
    );
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final auth = widget.auth;

    return Scaffold(
      appBar: HeadBar(
        title: Text(strings('auth.mustChange')),
        actions: [TextButton(onPressed: () => auth.signOut(), child: Text(strings('app.signOut')))],
      ),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(20),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(strings('auth.mustChangeBody'), style: Theme.of(context).textTheme.bodyMedium),
              const SizedBox(height: 20),
              TextField(
                controller: _current,
                obscureText: true,
                decoration: InputDecoration(labelText: strings('auth.currentPassword')),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: _next,
                obscureText: true,
                decoration: InputDecoration(
                  labelText: strings('auth.newPassword'),
                  // The rule, stated before it is enforced. The owner lowered the minimum to
                  // four characters with no composition rules, and this screen said nothing
                  // at all — so the only way to learn what was acceptable was to be refused.
                  // Read from the server rather than written here, so the screen that asks
                  // and the server that judges cannot disagree the day he changes it.
                  helperText: strings('auth.passwordMin', {
                    'n': '${auth.user?.passwordMinLength ?? 4}',
                  }),
                ),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: _confirm,
                obscureText: true,
                decoration: InputDecoration(labelText: strings('auth.confirmPassword')),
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
              const SizedBox(height: 20),
              FilledButton(
                onPressed: auth.busy ? null : _submit,
                child: auth.busy
                    ? const SizedBox(
                        height: 18,
                        width: 18,
                        child: CircularProgressIndicator(strokeWidth: 2),
                      )
                    : Text(strings('app.save')),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
