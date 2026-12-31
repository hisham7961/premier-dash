/// The documents or payments one figure was added up from.
///
/// The figure that was pressed leads, as the page before showed it, with how many records it holds and its neighbours
/// under it: a press on one of them brings its own records. Each day stands once at the edge of its records, the other party first
/// and every amount in the currency of its record. What most of them say of the other party is said once at the foot.
library;

import 'dart:math' as math;

import 'package:material_ui/material_ui.dart';

import '../../../data/cross_border_repository.dart';
import '../../../l10n/strings.dart';
import '../../../models/cross_border.dart';
import '../../../models/json.dart';
import '../../../models/metric.dart';
import '../../../models/papers.dart';
import '../../../state/app_state.dart';
import '../../kit/kit.dart';
import '../../widgets/primitives.dart';
import '../../widgets/states.dart';
import 'across_border.dart';
import 'act_sheet.dart';
import 'area_pieces.dart';
import 'crossing_screen.dart';
import 'market_pieces.dart';
import 'searched_list.dart' show PagedRows;
import 'tax_pieces.dart' show whyMissing;

/// What was done, or whom it was sold to.
String wayCalled(Strings strings, String part) =>
    strings('legal.crossBorder.dealing.${customerKinds.contains(part) ? 'customers.' : ''}$part');

/// Sold is violet, collected azure, paid out coral and whom it was sold to orchid, on every line of these pages.
HueStep Function(Spectrum hues) hueOfWay(String way) => switch (way) {
  'received' => (hues) => hues.azure,
  'paid' || 'bought' => (hues) => hues.coral,
  _ when customerKinds.contains(way) => (hues) => hues.orchid,
  _ => (hues) => hues.violet,
};

class DealingRecordsScreen extends StatefulWidget {
  const DealingRecordsScreen({
    super.key,
    required this.auth,
    required this.entity,
    required this.about,
    required this.title,
    required this.of,
    this.figures = const {},
    this.first,
    this.country,
    this.state,
    this.other,
  });

  final AuthController auth;
  final int entity;

  /// Over which days, and out of whose books.
  final Json about;

  /// The country's name, or the other entity's.
  final String title;

  /// What was done: `sales`, `received` and `paid`, or `sold` and `bought`; or whom it was sold to,
  /// as [customerKinds] has them.
  final List<String> of;

  /// What the page before showed for each of [of]: its amount and how many records it holds.
  final Map<String, Json> figures;

  /// Which of them the reader pressed; the first where nobody chose.
  final String? first;

  /// Two letters, or `none` where the other party's country is not recorded.
  final String? country;

  /// As Odoo names it, or `none` where the customer's address has no state.
  final String? state;
  final int? other;

  @override
  State<DealingRecordsScreen> createState() => _DealingRecordsScreenState();
}

class _DealingRecordsScreenState extends State<DealingRecordsScreen> {
  late String _part = widget.first ?? widget.of.first;

  String _said(String key) => Strings.of(context)('legal.crossBorder.dealing.$key');

  Json get _asked => switch (_part) {
    'sales' => {'of': 'sales', 'country': ?widget.country, 'state': ?widget.state},
    _ when customerKinds.contains(_part) => {
      'of': 'sales',
      'customer': _part,
      'country': ?widget.country,
    },
    'received' || 'paid' => {'of': 'payments', 'side': _part, 'country': ?widget.country},
    _ => {'of': 'own_entities', 'side': _part, 'other': ?widget.other},
  };

