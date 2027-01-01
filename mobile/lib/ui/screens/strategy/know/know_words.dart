/// What a statement about the company says, in the words of its reader. What stands in the `value` of each
/// section is written at the head of `Domain/Strategy/Profile/Section.php`, and the web says it in the same
/// words (`lib/strategy/know.js`).
library;

import 'dart:math' as math;

import '../../../../core/formats.dart';
import '../../../../core/money.dart';
import '../../../../l10n/countries.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../widgets/primitives.dart' show isolated;
import '../parts/said.dart';

/// The sections somebody writes in. Brands, offers and addresses have registers of their own.
const writtenSections = [
  'identity',
  'activities',
  'markets',
  'segments',
  'channels',
  'positioning',
  'goals',
  'limits',
  'exclusions',
  'operations',
];

/// What no search may ever name, whoever says so. The server refuses it as well.
const neverOutside = ['goals', 'limits', 'exclusions', 'operations'];

/// The register behind a section: its path, and the page its rows are decided on.
const registersOf = {
  'brands': (path: 'brands', page: '/strategy/brands'),
  'offers': (path: 'offers', page: '/strategy/brands?tab=offers'),
  'assets': (path: 'assets', page: '/strategy/assets'),
  'aliases': (path: 'assets', page: '/strategy/assets'),
};

/// The list of the server that names the kinds of a section.
const kindsOf = {
  'segments': 'segments',
  'channels': 'channels',
  'exclusions': 'exclusions',
  'positioning': 'positions',
  'limits': 'limits',
  'operations': 'operations',
};

/// A name or a word, and no address.
bool isAWord(Object? kind) => kind == 'alias' || kind == 'keyword';

/// `limit:budget` or `position:price_level-12`: what kind of thing a statement is.
String? kindIn(Object? key) => switch ('${key ?? ''}'.split(':')) {
  [_, final rest, ...] => rest.split('-').first,
  _ => null,
};

/// An address without what every address begins with.
String shortAddress(String address) =>
    address.replaceFirst(RegExp(r'^https?://(www\.)?'), '').replaceFirst(RegExp(r'/$'), '');

/// What it is about, what it says, null where nobody knows, and what else is in it.
typedef FactWords = ({String title, String? text, List<String> notes});

class KnowWords {
  const KnowWords(this.strings, this.lists);

  final Strings strings;

  /// `GET profile/choices`.
  final Json lists;

  /// Whether this reader may write the profile, and the addresses.
  bool get mayWrite => mapOf(lists['may'])['profile'] == true;
  bool get mayWriteAssets => mapOf(lists['may'])['assets'] == true;

  /// Who decides about the rows of a register.
  bool mayDecide(String register) => register == 'assets' ? mayWriteAssets : mayWrite;

  Formats get _formats => Formats(strings.locale.languageCode);

  String _say(String key, [Map<String, Object?>? args]) => strings('strategy.know.says.$key', args);

  String? nameOf(String list, Object? code) {
    for (final one in rowsOf(lists[list])) {
      if (one['value'] == code) return inLanguage(strings, one['name'], one['name_ar']);
    }

    return null;
  }

  List<(String, String, String?)> optionsOf(String list) => [
    for (final one in rowsOf(lists[list]))
      ('${one['value']}', inLanguage(strings, one['name'], one['name_ar']) ?? '', null),
  ];

  /// Several facts on one line.
  String together(Iterable<String?> facts) => [
    for (final fact in facts)
      if (fact != null && fact.isNotEmpty) fact,
  ].join(strings.isArabic ? '، ' : ', ');

  String? named(Object? row) => inLanguage(strings, mapOf(row)['name'], mapOf(row)['name_ar']);

  /// Somebody and the day it was: who decided, and when.
  String? byAndAt(Object? person, Object? at, {bool inRow = false}) => person == null && at == null
      ? null
      : together([
          if (mapOf(person)['name'] case final String name) isolated(name),
          if (at is String) inRow ? _formats.momentInList(at) : _formats.dateTime(at),
        ]);

  /// An amount at the places its currency has, however many the server wrote.
  String amount(Object? amount, Object? currency) {
    final number = Decimal.tryParse('$amount');
    final places = const {'KWD', 'BHD', 'OMR', 'JOD', 'IQD', 'TND', 'LYD'}.contains(currency)
        ? 3
        : const {'JPY', 'KRW', 'VND'}.contains(currency)
        ? 0
        : 2;

    return isolated(
      '${_formats.money(number, decimals: math.max(places, placesOf(amount)))} ${currency ?? ''}'
          .trim(),
    );
  }

