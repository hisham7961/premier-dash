/// What the pages about getting into an account are drawn with: a password, a code, the key of a new
/// authenticator, and recovery codes that are shown once.
library;

import 'package:flutter/services.dart' show AutofillHints, Clipboard, ClipboardData;
import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../models/papers.dart' show Json;
import '../../platform/authenticator_app.dart';
import '../../theme/app_theme.dart';
import '../widgets/primitives.dart';

/// A code as it is sent: the digits, without the spaces somebody reads them with.
String digitsOf(Object? typed) => '${typed ?? ''}'.replaceAll(RegExp(r'\s'), '');

/// Where a field has its name: large text is longer than the field, and on its edge there is more room.
FloatingLabelBehavior? nameGoes(BuildContext context) =>
    MediaQuery.textScalerOf(context).scale(16) < 18 ? null : FloatingLabelBehavior.always;

/// A password, covered until its reader wants to see it.
class SecretField extends StatefulWidget {
  const SecretField({
    super.key,
    required this.label,
    required this.onChanged,
    this.controller,
    this.fills = AutofillHints.password,
    this.hint,
    this.error,
  });

  final String label;
  final TextEditingController? controller;

  /// What the phone's own password keeper takes it for.
  final String fills;
  final ValueChanged<String> onChanged;
  final String? hint;
  final String? error;

  @override
  State<SecretField> createState() => _SecretFieldState();
}

class _SecretFieldState extends State<SecretField> {
  bool _covered = true;

  @override
  Widget build(BuildContext context) => TextField(
    controller: widget.controller,
    obscureText: _covered,
    autofillHints: [widget.fills],
    autocorrect: false,
    enableSuggestions: false,
    onChanged: widget.onChanged,
    decoration: InputDecoration(
      labelText: widget.label,
      floatingLabelBehavior: nameGoes(context),
      helperText: widget.hint,
      helperMaxLines: 4,
      errorText: widget.error,
      errorMaxLines: 3,
      suffixIcon: IconButton(
        tooltip: Strings.of(context)(_covered ? 'auth.showPassword' : 'auth.hidePassword'),
        onPressed: () => setState(() => _covered = !_covered),
        icon: UprightIcon(_covered ? Icons.visibility_outlined : Icons.visibility_off_outlined),
      ),
    ),
  );
}

/// The six digits an authenticator shows.
class CodeField extends StatelessWidget {
  const CodeField({
    super.key,
    required this.label,
    required this.onChanged,
    this.controller,
    this.onDone,
    this.hint,
    this.error,
  });

  final String label;
  final TextEditingController? controller;
  final ValueChanged<String> onChanged;
  final VoidCallback? onDone;
  final String? hint;
  final String? error;

  @override
  Widget build(BuildContext context) => TextField(
    controller: controller,
    keyboardType: TextInputType.number,
    autofillHints: const [AutofillHints.oneTimeCode],
    autocorrect: false,
    textDirection: TextDirection.ltr,
    onChanged: onChanged,
    onSubmitted: (_) => onDone?.call(),
    decoration: InputDecoration(
      labelText: label,
      floatingLabelBehavior: nameGoes(context),
      helperText: hint,
      helperMaxLines: 2,
      errorText: error,
      errorMaxLines: 3,
    ),
  );
}

/// The key of a new authenticator: copied into the app that takes it, or handed to one on this phone.
///
/// By its key and not by a picture, because the app that takes it is mostly on this same phone, which
/// cannot point its camera at itself.
class AuthenticatorKey extends StatefulWidget {
  const AuthenticatorKey(this.enrolment, {super.key});

  /// The server's answer, with `secret` and `otpauth_uri`.
  final Json enrolment;

  @override
  State<AuthenticatorKey> createState() => _AuthenticatorKeyState();
}

class _AuthenticatorKeyState extends State<AuthenticatorKey> {
  bool _nobodyTookIt = false;

