/// The password prompt that stands in front of an administrative change on the handset.
///
/// ## Why this file exists
///
/// Every act that hands out access or installs a credential sits behind `reauth` on the
/// server — the password, typed again, inside a short window — so that a token lifted off a
/// device is not by itself full administrative authority for the rest of its week. The web
/// client has had `ReauthDialog.vue` since SEC-03. This app had nothing, and the consequence
/// was not a cosmetic gap: `OdooAdminRepository` and the Integration Center screen both
/// record that they are read-only *because* "this app has no re-authentication flow", and
/// there was no user administration on the handset at all for the same reason. The gate was
/// never the problem; the absence of a way to clear it was.
///
/// The temptation, and the thing this file exists to avoid, is to reach the same screens by
/// taking the gate off the routes. That would weaken a protection the server deliberately
/// has, on the surface most likely to be lost or lent — which is the opposite of the trade
/// the window is there to make.
///
/// ## What it asks for
///
/// The password always. A second factor as well where the account has one, because an
/// attacker holding only the password would otherwise clear a gate that account's own second
/// factor was meant to guard — `ReauthenticationController::verifySecondFactor` enforces
/// exactly that, and a prompt that did not offer the field would make every enrolled account
/// unable to administer anything from a phone.
///
/// A recovery code is offered as the alternative to the authenticator, the same two the
/// sign-in challenge accepts. It is the only way in for a reader whose authenticator is on
/// the handset they are holding and cannot read a code off at the same time.
///
/// ## What it does not do
///
/// It does not sign anybody out. The token was never in doubt — only how recently its holder
/// proved who they are — so a mistyped password costs a retry and nothing else. Dismissing
/// the sheet lets the original request fail as it was going to, which leaves the act undone
/// rather than retried without a password.
///
/// ## Letting somebody else into an account
///
/// That asks for more, and says so: the password and a code from the authenticator, both of them for
/// each time it is done. A recovery code is no answer to it, so none is offered.
library;

import 'package:material_ui/material_ui.dart';

import '../../core/api_client.dart';
import '../../l10n/strings.dart';
import '../../theme/app_theme.dart';
import '../kit/signs.dart';
import '../kit/sheet.dart' show openBareSheet;

/// Shows the prompt and reports whether the window reopened.
///
/// `true` only when the server confirmed. A dismissal, a cancel and a refusal that the
/// reader gave up on all report `false`, and the caller — `ApiClient._withReauth` — lets the
/// request that provoked the prompt fail as it stood.
///
/// [windowMinutes] is what the refusal said this deployment's window is, so the sheet can
/// state it rather than guess. Null where the refusal did not carry one; the sheet then says
/// why it is asking without promising a duration.
Future<bool> showReauthSheet({
  required BuildContext context,
  required Future<Map<String, dynamic>> Function({
    required String password,
    String? code,
    String? recoveryCode,
  })
  confirm,
  required bool twoFactorEnabled,
  int? windowMinutes,
  bool strong = false,
}) async {
  final confirmed = await openBareSheet<bool>(
    context: context,
    isScrollControlled: true,
    // Not dismissible by tapping away, and no drag handle: an accidental dismissal here
    // fails an administrative act the reader has already begun, and the cancel button says
    // so in words. `isScrollControlled` because the keyboard takes half a handset's height
    // and the password field must stay above it.
    isDismissible: false,
    enableDrag: false,
    builder: (sheetContext) => ReauthSheet(
      confirm: confirm,
      twoFactorEnabled: twoFactorEnabled || strong,
      windowMinutes: windowMinutes,
      strong: strong,
    ),
  );

  return confirmed ?? false;
}

class ReauthSheet extends StatefulWidget {
  const ReauthSheet({
    super.key,
    required this.confirm,
    required this.twoFactorEnabled,
    this.windowMinutes,
    this.strong = false,
  });

  final Future<Map<String, dynamic>> Function({
    required String password,
    String? code,
    String? recoveryCode,
  })
  confirm;

  /// Whether this account has a second factor, and so whether the code field is asked for.
  ///
  /// Read from the session rather than from the refusal: the server does not say in the 403
  /// whether a code will be wanted, and a sheet that asked everybody for one would stop an
  /// account without an authenticator from ever confirming.
  final bool twoFactorEnabled;

  final int? windowMinutes;

  /// Asked for one act that lets somebody into an account. See the library comment.
  final bool strong;

  @override
  State<ReauthSheet> createState() => _ReauthSheetState();
}

class _ReauthSheetState extends State<ReauthSheet> {
  final _password = TextEditingController();
  final _code = TextEditingController();
  final _passwordFocus = FocusNode();

  bool _useRecovery = false;
  bool _busy = false;

  /// The reason the last attempt failed, in the server's own words where it gave one.
  String? _failure;

  /// Per-field messages out of a 422, so "that code is not correct" lands on the code field
  /// rather than in a banner that does not say which of the two was wrong.
  Map<String, List<String>> _fieldErrors = const {};

