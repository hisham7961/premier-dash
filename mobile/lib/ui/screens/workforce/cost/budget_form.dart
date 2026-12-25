/// What a budget is asked for with: for which work, how much, whom it pays, and which limits hold beside the
/// money. What can be named is the server's list.
library;

import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../../legal/act_sheet.dart';
import '../../legal/form_asks.dart' show amountAsk, amountOf, pickAsk, picked;
import '../../strategy/parts/asked_acts.dart' show noteAsk;
import 'cost_words.dart';

const _scopes = {
  'department': 'departments',
  'role': 'roles',
  'deployment': 'deployments',
  'project': 'projects',
};
const _windows = ['month', 'day', 'run'];

/// Every limit that is not money by what it counts and over which time: `tokens.month`. What is at work at
/// the same time is counted over no time.
List<(String, String?)> _limitsOf(Json choices) => [
  for (final MapEntry(key: unit, value: windows) in mapOf(choices['units']).entries)
    for (final window in _windows)
      if (listOf(windows).contains(window)) (unit, window),
  ('at_once', null),
];

String _keyOf((String, String?) limit) => [limit.$1, ?limit.$2].join('.');

/// The questions, as they stand for what was answered so far.
List<FormAsk> budgetAsks(Strings strings, Json choices, Json answers) {
  String t(String key) => costSay(strings, 'ask.$key');
  String? name(Json one) => inLanguage(strings, one['name'], one['name_ar']);
  final scope = '${answers['scope'] ?? 'office'}';
  final targets = rowsOf(choices[_scopes[scope]]);
  final paid = [
    for (final one in rowsOf(choices['providers']))
      (
        '${one['key']}',
        together(strings, [
          isolated(name(one) ?? ''),
          if (one['is_on'] == false) t('isOff'),
          if (one['has_a_price'] == false) t('noPrice'),
        ]),
        null as String?,
      ),
  ];
  final chosen = picked(answers['paid_sources']);
  final limits = _limitsOf(choices);
  String called((String, String?) limit) => [
    limit.$1 == 'seconds' ? t('minutes') : costSay(strings, 'units.${limit.$1}'),
    if (limit.$2 case final window?) costSay(strings, 'windows.$window'),
  ].join(' ');

  return [
    FormAsk.choice('scope', t('scope'), [
      for (final one in ['office', ..._scopes.keys])
        if (one == 'office' || rowsOf(choices[_scopes[one]]).isNotEmpty)
          (one, t('scopes.$one'), null),
    ], required: true),
    if (_scopes.containsKey(scope))
      FormAsk.choice('target', t('target'), [
        for (final one in targets)
          ('${one['id']}', costCalled(strings, scope, one['id'], one), null),
      ], required: true),
    pickAsk('paid_sources', t('sources'), paid, hint: t('sourcesHint')),
    amountAsk(
      strings,
      'month_money',
      t('month'),
      hint: t('monthHint'),
      required: true,
      currency: '${listOf(choices['currencies']).firstOrNull ?? 'USD'}',
    ),
    FormAsk.words('day_money', t('day'), hint: t('mayBeEmpty'), number: true),
    FormAsk.words('run_money', t('run'), hint: t('mayBeEmpty'), number: true),
    if (chosen.isNotEmpty)
      FormAsk.choice('provider', t('provider'), [
        for (final one in paid)
          if (chosen.contains(one.$1)) one,
      ], hint: t('providerHint')),
    FormAsk.choice('when_near', t('whenNear'), [
      for (final way in listOf(choices['when_near']))
        ('$way', costSay(strings, 'whenNear.$way'), null),
    ], required: true),
    pickAsk('limits', t('limits'), [
      for (final one in limits) (_keyOf(one), called(one), null),
    ], hint: t('limitsHint')),
    for (final one in limits)
      if (picked(answers['limits']).contains(_keyOf(one)))
        FormAsk.words(
          'most.${_keyOf(one)}',
          together(strings, [t('most'), called(one)]),
          number: true,
          required: true,
        ),
    FormAsk.day('until', t('until'), hint: t('untilHint')),
    noteAsk('because', t('because')),
  ];
}

/// What the form holds when it is opened: nothing, or a budget that stands, for one in its place. Its reason
/// is not the reason of the next.
Json budgetHeld(Json? before) {
  if (before == null) return {'scope': 'office', 'when_near': 'go_on'};
  final money = mapOf(before['money']);
  String? plain(Object? amount) => amount == null
      ? null
      : '$amount'.contains('.')
      ? '$amount'.replaceFirst(RegExp(r'\.?0+$'), '')
      : '$amount';
  final limits = {
    for (final MapEntry(key: unit, value: its) in mapOf(before['limits']).entries)
      if (its is Map)
        for (final MapEntry(key: window, value: most) in its.entries)
          '$unit.$window': unit == 'seconds' && most is num ? most / 60 : most
      else
        unit: its,
  };

  return {
    'scope': before['scope'],
    'target': before['target'] == null ? null : '${before['target']}',
    'provider': before['provider'],
    'month_money': {'amount': plain(money['month']) ?? '', 'currency': before['currency']},
    'day_money': plain(money['day']),
    'run_money': plain(money['run']),
    'paid_sources': [for (final one in rowsOf(before['paid_sources'])) '${one['key']}'],
    'when_near': before['when_near'],
    'until': before['until'],
    'limits': limits.isEmpty ? null : limits.keys.toList(),
    for (final MapEntry(:key, :value) in limits.entries) 'most.$key': plain(value),
  };
}

/// What was answered, as the server reads it.
Json budgetSaid(Json answers) {
  final scope = '${answers['scope']}';
  final limits = <String, Object?>{};
  for (final key in picked(answers['limits'])) {
    final [unit, ...window] = key.split('.');
    final most = num.tryParse('${answers['most.$key'] ?? ''}'.trim());
    final amount = unit == 'seconds' && most != null ? (most * 60).round() : most;
    if (window.isEmpty) {
      limits[unit] = amount;
    } else {
      limits[unit] = {...mapOf(limits[unit]), window.first: amount};
    }
  }
  String? typed(String name) => switch ('${answers[name] ?? ''}'.trim()) {
    '' => null,
    final words => words,
  };
  final target = typed('target');

  return {
    'scope': scope,
    if (scope != 'office' && target != null)
      'target': scope == 'role' ? target : int.tryParse(target) ?? target,
    ...amountOf(answers, 'month_money', 'currency'),
    'day_money': typed('day_money'),
    'run_money': typed('run_money'),
    'provider': picked(answers['paid_sources']).isEmpty ? null : typed('provider'),
    'paid_sources': picked(answers['paid_sources']),
    'limits': limits,
    'when_near': answers['when_near'],
    'until': typed('until'),
    'because': typed('because'),
  };
}
