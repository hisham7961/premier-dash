/// A schedule while it is being set: the sentence it becomes, whose words lead to the question behind them, and the choices
/// of how often and on which day, all of them in sight.
library;

import 'package:flutter/gestures.dart' show TapGestureRecognizer;
import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart' hide openPage;
import 'ops_words.dart';

/// The sentence of [asked]. The words of the question that is open are in the colour of now, those that were not asked for
/// yet are quiet, and each that can be gone to is underlined and leads to its question.
class SentenceToSet extends StatefulWidget {
  const SentenceToSet(
    this.asked, {
    super.key,
    required this.steps,
    required this.at,
    required this.isOpen,
    required this.onGo,
    this.style,
  });

  /// `{every, at, on_day, does, clock, who, for, work}`.
  final Json asked;
  final List<String> steps;
  final String at;

  /// Whether a question can be gone to as things stand.
  final bool Function(String step) isOpen;
  final ValueChanged<String> onGo;
  final TextStyle? style;

  @override
  State<SentenceToSet> createState() => _SentenceToSetState();
}

class _SentenceToSetState extends State<SentenceToSet> {
  static const _behind = {'days': 'when', 'at': 'when', 'who': 'who', 'work': 'kind'};
  static const _edge = '\u0001';

  late final _presses = {
    for (final MapEntry(:key, :value) in _behind.entries)
      key: TapGestureRecognizer()..onTap = () => widget.onGo(value),
  };

  @override
  void dispose() {
    for (final one in _presses.values) {
      one.dispose();
    }
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final (key, words) = rhythmTold(strings, widget.asked);
    final parts = opsSay(strings, key, {
      for (final MapEntry(:key, :value) in words.entries)
        key: _behind.containsKey(key) ? '$_edge$key$_edge$value$_edge' : value,
    }).split(_edge);

    return Text.rich(
      TextSpan(
        children: [
          // Before each word that can be pressed stands which it is.
          for (final (at, part) in parts.indexed)
            if (at % 3 == 0)
              TextSpan(text: part)
            else if (at % 3 == 2)
              _word(context, parts[at - 1], part),
        ],
      ),
      style: (widget.style ?? context.type.titleLarge)?.copyWith(height: 1.55),
    );
  }

  TextSpan _word(BuildContext context, String name, String words) {
    final step = widget.asked['does'] == 'day_end' && name == 'who' ? null : _behind[name];
    final place = widget.steps.indexOf(step ?? '');
    if (step == null || place < 0) return TextSpan(text: words);
    final isNow = step == widget.at;
    final mayGo = !isNow && widget.isOpen(step);
    final ink = isNow
        ? context.hues.lime.ink
        : mayGo
        ? context.shades.text
        : context.shades.text3;

    return TextSpan(
      text: words,
      recognizer: mayGo ? _presses[name] : null,
      style: TextStyle(
        color: ink,
        decoration: mayGo || isNow ? TextDecoration.underline : null,
        decorationColor: isNow ? ink : context.shades.text3,
        decorationStyle: isNow ? TextDecorationStyle.solid : TextDecorationStyle.dotted,
        decorationThickness: isNow ? 1.5 : 2,
      ),
    );
  }
}

/// A few short choices as keys of one size, as many beside each other as their words have room for.
class ChoiceKeys extends StatelessWidget {
  const ChoiceKeys(
    this.choices, {
    super.key,
    required this.chosen,
    required this.onChoose,
    required this.least,
    this.label,
    this.hint,
    this.error,
    this.isInOrder = false,
  });

  final List<(String, String)> choices;
  final String? chosen;
  final ValueChanged<String> onChoose;

  /// As narrow as one may be, before the letters grow.
  final double least;
  final String? label;
  final String? hint;
  final String? error;

  /// Days of a month run from left to right in both languages.
  final bool isInOrder;

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    spacing: Space.two,
    children: [
      if (label case final words?) Text(words, style: context.type.bodySmall),
      LayoutBuilder(
        builder: (context, room) {
          const gap = Space.one + 2;
          final wide = MediaQuery.textScalerOf(context).scale(least);
          final beside = ((room.maxWidth + gap) ~/ (wide + gap)).clamp(1, choices.length);
          final each = ((room.maxWidth - gap * (beside - 1)) / beside).floorToDouble();
          final keys = Wrap(
            spacing: gap,
            runSpacing: gap,
            children: [for (final one in choices) SizedBox(width: each, child: _key(context, one))],
          );

          return isInOrder ? Directionality(textDirection: TextDirection.ltr, child: keys) : keys;
        },
      ),
      if (error case final words?)
        Text(words, style: context.type.bodySmall?.copyWith(color: context.shades.critical))
      else if (hint case final words?)
        Text(words, style: context.type.bodySmall),
    ],
  );

  Widget _key(BuildContext context, (String, String) one) {
    final (value, words) = one;
    final shades = context.shades;
    final isChosen = value == chosen;

    return Semantics(
      button: true,
      inMutuallyExclusiveGroup: true,
      selected: isChosen,
      child: Material(
        color: isChosen ? shades.bone : shades.text.withValues(alpha: 0.06),
        borderRadius: BorderRadius.circular(Corner.inner),
        clipBehavior: Clip.antiAlias,
        child: InkWell(
          onTap: () {
            if (!isChosen) Feel.choose();
            onChoose(value);
          },
          child: ConstrainedBox(
            constraints: const BoxConstraints(minHeight: 46),
            child: Center(
              heightFactor: 1,
              child: Padding(
                padding: const EdgeInsets.symmetric(vertical: Space.one),
                child: Text(
                  words,
                  textAlign: TextAlign.center,
                  style: context.type.labelLarge?.copyWith(color: isChosen ? shades.onBone : null),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
