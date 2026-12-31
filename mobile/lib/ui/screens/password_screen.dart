/// The password the owner was given has to be replaced before anything else opens.
///
/// The API enforces this too — it refuses every other endpoint while the flag is set — so
/// this screen is the courteous half of a rule that is kept on the server.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../state/app_state.dart';
import '../kit/kit.dart';
import '../widgets/primitives.dart' show isolated;
import 'access_pieces.dart';
import 'door.dart';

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

  /// The second one is not the first, which is said before anything is sent.
  bool _isDifferent = false;

  int get _least => widget.auth.user?.passwordMinLength ?? 4;

  @override
  void dispose() {
    _current.dispose();
    _next.dispose();
    _confirm.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    setState(() => _isDifferent = _confirm.text.isNotEmpty && _next.text != _confirm.text);
    if (_isDifferent) return Feel.refuse();
    FocusScope.of(context).unfocus();
    await widget.auth.changePassword(
      current: _current.text,
      next: _next.text,
      confirmation: _confirm.text,
    );
    if (mounted && widget.auth.lastError != null) Feel.refuse();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final auth = widget.auth;
    final user = auth.user;
    final said = auth.lastError == null ? null : authErrorText(strings.call, auth.lastError);
    String? at(String field) => auth.lastErrorAt == field ? said : null;
    const fields = {'current_password', 'password', 'password_confirmation'};
    // How many of the three are there, as the server will want them.
    final done = [
      _current.text.isNotEmpty,
      _next.text.length >= _least,
      _confirm.text.isNotEmpty && _confirm.text == _next.text,
    ].where((one) => one).length;

    return Door(
      reach: 0.62 + 0.07 * done,
      asks: strings('auth.mustChange'),
      says: strings('auth.mustChangeBody'),
      foot: [
        if (user != null) Text(isolated(user.name)),
        Act(
          strings('app.signOut'),
          kind: ActKind.plain,
          onPressed: auth.busy ? null : () => auth.signOut(),
        ),
      ],
      child: AutofillGroup(
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            if (said != null && !fields.contains(auth.lastErrorAt)) DoorSays(said),
            SecretField(
              label: strings('auth.currentPassword'),
              controller: _current,
              error: at('current_password'),
              onChanged: (_) => setState(() {}),
            ),
            SecretField(
              label: strings('auth.newPassword'),
              controller: _next,
              fills: AutofillHints.newPassword,
              // The rule, stated before it is enforced, and read from the server rather than written here, so
              // that the screen that asks and the server that judges cannot disagree the day it is changed.
              hint: strings('auth.passwordMin', {'n': '$_least'}),
              error: at('password'),
              onChanged: (_) => setState(() => _isDifferent = false),
            ),
            SecretField(
              label: strings('auth.confirmPassword'),
              controller: _confirm,
              fills: AutofillHints.newPassword,
              error: _isDifferent ? strings('recover.different') : at('password_confirmation'),
              onChanged: (_) => setState(() => _isDifferent = false),
              onDone: _submit,
            ),
            Act(
              strings('app.save'),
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
