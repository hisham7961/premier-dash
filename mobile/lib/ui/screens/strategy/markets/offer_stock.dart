/// What the warehouse holds of one offer, how long it lasts at home, and how much of it could be sold
/// elsewhere: a range with everything it supposes beneath it. What nobody knows is said with its reason
/// and is never nought.
library;

import 'package:material_ui/material_ui.dart';

import '../../../../models/json.dart';
import '../../../../models/metric.dart';
import '../../../../models/papers.dart' hide valueText;
import '../../../kit/signs.dart';
import '../../../widgets/metrics.dart';
import '../../../widgets/primitives.dart';
import '../../../widgets/states.dart';
import '../parts/said.dart';
import '../parts/told.dart' show notesOf;
import 'market_desk.dart';

/// Looked up once somebody asks: it goes through the books of every company behind the offer.
class OfferStock extends StatefulWidget {
  const OfferStock(this.desk, {super.key, required this.market, required this.offer});

  final MarketDesk desk;
  final int market;

  /// `{key, name, name_ar}`.
  final Json offer;

  @override
  State<OfferStock> createState() => _OfferStockState();
}

class _OfferStockState extends State<OfferStock> {
  bool _isOpen = false;

  MarketDesk get _desk => widget.desk;

  String _t(String key, [Map<String, Object?>? args]) => _desk.t('stock.$key', args);

  @override
  Widget build(BuildContext context) => Column(
    crossAxisAlignment: CrossAxisAlignment.stretch,
    children: [
      Align(
        alignment: AlignmentDirectional.centerStart,
        child: Semantics(
          expanded: _isOpen,
          child: TextButton.icon(
            onPressed: () => setState(() => _isOpen = !_isOpen),
            style: TextButton.styleFrom(padding: const EdgeInsets.symmetric(horizontal: 8)),
            icon: Icon(_isOpen ? Signs.up : Signs.down, size: 20),
            label: Text(_desk.t('offers.stock')),
          ),
        ),
      ),
      if (_isOpen)
        AsyncSection<Json>(
          rows: 2,
          load: () => _desk.repository.stock(widget.market, widget.offer['key']),
          builder: _answer,
        ),
    ],
  );

  Widget _answer(BuildContext context, Json answer) {
    final books = rowsOf(answer['books']);
    int many(String key) => (answer[key] as num?)?.toInt() ?? 0;
    final (looked, all) = (many('looked_at'), many('in_all'));

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 10,
      children: [
        if (inLanguage(
              _desk.strings,
              mapOf(answer['why'])['detail'],
              mapOf(answer['why'])['detail_ar'],
            )
            case final why?)
          ProseText(why)
        else if (looked < all)
          ProseText(_t('lookedAt', {'looked': _desk.count(looked), 'all': _desk.count(all)})),
        for (final book in books) ...[
          for (final one in rowsOf(book['products']))
            _product(context, one, book, books.length > 1),
          for (final sources in _readTogether(book)) _read(context, sources),
        ],
      ],
    );
  }

  Widget _product(BuildContext context, Json one, Json book, bool isOneOfSeveral) {
    final small = Theme.of(context).textTheme.bodySmall;
    final figures = [
      for (final (label, key) in const [
        ('elsewhere', 'elsewhere'),
        ('lasts', 'lasts_days'),
        ('onHand', 'on_hand'),
        ('promised', 'promised'),
        ('onTheWay', 'on_the_way'),
      ])
        (_t(label), Metric.from(one[key])),
    ];
    final days = [
      if (one['runs_out_on'] != null) _t('runsOut', {'day': _desk.day(one['runs_out_on'])}),
      if (one['next_arrives_on'] case final String due)
        _t(due.compareTo(_dayRead(book)) < 0 ? 'wasDue' : 'arrives', {'day': _desk.day(due)}),
    ];

    return Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      spacing: 4,
      children: [
        ProseText(
          [
            isolated('${one['name']}'),
            if (one['unit'] case final String unit) isolated('($unit)'),
          ].join(' '),
          style: Theme.of(context).textTheme.titleSmall,
        ),
        if (isOneOfSeveral) Text(isolated('${book['name']}'), style: small),
        for (final (label, metric) in figures)
          FigureRow(
            start: Text(label, style: small),
            end: MetricText(metric, kind: MetricKind.count),
          ),
        for (final line in days) ProseText(line, style: small),
        SaidLines(notesOf(_desk.strings, figures), isQuiet: true),
        SaidLines(one['supposes'], title: _t('supposes')),
      ],
    );
  }

  /// Those that are old since one time are told in one line.
  Iterable<List<Json>> _readTogether(Json book) {
    final told = <String, List<Json>>{};
    for (final source in rowsOf(book['sources'])) {
      if (source['read_at'] == null) continue;
      final of = source['is_old'] == true ? _desk.time(source['read_at']) : source['source'];
      (told['$of'] ??= []).add(source);
    }

    return told.values;
  }

  /// The day the books were last read. What was due before it and has still not come was expected, and is not
  /// coming next.
  static String _dayRead(Json book) =>
      [for (final source in rowsOf(book['sources'])) '${source['read_at'] ?? ''}'.split('T').first]
          .fold('', (latest, day) => day.compareTo(latest) > 0 ? day : latest);

  /// Figures that rest on an old reading are of that day, and it is said louder.
  Widget _read(BuildContext context, List<Json> sources) {
    final source = sources.first;
    final small = Theme.of(context).textTheme.bodySmall;
    final isOld = source['is_old'] == true;

    return ProseText(
      _t(isOld ? 'lastReadAt' : 'readAt', {
        'source': _desk.formats.list([
          for (final one in sources) sentenceOf(_desk.strings, one['name']) ?? '',
        ]),
        'at': _desk.time(source['read_at']),
      }),
      style: isOld ? small?.copyWith(fontWeight: FontWeight.w600) : small,
    );
  }
}
