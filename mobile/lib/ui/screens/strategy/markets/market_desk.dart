/// How what is known of a market is said, and what every page about markets hands on: the choices of the
/// server, the names of the offers, who may do what, and where a link leads.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../data/strategy/markets_repository.dart';
import '../../../../l10n/strings.dart';
import '../../../../models/compliance.dart' show Signal;
import '../../../../models/cross_border.dart' show percentText;
import '../../../../models/json.dart';
import '../../../../models/papers.dart';
import '../../../../state/app_state.dart';
import '../../../../theme/app_theme.dart';
import '../../../kit/kit.dart' show FindField, Headline, LeadShape;
import '../../../kit/signs.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../../legal/act_sheet.dart';
import '../../legal/compliance_pieces.dart';
import '../parts/coded.dart';
import '../parts/listing.dart';
import '../parts/record.dart';
import '../parts/said.dart';
import '../parts/statement.dart' show showEvidence;
import '../parts/words.dart' show PartsBelow;
import '../strategy_links.dart';
import '../strategy_page.dart';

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

class MarketDesk extends CodedWords {
  MarketDesk({
    required Strings strings,
    required this.auth,
    required this.filters,
    required this.repository,
    required this.choices,
  }) : super(strings, 'markets');

  final AuthController auth;
  final FiltersController filters;
  final MarketsRepository repository;

  /// `GET markets/choices`.
  final Json choices;

  bool get mayFollow => _may('strategy.manage_watchlists');
  bool get mayJudge => _may('strategy.evaluate_sources');
  bool get mayPrepare => _may('strategy.prepare');

  bool _may(String permission) => auth.user?.can(permission) == true;

  VoidCallback? tap(BuildContext context, String address) =>
      centerTap(context, address, auth: auth, filters: filters);

  // ─── What somebody chooses from ───

  List<(String, String, String?)> options(String list, {Object? only}) =>
      optionsIn(choices[list], only: only);

  List<(String, String, String?)> get offers => [
    for (final one in rowsOf(choices['offers']))
      ('${one['key']}', nameOf(strings, one) ?? '', null),
  ];

  List<(String, String, String?)> get markets => [
    for (final one in rowsOf(choices['markets']))
      ('${one['id']}', nameOf(strings, one) ?? '', null),
  ];

  /// [choices] with the one a link names, where it is none of them: a market that was set aside, an offer the
  /// profile lost, a region no answer named yet. It narrows as it does on the web, and is not left out unsaid.
  List<(String, String, String?)> withLinked(
    List<(String, String, String?)> choices,
    String? linked, {
    String? name,
  }) => [
    ...choices,
    if (linked != null && linked.isNotEmpty && !choices.any((one) => one.$1 == linked))
      (linked, name ?? t('phone.asLinked'), null),
  ];

  List<(String, String, String?)> offersWith(String? linked) =>
      withLinked(offers, linked, name: t('phone.offerGone'));

  /// What an offer is called, or that the profile no longer has it.
  String offer(Object? key) =>
      offers.where((one) => one.$1 == '$key').firstOrNull?.$2 ?? t('phone.offerGone');

