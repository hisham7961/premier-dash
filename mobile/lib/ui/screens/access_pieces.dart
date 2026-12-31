/// What the pages about getting into an account are drawn with: a password, a code, the key of a new
/// authenticator, and recovery codes that are shown once.
library;

import 'package:flutter/services.dart' show AutofillHints, Clipboard, ClipboardData;
import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../models/papers.dart' show Json;
import '../../platform/authenticator_app.dart';
import '../kit/kit.dart';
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
    this.focus,
    this.onDone,
  });

  final String label;
  final TextEditingController? controller;

  /// What the phone's own password keeper takes it for.
  final String fills;
  final ValueChanged<String> onChanged;
  final String? hint;
  final String? error;
  final FocusNode? focus;

  /// Where it is the last thing that is asked, the keyboard sends it.
  final VoidCallback? onDone;

  @override
  State<SecretField> createState() => _SecretFieldState();
}

class _SecretFieldState extends State<SecretField> {
  bool _covered = true;

  @override
  Widget build(BuildContext context) => NamedField(
    widget.label,
    help: widget.hint,
    wrong: widget.error,
    child: TextField(
      controller: widget.controller,
      focusNode: widget.focus,
      textInputAction: widget.onDone == null ? null : TextInputAction.done,
      onSubmitted: widget.onDone == null ? null : (_) => widget.onDone!(),
      obscureText: _covered,
      autofillHints: [widget.fills],
      autocorrect: false,
      enableSuggestions: false,
      onChanged: widget.onChanged,
      decoration: InputDecoration(
        suffixIcon: IconButton(
          tooltip: Strings.of(context)(_covered ? 'auth.showPassword' : 'auth.hidePassword'),
          onPressed: () => setState(() => _covered = !_covered),
          icon: UprightIcon(_covered ? Signs.eye : Signs.eyeOff),
        ),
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
  Widget build(BuildContext context) => NamedField(
    label,
    help: hint,
    wrong: error,
    child: TextField(
      controller: controller,
      keyboardType: TextInputType.number,
      autofillHints: const [AutofillHints.oneTimeCode],
      autocorrect: false,
      textDirection: TextDirection.ltr,
      textAlign: readersEdge(context),
      style: const TextStyle(fontFeatures: tabular),
      onChanged: onChanged,
      onSubmitted: (_) => onDone?.call(),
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
      also: Act(strings('recover.openApp'), sign: Signs.openOut, onPressed: _open),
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
        // The codes run left to right and stand where the reader begins.
        textDirection: TextDirection.ltr,
        alignment: Directionality.of(context) == TextDirection.rtl
            ? WrapAlignment.end
            : WrapAlignment.start,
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

    return Tile(
      rank: Rank.quiet,
      title: widget.title,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          widget.child,
          ProseText(widget.note, style: text.bodySmall?.copyWith(color: context.shades.text2)),
          Wrap(
            spacing: Space.two,
            runSpacing: Space.two,
            children: [
              Semantics(
                liveRegion: _copied,
                child: Act(
                  _copied ? strings('app.copied') : widget.copy,
                  kind: ActKind.bone,
                  sign: _copied ? Signs.check : Signs.copy,
                  onPressed: _copy,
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
    textAlign: readersEdge(context),
    style: Theme.of(context).textTheme.bodyLarge?.copyWith(
      height: 1.5,
      fontFeatures: const [FontFeature.tabularFigures(), FontFeature.slashedZero()],
    ),
  );
}
