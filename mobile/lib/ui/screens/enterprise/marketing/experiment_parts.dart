/// What the screens of an experiment share: its days, what it waits for, and the steps a person takes with it.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../data/enterprise/advertising_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show FormAsk, formatsOf;
import '../../legal/compliance_pieces.dart';
import '../../strategy/parts/asked_acts.dart';

String adSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.marketing.$key', args);

/// Whether it was ended before the last day that was said for it. Days stand as they are written, so they compare as words.
bool hasEndedEarly(Json one) => switch ((one['ends_on'], one['planned_until'])) {
  (final String last, final String planned) => last.compareTo(planned) < 0,
  _ => false,
};

/// From when to when it ran, or that nobody has said a day.
String tryDays(BuildContext context, Json one) {
  final strings = Strings.of(context);
  String day(Object? told) => isolated(formatsOf(context).date('$told'));

  return switch ((one['starts_on'], one['ends_on'])) {
    (null, _) => adSay(strings, 'noDays'),
    (final from, null) => adSay(strings, 'since', {'from': day(from)}),
    (final from, final to) => adSay(strings, 'fromTo', {'from': day(from), 'to': day(to)}),
  };
}

/// What it waits for today, and the step that brings it on: none where only a day has to come. The server refuses to begin
/// one without a first day, before it, or while nobody said how people were left out, so those are named first. Null once
/// the board was asked.
({String key, String? act})? awaitsOf(Json one, String today) {
  final state = one['state'];
  if (state == 'drafted') {
    final from = one['starts_on'];
    if (from == null) return (key: 'firstDay', act: 'change');
    if (const {'chance', 'chosen'}.contains(one['control']) &&
        '${one['control_how'] ?? ''}'.isEmpty) {
      return (key: 'how', act: 'change');
    }

    return '$from'.compareTo(today) > 0
        ? (key: 'waitsForDay', act: null)
        : (key: 'begin', act: 'begin');
  }

  return switch (state) {
    'running' => (key: 'end', act: 'end'),
    'ended' => (key: 'read', act: 'read'),
    _ when one['decision'] == null => (key: 'board', act: 'board'),
    _ => null,
  };
}

const _measures = [
  'bought',
  'bought_again',
  'visited',
  'filled_a_cart',
  'signed_up',
  'got_in_touch',
];
const _controls = ['chance', 'chosen', 'before', 'none'];
const _plan = [
  'title',
  'question',
  'expected',
  'changed',
  'measure',
  'place',
  'starts_on',
  'ends_on',
  'control',
  'control_how',
  'left_out_percent',
];

/// The steps of an experiment, each on a sheet that says what it does.
class ExperimentActs {
  const ExperimentActs(this.strings, this.desk);

  final Strings strings;
  final AdvertisingRepository desk;

  static String _named(Json one) => isolated('${one['title']}');

  String _t(String key) => adSay(strings, key);

  static String _typed(Json answers, String key) => '${answers[key] ?? ''}'.trim();

  static Json _said(Json answers, Iterable<String> keys) => {
    for (final key in keys)
      if (_typed(answers, key).isNotEmpty) key: _typed(answers, key),
  };

  List<FormAsk> _asks(Json answers) => [
    FormAsk.words('title', _t('title'), required: true),
    noteAsk('question', _t('question')),
    noteAsk('expected', _t('expected'), hint: _t('expectedHint')),
    noteAsk('changed', _t('changed')),
    FormAsk.choice('measure', _t('measure'), [
      for (final one in _measures) (one, _t('measures.$one'), null),
    ], required: true),
    FormAsk.choice(
      'control',
      _t('control'),
      [for (final one in _controls) (one, _t('controls.$one'), null)],
      required: true,
      hint: _t('controlHint'),
    ),
    if (const {'chance', 'chosen'}.contains(answers['control']))
      noteAsk('control_how', _t('controlHow'), required: false, hint: _t('controlHowHint')),
    if (answers['control'] == 'chance')
      FormAsk.words('left_out_percent', _t('leftOutPercent'), number: true),
    FormAsk.day('starts_on', _t('firstDay')),
    FormAsk.day('ends_on', _t('lastDay')),
    FormAsk.words('place', _t('place')),
  ];

  /// What the plan is whole without: the days can be said later, and where it runs.
  static const _mayWait = {'starts_on', 'ends_on', 'place'};