  // ─── How it is said ───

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
      return many(
        'units.days',
        CodedWords.placesIn(value) == 0 ? (shareOf(value) ?? 0).toInt() : 100,
        {'n': plain},
      );
    }

    return switch (strings.or('strategy.markets.units.$unit', '')) {
      '' => '$plain ${'$unit'.replaceAll('_', ' ')}',
      _ => t('units.$unit', {'n': plain}),
    };
  }

  /// Which time a fact is about: a whole year by its number, other days as days.
  String? about(Json fact) {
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
    hasSides: true,
    auth: auth,
    filters: filters,
    regions: (context, subject) {
      final repository = MarketsRepository(subject.desk);

      return [
        AsyncSection<Json>(
          // Without the choices nothing of the page can be asked for, so its failure is that of the page.
          isFrame: true,
          shape: const LeadShape(),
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
    hasSides: true,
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
    Column(crossAxisAlignment: CrossAxisAlignment.stretch, spacing: Space.two, children: parts);

/// What the server says of a paper that may prove something.
String paperName(Strings strings, Json paper) =>
    sentenceOf(strings, paper['said']) ??
    paper['quote'] as String? ??
    sentenceOf(strings, paper['source']) ??
    strings('strategy.markets.partner.aPaper');

final _addressInWords = RegExp(r'https?://[^\s\u2069]*[^\s\u2069.,،]');

/// The same with each address in it apart from the sentence around it, or Arabic turns its last stroke round.
String _saidOf(Strings strings, Json paper) =>
    paperName(strings, paper).replaceAllMapped(_addressInWords, (address) => isolated(address[0]!));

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
    value: paper == null ? null : isolated(_saidOf(desk.strings, paper!)),
    // What may be looked for is of no use any more once a paper stands there.
    hint: paper == null ? desk.t('form.paperHint') : null,
    error: error,
    icon: Signs.search,
    onClear: paper == null ? null : () => onChanged(null),
    onTap: () async {
      final chosen = await showSheet<Json>(
        context,
        _PaperChoice(desk, title: desk.t('form.paper')),
      );
      if (chosen != null) onChanged(chosen);
    },
  );
}

/// All papers that may prove something, by what kind of paper they are. The box for a word of it stands open over them, for
/// nobody reads through eighty sentences to find one.
class _PaperChoice extends StatefulWidget {
  const _PaperChoice(this.desk, {required this.title});

  final MarketDesk desk;
  final String title;

  @override
  State<_PaperChoice> createState() => _PaperChoiceState();
}

class _PaperChoiceState extends State<_PaperChoice> {
  String _words = '';

  MarketDesk get _desk => widget.desk;

  @override
  Widget build(BuildContext context) => SingleChildScrollView(
    padding: const EdgeInsets.fromLTRB(Space.five, 0, Space.five, Space.six),
    child: PartsBelow(spacing: Space.four, [
      Text(widget.title, style: context.type.titleLarge),
      FindField(
        says: _desk.strings('search.title'),
        help: _desk.t('form.paperHint'),
        afterPause: true,
        onChanged: (words) => setState(() => _words = words),
      ),
      CenterList(
        key: ValueKey(_words),
        title: '',
        isNarrowed: _words.isNotEmpty,
        ask: (filters, page) =>
            _desk.repository.papers({...filters, if (_words.isNotEmpty) 'q': _words}, page),
        none: (_, {required isNarrowed}) => nothingHere(_desk.strings, isNarrowed: isNarrowed),
        row: (one) => _row(context, one),
        together: (rows, _) => _byKind(context, rows),
      ),
    ]),
  );

  Widget _byKind(BuildContext context, List<Json> rows) {
    final kinds = <String, List<Json>>{};
    for (final one in rows) {
      (kinds['${one['kind']}'] ??= []).add(one);
    }

    return PartsBelow(spacing: Space.five, [
      for (final MapEntry(key: kind, value: some) in kinds.entries)
        PartsBelow(spacing: Space.one, [
          if (_desk.strings('strategy.parts.evidence.kinds.$kind') case final name
              when !name.startsWith('strategy.'))
            Headline(name, style: context.type.titleSmall),
          for (final one in some) _row(context, one),
        ]),
    ]);
  }

  /// The sentence of the paper, and its day where the sentence does not name it.
  Widget _row(BuildContext context, Json one) {
    final said = _saidOf(_desk.strings, one);
    final on = one['happened_to'] ?? one['published_on'] ?? one['observed_at'];
    final at = on is String ? DateTime.tryParse(_desk.formats.dayOn(on)) : null;
    final day = at == null ? null : _desk.formats.date(_desk.formats.dayOn('$on'));
    // The server writes the month out in its sentences.
    final written = at == null ? '' : '${at.day} ${_desk.formats.monthName(at.month)} ${at.year}';

    return InkWell(
      borderRadius: BorderRadius.circular(Corner.inner),
      onTap: () => Navigator.of(context).pop(one),
      child: Semantics(
        button: true,
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: Space.three),
          child: PartsBelow(spacing: Space.one, [
            ProseText(said, style: context.type.bodyLarge),
            if (day != null && ![day, written].any((one) => _bare(said).contains(_bare(one))))
              Text(day, style: context.type.bodySmall),
          ]),
        ),
      ),
    );
  }

  static String _bare(String words) => words.replaceAll(RegExp('[\u200e\u200f\u2066-\u2069]'), '');
}
