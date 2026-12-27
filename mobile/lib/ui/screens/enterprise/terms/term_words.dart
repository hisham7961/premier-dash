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
