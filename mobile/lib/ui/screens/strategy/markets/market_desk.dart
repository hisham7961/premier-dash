/// How what is known of a market is said, and what every page about markets hands on: the choices of the
/// server, the names of the offers, who may do what, and where a link leads.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../core/formats.dart';
import '../../../../data/strategy/markets_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/cross_border.dart' show percentText;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../core/money.dart' show Decimal, MoneyFormat;
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/listing.dart';
import '../parts/project.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/statement.dart' show showEvidence;
import '../strategy_links.dart';
import '../strategy_page.dart';

String wordOf(Object? coded) => '${mapOf(coded)['value']}';

const _signals = {
  'followed': Signal.positive,
  'confirmed': Signal.positive,
  'ready': Signal.positive,
  'settled': Signal.positive,
  'yes': Signal.positive,
  'verified': Signal.positive,
  'suggested': Signal.info,
  'draft': Signal.info,
  'quoted': Signal.info,
  'observed': Signal.info,
  'open': Signal.warning,
  'assumed': Signal.warning,
  'no': Signal.danger,
};

/// How well something is known, or where it stands. One this app has no colour for has none.
Signal signalOfCode(Object? code) => _signals[code] ?? Signal.none;

class MarketDesk {
  MarketDesk({
    required this.strings,
    required this.auth,
    required this.filters,
    required this.repository,
    required this.choices,
  });

  final Strings strings;
  final AuthController auth;
  final FiltersController filters;
  final MarketsRepository repository;

  /// `GET markets/choices`.
  final Json choices;

  late final formats = Formats(strings.locale.languageCode);

  String t(String key, [Map<String, Object?>? args]) => strings('strategy.markets.$key', args);

  String many(String key, int count, [Map<String, Object?>? args]) =>
      strings.plural('strategy.markets.$key', count, args);

  bool get mayFollow => _may('strategy.manage_watchlists');
  bool get mayJudge => _may('strategy.evaluate_sources');
  bool get mayPrepare => _may('strategy.prepare');

  bool _may(String permission) => auth.user?.can(permission) == true;

  VoidCallback? tap(BuildContext context, String address) =>
      centerTap(context, address, auth: auth, filters: filters);

  // ─── What somebody chooses from ───

  List<(String, String, String?)> options(String list, {Object? only}) => [
    for (final one in rowsOf(choices[list]))
      if (only == null || listOf(only).contains(one['value']))
        ('${one['value']}', label(one) ?? '${one['value']}', null),
  ];

  List<(String, String, String?)> get offers => [
    for (final one in rowsOf(choices['offers']))
      ('${one['key']}', nameOf(strings, one) ?? '', null),
  ];

  List<(String, String, String?)> get markets => [
    for (final one in rowsOf(choices['markets']))
      ('${one['id']}', nameOf(strings, one) ?? '', null),
  ];

  /// What an offer is called, or that the profile no longer has it.
  String offer(Object? key) =>
      offers.where((one) => one.$1 == '$key').firstOrNull?.$2 ?? t('phone.offerGone');

  // ─── How it is said ───

  String? label(Object? coded) => sentenceOf(strings, mapOf(coded)['label']);

  String name(Object? thing) => nameOf(strings, thing) ?? '';

  /// Names somebody wrote, one after another. Null where there are none.
  String? names(Iterable<Object?> all) => all.isEmpty
      ? null
      : formats.list([for (final one in all) named(one is Map ? name(one) : one)]);

  String? labels(Object? coded) => names([for (final one in rowsOf(coded)) label(one)]);

  String day(Object? iso) => isolated(formats.date(iso as String?));

  /// Who settled it, and when.
  String? byAndAt(Object? person, Object? at) =>
      person == null ? null : formats.facts(['$person', if (at is String) formats.dateTime(at)]);

  String count(Object? number) => switch (Decimal.tryParse('$number')) {
    null => strings('strategy.parts.notKnown'),
    final one => named(const MoneyFormat().format(one, decimals: _places(number))),
  };

  static int _places(Object? number) {
    final text = '$number';

    return text.contains('.') ? placesOf(text.replaceFirst(RegExp(r'0+$'), '')) : 0;
  }

  String? amount(Object? value, Object? currency) => amountSaid(strings, value, currency);

  /// The number of a fact, a range where it has an upper end, or null where it is written in words.
  String? number(Json fact) {
    if (fact['value'] == null) return null;
    final from = _inUnits(fact['value'], fact);

    return fact['value_to'] == null
        ? from
        : t('fromTo', {'from': from, 'to': _inUnits(fact['value_to'], fact)});
  }

  String _inUnits(Object? value, Json fact) {
    final (unit, currency) = (fact['unit'], fact['currency']);
    if (currency != null) return amount(value, currency) ?? '$value';
    if (unit == 'percent') return percentText(value) ?? '$value';
    final plain = count(value);
    if (unit == null || unit == 'count') return plain;
    if (unit == 'days') {
      // Only a whole number of days has a form of its own.
      return many('units.days', _places(value) == 0 ? (shareOf(value) ?? 0).toInt() : 100, {
        'n': plain,
      });
    }

    return switch (strings.or('strategy.markets.units.$unit', '')) {
      '' => '$plain ${'$unit'.replaceAll('_', ' ')}',
      _ => t('units.$unit', {'n': plain}),
    };
  }

  /// Which time a fact is about: a whole year by its number, other days as days.
  String? time(Json fact) {
    final (from, to) = (fact['about_from'] as String?, fact['about_to'] as String?);
    if (from == null && to == null) return null;
    if (from != null &&
        to != null &&
        from.substring(0, 4) == to.substring(0, 4) &&
        from.endsWith('-01-01') &&
        to.endsWith('-12-31')) {
      return named(from.substring(0, 4));
    }

    return from != null && to != null ? formats.range(from, to) : day(to ?? from);
  }

