/// What the pages about getting into an account are drawn with: a password, a code, the key of a new
/// authenticator, and recovery codes that are shown once.
library;

import 'dart:math' as math;

import 'package:flutter/services.dart'
    show AutofillHints, Clipboard, ClipboardData, TextEditingValue, TextInputFormatter;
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

/// The six digits an authenticator shows, a cell for each.
///
/// The cells only show where the next one goes. What is typed, pasted, offered by the phone and read aloud is one field, whose
/// digits are set as far apart as the cells are.
class CodeField extends StatefulWidget {
  const CodeField({
    super.key,
    required this.label,
    required this.onChanged,
    this.controller,
    this.onDone,
    this.onFull,
    this.hint,
    this.error,
    this.isNamed = true,
    this.isFirst = false,
  });

  final String label;
  final TextEditingController? controller;
  final ValueChanged<String> onChanged;
  final VoidCallback? onDone;

  /// The sixth digit came.
  final VoidCallback? onFull;
  final String? hint;
  final String? error;

  /// Its name stands over it. Where the page is called the same, it is only heard.
  final bool isNamed;

  /// The keyboard is up for it when the page opens.
  final bool isFirst;

  static const int length = 6;

  @override
  State<CodeField> createState() => _CodeFieldState();
}

class _CodeFieldState extends State<CodeField> {
  late final _code = widget.controller ?? TextEditingController();
  final _hand = FocusNode();

  /// What stood there before the last letter. It is read when the field opens: read at the first change, six digits that
  /// are pasted at once would be taken for six that were there already.
  late String _had;

  @override
  void initState() {
    super.initState();
    _had = _code.text;
  }

  @override
  void dispose() {
    if (widget.controller == null) _code.dispose();
    _hand.dispose();
    super.dispose();
  }

  void _type(String digits) {
    final had = _had;
    _had = digits;
    widget.onChanged(digits);
    if (digits.length != CodeField.length || digits == had) return;
    // A whole one over a whole one is a new code where the last was refused, and a digit put right where it was not.
    if (had.length != CodeField.length || widget.error != null) widget.onFull?.call();
  }