  Future<void> _open() async {
    final taken = await AuthenticatorApp.open('${widget.enrolment['otpauth_uri'] ?? ''}');
    if (mounted) setState(() => _nobodyTookIt = !taken);
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final key = '${widget.enrolment['secret'] ?? ''}';

    return CarryOver(
      title: strings('recover.key'),
      note: strings('recover.keyHint'),
      copied: key,
      copy: strings('recover.copyKey'),
      also: OutlinedButton.icon(
        onPressed: _open,
        icon: const UprightIcon(Icons.open_in_new_rounded, size: 18),
        label: Text(strings('recover.openApp')),
      ),
      after: _nobodyTookIt ? strings('recover.noApp') : null,
      // In fours, which is how somebody reads it over to another screen.
      child: Letters([for (final four in RegExp('.{1,4}').allMatches(key)) four[0]!].join(' ')),
    );
  }
}

/// Recovery codes, which no page shows a second time.
class RecoveryCodes extends StatelessWidget {
  const RecoveryCodes(this.codes, {super.key, required this.note, this.onCopied});

  final List<String> codes;
  final String note;
  final VoidCallback? onCopied;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);

    return CarryOver(
      title: strings('recover.keep'),
      note: note,
      copied: codes.join('\n'),
      copy: strings('recover.copyCodes'),
      onCopied: onCopied,
      child: Wrap(
        spacing: 24,
        runSpacing: 6,
        textDirection: TextDirection.ltr,
        children: [for (final one in codes) Letters(one)],
      ),
    );
  }
}

/// Something to be carried over to another app or place: what it is, itself, and a button that
/// copies it.
class CarryOver extends StatefulWidget {
  const CarryOver({
    super.key,
    required this.title,
    required this.note,
    required this.child,
    required this.copied,
    required this.copy,
    this.onCopied,
    this.also,
    this.after,
  });

  final String title;
  final String note;
  final Widget child;
  final String copied;
  final String copy;
  final VoidCallback? onCopied;

  /// Another way to carry it over, beside copying it.
  final Widget? also;

  /// What came of that.
  final String? after;

  @override
  State<CarryOver> createState() => _CarryOverState();
}

class _CarryOverState extends State<CarryOver> {
  bool _copied = false;

  Future<void> _copy() async {
    await Clipboard.setData(ClipboardData(text: widget.copied));
    if (!mounted) return;
    setState(() => _copied = true);
    widget.onCopied?.call();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final text = Theme.of(context).textTheme;
    final colors = PremierColors.of(context);

    return Container(
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: colors.muted.withValues(alpha: 0.08),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: colors.muted.withValues(alpha: 0.32)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        spacing: 8,
        children: [
          Text(widget.title, style: text.titleMedium),
          ProseText(widget.note, style: text.bodySmall),
          widget.child,
          Wrap(
            spacing: 10,
            runSpacing: 8,
            children: [
              OutlinedButton.icon(
                onPressed: _copy,
                icon: UprightIcon(_copied ? Icons.check_rounded : Icons.copy_rounded, size: 18),
                label: Semantics(
                  liveRegion: _copied,
                  child: Text(_copied ? strings('app.copied') : widget.copy),
                ),
              ),
              ?widget.also,
            ],
          ),
          if (widget.after case final words?)
            Semantics(liveRegion: true, child: ProseText(words, style: text.bodySmall)),
        ],
      ),
    );
  }
}

/// A key or a code: left to right in either language, with a zero nobody takes for a letter.
class Letters extends StatelessWidget {
  const Letters(this.letters, {super.key});

  final String letters;

  @override
  Widget build(BuildContext context) => SelectableText(
    letters,
    textDirection: TextDirection.ltr,
    style: Theme.of(context).textTheme.bodyLarge?.copyWith(
      height: 1.5,
      fontFeatures: const [FontFeature.tabularFigures(), FontFeature.slashedZero()],
    ),
  );
}