  /// What was planned, without the boxes the answer about who is left out has closed again.
  Json _planned(Json answers) {
    final open = {for (final ask in _asks(answers)) ask.name};

    return _said(answers, _plan.where(open.contains));
  }

  static List<String> _lacks(Json one) => switch (awaitsOf(one, _today)?.key) {
    'firstDay' => const ['starts_on', 'ends_on'],
    'how' => const ['control', 'control_how', 'left_out_percent'],
    _ => const [],
  };

  static String get _today => Formats.apiDate(Formats.toBusiness(DateTime.now()));

  PageAct write() => askAct(
    _t('write.open'),
    title: _t('write.title'),
    body: _t('write.means'),
    action: _t('write.act'),
    mayWait: _mayWait,
    asks: () async => _asks,
    send: (answers) => desk.write({'language': strings.locale, ..._planned(answers)}),
    done: _t('kept'),
  );

  /// What it cannot begin without is asked first, and the rest of the plan lies folded under what it is set to.
  PageAct _change(Json one) => askAct(
    _t('change.open'),
    action: strings('app.save'),
    record: _named(one),
    mayWait: _lacks(one).isEmpty ? _mayWait : const {},
    folds: [
      if (_lacks(one) case final first when first.isNotEmpty)
        (name: _t('plan'), asks: {..._plan}.difference({...first})),
    ],
    held: {for (final key in _plan) key: one[key] == null ? null : '${one[key]}'},
    asks: () async => (answers) {
      final (first, asks) = (_lacks(one), _asks(answers));

      return [
        for (final isFirst in const [true, false])
          ...asks.where((ask) => first.contains(ask.name) == isFirst),
      ];
    },
    send: (answers) => desk.change(one, _planned(answers)),
    done: _t('kept'),
  );

  PageAct _step(Json one, String step, [List<FormAsk> asks = const [], Json held = const {}]) =>
      askAct(
        _t('$step.open'),
        title: _t('$step.title'),
        body: _t('$step.means'),
        action: _t('$step.act'),
        record: _named(one),
        held: held,
        asks: () async =>
            (_) => asks,
        send: (answers) => desk.step(one, step, _said(answers, [for (final ask in asks) ask.name])),
        done: _t('kept'),
      );

  PageAct _read(Json one) {
    final groups = one['control'] == 'none' ? const ['shown'] : const ['shown', 'left_out'];

    return askAct(
      _t('read.open'),
      title: _t('read.title'),
      body: _t('read.means'),
      action: _t('read.act'),
      record: _named(one),
      held: {for (final key in groups) '${key}_name': _t('$key.usual')},
      asks: () async =>
          (_) => [
            for (final key in groups) ...[
              FormAsk.words('${key}_name', _t('$key.name'), required: true),
              FormAsk.words('${key}_people', _t('$key.people'), required: true, number: true),
              FormAsk.words('${key}_results', _t('$key.results'), required: true, number: true),
            ],
            noteAsk('conclusion', _t('conclusion'), required: false),
            noteAsk('limits', _t('limits'), hint: _t('limitsHint')),
          ],
      send: (answers) => desk.step(one, 'read', {
        ..._said(answers, const ['conclusion', 'limits']),
        'groups': [
          for (final key in groups)
            {
              'key': key,
              for (final what in const ['name', 'people', 'results'])
                what: _typed(answers, '${key}_$what'),
            },
        ],
      }),
      done: _t('kept'),
    );
  }

  /// The step of that name.
  PageAct? named(Json one, String? act) => switch (act) {
    'change' => _change(one),
    'begin' => _step(one, 'begin'),
    'end' => _step(
      one,
      'end',
      [
        FormAsk.day(
          'last_day',
          _t('lastDay'),
          required: true,
          from: DateTime.tryParse('${one['starts_on']}'),
          to: Formats.toBusiness(DateTime.now()),
        ),
      ],
      // It ran no longer than until today, whatever was planned.
      {
        'last_day': switch (one['ends_on']) {
          final String planned when planned.compareTo(_today) <= 0 => planned,
          _ => _today,
        },
      },
    ),
    'read' => _read(one),
    'board' => _step(one, 'board'),
    _ => null,
  };

  /// What else may be done while it stands as it does.
  bool mayAskBoard(Json one) => one['state'] == 'ended' && one['decision'] == null;
}