  Future<Json> _ask(int page) => CrossBorderRepository(
    widget.auth.api,
    widget.entity,
  ).dealingRecords({...widget.about, ..._asked, 'page': page});

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: HeadBar(title: Text(widget.title)),
    body: SectionedPage(
      child: Sides([
        if (widget.of.length > 1 || widget.figures.isNotEmpty)
          _FigureOfRecords(
            part: _part,
            of: widget.of,
            figures: widget.figures,
            days: formatsOf(context)
                .rangeInList('${widget.about['from']}', '${widget.about['to']}'),
            onChoose: (part) => setState(() => _part = part),
          ),
        Aside(
          AsyncSection<Json>(
            key: ValueKey(_part),
            load: () => _ask(1),
            rows: 6,
            builder: (context, answer) => _records(answer),
          ),
        ),
      ]),
    ),
  );

  Widget _records(Json answer) {
    final strings = Strings.of(context);
    final meta = mapOf(answer['meta']);
    final total = (meta['total'] as num?)?.toInt() ?? 0;
    final isPaid = const ['received', 'paid'].contains(_part);
    final books = ofItsBooks(strings, meta);

    return RowPanel(
      // Where the figure above counts as many, the number is not said again.
      title: total == 0 || total == widget.figures[_part]?['documents']
          ? null
          : recorded(strings, total),
      children: [
        // The last words keep the room of a row from the edge.
        Padding(
          padding: const EdgeInsets.only(bottom: Space.two),
          child: PagedRows(
            first: answer,
            page: _ask,
            frame: (_, list) => list,
            row: (_) => const SizedBox.shrink(),
            together: (rows) => _days(rows, meta),
            notes: (rows) => [
              if (_usual(rows) case final usual?)
                strings('legal.law.sameForMost', {'name': _said('otherParty'), 'value': usual}),
              if (rows.isNotEmpty) _said(isPaid ? 'records.each' : 'records.eachBeforeTax'),
              if (withoutBooks(meta) == null) ?books,
              if (meta['names_withheld'] == true && widget.other == null)
                strings('legal.shared.namesWithheld'),
            ],
            empty: AmongRows([withoutBooks(meta) == null ? _said('noRecords') : books]),
          ),
        ),
      ],
    );
  }

  /// Each day stands once, at the edge of the first record of it.
  Widget _days(List<Json> rows, Json meta) {
    final usual = _usual(rows);
    final isOfSeveral = {for (final row in rows) mapOf(row['company'])['id']}.length > 1;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        for (final (at, row) in rows.indexed)
          _record(
            row,
            meta,
            usual: usual,
            isOfSeveral: isOfSeveral,
            isNewDay: at == 0 || rows[at - 1]['on'] != row['on'],
          ),
      ],
    );
  }

  Widget _record(
    Json row,
    Json meta, {
    required String? usual,
    required bool isOfSeveral,
    required bool isNewDay,
  }) {
    final strings = Strings.of(context);
    final paper = isolated('${row['name']}');
    final isNamed = meta['names_withheld'] != true && widget.other == null;
    final lies = _liesOf(row);

    return EntryRow(
      lead: _DayAtEdge('${row['on']}', isSeen: isNewDay),
      name: !isNamed
          ? paper
          : row['party'] == null
          ? strings('legal.shared.notRecorded')
          : named(row['party']),
      about: together(strings, [
        if (isNamed) paper,
        if (row['reference'] != null) isolated('${row['reference']}'),
        if (lies != usual) lies,
        if (isOfSeveral) named(mapOf(row['company'])['name']),
      ]),
      state: row['reverses'] == true
          ? NewsMark(strings('legal.crossBorder.party.reverses'), news: News.watch)
          : null,
      figure: Figure(Metric.from(row['amount'])),
      goesOn: row['what'] == 'document',
      // A payment is not a supply, so nothing crossed a border with it.
      onTap: row['what'] != 'document'
          ? null
          : () => openAndReturn(
              context,
              CrossingScreen(
                auth: widget.auth,
                entity: widget.entity,
                about: 'documents',
                id: idOf(row['id']),
              ),
            ),
    );
  }

  /// Where the other party is and whether it is a business, without what the page is narrowed to.
  String _liesOf(Json row) {
    final strings = Strings.of(context);
    final where = together(strings, [
      if (widget.state == null && row['state'] != null) isolated('${row['state']}'),
      if (widget.country == null && widget.other == null)
        row['country'] == null
            ? _said('noCountry')
            : isolated(labelOf(strings, row['country'], '')),
    ]);
    final kind = row['customer'] == null || customerKinds.contains(_part)
        ? null
        : _said('customer.${row['customer']}');

    return together(strings, [where, if (kind != null) where.isEmpty ? kind : amidLine(kind)]);
  }

  /// What more than half of the records say of the other party; null where no one thing is.
  String? _usual(List<Json> rows) {
    final said = <String, int>{};
    for (final row in rows) {
      said.update(_liesOf(row), (count) => count + 1, ifAbsent: () => 1);
    }

    return rows.length < 3
        ? null
        : said.entries
              .where((one) => one.key.isNotEmpty && one.value * 2 > rows.length)
              .firstOrNull
              ?.key;
  }
}

