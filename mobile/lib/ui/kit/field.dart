/// Where a person writes.
library;

import 'dart:async';

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../theme/app_theme.dart';
import '../widgets/primitives.dart' show directionOf;
import 'signs.dart';
import 'tile.dart';

final _marks = RegExp('[\u0300-\u036f\u064b-\u0652\u0640\u2066-\u2069]');

/// Without marks, capitals and signs of direction, so that a word is found as it is typed: nobody writes the vowels of عُمان.
String plainWords(Object? text) =>
    '${text ?? ''}'.replaceAll(_marks, '').replaceAll(RegExp('[أإآ]'), 'ا').toLowerCase();

/// Looks for something in what is on the page, or everywhere: a pill 48 high, with a way to empty it.
class FindField extends StatefulWidget {
  const FindField({
    super.key,
    required this.says,
    this.onChanged,
    this.controller,
    this.focus,
    this.onSubmitted,
    this.help,
    this.autofocus = false,
    this.afterPause = false,
    this.ground,
  });

  /// What can be looked for, which is its hint and its name.
  final String says;

  /// With every letter, or [afterPause]. Null where what is written goes to the server, and only when it is sent.
  final ValueChanged<String>? onChanged;

  /// [onChanged] is told once the reader has stopped writing for a moment, or sends it: for what asks the server while
  /// it is being written.
  final bool afterPause;
  final TextEditingController? controller;
  final FocusNode? focus;
  final ValueChanged<String>? onSubmitted;
  final bool autofocus;
  final Color? ground;

  /// What may be written there, under the field.
  final String? help;

  @override
  State<FindField> createState() => _FindFieldState();
}

class _FindFieldState extends State<FindField> {
  late final _words = widget.controller ?? TextEditingController();
  Timer? _pause;

  /// Tells [words] at once, and what was still to be told no more.
  void _tell(String words) {
    _pause?.cancel();
    widget.onChanged?.call(words.trim());
  }

  void _await(String words) {
    _pause?.cancel();
    _pause = Timer(const Duration(milliseconds: 400), () => _tell(words));
  }

  @override
  void dispose() {
    _pause?.cancel();
    if (widget.controller == null) _words.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    const pill = OutlineInputBorder(
      borderRadius: BorderRadius.all(Radius.circular(Corner.tile)),
      borderSide: BorderSide.none,
    );

    return ListenableBuilder(
      listenable: _words,
      builder: (context, _) => TextField(
        controller: _words,
        focusNode: widget.focus,
        autocorrect: false,
        autofocus: widget.autofocus,
        onChanged: widget.afterPause ? _await : widget.onChanged,
        onSubmitted: widget.onSubmitted ?? (widget.afterPause ? _tell : null),
        textInputAction: TextInputAction.search,
        // What is written goes its own way, whichever language the page is in.
        textDirection: _words.text.trim().isEmpty ? null : directionOf(_words.text),
        style: context.type.bodyLarge,
        decoration: InputDecoration(
          // What can be looked for is said whole, on two lines where it must, and clear of the line that says where
          // the next letter goes.
          maintainHintSize: false,
          hint: Padding(
            padding: const EdgeInsetsDirectional.only(start: 4),
            child: Text(
              widget.says,
              maxLines: 3,
              style: context.type.bodyLarge?.copyWith(color: shades.text3),
            ),
          ),
          helperText: widget.help,
          helperMaxLines: 3,
          fillColor: widget.ground ?? Ground.raised(context),
          prefixIcon: const Icon(Signs.search, size: 20),
          prefixIconConstraints: const BoxConstraints(minWidth: 48, minHeight: 48),
          suffixIcon: _words.text.isEmpty
              ? null
              : IconButton(
                  tooltip: Strings.of(context)('kit.clear'),
                  icon: const Icon(Signs.close, size: 18),
                  onPressed: () {
                    _pause?.cancel();
                    _words.clear();
                    (widget.onChanged ?? widget.onSubmitted)?.call('');
                  },
                ),
          contentPadding: const EdgeInsets.symmetric(vertical: Space.three, horizontal: Space.four),
          isDense: true,
          border: pill,
          enabledBorder: pill,
          focusedBorder: pill.copyWith(borderSide: BorderSide(color: shades.signalInk, width: 2)),
        ),
      ),
    );
  }
}

/// How much room is left in a field that has an end, once four fifths of it are written: nobody is stopped within a word without
/// being told. It is given to the field as its `buildCounter`.
Widget? roomLeft(
  BuildContext context, {
  required int currentLength,
  required bool isFocused,
  required int? maxLength,
}) => maxLength == null || currentLength * 5 < maxLength * 4
    ? null
    : Text(
        MaterialLocalizations.of(context)
            .remainingTextFieldCharacterCount(maxLength - currentLength),
        style: context.type.bodySmall?.copyWith(color: context.shades.text2),
      );

/// A field with its name above it and what it asks beneath. The name stays where it is while the person writes.
class NamedField extends StatelessWidget {
  const NamedField(
    this.name, {
    super.key,
    required this.child,
    this.help,
    this.wrong,
    this.isAsked = true,
    this.saysItsName = false,
  });

  final String name;
  final Widget child;
  final String? help;

  /// The child is heard by this name already, and a group of the same name around it would say it twice.
  final bool saysItsName;

  /// What is wrong with what was written, said at the field.
  final String? wrong;

  /// Says that it may be left empty where it may.
  final bool isAsked;

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        // Heard once, as the name of what it stands over.
        ExcludeSemantics(
          child: Text(name, style: context.type.labelLarge?.copyWith(color: shades.text2)),
        ),
        const SizedBox(height: Space.two),
        if (saysItsName)
          child
        else
          Semantics(label: name, explicitChildNodes: child is! TextField, child: child),
        if (wrong ?? help case final words?)
          Padding(
            padding: const EdgeInsets.only(top: Space.one),
            child: Semantics(
              liveRegion: wrong != null,
              child: Text(
                words,
                style: context.type.bodySmall?.copyWith(
                  color: wrong == null ? shades.text3 : shades.critical,
                ),
              ),
            ),
          ),
      ],
    );
  }
}
