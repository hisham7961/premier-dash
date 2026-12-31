/// The steps of a version that does not hold yet, held against those in force: new, another one, left out, or as before.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../kit/kit.dart';
import '../../../widgets/primitives.dart' show isolated;
import 'keep_parts.dart';

class StepChanges {
  const StepChanges(this.steps, this.held, this.parts);

  final List<Json> steps;
  final List<Json> held;

  /// What beside its words makes a step another one.
  final List<String> parts;

  static String _textOf(Json step) => '${step['text'] ?? ''}'.trim();

  static bool _isIn(Json step, List<Json> steps) =>
      steps.any((one) => _textOf(one) == _textOf(step));

  String? _word(Strings strings, Json step) {
    final before = held.where((one) => _textOf(one) == _textOf(step)).firstOrNull;
    if (before == null) return keepSay(strings, 'stepNew');

    return parts.any((part) => '${before[part]}' != '${step[part]}')
        ? keepSay(strings, 'stepOther')
        : null;
  }

  Widget _row(int at, Json step, String? word, String Function(Json step) about) => EntryRow(
    name: '${at + 1}. ${isolated(_textOf(step))}',
    about: switch (about(step)) {
      '' => null,
      final said => said,
    },
    state: word == null ? null : NewsMark(word),
  );

  List<Widget> changed(BuildContext context, String Function(Json step) about) {
    final strings = Strings.of(context);

    return [
      for (final (at, step) in steps.indexed)
        if (_word(strings, step) case final word?) _row(at, step, word, about),
      for (final step in held)
        if (!_isIn(step, steps))
          EntryRow(
            name: isolated(_textOf(step)),
            about: switch (about(step)) {
              '' => null,
              final said => said,
            },
            state: NewsMark(keepSay(strings, 'stepGone')),
          ),
    ];
  }

  List<Widget> same(BuildContext context, String Function(Json step) about) => [
    for (final (at, step) in steps.indexed)
      if (_word(Strings.of(context), step) == null) _row(at, step, null, about),
  ];
}