  /// Who said it: the source that is named, or whoever wrote it down.
  String? whose(Json fact) => (fact['source_name'] ?? fact['entered_by']) as String?;

  Widget basis(Object? coded) => StateChip(label(coded) ?? '', signalOfCode(wordOf(coded)));

  Widget state(Object? coded) => basis(coded);

  /// The months of a line of a plan in one sentence. They come as a list from the first month on, or by
  /// the number of the month, and one nobody knows is null.
  String span(Json line) {
    final all = line['amounts'];
    final months = [
      if (all is List)
        for (final (index, amount) in all.indexed) (index, amount)
      else
        for (final MapEntry(:key, :value) in mapOf(all).entries) (int.parse(key), value),
    ]..sort((one, other) => one.$1.compareTo(other.$1));
    final known = [for (final (_, amount) in months) ?amount];
    if (known.isEmpty) return t('lines.noAmount');
    final said = amount(known.first, line['currency']);
    final (first, last) = (count(months.first.$1), count(months.last.$1));
    if (months.length == 1) {
      return months.first.$1 == 0
          ? t('lines.atStart', {'amount': said})
          : t('lines.once', {'amount': said, 'month': first});
    }

    return known.length == months.length && known.every((one) => one == known.first)
        ? t('lines.each', {'amount': said, 'from': first, 'to': last})
        : t('lines.differs', {'from': first, 'to': last});
  }

  /// What a fact rests on, in a sheet over the page.
  void showWhatFor(BuildContext context, int market, Json fact, String what) =>
      showEvidence(context, load: () => repository.evidence(market, idOf(fact['id'])), what: what);
}

/// A page of lists: its regions come once the choices are there, so that a link can narrow them.
class MarketListsPage extends StatelessWidget {
  const MarketListsPage({
    super.key,
    required this.page,
    required this.auth,
    required this.filters,
    required this.parts,
  });

  final String page;
  final AuthController auth;
  final FiltersController filters;
  final List<Widget> Function(BuildContext context, MarketDesk desk) parts;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: page,
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final repository = MarketsRepository(subject.desk);

      return [
        AsyncSection<Json>(
          rows: 6,
          load: repository.choices,
          builder: (context, choices) => _column(
            parts(
              context,
              MarketDesk(
                strings: Strings.of(context),
                auth: auth,
                filters: filters,
                repository: repository,
                choices: choices,
              ),
            ),
          ),
        ),
      ];
    },
  );
}

/// One record of this piece, read together with the names its codes and offers go by.
class MarketRecordPage extends StatelessWidget {
  const MarketRecordPage({
    super.key,
    required this.page,
    required this.auth,
    required this.filters,
    required this.load,
    required this.parts,
  });

  final String page;
  final AuthController auth;
  final FiltersController filters;
  final Future<Json> Function(MarketsRepository repository) load;
  final List<Widget> Function(BuildContext context, MarketDesk desk, Json one) parts;

  @override
  Widget build(BuildContext context) => StrategyPage(
    page: page,
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final repository = MarketsRepository(subject.desk);

      return [
        RecordSection(
          load: () async {
            final [one, choices] = await Future.wait([load(repository), repository.choices()]);

            return {'one': one, 'choices': choices};
          },
          builder: (context, both) => _column(
            parts(
              context,
              MarketDesk(
                strings: Strings.of(context),
                auth: auth,
                filters: filters,
                repository: repository,
                choices: mapOf(both['choices']),
              ),
              mapOf(both['one']),
            ),
          ),
        ),
      ];
    },
  );
}

Widget _column(List<Widget> parts) =>
    Column(crossAxisAlignment: CrossAxisAlignment.stretch, spacing: 14, children: parts);

/// What the server says of a paper that may prove something.
String paperName(Strings strings, Json paper) =>
    sentenceOf(strings, paper['said']) ??
    paper['quote'] as String? ??
    sentenceOf(strings, paper['source']) ??
    strings('strategy.markets.partner.aPaper');

/// Chooses one paper out of all that may prove something, by a word of it.
class PaperField extends StatelessWidget {
  const PaperField(
    this.desk, {
    super.key,
    required this.paper,
    required this.onChanged,
    this.error,
  });

  final MarketDesk desk;
  final Json? paper;
  final ValueChanged<Json?> onChanged;
  final String? error;

  @override
  Widget build(BuildContext context) => PressField(
    label: desk.t('form.paper'),
    value: paper == null ? null : isolated(paperName(desk.strings, paper!)),
    hint: desk.t('form.paperHint'),
    error: error,
    icon: Icons.search_rounded,
    onClear: paper == null ? null : () => onChanged(null),
    onTap: () async {
      final chosen = await showSheet<Json>(
        context,
        Builder(
          builder: (sheet) => SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
            child: CenterList(
              title: desk.t('form.paper'),
              search: desk.t('form.paper'),
              ask: desk.repository.papers,
              none: (_, {required isNarrowed}) => nothingHere(desk.strings, isNarrowed: isNarrowed),
              row: (one) => RowTile(
                title: isolated(paperName(desk.strings, one)),
                lines: [
                  if ((one['happened_to'] ?? one['published_on'] ?? one['observed_at'])
                      case final String day)
                    desk.day(day),
                ],
                onTap: () => Navigator.of(sheet).pop(one),
              ),
            ),
          ),
        ),
      );
      if (chosen != null) onChanged(chosen);
    },
  );
}
