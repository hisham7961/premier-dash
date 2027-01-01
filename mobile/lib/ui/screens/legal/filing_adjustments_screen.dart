/// What is put back into the profit of a period or left out of it before the tax on it is worked
/// out, and what nobody has settled yet.
///
/// An adjustment counts for its own period only, so the page says where there are others. Where more
/// than one place taxes the profit, each has its own part of it, and that is settled here too.
library;

import 'package:material_ui/material_ui.dart';

import '../../../core/formats.dart';
import '../../../l10n/strings.dart';
import '../../../models/compliance_forms.dart' show figureTyped;
import '../../../models/filing_period.dart';
import '../../../models/json.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'act_sheet.dart';
import 'area_pieces.dart' show gripped;
import 'compliance_pieces.dart' show LeadWord;
import 'either_way.dart';
import 'filing_acts.dart';
import 'filing_pieces.dart';
import 'legal_modules.dart';
import 'legal_page.dart';
import 'market_pieces.dart' show Rights, quantityOf;
import 'paper_pieces.dart';
import 'places_of_profit.dart';
import 'register_at_rest.dart' show restsFor;

const _directions = ['added_back', 'left_out'];

class FilingAdjustmentsScreen extends StatelessWidget {
  const FilingAdjustmentsScreen({super.key, required this.auth, required this.filters});

  final AuthController auth;
  final FiltersController filters;

  @override
  Widget build(BuildContext context) => LegalPage(
    module: LegalModule.filings,
    page: 'legal.filing.adjustments',
    title: Strings.of(context)('legal.filing.tabs.adjustments'),
    auth: auth,
    filters: filters,
    entity: true,
    period: true,
    hasSides: true,
    regions: (context, subject) {
      final desk = Desk(auth: auth, filters: filters, entity: subject.entity);
      final book = bookInUse(desk);
      if (book == null) {
        return [
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 28),
            child: StateBlock(
              state: LoadState.empty,
              body: withoutBooks(Strings.of(context), desk, 'legal.filing.adjustments.noBooks'),
            ),
          ),
        ];
      }

      return [
        BookChoice(desk),
        AsyncSection<Json>(
          key: ValueKey(book.key),
          panel: true,
          rows: 5,
          load: () => desk.filings.adjustments(desk.entityId, {
            'company_id': book.id,
            'from': subject.period.from,
            'to': subject.period.to,
          }),
          builder: (context, found) =>
              _Adjustments(found, desk: desk, book: book, period: subject.period),
        ),
      ];
    },
  );
}

/// An adjustment, or an approved rule nobody has answered for the period: that there was nothing
/// has to be said too.
typedef _Entry = ({Json? row, Json? rule});

/// What stands in the way of the taxable profit, and what its reader can do about it here.
typedef _First = ({String name, String why, RecordAct? act});

class _Adjustments extends StatelessWidget {
  const _Adjustments(this.found, {required this.desk, required this.book, required this.period});

  final Json found;
  final Desk desk;
  final Book book;
  final FilingPeriod period;

  List<Json> _rules(String direction) => rowsOf(mapOf(found['rules'])[direction]);

  static bool _under(Json rule, Json row) =>
      rule['key'] == row['rule_key'] && rule['jurisdiction_id'] == row['jurisdiction_id'];

  static bool _same(Json rule, Json other) =>
      rule['key'] == other['key'] && rule['jurisdiction_id'] == other['jurisdiction_id'];

  List<_Entry> _entries(String direction) {
    final rules = _rules(direction);
    final rows = [
      for (final row in rowsOf(found['adjustments']))
        if (row['direction'] == direction) row,
    ];

    return [
      for (final row in rows)
        (row: row, rule: rules.where((rule) => _under(rule, row)).firstOrNull),
      for (final rule in rules)
        if (!rows.any((row) => _under(rule, row))) (row: null, rule: rule),
    ];
  }