  @override
  Widget build(BuildContext context) {
    final field = MediaQuery.withClampedTextScaling(
      maxScaleFactor: 1.2,
      child: Builder(builder: _cells),
    );
    if (widget.isNamed) {
      return NamedField(
        widget.label,
        help: widget.hint,
        wrong: widget.error,
        saysItsName: true,
        child: field,
      );
    }

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        field,
        if (widget.error ?? widget.hint case final words?)
          Padding(
            padding: const EdgeInsets.only(top: Space.two),
            child: Semantics(
              liveRegion: widget.error != null,
              child: Text(
                words,
                style: context.type.bodySmall?.copyWith(
                  color: widget.error == null ? context.shades.text3 : context.shades.critical,
                ),
              ),
            ),
          ),
      ],
    );
  }

  Widget _cells(BuildContext context) {
    final shades = context.shades;
    const gap = Space.two;
    // As wide as six of them have room in the smallest thing they stand in, a sheet or the door of a phone.
    final wide =
        ((MediaQuery.sizeOf(context).width - Space.five * 2 - gap * (CodeField.length - 1)) /
                CodeField.length)
            .clamp(36.0, 52.0);
    final style = context.type.headlineSmall!.copyWith(fontFeatures: tabular, height: 1.2);
    final digit = (TextPainter(
      text: TextSpan(text: '0', style: style),
      textDirection: TextDirection.ltr,
      textScaler: MediaQuery.textScalerOf(context),
    )..layout()).size;
    const high = 58.0;
    final whole = (wide + gap) * CodeField.length - gap;

    return Align(
      alignment: AlignmentDirectional.centerStart,
      child: FittedBox(
        fit: BoxFit.scaleDown,
        child: SizedBox(
          width: whole,
          height: high,
          child: Stack(
            clipBehavior: Clip.hardEdge,
            children: [
              ListenableBuilder(
                listenable: Listenable.merge([_code, _hand]),
                builder: (context, _) {
                  final now = _hand.hasFocus
                      ? _code.text.length.clamp(0, CodeField.length - 1)
                      : -1;

                  return Row(
                    textDirection: TextDirection.ltr,
                    spacing: gap,
                    children: [
                      for (var n = 0; n < CodeField.length; n++)
                        AnimatedContainer(
                          duration: Time.quick,
                          width: wide,
                          height: high,
                          decoration: BoxDecoration(
                            color: shades.up,
                            borderRadius: BorderRadius.circular(Corner.inner * 0.7),
                            border: Border.all(
                              width: n == now ? 2 : 1,
                              color: widget.error != null
                                  ? shades.critical
                                  : n == now
                                  ? shades.signalInk
                                  : shades.edge,
                            ),
                          ),
                        ),
                    ],
                  );
                },
              ),
              // Wider than the cells by one, so that the digits stay where they are once all have come. Half of what holds
              // two digits apart stands before the first.
              Positioned(
                left: -gap / 2,
                top: 0,
                bottom: 0,
                width: whole + wide + gap * 2,
                child: Semantics(
                  label: widget.label,
                  child: TextField(
                    controller: _code,
                    focusNode: _hand,
                    autofocus: widget.isFirst,
                    keyboardType: TextInputType.number,
                    textInputAction: TextInputAction.done,
                    autofillHints: const [AutofillHints.oneTimeCode],
                    inputFormatters: const [_SixDigits()],
                    autocorrect: false,
                    enableSuggestions: false,
                    showCursor: false,
                    textDirection: TextDirection.ltr,
                    textAlign: TextAlign.left,
                    style: style.copyWith(letterSpacing: wide + gap - digit.width),
                    decoration: InputDecoration(
                      filled: false,
                      border: InputBorder.none,
                      enabledBorder: InputBorder.none,
                      focusedBorder: InputBorder.none,
                      // All of the cell takes the finger, and it is one line for whoever hears it.
                      contentPadding: EdgeInsets.symmetric(
                        vertical: math.max(0, (high - digit.height) / 2),
                      ),
                      isDense: true,
                    ),
                    onChanged: _type,
                    onSubmitted: (_) => widget.onDone?.call(),
                  ),
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// Digits and nothing else, six at most, whatever keyboard they come from and however they were copied.
class _SixDigits extends TextInputFormatter {
  const _SixDigits();

  static final _notOne = RegExp('[^0-9]');

  @override
  TextEditingValue formatEditUpdate(TextEditingValue before, TextEditingValue now) {
    final latin = String.fromCharCodes([
      for (final one in now.text.runes)
        one >= 0x660 && one <= 0x669
            ? one - 0x660 + 0x30
            : one >= 0x6F0 && one <= 0x6F9
            ? one - 0x6F0 + 0x30
            : one,
    ]).replaceAll(_notOne, '');
    if (latin == now.text && latin.length <= CodeField.length) return now;
    final digits = latin.length > CodeField.length ? latin.substring(0, CodeField.length) : latin;

    return TextEditingValue(
      text: digits,
      selection: TextSelection.collapsed(offset: digits.length),
    );
  }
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
      rank: Rank.lead,
      // In fours, which is how somebody reads it over to another screen, and four of them on a line.
      child: Letters(
        [
          for (final line in RegExp('.{1,16}').allMatches(key))
            [for (final four in RegExp('.{1,4}').allMatches(line[0]!)) four[0]!].join(' '),
        ].join('\n'),
        isLarge: true,
      ),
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
      rank: Rank.lead,
      child: Column(
        spacing: Space.three,
        children: [
          // Two beside each other, in the order they were given, while they have room for it.
          for (var n = 0; n < codes.length; n += _beside(context))
            Row(
              textDirection: TextDirection.ltr,
              children: [
                for (var k = n; k < n + _beside(context); k++)
                  Expanded(child: k < codes.length ? Letters(codes[k]) : const SizedBox.shrink()),
              ],
            ),
        ],
      ),
    );
  }

  static int _beside(BuildContext context) =>
      MediaQuery.textScalerOf(context).scale(10) > 12.5 ? 1 : 2;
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
    this.rank = Rank.quiet,
  });

  /// How much it weighs on its page: black where nothing else there counts as much.
  final Rank rank;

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

    return Tile(
      rank: widget.rank,
      title: widget.title,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            widget.child,
            ProseText(
              widget.note,
              style: context.type.bodySmall?.copyWith(color: context.shades.text2),
            ),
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
              Semantics(liveRegion: true, child: ProseText(words, style: context.type.bodySmall)),
          ],
        ),
      ),
    );
  }
}

/// A key or a code: left to right in either language, with a zero nobody takes for a letter.
class Letters extends StatelessWidget {
  const Letters(this.letters, {super.key, this.isLarge = false});

  final String letters;
  final bool isLarge;

  @override
  Widget build(BuildContext context) => SelectableText(
    letters,
    textDirection: TextDirection.ltr,
    textAlign: readersEdge(context),
    style: (isLarge ? context.type.titleLarge : context.type.titleMedium)?.copyWith(
      height: 1.5,
      fontFeatures: const [FontFeature.tabularFigures(), FontFeature.slashedZero()],
    ),
  );
}