/// The day of a record, its number over its month, with the year where nobody can do without it. A record of the same day
/// as the one above it keeps the room and tells the day only to whoever hears the page.
class _DayAtEdge extends StatelessWidget {
  const _DayAtEdge(this.day, {required this.isSeen});

  final String day;
  final bool isSeen;

  @override
  Widget build(BuildContext context) {
    final said = formatsOf(context).dayInList(day);
    // The marks that set the day apart are for a line of words.
    final [number, ...rest] = said.replaceAll(RegExp('[\u2066-\u2069]'), '').split(' ');

    return Semantics(
      label: said,
      child: ExcludeSemantics(
        child: SizedBox(
          width: MediaQuery.textScalerOf(context).scale(42),
          child: !isSeen
              ? null
              : Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Text(number, style: context.type.titleLarge),
                    Text(
                      rest.join('\n'),
                      style: context.type.labelSmall?.copyWith(color: context.shades.text2),
                    ),
                  ],
                ),
        ),
      ),
    );
  }
}

/// The figure whose records stand on the page over its length, and its neighbours under it, each a press away.
class _FigureOfRecords extends StatelessWidget {
  const _FigureOfRecords({
    required this.part,
    required this.of,
    required this.figures,
    required this.days,
    required this.onChoose,
  });

  final String part;
  final List<String> of;
  final Map<String, Json> figures;
  final String? days;
  final ValueChanged<String> onChoose;

  Metric? _amountOf(String part) =>
      figures[part] == null ? null : Metric.from(figures[part]!['amount']);

  @override
  Widget build(BuildContext context) {
    final strings = Strings.of(context);
    final amount = _amountOf(part);
    final others = [
      for (final one in of)
        if (one != part) one,
    ];
    final most = others.isEmpty
        ? 0.0
        : [for (final one in of) sizeOf(_amountOf(one))].fold(0.0, math.max);

    return Tile(
      title: wayCalled(strings, part),
      rank: Rank.lead,
      child: Builder(
        builder: (context) => Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          spacing: Space.three,
          children: [
            if (amount != null) Figure(amount, size: FigureSize.lead),
            ?_lane(context, part, most, high: 20),
            SmallWords([
              together(strings, [
                if (figures[part] case final cell?) countedIn(strings, part, cell),
                days,
              ]),
              if (amount != null) ...whyMissing(strings, [amount]),
            ]),
            if (others.isNotEmpty)
              Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  for (final one in others)
                    Semantics(
                      button: true,
                      child: EntryRow(
                        key: ValueKey('records.$one'),
                        name: wayCalled(strings, one),
                        figure: switch (_amountOf(one)) {
                          final amount? => Figure(amount),
                          null => null,
                        },
                        beneath: _lane(context, one, most),
                        onTap: () => onChoose(one),
                      ),
                    ),
                ],
              ),
          ],
        ),
      ),
    );
  }

  /// Of whom Odoo does not say whether they are a business is hatched, as on the page before.
  Widget? _lane(BuildContext context, String part, double most, {double high = 6}) {
    final amount = _amountOf(part);
    if (amount == null) return null;

    return part == 'not_known' && most > 0 && sizeOf(amount) > 0
        ? Bullet(
            value: sizeOf(amount),
            of: most,
            color: context.hues.orchid.hue,
            high: high,
            isNotYet: true,
          )
        : laneOf(context, amount, most, hueOfWay(part), high: high);
  }
}