  /// A price as the company itself publishes it. Null where there is none.
  String? price(Object? value, Object? market) {
    final of = mapOf(value);
    if (of['price'] == null) return null;
    final written = amount(of['price'], of['currency']);

    return together([
      of['per'] == null
          ? written
          : _say('per', {'price': written, 'per': isolated('${of['per']}')}),
      if (market != null) countryName(strings, market),
    ]);
  }

  /// How often a plan is billed.
  String? period(Object? period) {
    final of = mapOrNull(period);
    if (of == null) return null;
    final unit = amidLine(nameOf('periods', of['unit']));

    return of['every'] == 1
        ? _say('everyOne', {'unit': unit})
        : _say('every', {'n': _formats.count(shareOf(of['every'])), 'unit': unit});
  }

  /// What the company is to a brand in one country, and whether a paper proves it.
  String role(Json one) => together([
    nameOf('roles', one['role']),
    one['country'] == null ? _say('everywhere') : countryName(strings, one['country']),
    _say(
      one['is_proven'] == true
          ? 'proven'
          : one['has_lapsed'] == true
          ? 'hasLapsed'
          : 'notProven',
    ),
  ]);

  /// Whose an address is and by whose word. Null for a name or a word.
  String? whose(Json asset) => isAWord(asset['kind'])
      ? null
      : strings(
          'strategy.know.assets.${asset['role'] == 'reseller'
              ? 'ofReseller'
              : asset['is_supported'] == true
              ? 'supported'
              : 'ownWord'}',
        );

  String nameOfAsset(Json asset) => asset['address'] is String
      ? shortAddress('${asset['address']}')
      : named(asset) ?? nameOf('asset_kinds', asset['kind']) ?? '';

  String _figure(Json one) {
    final (metric, value) = (one['metric'], one['value']);
    final number = pointsText(strings, value) ?? '';
    final written = one['currency'] != null
        ? amount(value, one['currency'])
        : switch (metric) {
            'receipt_on_time_rate' => isolated('$number%'),
            'stock_cover_days' || 'average_receipt_delay' => _say('days', {'n': number}),
            _ => number,
          };
    final said = _say('figure', {
      'name': strings('strategy.know.figures.$metric'),
      'value': written,
    });

    return one['is_estimated'] == true ? _say('estimated', {'said': said}) : said;
  }

  String? _ofTheBooks(Json value) {
    if (value['kind'] == 'price_band' && value['figures'] is Map) {
      final of = mapOf(value['figures']);

      return _say(of['of'] == null || of['of'] == 0 ? 'band' : 'bandInPart', {
        'products': _formats.count(shareOf(of['products'])),
        'of': _formats.count(shareOf(of['of'])),
        for (final end in const ['low', 'middle', 'high']) end: amount(of[end], of['currency']),
      });
    }
    if (value['items'] is List) {
      return together([
        for (final one in rowsOf(value['items']))
          isolated(
            one['share'] == null
                ? '${one['name']}'
                : '${one['name']} (${pointsText(strings, one['share'])}%)',
          ),
      ]);
    }
    if (value['figures'] is List) return together(rowsOf(value['figures']).map(_figure));

    return value['text'] as String?;
  }

  String? _ofIdentity(Object? key, Object? value) => switch (key) {
    'country' => countryName(strings, value),
    'model' => together([
      for (final code in listOf(mapOf(value)['codes'])) nameOf('models', code),
      mapOf(value)['text'] as String?,
    ]),
    _ => value is Map ? named(value) : '$value',
  };

  String? _saidIn(Object? section, Object? key, Object? value, Object? market) {
    if (section == 'identity') return _ofIdentity(key, value);
    final of = mapOf(value);

    return switch (section) {
      'markets' => nameOf('market_states', of['state']),
      'positioning' =>
        of['level'] != null ? nameOf('price_levels', of['level']) : of['text'] as String?,
      'goals' => named(of) ?? of['text'] as String?,
      'limits' =>
        of['amount'] != null
            ? amount(of['amount'], of['currency'])
            : of['level'] != null
            ? nameOf('risk_levels', of['level'])
            : of['text'] as String?,
      'operations' => _ofTheBooks(of),
      'offers' =>
        '$key'.startsWith('price:')
            ? price(of, market)
            : together([
                nameOf('offer_kinds', of['kind']),
                of['pack'] as String?,
                period(of['period']),
                for (final one in rowsOf(of['published'])) price(one, one['country']),
              ]),
      'brands' => switch (rowsOf(of['roles'])) {
        [final first, ...] => role(first),
        _ when of['role'] != null => nameOf('roles', of['role']),
        _ => _say('noRole'),
      },
      'assets' => of['address'] as String? ?? named(of),
      'aliases' => nameOf('asset_kinds', of['kind']),
      _ => named(of),
    };
  }

  List<String?> _notesOn(Object? section, Json of) => switch (section) {
    'goals' => [
      if (named(of) != null) of['text'] as String?,
      if (of['by'] case final String day) _say('by', {'day': _formats.date(day)}),
      if (of['measure'] != null) _say('measure', {'measure': isolated('${of['measure']}')}),
      if (of['priority'] != null) strings('strategy.know.priorities.${of['priority']}'),
    ],
    'limits' => [if (of['amount'] != null || of['level'] != null) of['text'] as String?],
    'brands' => [for (final one in rowsOf(of['roles']).skip(1)) role(one)],
    'offers' => [
      if (of['sku'] != null) _say('sku', {'number': isolated('${of['sku']}')}),
      if (of['gtin'] != null) _say('gtin', {'number': isolated('${of['gtin']}')}),
    ],
    'assets' => [
      if (named(of) != null) nameOf('asset_kinds', of['kind']),
      nameOf('asset_roles', of['role']),
      countryName(strings, of['country']),
      languageName(strings, of['language']),
      if (of['is_supported'] == false) _say('ownWord'),
    ],
    _ => const [],
  };

  String? _titleOf(Object? section, String key, Object? value) {
    if (section == 'identity') {
      return strings('strategy.know.identity.${key == 'identity:not-known' ? 'all' : key}');
    }
    final of = mapOf(value);
    if (key.endsWith(':not-known')) return nameOf('sections', section);
    if (section == 'markets') return countryName(strings, of['country'] ?? kindIn(key));
    if (section == 'offers' && key.startsWith('price:')) return _say('price');
    if (const ['brands', 'offers', 'aliases'].contains(section)) return named(of);
    if (section == 'assets') return named(of) ?? nameOf('asset_kinds', of['kind']);
    // What is sold to whom and through what is called by its kind, unless that is all there is to it.
    final kind = kindsOf[section] == null
        ? null
        : nameOf(kindsOf[section]!, of['kind'] ?? kindIn(key));

    return kind != null && kind != named(of) ? kind : nameOf('sections', section);
  }

  /// `{section, key, value, market}` in words. [section] where the statement does not carry its own.
  FactWords of(Json statement, {Object? section}) {
    final (part, key, value) = (
      section ?? statement['section'],
      '${statement['key']}',
      statement['value'],
    );
    final text = value == null ? null : _saidIn(part, key, value, statement['market']);

    return (
      title: _titleOf(part, key, value) ?? nameOf('sections', part) ?? '',
      text: text == null || text.isEmpty ? null : text,
      notes: [
        if (value is Map)
          for (final note in _notesOn(part, value.cast<String, dynamic>()))
            if (note != null && note.isNotEmpty) note,
      ],
    );
  }

  /// All it says in one line, or that it is not known.
  String line(Json statement, {Object? section}) {
    final said = of(statement, section: section);

    return together([said.text ?? strings('strategy.parts.notKnown'), ...said.notes]);
  }
}

/// What more than half of several say. One alone, or several that differ, say it themselves.
String? usualOf(List<String> all) {
  for (final one in {...all}) {
    if (all.length > 1 && all.where((other) => other == one).length * 2 > all.length) return one;
  }

  return null;
}

/// Statements that contradict one another, each place once.
List<List<Json>> sidesOf(List<Json> facts) {
  final places = <String, List<Json>>{};
  for (final fact in facts) {
    places
        .putIfAbsent('${fact['section']}|${fact['key']}|${fact['market'] ?? ''}', () => [])
        .add(fact);
  }

  return places.values.toList();
}
