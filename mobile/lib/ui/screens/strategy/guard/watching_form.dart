/// How often a guardian looks, and whom it tells: what one person sets and what holds at once.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/asked_acts.dart';
import '../parts/said.dart' show shareOf;
import 'guard_words.dart';

const _cadences = {
  'daily': 'oftenDaily',
  'weekly': 'oftenWeekly',
  'monthly': 'oftenMonthly',
  'quarterly': 'oftenQuarterly',
};

/// The hour a guardian begins at, as a clock shows it.
String _clock(Object? hour) => isolated('${'$hour'.padLeft(2, '0')}:00');

String oftenOf(BuildContext context, Json set) => switch (_cadences[set['cadence']]) {
  final how? => say(context, 'guardian.$how', {
    'hour': _clock(set['hour']),
    'weekday': say(context, 'weekdays.${set['weekday']}'),
    'day': countOf(context, set['month_day']),
  }),
  null => notKnown(context),
};

const _numbers = [
  'hour',
  'month_day',
  'rest_hours',
  'quiet_days',
  'weekday',
  'priority',
  'minutes_a_day',
  'tasks_a_day',
];

/// The numbers that are asked for with these answers: a weekday means nothing to a guardian that looks
/// every day.
Iterable<String> _askedFor(Json answers) => _numbers.where(
  (name) => switch (name) {
    'weekday' => answers['cadence'] == 'weekly',
    'month_day' => const {'monthly', 'quarterly'}.contains(answers['cadence']),
    'rest_hours' => answers['hears_changes'] == true,
    'tasks_a_day' => answers['opens_tasks'] == true,
    _ => true,
  },
);

/// What was changed, as the server takes it. A number that is none goes as it was typed, and is refused
/// there with the reason.
Json changedOf(Json answers, Json settings) => {
  for (final name in const ['is_on', 'hears_changes', 'opens_tasks', 'cadence', 'tells_from'])
    if (answers[name] != settings[name]) name: answers[name],
  for (final name in _askedFor(answers))
    if ('${answers[name] ?? ''}'.trim() != '${settings[name] ?? ''}')
      name: int.tryParse('${answers[name] ?? ''}'.trim()) ?? answers[name],
  if ({...listOf(answers['told_to'])} case final chosen
      when chosen.length != listOf(settings['told_to']).length ||
          !chosen.containsAll(listOf(settings['told_to'])))
    'told_to': chosen.toList(),
};

PageAct watchingAct(BuildContext context, Json one, {required GuardDesk desk}) {
  final settings = mapOf(one['settings']);
  String t(String key) => say(context, 'guardian.$key');
  List<(String, String, String?)> choices(Iterable<Object> codes, String Function(Object) name) => [
    for (final code in codes) ('$code', name(code), null),
  ];

  return askAct(
    t('settings'),
    body: [t('settingsBody'), ?costOfADay(context, one['costs'])].join(' '),
    held: {
      ...settings,
      for (final name in _numbers) name: '${settings[name] ?? ''}',
      'told_to': [...listOf(settings['told_to'])],
    },
    asks: () async {
      final people = await desk.repository.peopleOf('${one['key']}');
      FormAsk number(String name, String label) =>
          FormAsk.words(name, t(label), number: true, required: true);

      return (answers) {
        final asked = _askedFor(answers);

        return [
          FormAsk.yes('is_on', t('turnOn')),
          FormAsk.choice(
            'cadence',
            t('often'),
            choices(_cadences.keys, (one) => say(context, 'cadences.$one')),
            required: true,
          ),
          if (asked.contains('weekday'))
            FormAsk.choice(
              'weekday',
              t('weekday'),
              choices(List.generate(7, (day) => day), (one) => say(context, 'weekdays.$one')),
              required: true,
            ),
          if (asked.contains('month_day')) number('month_day', 'monthDay'),
          number('hour', 'hour'),
          FormAsk.yes('hears_changes', t('hearsShort')),
          if (asked.contains('rest_hours')) number('rest_hours', 'rest'),
          FormAsk.choice(
            'tells_from',
            t('tells'),
            choices(severities, (one) => gravity(context, '$one')),
            required: true,
          ),
          FormAsk.own(
            'told_to',
            t('people'),
            (value, onChanged, error) =>
                _People(people, chosen: listOf(value), onChanged: onChanged, held: one),
          ),
          FormAsk.yes('opens_tasks', t('tasksYes')),
          FormAsk.words('minutes_a_day', t('minutes'), hint: t('minutesHint'), number: true),
          if (asked.contains('tasks_a_day'))
            FormAsk.words('tasks_a_day', t('tasksADay'), hint: t('tasksADayHint'), number: true),
          number('quiet_days', 'quietField'),
          FormAsk.choice(
            'priority',
            t('priority'),
            choices(const [1, 2, 3], (one) => say(context, 'priorities.$one')),
            required: true,
          ),
          noteAsk('because', t('because'), hint: t('becauseHint')),
        ];
      };
    },
    send: (answers) => desk.repository.set('${one['key']}', {
      ...changedOf(answers, settings),
      'because': '${answers['because']}'.trim(),
    }),
    done: t('saved'),
  );
}

/// Who is told. Somebody who was chosen and may no longer be stays in view, so that they can be taken out.
class _People extends StatelessWidget {
  const _People(this.people, {required this.chosen, required this.onChanged, required this.held});

  final List<Json> people;
  final List<dynamic> chosen;
  final ValueChanged<Object?> onChanged;
  final Json held;

  @override
  Widget build(BuildContext context) {
    final all = {
      for (final person in [...rowsOf(held['told_to']), ...people])
        shareOf(person['id'])!.toInt(): '${person['name']}',
    };

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        Text(say(context, 'guardian.people'), style: Theme.of(context).textTheme.titleSmall),
        ProseText(
          say(context, 'guardian.peopleHint'),
          style: Theme.of(context).textTheme.bodySmall,
        ),
        for (final MapEntry(key: id, value: name) in all.entries)
          CheckboxListTile(
            controlAffinity: ListTileControlAffinity.leading,
            contentPadding: EdgeInsets.zero,
            title: Text(named(name)),
            value: chosen.contains(id),
            onChanged: (on) => onChanged([
              for (final one in chosen)
                if (one != id) one,
              if (on == true) id,
            ]),
          ),
      ],
    );
  }
}