  @override
  void initState() {
    super.initState();
    // The field the reader has to fill, focused on open. Without it the keyboard does not
    // come up and the first gesture on an already-interrupted act is a tap on a text box.
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) _passwordFocus.requestFocus();
    });
  }

  @override
  void dispose() {
    _password.dispose();
    _code.dispose();
    _passwordFocus.dispose();
    super.dispose();
  }

  String? _fieldError(String field) => _fieldErrors[field]?.first;

  Future<void> _submit() async {
    if (_busy) return;

    FocusScope.of(context).unfocus();
    setState(() {
      _busy = true;
      _failure = null;
      _fieldErrors = const {};
    });

    try {
      await widget.confirm(
        password: _password.text,
        code: widget.twoFactorEnabled && !_useRecovery ? _code.text : null,
        recoveryCode: widget.twoFactorEnabled && _useRecovery ? _code.text : null,
      );
      if (mounted) Navigator.of(context).pop(true);
    } on ApiException catch (refusal) {
      if (!mounted) return;
      setState(() {
        _busy = false;
        _fieldErrors = refusal.errors;
        // A validation refusal names its field and that message is drawn under the field;
        // anything else (a lock-out after five attempts, a network failure) has nowhere else
        // to go and is shown as a banner.
        _failure = refusal.errors.isEmpty ? refusal.message : null;
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final colors = PremierColors.of(context);
    final minutes = widget.windowMinutes;

    return Padding(
      // The keyboard's own inset, so the submit button is reachable with the keyboard up.
      padding: EdgeInsets.only(bottom: MediaQuery.viewInsetsOf(context).bottom),
      child: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.fromLTRB(20, 20, 20, 24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Row(
                children: [
                  Icon(Signs.lock, size: 20, color: colors.warning),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      strings('reauth.title'),
                      style: Theme.of(context).textTheme.titleMedium,
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 10),
              Text(
                strings(widget.strong ? 'reauth.whyEachTime' : 'reauth.why'),
                style: Theme.of(context).textTheme.bodyMedium,
              ),
              if (widget.strong || minutes != null) ...[
                const SizedBox(height: 6),
                Text(
                  widget.strong
                      ? strings('reauth.oneAct')
                      : strings.plural('reauth.window', minutes ?? 0),
                  style: Theme.of(context).textTheme.bodySmall?.copyWith(color: colors.muted),
                ),
              ],
              if (_failure != null) ...[
                const SizedBox(height: 14),
                Container(
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    color: colors.negative.withValues(alpha: 0.10),
                    borderRadius: BorderRadius.circular(Corner.inner),
                  ),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Icon(Signs.alert, size: 18, color: colors.negative),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          _failure!,
                          style: TextStyle(
                            color: colors.negative,
                            fontSize: TypeStep.one,
                            fontWeight: FontWeight.w500,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              ],
              const SizedBox(height: 16),
              TextField(
                controller: _password,
                focusNode: _passwordFocus,
                obscureText: true,
                autofillHints: const [AutofillHints.password],
                textInputAction: widget.twoFactorEnabled
                    ? TextInputAction.next
                    : TextInputAction.done,
                decoration: InputDecoration(
                  labelText: strings('reauth.password'),
                  errorText: _fieldError('password'),
                ),
                onSubmitted: (_) => widget.twoFactorEnabled ? null : _submit(),
              ),
              if (widget.twoFactorEnabled) ...[
                const SizedBox(height: 12),
                TextField(
                  controller: _code,
                  keyboardType: _useRecovery ? TextInputType.text : TextInputType.number,
                  textInputAction: TextInputAction.done,
                  decoration: InputDecoration(
                    labelText: _useRecovery
                        ? strings('reauth.recoveryCode')
                        : strings('reauth.code'),
                    helperText: _useRecovery
                        ? strings('reauth.recoveryHint')
                        : strings('reauth.codeHint'),
                    helperMaxLines: 3,
                    errorMaxLines: 3,
                    // Both names, because the server validates whichever field was sent and
                    // a message under the wrong one would read as a second, mysterious fault.
                    errorText: _fieldError(_useRecovery ? 'recovery_code' : 'code'),
                  ),
                  onSubmitted: (_) => _submit(),
                ),
                if (!widget.strong) ...[
                  const SizedBox(height: 4),
                  Align(
                    alignment: AlignmentDirectional.centerStart,
                    child: TextButton(
                      onPressed: _busy
                          ? null
                          : () => setState(() {
                              _useRecovery = !_useRecovery;
                              _code.clear();
                              _fieldErrors = const {};
                            }),
                      child: Text(
                        _useRecovery ? strings('reauth.useCode') : strings('reauth.useRecovery'),
                      ),
                    ),
                  ),
                ],
              ],
              const SizedBox(height: 18),
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton(
                      onPressed: _busy ? null : () => Navigator.of(context).pop(false),
                      child: Text(strings('app.cancel')),
                    ),
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: FilledButton(
                      onPressed: _busy ? null : _submit,
                      child: _busy
                          ? const SizedBox(
                              height: 18,
                              width: 18,
                              child: CircularProgressIndicator(strokeWidth: 2),
                            )
                          : Text(strings('reauth.confirm')),
                    ),
                  ),
                ],
              ),
            ],
          ),
        ),
      ),
    );
  }
}
