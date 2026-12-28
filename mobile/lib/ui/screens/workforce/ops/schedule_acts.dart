/// What can be done about a schedule. The server names in `may` which of it is the reader's, and what was changed
/// meanwhile is read again before it is done.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/workforce/ops_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../kit/signs.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk, PressField;
import '../../legal/compliance_pieces.dart' show PageAct;
import '../../strategy/parts/asked_acts.dart';
import '../closed_office.dart' show listOfActs;
import 'ops_words.dart';

/// An hour of the clock of the place, `08:00`.
FormAsk hourAsk(String name, String label, {String? hint, bool required = false}) => FormAsk.own(
  name,
  label,
  (value, onChanged, error) => Builder(
    builder: (context) => PressField(
      label: label,
      hint: hint,
      error: error,
      icon: Signs.clock,
      value: value == null ? null : isolated('$value'),
      onClear: required ? null : () => onChanged(null),
      onTap: () async {
        final [hour, minute] = switch ('${value ?? ''}'.split(':')) {
          [final hour, final minute] => [int.tryParse(hour) ?? 8, int.tryParse(minute) ?? 0],
          _ => [8, 0],
        };
        final chosen = await showTimePicker(
          context: context,
          initialTime: TimeOfDay(hour: hour, minute: minute),
          // Written with 24 hours everywhere, and so it is asked for.
          builder: (context, child) => MediaQuery(
            data: MediaQuery.of(context).copyWith(alwaysUse24HourFormat: true),
            child: child!,
          ),
        );
        if (chosen == null) return;
        String two(int n) => n.toString().padLeft(2, '0');
        onChanged('${two(chosen.hour)}:${two(chosen.minute)}');
      },
    ),
  ),
  required: required,
);

/// What may be done about [one], that which it waits for first.
List<PageAct> scheduleActs(
  Strings strings,
  OpsRepository ops,
  Json one, {
  required Json Function() now,
  required Future<void> Function(BuildContext page) change,
}) {
  String t(String key, [Map<String, Object?>? args]) => opsSay(strings, 'acts.$key', args);
  PageAct ask(String what, String address, String done, {bool asksWhy = false}) => askAct(
    t(what),
    title: t('${what}Title', {'name': scheduleCalled(strings, one)}),
    body: t('${what}Body'),
    danger: what == 'end',
    asks: () async =>
        (_) => [if (asksWhy) FormAsk.words('why', t('why'), required: true, lines: 2)],
    // What was read last is what the reader decided on.
    send: (answers) => ops.act(one['id'] as int, address, {
      'seen': now()['seen'],
      if (asksWhy) 'why': '${answers['why']}'.trim(),
    }),
    done: t(done),
  );
  final may = listOfActs(one);

  return [
    for (final what in const ['turn_on', 'go_on', 'change', 'pause', 'end'])
      if (may.contains(what))
        switch (what) {
          'turn_on' => ask(what, 'turn-on', 'turned_on'),
          'go_on' => ask(what, 'go-on', 'went_on'),
          'pause' => ask(what, 'pause', 'paused', asksWhy: true),
          'end' => ask(what, 'end', 'ended'),
          _ => PageAct.taking(t('change'), change),
        },
  ];
}

/// The hours in which nothing begins but what is urgent. Both left empty, there are none.
PageAct quietAct(Strings strings, OpsRepository ops, Json? quiet) {
  String t(String key) => opsSay(strings, 'form.$key');

  return askAct(
    opsSay(strings, 'schedules.setQuiet'),
    title: t('quietTitle'),
    body: t('quietBody'),
    action: t('save'),
    held: quiet == null ? const {} : {'from': quiet['from'], 'until': quiet['until']},
    asks: () async =>
        (_) => [hourAsk('from', t('quietFrom')), hourAsk('until', t('quietUntil'))],
    send: (answers) => ops.keepQuiet(answers['from'] as String?, answers['until'] as String?),
    done: t('quietSaved'),
  );
}
