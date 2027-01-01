/// How a sheet that narrows a list asks: the answers of a short question are all in sight and one press each,
/// what is not narrowed says so, and only a question with many answers opens a list of its own.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../theme/tokens.dart';
import '../../../kit/field.dart' show NamedField;
import '../../../kit/segments.dart' show Choice;
import '../../legal/act_sheet.dart';

/// More answers than this are a list to be searched, not words to be seen at once.
const int _inSight = 8;

/// How many letters they may have together: some four lines of them. Six long names would push the next question out of
/// the window.
const int _letters = 110;

/// What a list shows while [ask] is not answered: the one it names itself (its hint), else everything.
String unnarrowed(Strings strings, FormAsk ask) => ask.hint ?? strings('legal.view.everything');

/// The questions of a list as its sheet asks them.
List<FormAsk> askedInSight(Strings strings, List<FormAsk> asks) => [
  for (final ask in asks)
    if (!ask.isChoice || ask.choices.isEmpty)
      ask
    else if (ask.choices.length > _inSight ||
        ask.choices.fold(0, (all, one) => all + one.$2.length) > _letters)
      FormAsk.own(
        ask.name,
        ask.label,
        // What it shows unanswered is one of its answers, and stands in the field like the others.
        (value, onChanged, _) => ChoiceField(
          label: ask.label,
          value: '${value ?? ''}',
          choices: [('', unnarrowed(strings, ask), null), ...ask.choices],
          required: true,
          onChanged: onChanged,
        ),
      )
    else
      FormAsk.own(
        ask.name,
        ask.label,
        (value, onChanged, _) => NamedField(
          ask.label,
          child: Wrap(
            spacing: Space.two,
            runSpacing: Space.one,
            children: [
              for (final (key, name) in [
                (null, unnarrowed(strings, ask)),
                for (final (key, name, _) in ask.choices) (key, name),
              ])
                Choice(name, isOn: (value ?? '') == (key ?? ''), onChange: (_) => onChanged(key)),
            ],
          ),
        ),
      ),
];