  static bool _settled(_Entry one) =>
      one.row != null && one.rule != null && one.rule!['why'] == null && one.row!['amount'] != null;

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    // Turned off, what is on record is read and nothing is put on it or taken off.
    final mayRecord =
        !restsFor(desk.entity, LegalModule.filings) && desk.auth.may('tax.prepare_calculations');
    final parts = {for (final direction in _directions) direction: _entries(direction)};
    // Where the profit is taxed in more than one place. A business in one place has none of it.
    final places = PlacesOfProfit(
      rowsOf(found['places']),
      measures: rowsOf(found['measures']),
      desk: desk,
      of: {'company_id': book.id, 'period_from': period.from, 'period_to': period.to},
      currency: book.currency ?? '',
      mayRecord: mayRecord,
    );
    final first = _first(strings, parts, places, mayRecord);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: Space.two,
      children: gripped(
        context,
        above: (grip) => _lead(context, strings, parts, mayRecord, grip),
        below: first == null ? null : (grip) => _waits(context, first, grip),
        beneath: [
          for (final MapEntry(key: direction, value: entries) in parts.entries)
            if (entries.isNotEmpty)
              RowPanel(
                title: _said(strings, '$direction.title'),
                children: [
                  for (final one in entries)
                    one.row == null
                        ? _unanswered(context, strings, direction, one.rule!, mayRecord)
                        : _recorded(context, strings, one.row!, one.rule, mayRecord),
                ],
              ),
          if (places.places.isNotEmpty) places,
          if (desk.auth.opensPage('reports'))
            RowPanel(
              children: [
                EntryRow(
                  name: _said(strings, 'openReport'),
                  about: _said(strings, 'workedOut'),
                  goesOn: true,
                  onTap: () => openReport(
                    context,
                    desk,
                    'corporate_tax',
                    company: book.id,
                    from: period.from,
                    to: period.to,
                  ),
                ),
              ],
            ),
        ],
      ),
    );
  }

  static String _said(Strings strings, String key, [Json? args]) =>
      strings('legal.filing.adjustments.$key', args);

  /// What keeps the taxable profit unknown: a rule nobody answered, an adjustment with a gap, or a place. The first its reader
  /// can answer here goes before one that waits for somebody else.
  _First? _first(
    Strings strings,
    Map<String, List<_Entry>> parts,
    PlacesOfProfit places,
    bool mayRecord,
  ) {
    final open = <_First>[
      for (final MapEntry(key: direction, value: entries) in parts.entries)
        for (final one in entries)
          if (!_settled(one))
            switch (one) {
              (row: null, :final rule) => (
                name: inLanguage(strings, rule!['title'], rule['title_ar']) ?? '',
                why:
                    inLanguage(strings, rule['why'], rule['why_ar']) ??
                    _said(strings, 'unanswered'),
                act: mayRecord ? _record(strings, direction, rule: rule) : null,
              ),
              (:final row?, :final rule) => (
                name: '${row['name']}',
                why: _gaps(strings, row, rule).join('\n'),
                act: null,
              ),
            },
      ?places.first(strings),
    ];

    return open.where((one) => one.act != null).firstOrNull ?? open.firstOrNull;
  }

  Widget _lead(
    BuildContext context,
    Strings strings,
    Map<String, List<_Entry>> parts,
    bool mayRecord,
    Cuts? grip,
  ) {
    final all = [for (final entries in parts.values) ...entries];
    final open = all.where((one) => !_settled(one)).length;
    final others = rowsOf(found['elsewhere']);
    final offered = FilingPeriod.around(Formats.toBusiness(DateTime.now()));
    final (standing, why) = switch (all) {
      _ when open == 0 && rowsOf(found['places']).any((place) => place['is_open'] == true) => (
        _said(strings, 'places.unsettled'),
        _said(strings, 'places.unsettledWhy'),
      ),
      [] => (_said(strings, 'none'), _said(strings, 'noneWhy')),
      _ when open == 0 => (_said(strings, 'settled'), _said(strings, 'settledWhy')),
      _ => (
        strings.plural('legal.filing.adjustments.unsettled', open),
        _said(strings, 'unsettledWhy'),
      ),
    };

    OneWay side(String direction) {
      final entries = parts[direction]!;

      return (
        title: _said(strings, '$direction.title'),
        about: _said(strings, '$direction.body'),
        none: _said(strings, '$direction.none'),
        moved: [
          for (final one in entries)
            (
              name: one.row == null
                  ? inLanguage(strings, one.rule!['title'], one.rule!['title_ar']) ?? ''
                  : '${one.row!['name']}',
              amount: one.row?['amount'],
              currency: one.row?['currency'] as String?,
              isOpen: !_settled(one),
              without: one.row == null ? _said(strings, 'open') : strings('metric.unavailable'),
            ),
        ],
        act: mayRecord
            ? ActRow([_record(strings, direction)], done: (_) => SectionedPage.refresh(context))
            : null,
      );
    }

    return Tile(
      rank: Rank.lead,
      grip: grip,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.four,
          children: [
            Headline(
              _said(strings, 'lead'),
              about: together(strings, [
                isolated(
                  inLanguage(
                        strings,
                        mapOf(found['period'])['name'],
                        mapOf(found['period'])['name_ar'],
                      ) ??
                      '',
                ),
                isolated(book.called(strings)),
              ]),
            ),
            Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              spacing: Space.one,
              children: [
                // A whole sentence leaves the drawing its place in the first window, and large letters break no word.
                if (standing.length > 24 || MediaQuery.textScalerOf(context).scale(1) > 1.2)
                  Text(Strings.bound(standing), style: FigureSize.high.words(context))
                else
                  LeadWord(standing),
                ProseText(why, style: context.type.bodySmall),
              ],
            ),
            EitherWay(back: side('added_back'), out: side('left_out')),
            AboveGrip(
              grip,
              child: others.isEmpty
                  ? null
                  : Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        ProseText(_said(strings, 'elsewhere'), style: context.type.bodySmall),
                        // The other periods with adjustments of their own, and the way to those this page can show.
                        for (final other in others)
                          switch (offered
                              .where((one) => one.from == other['from'] && one.to == other['to'])
                              .firstOrNull) {
                            final period? => WordLink.on(
                              isolated(inLanguage(strings, other['name'], other['name_ar']) ?? ''),
                              onPressed: () => desk.filters.legal.choosePeriod(period.key),
                            ),
                            null => Text(
                              isolated(inLanguage(strings, other['name'], other['name_ar']) ?? ''),
                            ),
                          },
                      ],
                    ),
            ),
          ],
        ),
      ),
    );
  }

  /// On lime where its reader can answer it here, and to be watched where somebody else has to.
  Widget _waits(BuildContext context, _First first, Cuts? grip) => Tile(
    rank: first.act == null ? Rank.usual : Rank.signal,
    block: first.act == null ? (hues) => hues.amber : null,
    grip: grip,
    child: Builder(
      builder: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          BesideGrip(
            grip,
            child: Headline(Strings.of(context)('legal.filing.adjustments.places.open')),
          ),
          Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            spacing: Space.one,
            children: [
              Text(isolated(first.name), style: FigureSize.high.words(context)),
              ProseText(first.why, style: context.type.bodyMedium),
            ],
          ),
          if (first.act case final act?) ActRow([act], done: (_) => SectionedPage.refresh(context)),
        ],
      ),
    ),
  );

  /// Why what is on record does not count yet.
  static List<String> _gaps(Strings strings, Json row, Json? rule) => [
    if (rule == null) _said(strings, row['rule_key'] == null ? 'noRule' : 'notInForce'),
    if (rule != null) ?inLanguage(strings, rule['why'], rule['why_ar']),
    if (row['amount'] == null) _said(strings, 'noAmount'),
  ];

  Widget _recorded(BuildContext context, Strings strings, Json row, Json? rule, bool mayRecord) {
    final formats = formatsOf(context);
    final ruleName = rule == null
        ? null
        : named(inLanguage(strings, rule['title'], rule['title_ar']));
    final gaps = _gaps(strings, row, rule);

    return FoldRow(
      name: isolated('${row['name']}'),
      figure: row['amount'] == null
          ? null
          : MoneyText(row['amount'], currency: row['currency'] as String?),
      state: gaps.isEmpty ? null : NewsMark(_said(strings, 'places.open'), news: News.watch),
      about: [
        if (rule != null && rule['why'] != null) _said(strings, 'under', {'rule': ruleName}),
        if (rule != null && rule['why'] == null)
          _said(strings, 'counts', {
            'rule': ruleName,
            'share': isolated('${quantityOf(formats, rule['rate'])}%'),
          }),
        ...gaps,
      ].join('\n'),
      // What is not settled is what the reader came for.
      isOpen: gaps.isNotEmpty,
      within: (context) => Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        spacing: Space.three,
        children: [
          if (row['basis'] case final basis?) QuoteText('$basis'),
          ProseText(
            _said(strings, 'by', {
              'name': named(row['recorded_by']),
              'date': isolated(formats.date('${row['recorded_at'] ?? ''}')),
            }),
            style: context.type.bodySmall,
          ),
          if (mayRecord)
            ActRow([
              RecordAct.asking(
                _said(strings, 'takeOut'),
                () => FormSheet(
                  title: _said(strings, 'takeOut'),
                  about: isolated('${row['name']}'),
                  action: _said(strings, 'takeOut'),
                  body: _said(strings, 'takeOutBody'),
                  danger: true,
                  asks: (_) => [
                    FormAsk.words(
                      'reason',
                      _said(strings, 'why'),
                      hint: _said(strings, 'whyHint'),
                      required: true,
                    ),
                  ],
                  send: (answers) => desk.filings.takeOutAdjustment(
                    idOf(row['id']),
                    '${answers['reason']}'.trim(),
                  ),
                ),
                quiet: true,
              ),
            ], done: (_) => SectionedPage.refresh(context)),
        ],
      ),
    );
  }

  Widget _unanswered(
    BuildContext context,
    Strings strings,
    String direction,
    Json rule,
    bool mayRecord,
  ) => EntryRow(
    name: isolated(inLanguage(strings, rule['title'], rule['title_ar']) ?? ''),
    state: NewsMark(_said(strings, 'open'), news: News.watch),
    about: inLanguage(strings, rule['why'], rule['why_ar']) ?? _said(strings, 'unanswered'),
    beneath: mayRecord
        ? ActRow([
            _record(strings, direction, rule: rule),
          ], done: (_) => SectionedPage.refresh(context))
        : null,
  );

  RecordAct _record(Strings strings, String direction, {Json? rule}) {
    final rules = _rules(direction);
    final places = {for (final one in rules) one['jurisdiction_id']}.length > 1;
    String said(String key) => strings('legal.filing.adjustments.$key');
    String? title(Json? one) =>
        one == null ? null : inLanguage(strings, one['title'], one['title_ar']);

    return RecordAct.asking(
      // Beside its side of the drawing it takes two lines in English, and no word stands alone on the second.
      rule == null
          ? said('$direction.record').replaceFirstMapped(
              RegExp(r'^(\S+ \S+ .*\S) (\S+)$'),
              (words) => '${words[1]}\u00a0${words[2]}',
            )
          : said('record'),
      () => FormSheet(
        title: said('$direction.record'),
        about: together(strings, [
          isolated(book.called(strings)),
          isolated(
            inLanguage(
                  strings,
                  mapOf(found['period'])['name'],
                  mapOf(found['period'])['name_ar'],
                ) ??
                '',
          ),
        ]),
        action: said('record'),
        body: rules.isEmpty ? said('noRulesYet') : null,
        held: {
          'name': title(rule),
          if (rule != null) 'rule': '${rules.indexWhere((one) => _same(one, rule))}',
        },
        asks: (_) => [
          FormAsk.words('name', said('what'), required: true),
          if (rules.isNotEmpty)
            FormAsk.choice('rule', said('rule'), [
              for (final (index, one) in rules.indexed)
                (
                  '$index',
                  isolated(title(one) ?? ''),
                  places ? inLanguage(strings, one['place'], one['place_ar']) : null,
                ),
            ], hint: said('ruleUnknown')),
          FormAsk.words(
            'amount',
            switch (book.currency) {
              final currency? => '${said('amount')} (${isolated(currency)})',
              null => said('amount'),
            },
            hint: said('amountHint'),
            number: true,
          ),
          FormAsk.words('basis', said('basis'), hint: said('basisHint'), required: true, lines: 3),
        ],
        send: (answers) {
          final chosen = switch (int.tryParse('${answers['rule']}')) {
            final index? => rules[index],
            null => null,
          };
          final amount = figureTyped(answers['amount']);

          return desk.filings.recordAdjustment(desk.entityId, {
            'company_id': book.id,
            'period_from': period.from,
            'period_to': period.to,
            'direction': direction,
            'name': '${answers['name']}'.trim(),
            'basis': '${answers['basis']}'.trim(),
            if (amount.isNotEmpty) 'amount': amount,
            if (chosen != null) ...{
              'rule_key': chosen['key'],
              'jurisdiction_id': ?chosen['jurisdiction_id'],
            },
          });
        },
      ),
    );
  }
}
