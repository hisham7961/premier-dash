/// Where a person writes.
library;

import 'package:material_ui/material_ui.dart';

import '../../l10n/strings.dart';
import '../../theme/app_theme.dart';
import 'signs.dart';

/// Looks for something in what is on the page, or everywhere: a pill 48 high, with a way to empty it.
class FindField extends StatefulWidget {
  const FindField({
    super.key,
    required this.says,
    required this.onChanged,
    this.controller,
    this.onSubmitted,
    this.autofocus = false,
    this.ground,
  });

  /// What can be looked for, which is its hint and its name.
  final String says;
  final ValueChanged<String> onChanged;
  final TextEditingController? controller;
  final ValueChanged<String>? onSubmitted;
  final bool autofocus;
  final Color? ground;

  @override
  State<FindField> createState() => _FindFieldState();
}

class _FindFieldState extends State<FindField> {
  late final _words = widget.controller ?? TextEditingController();

  @override
  void dispose() {
    if (widget.controller == null) _words.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final shades = context.shades;
    const pill = OutlineInputBorder(
      borderRadius: BorderRadius.all(Radius.circular(Corner.pill)),
      borderSide: BorderSide.none,
    );

    return ListenableBuilder(
      listenable: _words,
      builder: (context, _) => TextField(
        controller: _words,
        autofocus: widget.autofocus,
        onChanged: widget.onChanged,
        onSubmitted: widget.onSubmitted,
        textInputAction: TextInputAction.search,
        style: context.type.bodyLarge,
        decoration: InputDecoration(
          hintText: widget.says,
          fillColor: widget.ground ?? shades.up,
          prefixIcon: const Icon(Signs.search, size: 20),
          prefixIconConstraints: const BoxConstraints(minWidth: 48, minHeight: 48),
          suffixIcon: _words.text.isEmpty
              ? null
              : IconButton(
                  tooltip: Strings.of(context)('kit.clear'),
                  icon: const Icon(Signs.close, size: 18),
                  onPressed: () {
                    _words.clear();
                    widget.onChanged('');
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

/// A field with its name above it and what it asks beneath. The name stays where it is while the person writes.
class NamedField extends StatelessWidget {
  const NamedField(
    this.name, {
    super.key,
    required this.child,
    this.help,
    this.wrong,
    this.isAsked = true,
  });

  final String name;
  final Widget child;
  final String? help;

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
        Text(name, style: context.type.labelLarge?.copyWith(color: shades.text2)),
        const SizedBox(height: Space.two),
        child,
        if (wrong ?? help case final words?)
          Padding(
            padding: const EdgeInsets.only(top: Space.one),
            child: Text(
              words,
              style: context.type.bodySmall?.copyWith(
                color: wrong == null ? shades.text3 : shades.critical,
              ),
            ),
          ),
      ],
    );
  }
}
