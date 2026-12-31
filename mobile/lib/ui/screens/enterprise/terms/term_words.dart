/// The numbers of a term in words, as the pages of terms write them.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../l10n/strings.dart';
import '../../../../models/dates.dart' show weekdayName;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart';
import '../../legal/act_sheet.dart' show formatsOf;
import '../../legal/company_words.dart' show countryIn;
import '../../legal/market_pieces.dart' show quantityOf;
import '../links/match_parts.dart' show saidBy;

String termSay(Strings strings, String key, [Map<String, Object?>? args]) =>
    strings('enterprise.terms.$key', args);

String wordOf(Strings strings, Object? word) => switch (mapOf(word)['title']) {
  final String name => name,
  final said => saidBy(strings, said) ?? '',
};

String namesOf(Strings strings, Object? several) =>
    rowsOf(several).map((one) => wordOf(strings, one)).join(strings.isArabic ? '، ' : ', ');

/// The kind of a term with whom it was agreed.
String nameOfTerm(Strings strings, Json one) => one['partner'] == null
    ? wordOf(strings, one['kind'])
    : '${wordOf(strings, one['kind'])}: ${isolated('${one['partner']}')}';

/// The fields of [term] that were said, each by its name and in words.
List<(String, List<String>)> inNumbers(BuildContext context, Json term, List<Json> fields) {
  final strings = Strings.of(context);
  final body = mapOf(term['body']);
  String t(String key, [Map<String, Object?>? args]) => termSay(strings, key, args);
  String number(Object? value) => quantityOf(formatsOf(context), value);
  String money(Object? value) => isolated('${number(value)} ${body['currency'] ?? ''}'.trim());

  String step(Json one) {
    final from = body['measure'] == 'pieces'
        ? t('pieces', {'n': number(one['from'])})
        : money(one['from']);
    final gives = one['percent'] != null
        ? isolated('${number(one['percent'])}%')
        : t(one['each'] != null ? 'eachPiece' : 'once', {'n': money(one['each'] ?? one['sum'])});

    return t(one['is_over'] == true ? 'stepAbove' : 'stepAt', {'from': from, 'gives': gives});
  }

  List<String> said(Json field, Object? value) => switch (field['type']) {
    'steps' => [for (final one in rowsOf(value)) step(one)],
    'levels' => [
      for (final one in rowsOf(value))
        t('level', {'below': number(one['below']), 'percent': number(one['percent'])}),
    ],
    'windows' => [
      for (final one in rowsOf(value))
        '${weekdayOf(strings, idOf(one['day']))} ${isolated('${one['from']}-${one['to']}')}',
    ],
    'countries' => [
      [for (final code in value as List? ?? const []) countryIn(strings, code)]
          .join(strings.isArabic ? '، ' : ', '),
    ],
    'articles' => [
      t('articles', {'n': number((value as List? ?? const []).length)}),
    ],
    'flag' => [strings(value == true ? 'app.yes' : 'app.no')],
    'choice' => [
      wordOf(strings, rowsOf(field['choices']).where((one) => one['value'] == value).firstOrNull),
    ],
    'currency' => ['$value'],
    _ when '${field['key']}'.endsWith('percent') => [isolated('${number(value)}%')],
    _
        when const {'fixed', 'least_each', 'most_each'}.contains(field['key']) ||
            (field['key'] == 'least' && body['measure'] == 'amount') =>
      [money(value)],
    _ => [number(value)],
  };

  return [
    for (final field in fields)
      if (body[field['key']] != null) (wordOf(strings, field), said(field, body[field['key']])),
  ];
}

/// The weekday the server calls [day]: 0 for Sunday to 6 for Saturday.
String weekdayOf(Strings strings, int day) =>
    weekdayName(day == 0 ? 7 : day, strings.isArabic ? 'ar' : 'en');

/// The promise itself: its figure, or null where nobody read one, and what belongs to it in a few words. [isWords] where
/// the figure is a name and no number.
({String? figure, String says, bool isWords}) gistOf(BuildContext context, Json term) {
  final strings = Strings.of(context);
  final body = mapOf(term['body']);
  String t(String key, [Map<String, Object?>? args]) => termSay(strings, key, args);
  String number(Object? value) => quantityOf(formatsOf(context), value);
  String share(Object? value) => isolated('${number(value)}%');
  String money(Object? value) => isolated('${number(value)} ${body['currency'] ?? ''}'.trim());
  String days(Object? value) => isolated(
    strings.plural('enterprise.keep.lasts.days', int.tryParse('$value') ?? 0, {'n': number(value)}),
  );
  String reached(Object? value) =>
      body['measure'] == 'pieces' ? isolated(t('pieces', {'n': number(value)})) : money(value);
  String gives(Json one) =>
      one['percent'] != null ? share(one['percent']) : money(one['each'] ?? one['sum']);
  bool has(String key) => body[key] != null;

  final (String? figure, List<String?> says, bool isWords) = switch (mapOf(term['kind'])['value']) {
    _ when rowsOf(body['steps']).isNotEmpty => () {
      final steps = rowsOf(body['steps']);
      final (first, last) = (steps.first, steps.last);

      return (
        steps.length == 1
            ? gives(first)
            : isolated(t('range', {'from': gives(first), 'to': gives(last)})),
        [
          if (first['each'] != null) t('eachOne'),
          t(first['is_over'] == true ? 'above' : 'fromStep', {'from': reached(first['from'])}),
          if (has('by')) t('over.${body['by']}'),
        ],
        false,
      );
    }(),
    'payment' => (
      has('days') ? days(body['days']) : null,
      [
        if (has('early_percent') && has('early_days'))
          t('early', {'percent': share(body['early_percent']), 'days': days(body['early_days'])}),
      ],
      false,
    ),
    'delivery' => (
      has('days') ? days(body['days']) : null,
      [if (body['of_work'] == true) t('ofWork')],
      false,
    ),
    'exclusive' => () {
      final all = body['countries'] as List? ?? const [];

      return (
        all.isEmpty
            ? null
            : all
                  .take(2)
                  .map((code) => countryIn(strings, code))
                  .join(strings.isArabic ? '، ' : ', '),
        [
          if (all.length > 2) t('andCountries', {'n': number(all.length - 2)}),
        ],
        true,
      );
    }(),
    'price_list' => (has('currency') ? '${body['currency']}' : null, [t('pricesIn')], false),
    'service_level' => (has('percent') ? share(body['percent']) : null, [t('ofTime')], false),
    'credit' => (
      has('percent') ? share(body['percent']) : null,
      [
        if (has('per')) t('per.${body['per']}'),
        if (has('most_percent')) t('atMost', {'n': share(body['most_percent'])}),
      ],
      false,
    ),
    'least_quantity' => (
      has('least') ? reached(body['least']) : null,
      [if (has('by')) t('over.${body['by']}')],
      false,
    ),
    _ => (
      has('percent') || has('fixed')
          ? [
              if (has('percent')) share(body['percent']),
              if (has('fixed')) money(body['fixed']),
            ].join(' + ')
          : null,
      [
        if (has('per')) t('per.${body['per']}'),
        if (has('least_each')) t('atLeast', {'n': money(body['least_each'])}),
        if (has('most_each')) t('atMost', {'n': money(body['most_each'])}),
      ],
      false,
    ),
  };

  return (
    figure: figure == null ? null : isolated(figure),
    says: says.whereType<String>().join(strings.isArabic ? '، ' : ', '),
    isWords: isWords,
  );
}
